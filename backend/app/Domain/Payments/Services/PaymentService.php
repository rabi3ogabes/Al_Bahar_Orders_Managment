<?php

namespace App\Domain\Payments\Services;

use App\Domain\Auctions\Models\AuctionWinner;
use App\Domain\Auctions\Services\AuctionService;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Orders\Services\ParcelShares;
use App\Domain\Payments\Contracts\PaymentGateway;
use App\Domain\Payments\Data\GatewayResult;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Events\PaymentStatusChanged;
use App\Domain\Payments\Gateways\OfflineGateway;
use App\Domain\Payments\Gateways\SadadAmount;
use App\Domain\Payments\Gateways\SadadGateway;
use App\Domain\Payments\Models\CashCollection;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentTransaction;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Services\WalletCheckout;
use App\Domain\Wallet\Services\WalletReturns;
use App\Support\DomainException;
use App\Support\Money;
use App\Support\Redactor;
use App\Support\StepTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Payment lifecycle. The customer client can never change payment state: only verified provider callbacks,
 * server-to-server status checks, scheduled expiry, or authorized staff collections do.
 */
class PaymentService
{
    public function __construct(private readonly AuditLogger $audit, private readonly AccessControl $access, private readonly PaymentAlerts $alerts) {}

    public function gateway(string $method): PaymentGateway
    {
        return match ($method) {
            'sadad' => app(SadadGateway::class),
            // Fawran: no provider to talk to either (a person verifies the transfer, FawranService); its money goes back by bank transfer.
            // On account (a company pays later, docs/api/COMPANY_ACCOUNTS.md): nothing to talk to; finance records what the company pays.
            'cod', 'pay_at_pickup', 'fawran', 'on_account' => app(OfflineGateway::class),
            default => throw DomainException::make('payment_method_unavailable'),
        };
    }

    public function createForOrder(Order $order, ?string $idempotencyKey = null): Payment
    {
        // Paid before the order is prepared: online by card (SADAD) or by a Fawran bank transfer a person verifies (FawranService).
        $prepaid = in_array($order->payment_method, Order::PREPAID_METHODS, true);
        $attempt = (int) Payment::where('payable_type', 'order')->where('payable_id', $order->id)->max('attempt') + 1;

        return Payment::create([
            'payable_type' => 'order', 'payable_id' => $order->id, 'order_id' => $order->id, 'user_id' => $order->user_id,
            'method' => $order->payment_method, 'provider' => $prepaid || $order->payment_method === 'on_account' ? $order->payment_method : 'offline', 'status' => PS::Pending,
            // What is still to pay: the grand total less what is already paid (the wallet part, docs/api/WALLET.md).
            'amount' => Money::of($order->grand_total)->minus(Money::of((string) ($order->paid_total ?? '0')))->max(Money::zero())->toDecimal(), 'currency' => $order->currency, 'attempt' => $attempt,
            'idempotency_key' => $idempotencyKey ?? 'order:'.$order->id.':'.$attempt,
            'expires_at' => $prepaid ? $order->payment_due_at : null,
        ]);
    }

    /** What the client must do next (redirect for SADAD, send a Fawran transfer and report it, nothing for offline methods). */
    public function action(Payment $payment): array
    {
        $base = ['payment_id' => $payment->id, 'method' => $payment->method, 'status' => $payment->status->value,
            'return_url_scheme' => 'albahar://payments/'.$payment->id.'/return', 'expires_at' => $payment->expires_at?->toIso8601String()];
        if ($payment->method === FawranService::METHOD && $payment->order_id !== null && ($order = Order::find($payment->order_id)) !== null) {
            $fawran = app(FawranService::class)->block($order);

            return $base + ['action' => $fawran['can_report'] ? 'fawran_transfer' : 'none', 'redirect_url' => null, 'fawran' => $fawran];
        }
        if ($payment->status !== PS::Pending || $payment->method !== 'sadad') {
            return $base + ['action' => 'none', 'redirect_url' => null];
        }
        $init = $this->gateway('sadad')->initiate($payment);
        $this->transaction($payment, 'initiate', 'sadad', 'pending', null, ['form_action' => $init['form']['action'] ?? null], null);

        return $base + ['action' => 'redirect', 'redirect_url' => $init['redirect_url']];
    }

    /** Retry an online payment for an unpaid order (new attempt; same order; no duplicate charge). */
    public function retry(Order $order, string $idempotencyKey): Payment
    {
        return DB::transaction(function () use ($order, $idempotencyKey) {
            if ($existing = Payment::where('idempotency_key', 'retry:'.$order->id.':'.$idempotencyKey)->first()) {
                return $existing;
            }
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::PendingPayment || $order->payment_method !== 'sadad' || $order->payment_due_at?->isPast()) {
                throw DomainException::make('payment_retry_not_allowed', 409);
            }
            $open = Payment::where('order_id', $order->id)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get();
            foreach ($open as $p) {
                // Before abandoning an attempt, ask the provider whether it was actually paid (customer closed the app).
                if ($result = $this->gateway('sadad')->fetchStatus($p)) {
                    $this->apply($p, $result, 'status_check');
                    if ($p->fresh()->status->isSettled()) {
                        return $p->fresh();
                    }
                }
                $this->setStatus($p, PS::Cancelled, 'superseded_by_retry');
            }

            return $this->createForOrder($order, 'retry:'.$order->id.':'.$idempotencyKey);
        });
    }

    /**
     * Handle the provider's server-to-server webhook. Idempotent: a copy already processed is acknowledged and ignored; a copy we stored but
     * failed to finish is finished now. Never throws for the provider: every failure is recorded and raised as a payment alert, and the
     * controller always answers 200 so SADAD stops retrying (the scheduled reconciliation picks up anything left half-done).
     */
    public function handleCallback(string $provider, Request $request): array
    {
        $gateway = $this->gateway($provider);
        $result = $gateway->verifyCallback($request);
        $payloadHash = hash('sha256', $request->getContent() ?: json_encode($request->all()));

        if (! $result->authentic) {
            PaymentWebhookEvent::firstOrCreate(['provider' => $provider, 'provider_event_id' => 'invalid:'.$payloadHash], [
                'payload' => $this->boundedPayload(Redactor::redact($request->all())), 'signature_valid' => false, 'status' => 'failed', 'error' => $result->message, 'ip' => $request->ip(), 'payload_hash' => $payloadHash]);
            $this->audit->log('payment.webhook_rejected', 'PaymentWebhookEvent', [], [], ['provider' => $provider, 'reason' => $result->message, 'ip' => $request->ip()]);
            $this->alerts->raise('invalid_checksum', $provider.':'.$request->ip().':'.now()->format('Y-m-d'), details: ['reason' => $result->message, 'ip' => $request->ip()]);

            return ['ok' => false, 'status' => 'invalid_signature'];
        }

        return $this->process($provider, $result, $payloadHash, $request->ip());
    }

    /**
     * The customer's browser back from SADAD (CALLBACK_URL). A return whose SADAD checksum verifies is processed exactly like the webhook (the
     * two are idempotent with each other). One that does not verify NEVER changes the payment: a "paid" claim is remembered on the payment so
     * the reconciliation chases it (status check, then a critical alert if SADAD never confirms), and a status check is started after the
     * response — never during the page load.
     */
    public function handleBrowserReturn(Request $request): ?Payment
    {
        $ref = SadadGateway::reference($request->input('ORDERID') ?? $request->input('payment'));
        $payment = $ref ? Payment::where('provider', 'sadad')->find($ref) : null;
        if (! $request->isMethod('post')) {
            return $payment; // a plain link (GET) is only the waiting page
        }
        try {
            $result = app(SadadGateway::class)->verifyBrowserReturn($request);
            if ($result->authentic && $result->paymentReference !== null) {
                $this->process('sadad', $result, hash('sha256', (string) json_encode($request->all())), $request->ip());

                return $payment?->fresh();
            }
            if ($payment && in_array($payment->status, [PS::Pending, PS::Processing, PS::Failed], true) && (string) $request->input('RESPCODE') === '1') {
                $payment->forceFill(['metadata' => array_merge($payment->metadata ?? [], ['browser_signal' => [
                    'status' => 'paid', 'verified' => false, 'at' => now()->toIso8601String(),
                ]])])->save();
                $id = $payment->id;
                dispatch(function () use ($id) {
                    if (($p = Payment::find($id)) && ($r = app(SadadGateway::class)->fetchStatus($p))) {
                        app(PaymentService::class)->apply($p, $r, 'status_check');
                    }
                })->afterResponse();
            }
        } catch (Throwable $e) {
            report($e); // the waiting page still shows; the webhook and the reconciliation decide
        }

        return $payment;
    }

    /**
     * One verified provider result → the payment, once. Shared by the webhook, the verified browser return and the reconciliation.
     *
     * @return array{ok: bool, status: string}
     */
    public function process(string $provider, GatewayResult $result, string $payloadHash, ?string $ip): array
    {
        $eventId = $result->eventId ?: $payloadHash;
        try {
            $event = DB::transaction(fn () => PaymentWebhookEvent::create(['provider' => $provider, 'provider_event_id' => $eventId, 'payload_hash' => $payloadHash,
                'payload' => Redactor::redact($result->raw + ['_source' => $result->source]), 'signature_valid' => true, 'status' => 'received', 'ip' => $ip]));
        } catch (UniqueConstraintViolationException) {
            $event = PaymentWebhookEvent::where('provider', $provider)->where('provider_event_id', $eventId)->first();
            if (! $event || in_array($event->status, ['processed', 'ignored', 'unmatched'], true) || $event->attempts >= 5) {
                return ['ok' => true, 'status' => 'duplicate'];
            }
            // We stored this copy before but never finished it (an error half-way): finish it now instead of calling it a duplicate.
        }
        $event->forceFill(['attempts' => $event->attempts + 1])->save();

        $payment = $this->resolvePayment($provider, $result);
        if (! $payment) {
            if ($result->status === 'paid') {
                // SADAD says a customer paid and we cannot tell which payment it is: a person must look now.
                $this->alerts->raise('charged_no_order', $result->providerReference ?? $payloadHash, null, $result->providerReference, SadadAmount::normalized('0', $result->amount),
                    ['reference_sent' => $result->raw['websiteRefNo'] ?? $result->raw['ORDERID'] ?? null, 'source' => $result->source]);
                $event->update(['status' => 'unmatched', 'error' => 'unknown_payment', 'processed_at' => now()]);

                return ['ok' => true, 'status' => 'unmatched'];
            }
            $event->update(['status' => 'ignored', 'error' => 'unknown_payment', 'processed_at' => now()]);

            return ['ok' => true, 'status' => 'ignored'];
        }

        try {
            $confirmed = $this->confirmWithProvider($provider, $payment, $result);
            $outcome = $confirmed === null ? 'conflicting_result' : $this->apply($payment, $confirmed, $result->source === 'status_api' ? 'status_check' : 'callback', $result->raw);
            $event->update(['status' => 'processed', 'payment_id' => $payment->id, 'processed_at' => now(), 'error' => $confirmed === null ? 'conflicting_result' : null]);

            return ['ok' => true, 'status' => $outcome];
        } catch (Throwable $e) {
            report($e);
            // Written after the rollback, so the record survives it.
            $event->update(['status' => 'failed', 'payment_id' => $payment->id, 'error' => mb_substr(class_basename($e).': '.$e->getMessage(), 0, 500)]);
            $fresh = $payment->fresh();
            if ($fresh && $fresh->status->isSettled()) {
                $this->alerts->raise('order_followup_failed', $payment->id.':'.$eventId, $fresh, $result->providerReference, details: ['error' => class_basename($e)]);

                return ['ok' => true, 'status' => 'paid'];
            }
            $this->alerts->raise('processing_error', $payment->id.':'.$eventId, $payment, $result->providerReference, SadadAmount::normalized(Money::of($payment->amount)->toDecimal(), $result->amount),
                ['error' => class_basename($e), 'provider_status' => $result->status]);

            return ['ok' => true, 'status' => 'error'];
        }
    }

    /**
     * Which payment a provider result is about: our reference (the payment UUID) first; then SADAD's transaction number (8+ characters) as
     * already recorded; last, for a payment SADAD says succeeded with an unusable reference (the SDK's dummy 1234567890), the one SADAD payment
     * with that exact amount from the last 30 minutes — and only if all candidates belong to ONE customer. Otherwise nothing (and an alert).
     */
    private function resolvePayment(string $provider, GatewayResult $r): ?Payment
    {
        if ($r->paymentReference && ($p = Payment::where('provider', $provider)->find($r->paymentReference))) {
            return $p;
        }
        if (SadadGateway::matchable($r->providerReference)) {
            $p = Payment::where('provider', $provider)->where('provider_reference', $r->providerReference)->first();
            $p ??= Payment::where('provider', $provider)->whereIn('id', PaymentTransaction::where('transaction_reference', $r->providerReference)->select('payment_id'))->first();
            if ($p) {
                return $p;
            }
        }
        if ($r->status !== 'paid' || SadadAmount::parse($r->amount) === null) {
            return null;
        }
        /** @var Collection<int, Payment> $candidates */
        $candidates = Payment::where('provider', $provider)->whereIn('status', [PS::Pending->value, PS::Processing->value, PS::Failed->value])
            ->where('created_at', '>=', now()->subMinutes(30))->orderByDesc('created_at')->limit(50)->get()
            ->filter(fn (Payment $p) => SadadAmount::compare(Money::of($p->amount)->toDecimal(), $r->amount) === SadadAmount::MATCH)->values();
        if ($candidates->isEmpty() || $candidates->pluck('user_id')->unique()->count() !== 1) {
            return null;
        }

        return $candidates->first(fn (Payment $p) => $p->status !== PS::Failed) ?? $candidates->first();
    }

    /**
     * A "paid" is double-checked with SADAD's status API when it is available. The API agreeing (or being unable to say) keeps the signed
     * result; the API saying "failed" for a payment the signed message calls paid is a contradiction: nothing is applied and finance is told.
     */
    private function confirmWithProvider(string $provider, Payment $payment, GatewayResult $result): ?GatewayResult
    {
        if ($result->status !== 'paid' || $result->source === 'status_api') {
            return $result;
        }
        $api = $this->gateway($provider)->fetchStatus($payment);
        if ($api === null || in_array($api->status, ['pending', 'unknown'], true)) {
            return $result;
        }
        if ($api->status === 'paid') {
            return new GatewayResult(true, 'paid', $result->eventId, $payment->id, $result->providerReference ?? $api->providerReference,
                $result->amount ?? $api->amount, $result->message, $result->raw + ['status_api' => $api->raw], $result->source);
        }
        $this->alerts->raise('conflicting_result', $payment->id.':'.($result->providerReference ?? ''), $payment, $result->providerReference, null,
            ['signed_message' => 'paid', 'status_api' => $api->status]);

        return null;
    }

    /** Unauthenticated callers can post anything: keep a forged payload small so the audit table cannot be filled with junk. */
    private function boundedPayload(array $payload): array
    {
        return strlen((string) json_encode($payload)) > 8000 ? ['truncated' => true, 'keys' => array_slice(array_map('strval', array_keys($payload)), 0, 50)] : $payload;
    }

    /**
     * The scheduled rescue (every 5 minutes, one run at a time): re-checks pending online payments with SADAD's status API, finishes webhook
     * copies that were stored but failed half-way, and raises a critical alert for every payment the customer's browser said was paid but
     * SADAD has not confirmed within 10 minutes.
     */
    public function reconcilePending(): int
    {
        $n = 0;
        Payment::where('provider', 'sadad')->whereIn('status', [PS::Pending->value, PS::Processing->value])->where('created_at', '<', now()->subMinutes(3))
            ->limit(200)->get()->each(function (Payment $p) use (&$n) {
                try {
                    if ($r = $this->gateway('sadad')->fetchStatus($p)) {
                        $this->apply($p, $r, 'status_check');
                        $n++;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });
        $n += $this->retryStoredEvents();
        $this->chaseBrowserSignals();
        $this->collectProviderFees();

        return $n;
    }

    /**
     * SADAD's fee comes only from its status service, so a payment confirmed by the webhook does not have it yet: ask once for paid SADAD
     * payments of the last 7 days that have no fee saved (a few each run, never the same payment more than three times).
     */
    public function collectProviderFees(int $limit = 20): int
    {
        $n = 0;
        Payment::where('provider', 'sadad')->whereIn('status', [PS::Paid->value, PS::PartiallyRefunded->value])
            ->where('paid_at', '>', now()->subDays(7))->where('paid_at', '<', now()->subMinutes(5))
            ->whereRaw("(metadata->'provider_fee') IS NULL")->whereRaw("COALESCE((metadata->>'fee_lookups')::int, 0) < 3")
            ->orderBy('paid_at')->limit($limit)->get()->each(function (Payment $p) use (&$n) {
                try {
                    $r = $this->gateway('sadad')->fetchStatus($p);
                    if ($r?->fee !== null && $r->status === 'paid') {
                        $this->recordProviderFee($p, $r->fee);
                        $n++;
                    } elseif ($r !== null) {
                        $p->forceFill(['metadata' => array_merge($p->metadata ?? [], ['fee_lookups' => (int) data_get($p->metadata, 'fee_lookups', 0) + 1])])->save();
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $n;
    }

    /** Saves SADAD's own fee on the payment (finance and partner reports use it in place of the dashboard estimate). Never overwrites a different one silently. */
    private function recordProviderFee(Payment $p, string $fee): void
    {
        $known = data_get($p->metadata, 'provider_fee.amount');
        if ($known === $fee) {
            return;
        }
        $p->forceFill(['metadata' => array_merge($p->metadata ?? [], ['provider_fee' => ['amount' => $fee, 'source' => 'status_api', 'at' => now()->toIso8601String()]
            + ($known !== null ? ['previous' => $known] : [])])])->save();
    }

    /** Webhook copies we verified and stored but could not finish (an error half-way): processed again, at most five times each. */
    public function retryStoredEvents(): int
    {
        $n = 0;
        PaymentWebhookEvent::where('provider', 'sadad')->where('signature_valid', true)->whereIn('status', ['received', 'failed'])->where('attempts', '<', 5)
            ->where('created_at', '<', now()->subMinutes(2))->orderBy('created_at')->limit(50)->get()
            ->each(function (PaymentWebhookEvent $e) use (&$n) {
                $result = app(SadadGateway::class)->fromStoredPayload((array) $e->payload);
                $this->process('sadad', $result, $e->payload_hash, $e->ip);
                $n++;
            });

        return $n;
    }

    /** The browser said "paid" (unsigned) and SADAD has been silent for 10 minutes: a person checks SADAD's dashboard. */
    private function chaseBrowserSignals(): void
    {
        Payment::where('provider', 'sadad')->whereIn('status', [PS::Pending->value, PS::Processing->value, PS::Failed->value])
            ->whereRaw("metadata->'browser_signal'->>'status' = 'paid'")->where('created_at', '>', now()->subDays(2))->limit(100)->get()
            ->each(function (Payment $p) {
                $at = (string) data_get($p->metadata, 'browser_signal.at', '');
                if ($at !== '' && now()->diffInMinutes($at, true) >= 10) {
                    $this->alerts->raise('browser_paid_unconfirmed', $p->id, $p, null, Money::of($p->amount)->toDecimal(), ['since' => $at]);
                }
            });
    }

    /** Staff-triggered status check for one online payment (same path as the scheduled reconciliation). */
    public function recheck(Payment $payment, User $staff): string
    {
        if (! $this->access->allowsGlobally($staff, 'payments.edit') && ! collect($payment->order?->branchIds() ?? [])->contains(fn ($b) => $this->access->allows($staff, 'payments.edit', $b))) {
            throw DomainException::make('branch_forbidden', 403);
        }
        if ($payment->provider !== 'sadad' || ! in_array($payment->status, [PS::Pending, PS::Processing], true)) {
            throw DomainException::make('invalid_state_transition', 409, ['from' => __('status.'.$payment->status->value)]);
        }
        $result = $this->gateway('sadad')->fetchStatus($payment);
        $outcome = $result ? $this->apply($payment, $result, 'status_check') : 'unavailable';
        $this->audit->log('payment.rechecked', $payment, [], ['outcome' => $outcome], actor: $staff);

        return $outcome;
    }

    /** Record finance's resolution of a flagged payment (late capture / amount mismatch). Never changes money state. */
    public function resolveReview(Payment $payment, User $staff, string $note): Payment
    {
        if (! $this->access->allows($staff, 'payments.override')) {
            throw DomainException::make('branch_forbidden', 403);
        }
        $payment->forceFill(['metadata' => array_merge($payment->metadata ?? [], ['review_resolution' => [
            'note' => $note, 'by' => $staff->id, 'by_name' => $staff->name, 'at' => now()->toIso8601String(),
        ]])])->save();
        $this->audit->log('payment.review_resolved', $payment, [], ['note' => $note], actor: $staff);

        return $payment;
    }

    /**
     * Apply a verified provider result to a payment under lock, respecting the state machine. The ONE function that turns SADAD's word into
     * money state; the webhook, the browser return, the status checks and the reconciliation all come through here.
     *
     *  - paid, amount right → paid (the order is confirmed by markPaid). An amount SADAD did not send or that cannot be read → paid, with a
     *    warning alert (field names only). A different amount → held as `processing`, critical alert, never paid silently.
     *  - paid on an attempt that was declined or replaced by a retry, while the order still waits for its money → the attempt is REOPENED and
     *    paid (SADAD lets the customer try another card under the same reference), and the order's other open attempts are cancelled.
     *  - paid while another attempt of the order is already paid → duplicate charge: critical alert (refund), nothing else changes.
     *  - paid after the order was cancelled/expired → late capture: critical alert, the order is never resurrected automatically.
     *  - failed/cancelled never override a settled payment.
     * Alerts are raised after the transaction, so a rollback never takes them away.
     */
    public function apply(Payment $payment, GatewayResult $r, string $type, array $raw = []): string
    {
        $alerts = [];
        $outcome = DB::transaction(function () use ($payment, $r, $type, $raw, &$alerts) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->transaction($p, $type, $p->provider, $r->status, $r->providerReference, null, $raw ?: $r->raw, $r->amount !== null ? SadadAmount::normalized(Money::of($p->amount)->toDecimal(), $r->amount) : null);
            $ref = $r->providerReference;
            if ($r->fee !== null && $r->source === 'status_api' && $r->status === 'paid') {
                $this->recordProviderFee($p, $r->fee);
            }

            if ($r->status === 'paid') {
                $order = $p->order_id ? Order::whereKey($p->order_id)->lockForUpdate()->first() : null;
                $paidSibling = $order ? Payment::where('order_id', $order->id)->whereKeyNot($p->id)->where('method', '!=', WalletCheckout::METHOD)->whereIn('status', [PS::Paid->value, PS::PartiallyRefunded->value, PS::Refunded->value])->exists() : false;
                if ($p->status->isSettled()) {
                    if ($ref !== null && $p->provider_reference !== null && $ref !== $p->provider_reference && SadadGateway::matchable($ref)) {
                        $alerts[] = ['duplicate_charge', $ref, $p, $ref, $r->amount, ['already_paid_with' => $p->provider_reference]];

                        return 'duplicate_charge';
                    }

                    return 'already_paid';
                }
                // The customer switched this order to cash (or payment at pickup) after the card failed, and now SADAD confirms a card payment.
                $switched = $order !== null && $p->method === 'sadad' && in_array($order->payment_method, OfflinePaymentSwitch::OFFLINE, true);
                if ($paidSibling && ! $switched) {
                    $this->flag($p, 'duplicate_charge', ['provider_reference' => $ref, 'amount' => $r->amount]);
                    $alerts[] = ['duplicate_charge', $ref ?? $p->id, $p, $ref, $r->amount, ['order_already_paid' => true]];

                    return 'duplicate_charge';
                }
                if ($ref !== null && Payment::where('provider', $p->provider)->where('provider_reference', $ref)->whereKeyNot($p->id)->exists()) {
                    $alerts[] = ['transaction_already_used', $ref, $p, $ref, $r->amount, []];

                    return 'transaction_already_used';
                }
                $amountCheck = $r->amount === null ? SadadAmount::UNVERIFIABLE : SadadAmount::compare(Money::of($p->amount)->toDecimal(), $r->amount);
                // The order's own total must match too (it is what the customer receives), not only the amount the attempt was opened with.
                if ($amountCheck === SadadAmount::MATCH && $order && $p->payable_type === 'order' && $order->status === OrderStatus::PendingPayment
                    && SadadAmount::compare(Money::of($order->grand_total)->minus(Money::of($order->paid_total))->toDecimal(), $r->amount) === SadadAmount::MISMATCH) {
                    $amountCheck = SadadAmount::MISMATCH;
                }

                if ($switched) {
                    return $this->paidAfterSwitch($p, $order, $r, $amountCheck, $alerts);
                }

                if ($p->status->isFinal()) {
                    $failedRefs = PaymentTransaction::where('payment_id', $p->id)->whereIn('status', ['failed', 'cancelled'])->whereNotNull('transaction_reference')->pluck('transaction_reference');
                    $sameAsFailure = $ref !== null && $failedRefs->contains($ref);
                    $reopenable = $order && $order->status === OrderStatus::PendingPayment && $p->status !== PS::Expired && $p->status !== PS::Refunded && ! $sameAsFailure;
                    if ($sameAsFailure) {
                        $alerts[] = ['conflicting_result', $p->id.':'.$ref, $p, $ref, $r->amount, ['was' => $p->status->value]];

                        return 'conflicting_result';
                    }
                    if (! $reopenable) {
                        // Money captured after the order was cancelled or expired. The order and stock are already released, so never resurrect it:
                        // finance refunds or re-creates it with the customer.
                        $this->flag($p, 'late_capture', ['provider_reference' => $ref, 'amount' => $r->amount]);
                        $this->audit->log('payment.late_capture_review', $p, [], ['amount' => $r->amount, 'reference' => $ref]);
                        $alerts[] = ['charged_no_order', $ref ?? $p->id, $p, $ref, $r->amount, ['order_status' => $order?->status->value]];

                        return 'late_capture_review';
                    }
                    $was = $p->status->value;
                    $p->forceFill(['status' => PS::Pending, 'failed_at' => null, 'failure_reason' => null,
                        'metadata' => array_merge($p->metadata ?? [], ['reopened' => ['from' => $was, 'provider_reference' => $ref, 'at' => now()->toIso8601String()]])])->save();
                    $this->audit->log('payment.reopened', $p, ['status' => $was], ['status' => PS::Pending->value], ['reference' => $ref]);
                    foreach (Payment::where('order_id', $p->order_id)->whereKeyNot($p->id)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get() as $other) {
                        $this->setStatus($other, PS::Cancelled, 'superseded_by_paid_attempt');
                    }
                }

                if ($amountCheck === SadadAmount::MISMATCH) {
                    // Never accept a different amount silently: hold for finance review.
                    if (isset($p->metadata['amount_mismatch'])) {
                        return 'amount_mismatch'; // the provider repeats what is already on hold
                    }
                    $p->forceFill(['metadata' => array_merge($p->metadata ?? [], ['amount_mismatch' => [
                        'provider_reference' => $r->providerReference, 'amount' => $r->amount, 'at' => now()->toIso8601String(),
                    ]])])->save();
                    $this->setStatus($p, PS::Processing, 'amount_mismatch');
                    if ($p->order_id) {
                        // The customer did pay something: the order and its stock wait for finance instead of running out with the payment window.
                        $this->keepReservations(Order::findOrFail($p->order_id));
                    }
                    $this->audit->log('payment.amount_mismatch', $p, [], ['expected' => $p->amount, 'reported' => $r->amount]);
                    $alerts[] = ['amount_mismatch', $ref ?? $p->id, $p, $ref, SadadAmount::normalized(Money::of($p->amount)->toDecimal(), $r->amount), ['expected' => $p->amount]];

                    return 'amount_mismatch';
                }
                $this->markPaid($p, $ref, null);
                if ($amountCheck === SadadAmount::UNVERIFIABLE) {
                    // Recorded, not treated as an underpayment. Field names only, never their values.
                    $alerts[] = ['amount_unverifiable', $ref ?? $p->id, $p, $ref, null, ['fields' => array_slice(array_map('strval', array_keys($r->raw)), 0, 40)]];
                }

                return 'paid';
            }
            if (in_array($r->status, ['failed', 'cancelled'], true)) {
                // Out-of-order safety: a late failure never overrides a payment that is already settled.
                if ($p->status->isSettled() || $p->status->isFinal()) {
                    return 'ignored_out_of_order';
                }
                $p->forceFill(['metadata' => array_merge($p->metadata ?? [], ['last_failure' => [
                    'code' => $r->failureCode ?? ($r->status === 'cancelled' ? 'cancelled_by_customer' : 'bank_declined'), 'message' => $r->message,
                    'provider_reference' => $ref, 'at' => now()->toIso8601String(),
                ]])]);
                $this->setStatus($p, $r->status === 'failed' ? PS::Failed : PS::Cancelled, $r->message);

                return $r->status;
            }
            if ($r->status === 'pending' && $p->status === PS::Pending) {
                $this->setStatus($p, PS::Processing, 'provider_pending');
            }

            return 'pending';
        });
        foreach ($alerts as [$code, $dedupe, $p, $ref, $amount, $details]) {
            $this->alerts->raise($code, (string) $dedupe, $p, $ref, $amount !== null ? SadadAmount::normalized('0', $amount) : null, $details);
        }

        return $outcome;
    }

    /**
     * `paid_after_cod`: SADAD confirms a card payment on an order the customer switched to cash on delivery / payment at pickup. Never a second
     * order. While no cash was taken and the order is still going (not finished, cancelled or being cancelled) and the amount is right, the order
     * becomes paid by card: the cash payment is cancelled, no driver or showroom collects anything, and staff are told at once (critical) so
     * nobody asks the customer for cash. Otherwise (cash already taken, order over, amount not right) nothing on the order changes: the card
     * payment is flagged and staff are told to refund one of the two or review it.
     *
     * @param  list<array{0: string, 1: string, 2: Payment, 3: ?string, 4: ?string, 5: array<string, mixed>}>  $alerts
     */
    private function paidAfterSwitch(Payment $p, Order $order, GatewayResult $r, string $amountCheck, array &$alerts): string
    {
        $ref = $r->providerReference;
        if ($ref !== null && PaymentTransaction::where('payment_id', $p->id)->whereIn('status', ['failed', 'cancelled'])->where('transaction_reference', $ref)->exists()) {
            $alerts[] = ['conflicting_result', $p->id.':'.$ref, $p, $ref, $r->amount, ['was' => $p->status->value]];

            return 'conflicting_result';
        }
        $offline = Payment::where('order_id', $order->id)->whereIn('method', OfflinePaymentSwitch::OFFLINE)->orderByDesc('attempt')->lockForUpdate()->first();
        $cashTaken = $offline !== null && ($offline->status->isSettled() || Money::of((string) $offline->captured_amount)->isPositive());
        $going = ! $order->status->isTerminal() && $order->status !== OrderStatus::CancellationRequested;
        // What the order owes now (an item adjustment may have changed it since the card attempt was opened) must match the card amount too.
        if ($amountCheck === SadadAmount::MATCH && $r->amount !== null
            && SadadAmount::compare(Money::of($order->grand_total)->minus(Money::of($order->paid_total))->toDecimal(), $r->amount) === SadadAmount::MISMATCH) {
            $amountCheck = SadadAmount::MISMATCH;
        }
        $details = ['order_number' => $order->number, 'switched_to' => $order->payment_method, 'cash_collected' => $cashTaken, 'order_status' => $order->status->value];

        if (! $cashTaken && $going && $amountCheck === SadadAmount::MATCH) {
            if ($offline && ! $offline->status->isFinal()) {
                $this->setStatus($offline, PS::Cancelled, 'paid_after_cod');
            }
            CodSplit::refresh($order); // no delivery still on its way asks for cash (the cash payment is closed)
            $from = $order->payment_method;
            $order->forceFill(['payment_method' => 'sadad'])->save();
            app(OrderService::class)->history($order, null, 'payment_method', $from, 'sadad', null, 'paid_after_cod', ['payment_id' => $p->id]);
            $was = $p->status->value;
            $p->forceFill(['status' => PS::Pending, 'failed_at' => null, 'failure_reason' => null,
                'metadata' => array_merge($p->metadata ?? [], ['paid_after_cod' => ['from' => $was, 'provider_reference' => $ref, 'action' => 'marked_paid', 'at' => now()->toIso8601String()]])])->save();
            $this->markPaid($p, $ref, null);
            $this->audit->log('payment.paid_after_cod', $p, ['status' => $was], ['status' => PS::Paid->value], ['reference' => $ref, 'action' => 'marked_paid', 'order' => $order->number]);
            $alerts[] = ['paid_after_cod', $ref ?? $p->id, $p, $ref, $r->amount, $details + ['action' => 'marked_paid_do_not_collect_cash']];

            return 'paid_after_cod';
        }

        $this->flag($p, 'paid_after_cod', ['provider_reference' => $ref, 'amount' => $r->amount, 'action' => 'review', 'cash_collected' => $cashTaken]);
        $this->audit->log('payment.paid_after_cod', $p, [], [], ['reference' => $ref, 'action' => 'review', 'order' => $order->number, 'cash_collected' => $cashTaken]);
        $alerts[] = ['paid_after_cod', $ref ?? $p->id, $p, $ref, $r->amount, $details + ['action' => $cashTaken ? 'paid_twice_refund_one' : 'review', 'amount_check' => $amountCheck]];

        return 'paid_after_cod_review';
    }

    /** @param  array<string, mixed>  $data */
    private function flag(Payment $p, string $key, array $data): void
    {
        $p->forceFill(['metadata' => array_merge($p->metadata ?? [], [$key => $data + ['at' => now()->toIso8601String()]])])->save();
    }

    public function markPaid(Payment $p, ?string $providerReference = null, ?Money $amount = null): void
    {
        $amount ??= Money::of($p->amount);
        $p->forceFill(['provider_reference' => $providerReference ?? $p->provider_reference, 'captured_amount' => $amount->toDecimal(), 'paid_at' => now()]);
        $this->setStatus($p, PS::Paid);

        if ($p->payable_type === 'auction_deposit') {
            app(AuctionService::class)->depositPaid($p);
        }
        if ($p->order_id) {
            $order = Order::whereKey($p->order_id)->lockForUpdate()->firstOrFail();
            $order->forceFill(['payment_status' => PS::Paid, 'paid_total' => Money::of($order->paid_total)->plus($amount)->toDecimal()])->save();
            app(OrderService::class)->history($order, null, 'payment', null, PS::Paid->value, auth()->user(), null, ['payment_id' => $p->id]);
            // Paid online orders keep their stock: remove the reservation expiry.
            $this->keepReservations($order);
            app(OrderService::class)->refreshOrderStatus($order, null, 'payment_received');
            if ($order->auction_winner_id) {
                AuctionWinner::whereKey($order->auction_winner_id)->update(['status' => 'paid', 'paid_at' => now()]);
            }
        }
    }

    private function keepReservations(Order $order): void
    {
        StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $order->items()->pluck('id'))
            ->where('status', 'active')->update(['expires_at' => null]);
    }

    /** Payments the provider captured for another amount than asked, on hold until finance writes its resolution (resolveReview). */
    private function onHold(string $orderId): bool
    {
        return Payment::where('order_id', $orderId)->where('status', PS::Processing->value)
            ->whereRaw("metadata->'amount_mismatch' IS NOT NULL AND metadata->'review_resolution' IS NULL")->exists();
    }

    /**
     * Cancel unpaid online orders whose payment window elapsed (releases stock). An order whose payment is on hold for its amount is left alone until
     * finance has resolved it; then it ends here like the others.
     */
    public function expireUnpaidOrders(): int
    {
        $n = 0;
        Order::where('status', OrderStatus::PendingPayment->value)->where('payment_method', 'sadad')->where('payment_due_at', '<', now())
            ->whereNotExists(fn ($q) => $q->from('payments')->whereColumn('payments.order_id', 'orders.id')->where('payments.status', PS::Processing->value)
                ->whereRaw("payments.metadata->'amount_mismatch' IS NOT NULL AND payments.metadata->'review_resolution' IS NULL"))
            ->limit(200)->get()->each(function (Order $order) use (&$n) {
                // Last chance: the provider may have captured it while callbacks were delayed.
                foreach (Payment::where('order_id', $order->id)->whereIn('status', ['pending', 'processing'])->get() as $p) {
                    if ($r = $this->gateway('sadad')->fetchStatus($p)) {
                        $this->apply($p, $r, 'status_check');
                    }
                }
                if ($order->fresh()->payment_status->isSettled() || $this->onHold($order->id)) {
                    return;
                }
                // The customer's browser said they paid and SADAD has not confirmed yet: do not cancel an order the customer may have paid for.
                // It waits (a day at most) and finance is alerted (chaseBrowserSignals) to check SADAD's dashboard.
                $claimed = Payment::where('order_id', $order->id)->whereIn('status', ['pending', 'processing', 'failed'])->get()
                    ->first(fn (Payment $p) => data_get($p->metadata, 'browser_signal.status') === 'paid' && now()->diffInHours((string) data_get($p->metadata, 'browser_signal.at'), true) < 24);
                if ($claimed) {
                    $this->alerts->raise('browser_paid_unconfirmed', $claimed->id, $claimed, null, Money::of($claimed->amount)->toDecimal(), ['since' => data_get($claimed->metadata, 'browser_signal.at'), 'held_from_expiry' => true]);

                    return;
                }
                Payment::where('order_id', $order->id)->whereIn('status', ['pending', 'processing'])->get()->each(fn ($p) => $this->setStatus($p, PS::Expired, 'payment_window_elapsed'));
                $order->forceFill(['payment_status' => PS::Expired])->save();
                app(OrderService::class)->cancelOrder($order, null, 'payment_expired', null, system: true);
                $n++;
            });

        // Fawran orders: no provider to ask, a person verifies. Never one whose reported transfer waits to be checked.
        return $n + app(FawranService::class)->expireUnreported();
    }

    /**
     * Record COD or pay-at-pickup money taken by an employee. The payment becomes paid when everything the order owes is in. A delivery of ONE part of a
     * split order collects that part's share only (`$expected`, from CodSplit): the money is kept on the payment (`captured_amount`) and the payment
     * closes with the last part. Without `$expected` the whole amount still due is expected (pickup, a single-part delivery, the manual collection).
     * Collecting less than expected is allowed only when the business allows partial collections (settings payments.allow_partial_collection).
     */
    public function recordCollection(Payment $payment, OrderFulfillment $fulfillment, User $staff, string $tender, string $amount, ?string $receiptRef = null, string $status = 'collected', ?string $failureReason = null, ?Money $expected = null): CashCollection
    {
        if (! in_array($payment->method, ['cod', 'pay_at_pickup'], true) || $payment->order_id !== $fulfillment->order_id) {
            throw DomainException::make('payment_method_unavailable');
        }
        if (! $this->access->allows($staff, 'payments.create', $fulfillment->branch_id)) {
            throw DomainException::make('branch_forbidden', 403);
        }

        return DB::transaction(function () use ($payment, $fulfillment, $staff, $tender, $amount, $receiptRef, $status, $failureReason, $expected) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($p->status->isSettled()) {
                throw DomainException::make('payment_already_settled', 409);
            }
            $due = Money::of($p->amount)->minus(Money::of($p->captured_amount));
            $expected = ($expected ?? $due)->min($due); // never more than the payment still owes
            $got = Money::of($amount);
            $allowPartial = (bool) app(Settings::class)->get('payments.allow_partial_collection', false);
            if ($status === 'collected' && $got->lessThan($expected) && ! $allowPartial) {
                throw DomainException::make('collection_amount_mismatch', 422, ['due' => $expected->format()]);
            }
            if ($got->greaterThan($expected)) {
                throw DomainException::make('collection_amount_mismatch', 422, ['due' => $expected->format()]);
            }
            $collection = CashCollection::create([
                'payment_id' => $p->id, 'order_fulfillment_id' => $fulfillment->id, 'branch_id' => $fulfillment->branch_id, 'collected_by' => $staff->id,
                'context' => $p->method, 'tender' => $tender, 'amount_due' => $expected->toDecimal(), 'amount_collected' => $status === 'failed' ? '0.00' : $got->toDecimal(),
                'status' => $status === 'failed' ? 'failed' : ($got->lessThan($expected) ? 'partial' : 'collected'),
                'receipt_reference' => $receiptRef, 'failure_reason' => $failureReason, 'collected_at' => StepTime::now(), // when the driver took it, also from his outbox
            ]);
            $this->transaction($p, 'collection', 'offline', $collection->status, $receiptRef, null, ['tender' => $tender, 'collected_by' => $staff->id], $collection->amount_collected);
            if ($collection->status !== 'failed') {
                $captured = Money::of($p->captured_amount)->plus($got);
                if ($captured->greaterThanOrEqual(Money::of($p->amount))) {
                    $this->markPaid($p, $receiptRef, $captured);
                } else {
                    $p->forceFill(['captured_amount' => $captured->toDecimal()])->save();
                }
            }
            $this->audit->log('payment.cash_collected', $collection, [], ['amount' => $collection->amount_collected, 'tender' => $tender, 'status' => $collection->status],
                branchId: $fulfillment->branch_id, actor: $staff);

            return $collection;
        });
    }

    /** Called by OrderService when an order is cancelled: void unpaid payments; request refunds for captured ones. */
    public function onOrderCancelled(Order $order, ?User $actor, string $reason): void
    {
        foreach (Payment::where('order_id', $order->id)->lockForUpdate()->get() as $p) {
            if (in_array($p->status, [PS::Pending, PS::Processing, PS::Authorized], true)) {
                $this->setStatus($p, PS::Cancelled, 'order_cancelled');
            } elseif ($p->status->isSettled() && $p->refundableNow()->isPositive() && $p->method !== 'on_account') {
                // (On account: the company's payments covered it, and the cancellation is credited back to its account instead, CompanyLedger.)
                // Refunds already asked for (an item adjustment's, say) are not asked twice: only what is left of the captured amount.
                app(RefundService::class)->request($p, $p->refundableNow(), 'order_cancelled', $reason, $actor, 'cancel:'.$order->id.':'.$p->id, system: true);
            }
        }
        if (! $order->payment_status->isSettled()) {
            $order->forceFill(['payment_status' => $order->payment_status === PS::Expired ? PS::Expired : PS::Cancelled])->save();
        }
    }

    /**
     * One part of a split order was cancelled while the others carry on (the whole-order cancellation has its own path, onOrderCancelled): what that part
     * was worth must stop being owed, and never more than that. $live are the order's parts that are not cancelled, $f the one just cancelled.
     *  - paid already (online, or cash taken): a refund REQUEST for the part's share of what is left to refund, for finance to approve (nothing is paid out here);
     *  - cash on delivery not paid yet: the amount due drops by the part's share of what is still due, and the drivers' amounts follow (CodSplit);
     *  - an online payment still waiting for the customer: left alone, its amount was fixed when the customer was sent to pay.
     * The share is ParcelShares' exact division of the money, so the parts' shares always add up to the whole.
     *
     * @param  Collection<int, OrderFulfillment>  $live
     */
    public function parcelCancelled(Order $order, OrderFulfillment $f, Collection $live, ?User $actor, string $reason): void
    {
        if (app(WalletReturns::class)->parcelCancelled($order, $f, $live, $actor, $reason)) {
            return; // the order was partly paid from the wallet: the wallet part goes back first
        }
        $payment = Payment::where('order_id', $order->id)->orderByDesc('attempt')->lockForUpdate()->first();
        if ($payment === null) {
            return;
        }
        // A part that was returned has had its money handled by the return; the part just cancelled still counts in the division.
        $parts = $live->reject(fn (OrderFulfillment $p) => $p->status === FS::Returned)->push($f);
        if ($payment->status->isSettled()) {
            $left = $payment->refundableNow();
            $share = $left->isPositive() ? (ParcelShares::split($left, $parts)[$f->id] ?? Money::zero($left->currency)) : $left;
            if ($share->isPositive()) {
                app(RefundService::class)->request($payment, $share, 'order_cancelled', 'Part '.$f->number.' cancelled'.($reason !== '' ? ': '.$reason : ''), $actor, 'parcel_cancel:'.$f->id, system: true);
                $this->audit->log('payment.parcel_cancelled', $payment, [], ['fulfillment' => $f->number, 'refund_requested' => $share->toDecimal()], actor: $actor);
            }

            return;
        }
        if (! in_array($payment->method, ['cod', 'pay_at_pickup', 'on_account'], true) || ! in_array($payment->status, [PS::Pending, PS::Processing], true)) {
            return;
        }
        $due = Money::of($payment->amount)->minus(Money::of($payment->captured_amount));
        $share = $due->isPositive() ? (ParcelShares::split($due, $parts->reject(fn (OrderFulfillment $p) => in_array($p->status, [FS::Delivered, FS::PickedUp], true) && $p->id !== $f->id))[$f->id] ?? Money::zero($due->currency)) : $due;
        $cancelled = (array) ($payment->metadata['cancelled_parcels'] ?? []);
        $cancelled[] = ['fulfillment_id' => $f->id, 'amount' => $share->toDecimal(), 'at' => now()->toIso8601String()];
        $payment->forceFill(['amount' => Money::of($payment->amount)->minus($share)->toDecimal(), 'metadata' => array_merge($payment->metadata ?? [], ['cancelled_parcels' => $cancelled])])->save();
        $this->audit->log('payment.parcel_cancelled', $payment, ['amount' => Money::of($payment->amount)->plus($share)->toDecimal()], ['amount' => $payment->amount, 'fulfillment' => $f->number], actor: $actor);
        $captured = Money::of($payment->captured_amount);
        if ($captured->isPositive() && $captured->greaterThanOrEqual(Money::of($payment->amount))) {
            $this->markPaid($payment, null, $captured); // everything the customer still owed was already collected: the order's payment closes
        }
        CodSplit::refresh($order);
    }

    /** What came off the amount due because parts of the order were cancelled (kept on the payment, so a later item adjustment does not put it back). */
    public function cancelledParcelsTotal(Payment $p): Money
    {
        return collect((array) ($p->metadata['cancelled_parcels'] ?? []))->reduce(fn (Money $c, $row) => $c->plus(Money::of((string) ($row['amount'] ?? '0'))), Money::zero());
    }

    /** @param  bool|null  $visible  whether the customer's order timeline shows the step (default: every step but "processing") */
    public function setStatus(Payment $p, PS $to, ?string $reason = null, ?bool $visible = null): void
    {
        $from = $p->status;
        if ($from === $to) {
            return;
        }
        if (! $from->canTransitionTo($to)) {
            throw DomainException::make('invalid_state_transition', 409, ['from' => $from->value]);
        }
        $p->status = $to;
        if ($to->isFinal() && ! $from->isSettled() && isset($p->metadata['amount_mismatch']) && ! isset($p->metadata['review_resolution']) && ! isset($p->metadata['late_capture'])) {
            // Closed (the order was cancelled, the customer tried again) while captured money was on hold: it stays on finance's list to be given back.
            $p->metadata = array_merge($p->metadata, ['late_capture' => $p->metadata['amount_mismatch']]);
        }
        if ($to === PS::Failed) {
            $p->failed_at = now();
            $p->failure_reason = $reason;
        }
        $p->save();
        if ($p->order_id && ! in_array($to, [PS::Paid], true)) {
            $order = Order::find($p->order_id);
            if ($order && ! $order->payment_status->isSettled() && in_array($to, [PS::Processing, PS::Failed], true)) {
                $order->forceFill(['payment_status' => $to])->save();
            }
            if ($order) {
                app(OrderService::class)->history($order, null, 'payment', $from->value, $to->value, auth()->user(), $reason, ['payment_id' => $p->id], visible: $visible ?? $to !== PS::Processing);
            }
        }
        DB::afterCommit(fn () => event(new PaymentStatusChanged($p->id, $from->value, $to->value)));
    }

    private function transaction(Payment $p, string $type, string $gateway, string $status, ?string $reference, ?array $request, ?array $response, ?string $amount = null): void
    {
        try {
            // Savepoint: in PostgreSQL a failed INSERT would otherwise abort the enclosing transaction.
            DB::transaction(fn () => PaymentTransaction::create(['payment_id' => $p->id, 'type' => $type, 'gateway' => $gateway, 'transaction_reference' => $reference,
                'status' => $status, 'amount' => $amount, 'request' => $request ? Redactor::redact($request) : null, 'response' => $response ? Redactor::redact($response) : null]));
        } catch (UniqueConstraintViolationException) {
            // Same provider reference/type already recorded (duplicate delivery) — the ledger stays unique.
        }
    }
}

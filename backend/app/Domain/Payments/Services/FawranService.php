<?php

namespace App\Domain\Payments\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Fulfillment\Services\SlotOffers;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Identity\Support\BranchScope;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Operations\Services\StaffAlerts;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Events\FawranTransferUpdated;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Models\PaymentTransaction;
use App\Domain\Wallet\Services\WalletService;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\InvalidMoney;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Fawran bank transfers (docs/api/FAWRAN.md): the customer sends the money from their own bank app and reports it; a person who may verify transfers
 * at the order's branch checks the bank account and confirms it (the order is paid and goes to the branch) or turns it down (the customer may report
 * again, or pay another way). Nothing here talks to a bank: there is no public way for a merchant to confirm a Fawran transfer automatically.
 *
 * Rules kept here:
 *  - Every write runs in one transaction that locks the order, then the payment attempt, then the transfer (always in that order, so two people never
 *    wait for each other). A decision is taken once: a second one answers `fawran_already_decided` (409).
 *  - A report waiting to be checked is never cancelled by the clock and its stock never expires (the customer may have paid). Without one, the order
 *    is cancelled when the time to report runs out, like an unpaid card order.
 *  - Money adds up: the payment captures exactly what the order costs. A transfer for MORE is confirmed for the order's amount, the amount that arrived
 *    is kept on the transfer and the payment, and a `fawran_overpaid` payment alert asks finance to send the difference back. A transfer for less is
 *    never confirmed (`fawran_amount_short`): the customer is asked to send the rest or report again.
 *  - What the customer typed is kept as plain text; the receipt is re-encoded on the private disk and only ever reached through a signed staff link.
 */
final class FawranService
{
    public const METHOD = 'fawran';

    /** The staff alert sent once when a report has waited longer than the setting. */
    public const STAFF_EVENT = 'staff.fawran_waiting';

    public const PERMISSION = 'payments.verify_transfer';

    /** How far in the future a reported "sent at" may be: a phone's clock that runs a little fast. */
    public const CLOCK_SKEW_MINUTES = 2;

    public function __construct(
        private readonly FawranSettings $settings,
        private readonly PaymentService $payments,
        private readonly FawranReceiptStore $receipts,
        private readonly AuditLogger $audit,
        private readonly PaymentAlerts $alerts,
        private readonly AccessControl $acl,
    ) {}

    public function settings(): FawranSettings
    {
        return $this->settings;
    }

    public function enabled(): bool
    {
        return $this->settings->available();
    }

    /** @return array{alias_mobile: ?string, iban: ?string, account_name: ?string, bank_name: ?string} */
    public function payTo(): array
    {
        return $this->settings->payTo();
    }

    // ── What the customer sees ──────────────────────────────────────────────────────────────────────────────────────

    /** The latest report of the order (the one its payment status follows), or null. */
    public function latest(Order $order): ?FawranTransfer
    {
        return FawranTransfer::query()->where('order_id', $order->id)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** awaiting_transfer | awaiting_verification | verified | rejected | expired */
    public function state(Order $order, ?FawranTransfer $latest = null): string
    {
        $latest ??= $this->latest($order);

        return match (true) {
            $order->payment_status->isSettled() => 'verified',
            $latest?->status === FawranTransfer::SUBMITTED => 'awaiting_verification',
            // Switched from cash by staff while it was being prepared: it still waits for the transfer (staff confirm it), it has not run out.
            $order->status !== OrderStatus::PendingPayment && $this->awaitsPayment($order) => 'awaiting_transfer',
            $order->status !== OrderStatus::PendingPayment || ($order->payment_due_at?->isPast() ?? false) => 'expired',
            $latest?->status === FawranTransfer::REJECTED => 'rejected',
            default => 'awaiting_transfer',
        };
    }

    /** The customer may report a transfer now: the order waits for its Fawran payment, the time has not run out and nothing waits to be checked. */
    public function canReport(Order $order, ?FawranTransfer $latest = null): bool
    {
        return $this->reportProblem($order, $latest) === null;
    }

    /**
     * The `fawran` block of the order detail (and of the payment answer at checkout), in the language of the request. Null for an order that is not
     * paid by Fawran.
     *
     * @return array<string, mixed>|null
     */
    public function block(Order $order): ?array
    {
        if ($order->payment_method !== self::METHOD) {
            return null;
        }
        $latest = $this->latest($order);
        $state = $this->state($order, $latest);
        $canReport = $this->canReport($order, $latest);
        $switch = app(OfflinePaymentSwitch::class)->option($order);

        return [
            'state' => $state,
            'amount' => Money::of($order->grand_total, $order->currency)->minus(Money::of($order->paid_total, $order->currency))->max(Money::zero($order->currency))->jsonSerialize(),
            'reference' => $order->number,
            'pay_to' => $this->payTo(),
            'report_due_at' => in_array($state, ['awaiting_transfer', 'rejected'], true) ? BusinessTime::iso($order->payment_due_at) : null,
            'require_receipt' => $this->settings->requireReceipt(),
            'can_report' => $canReport,
            'last_report' => $latest === null ? null : [
                'submitted_at' => BusinessTime::iso($latest->created_at),
                'status' => $latest->status,
                // What the customer reported, so the app can show it back (never the receipt itself: only whether there is one).
                'reported_amount' => Money::of($latest->reported_amount, $order->currency)->jsonSerialize(),
                'sender_name' => $latest->sender_name,
                'sender_account_hint' => $latest->sender_account_hint,
                'sender_bank' => $latest->sender_bank,
                'bank_reference' => $latest->bank_reference,
                'sent_at' => BusinessTime::iso($latest->sent_at),
                'has_receipt' => $latest->hasReceipt(),
                'reject_reason' => $latest->reject_reason,
                'reject_reason_label' => $latest->reject_reason !== null ? __('fawran.reason.'.$latest->reject_reason) : null,
                // Only a rejection's note is written for the customer (it says what to fix); a confirmation's note is the team's own.
                'review_note' => $latest->status === FawranTransfer::REJECTED ? $latest->review_note : null,
            ],
            'can_switch_to' => $switch['method'] !== null ? [$switch['method']] : [],
            // The server's clock, so an app can correct a phone whose clock is off before it counts down to report_due_at.
            'server_now' => BusinessTime::iso(now()),
        ];
    }

    // ── The customer reports a transfer ─────────────────────────────────────────────────────────────────────────────

    /**
     * Records the customer's report: the payment attempt becomes `processing` (awaiting verification), the order is never cancelled while it waits, and
     * its stock is held with no expiry. After a rejection the report goes on a NEW attempt. A second report while one waits to be checked (a double tap
     * included) is refused with `fawran_report_not_allowed`: the order lock makes sure only one of two simultaneous reports is recorded.
     *
     * @param  array{sender_name: string, sender_account_hint: string, sender_bank?: ?string, bank_reference?: ?string, reported_amount: string, sent_at?: ?string}  $data  validated input
     *
     * @throws DomainException fawran_report_not_allowed | fawran_report_window_passed (409), not_found (404)
     */
    public function submit(Order $order, User $customer, array $data, ?UploadedFile $receipt): FawranTransfer
    {
        if ($order->user_id !== $customer->id) {
            throw DomainException::make('not_found', 404);
        }
        $clean = $this->cleanReport($data);
        $this->assertCanReport($order->fresh() ?? $order);
        if ($receipt === null && $this->settings->requireReceipt()) {
            throw ValidationException::withMessages(['receipt' => __('validation.required', ['attribute' => __('fawran.field.receipt')])]);
        }
        $stored = $receipt !== null ? $this->receipts->store($order->id, $receipt) : null;

        try {
            $transfer = DB::transaction(function () use ($order, $customer, $clean, $stored) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $this->assertCanReport($order);
                $payment = Payment::where('order_id', $order->id)->orderByDesc('attempt')->lockForUpdate()->first();
                if ($payment === null || $payment->method !== self::METHOD) {
                    throw DomainException::make('fawran_report_not_allowed', 409);
                }
                if ($payment->status === PS::Failed) {
                    // The last report was turned down: this one is a new attempt, like a card retry.
                    $payment = $this->payments->createForOrder($order, 'fawran:'.$order->id.':'.($payment->attempt + 1));
                } elseif ($payment->status !== PS::Pending || FawranTransfer::where('payment_id', $payment->id)->exists()) {
                    throw DomainException::make('fawran_report_not_allowed', 409);
                }

                $transfer = FawranTransfer::create([
                    'payment_id' => $payment->id, 'order_id' => $order->id, 'user_id' => $customer->id,
                    'branch_id' => $order->fulfillments()->orderBy('number')->value('branch_id'),
                    'expected_amount' => Money::of($payment->amount)->toDecimal(), 'reported_amount' => $clean['reported_amount'],
                    'sender_name' => $clean['sender_name'], 'sender_account_hint' => $clean['sender_account_hint'], 'sender_bank' => $clean['sender_bank'],
                    'bank_reference' => $clean['bank_reference'], 'sent_at' => $clean['sent_at'],
                    'receipt_disk' => $stored['disk'] ?? null, 'receipt_path' => $stored['path'] ?? null, 'status' => FawranTransfer::SUBMITTED,
                ]);
                $this->payments->setStatus($payment, PS::Processing, 'fawran_reported');
                $this->holdStock($order, null);
                app(OrderService::class)->history($order, null, 'fawran', null, 'fawran_reported', $customer, null, ['transfer_id' => $transfer->id]);
                $this->audit->log('payment.fawran_reported', $transfer, [], [
                    'order' => $order->number, 'reported_amount' => $transfer->reported_amount, 'expected_amount' => $transfer->expected_amount,
                    'attempt' => $payment->attempt, 'receipt' => $stored !== null,
                ], branchId: $transfer->branch_id, actor: $customer);

                return $transfer;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->receipts->discard($stored);
            }
            throw $e;
        }
        $this->announce($transfer);

        return $transfer;
    }

    // ── Staff decide ────────────────────────────────────────────────────────────────────────────────────────────────

    /** Someone decided first: who, when and how, so the app can say so instead of a bare error. */
    private function alreadyDecided(FawranTransfer $t): DomainException
    {
        $by = $t->reviewed_by !== null ? User::query()->whereKey($t->reviewed_by)->first(['id', 'name']) : null;

        // The message is built first: the context holds a nested array, which a translation cannot take as replacements.
        return new DomainException('fawran_already_decided', __('errors.fawran_already_decided'), 409, [
            'status' => $t->status,
            'reviewed_by' => $by !== null ? ['id' => $by->id, 'name' => $by->name] : null,
            'reviewed_at' => BusinessTime::iso($t->reviewed_at),
        ]);
    }

    /**
     * Tells the branch's open apps that a report arrived or was decided ("fawran.transfer.updated" on private-branches.{id}), after the commit.
     * Never fails the caller: the apps re-read the list on their own when the socket was down.
     */
    private function announce(FawranTransfer $t): void
    {
        if ($t->branch_id === null) {
            return;
        }
        rescue(function () use ($t) {
            $waiting = FawranTransfer::query()->where('branch_id', $t->branch_id)->where('status', FawranTransfer::SUBMITTED)->count();
            event(new FawranTransferUpdated($t->branch_id, [
                'id' => $t->id, 'order_id' => $t->order_id, 'number' => Order::whereKey($t->order_id)->value('number'), 'branch_id' => $t->branch_id,
                'status' => $t->status, 'attempt' => Payment::whereKey($t->payment_id)->value('attempt'),
                'submitted_at' => BusinessTime::iso($t->created_at), 'reviewed_at' => BusinessTime::iso($t->reviewed_at), 'waiting' => $waiting,
            ]));
        }, report: true);
    }

    /** The branches whose transfers this person may see and decide (all of them for an admin). */
    public function scope(User $user): BranchScope
    {
        return $this->acl->scope($user, self::PERMISSION);
    }

    /** How many reports wait for this person (the menu badge): those at the branches where they may verify. */
    public function waitingCount(?User $user): int
    {
        if ($user === null) {
            return 0;
        }
        $scope = $this->scope($user);
        if ($scope->isEmpty()) {
            return 0;
        }
        $q = FawranTransfer::query()->where('status', FawranTransfer::SUBMITTED);
        $scope->apply($q->getQuery(), 'branch_id');

        return $q->count();
    }

    public function mayDecide(User $user, FawranTransfer $t): bool
    {
        return $this->scope($user)->contains($t->branch_id);
    }

    /**
     * Confirms the transfer after the person checked the bank account. $received is what arrived; less than the order's amount is refused.
     *
     * $within runs inside the same transaction, after the decision and with every lock held (the bank statement matching marks its line used there,
     * so the line and the payment are saved together or not at all). It may throw to undo the whole decision.
     *
     * @param  (Closure(FawranTransfer): void)|null  $within
     *
     * @throws DomainException fawran_amount_short (422), fawran_already_decided | fawran_order_closed (409), branch_forbidden (403)
     */
    public function verify(FawranTransfer $transfer, User $staff, string $received, ?string $note = null, ?Closure $within = null): FawranTransfer
    {
        $this->authorize($staff, $transfer);
        $got = $this->money($received, 'received_amount');
        $note = $this->plain($note, 500);
        $raise = [];

        $result = DB::transaction(function () use ($transfer, $staff, $got, $note, $within, &$raise) {
            $order = Order::whereKey($transfer->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($transfer->payment_id)->lockForUpdate()->firstOrFail();
            $t = FawranTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if (! $t->isWaiting()) {
                throw $this->alreadyDecided($t);
            }
            $expected = $t->expected();
            if ($got->lessThan($expected)) {
                throw DomainException::make('fawran_amount_short', 422, ['expected' => $expected->format()]);
            }
            if ($payment->status !== PS::Processing || $order->status !== OrderStatus::PendingPayment || $order->payment_status->isSettled()) {
                throw DomainException::make('fawran_order_closed', 409);
            }
            $raise = $this->settle($order, $payment, $t, $staff, $got, $note);
            if ($within !== null) {
                $within($t);
            }

            return $t;
        });

        foreach ($raise as [$code, $dedupe, $payment, $ref, $amount, $details]) {
            $this->alerts->raise($code, $dedupe, $payment, $ref, $amount, $details);
        }
        $this->closeAlert($result, $staff, 'verified');
        $this->announce($result);

        return $result;
    }

    /**
     * Finance found the money in the bank statement for an order whose customer never reported the transfer (docs/api/FAWRAN.md, "Bank statement
     * matching"): records the report on the customer's behalf (`source` statement, the sender as the statement shows it, no receipt) and confirms it,
     * in ONE transaction with the same locks (order, then payment) and the same rules as {@see self::verify()}: less than the order's amount is refused,
     * more is confirmed for the order's amount and the difference handled as an overpayment, an order that no longer waits for its Fawran payment is
     * refused. An order whose customer already reported a transfer is refused too: that report is the one to confirm. The time to report does not
     * apply: the money is in the bank.
     *
     * @param  array{sender_name?: ?string, sender_account_hint?: ?string, sender_bank?: ?string, bank_reference?: ?string, sent_at?: ?CarbonImmutable}  $data
     * @param  (Closure(FawranTransfer): void)|null  $within  as for verify()
     *
     * @throws DomainException fawran_amount_short (422), fawran_order_closed | fawran_report_not_allowed (409), branch_forbidden (403)
     */
    public function recordFromStatement(Order $order, User $staff, array $data, string $received, ?string $note = null, ?Closure $within = null): FawranTransfer
    {
        return $this->recordAndSettle($order, $staff, $data, $received, $note, $within, FawranTransfer::SOURCE_STATEMENT);
    }

    /**
     * The branch or an admin checked the bank account and the money is there (docs/api/FAWRAN.md, "Staff payment actions on the order"): the payment is
     * recorded on the customer's behalf (`source` staff, no receipt) and confirmed, whether or not the customer reported the transfer, with the same rules
     * and locks as {@see self::recordFromStatement()}. It also works for an order staff switched from cash to Fawran while it was being prepared: the order
     * is then paid and carries on where it is. A report the customer sent that still waits is the one to decide: `fawran_report_waiting` (409).
     *
     * @param  array{sender_name?: ?string, sender_account_hint?: ?string, sender_bank?: ?string, bank_reference?: ?string, sent_at?: ?CarbonImmutable}  $data
     *
     * @throws DomainException fawran_amount_short (422), fawran_order_closed | fawran_report_waiting (409), branch_forbidden (403)
     */
    public function confirmOnOrder(Order $order, User $staff, string $received, array $data = [], ?string $note = null): FawranTransfer
    {
        return $this->recordAndSettle($order, $staff, $data, $received, $note, null, FawranTransfer::SOURCE_STAFF);
    }

    /**
     * The order waits for its Fawran payment: paid by Fawran, nothing settled, and either waiting for payment or (switched from cash by staff) already
     * being prepared or on its way. A cancelled, finished or returned order never does.
     */
    public function awaitsPayment(Order $order): bool
    {
        return $order->payment_method === self::METHOD && ! $order->payment_status->isSettled()
            && in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyForPickup, OrderStatus::OutForDelivery], true);
    }

    /** @param  (Closure(FawranTransfer): void)|null  $within */
    private function recordAndSettle(Order $order, User $staff, array $data, string $received, ?string $note, ?Closure $within, string $source): FawranTransfer
    {
        $got = $this->money($received, 'received_amount');
        $note = $this->plain($note, 500);
        $raise = [];

        $result = DB::transaction(function () use ($order, $staff, $data, $got, $note, $within, $source, &$raise) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $branchId = $order->fulfillments()->orderBy('number')->value('branch_id');
            if (! $this->scope($staff)->contains($branchId)) {
                throw DomainException::make('branch_forbidden', 403);
            }
            if (! $this->awaitsPayment($order)) {
                throw DomainException::make('fawran_order_closed', 409);
            }
            $payment = Payment::where('order_id', $order->id)->orderByDesc('attempt')->lockForUpdate()->first();
            if ($payment === null || $payment->method !== self::METHOD) {
                throw DomainException::make('fawran_order_closed', 409);
            }
            if ($waiting = FawranTransfer::where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->value('id')) {
                throw $source === FawranTransfer::SOURCE_STAFF
                    ? DomainException::make('fawran_report_waiting', 409, ['transfer_id' => $waiting])
                    : DomainException::make('fawran_report_not_allowed', 409);
            }
            if ($payment->status === PS::Failed) {
                // The customer's last report was turned down: this one is a new attempt, as when the customer reports again.
                $payment = $this->payments->createForOrder($order, 'fawran:'.$order->id.':'.($payment->attempt + 1));
            } elseif ($payment->status !== PS::Pending || FawranTransfer::where('payment_id', $payment->id)->exists()) {
                throw DomainException::make('fawran_report_not_allowed', 409);
            }
            $expected = Money::of($payment->amount);
            if ($got->lessThan($expected)) {
                throw DomainException::make('fawran_amount_short', 422, ['expected' => $expected->format()]);
            }

            $sender = $this->plain(isset($data['sender_name']) ? (string) $data['sender_name'] : null, 120) ?? $this->plain((string) $order->customer_name, 120) ?? '-';
            $hint = preg_replace('/\D+/', '', FawranSettings::westernDigits((string) ($data['sender_account_hint'] ?? ''))) ?? '';
            $ref = $this->plain(isset($data['bank_reference']) ? (string) $data['bank_reference'] : null, 64);
            $t = FawranTransfer::create([
                'payment_id' => $payment->id, 'order_id' => $order->id, 'user_id' => $order->user_id, 'branch_id' => $branchId,
                'expected_amount' => $expected->toDecimal(), 'reported_amount' => $got->toDecimal(),
                'sender_name' => $sender, 'sender_account_hint' => substr($hint, -4), 'sender_bank' => $this->plain(isset($data['sender_bank']) ? (string) $data['sender_bank'] : null, 60),
                'bank_reference' => $ref !== null ? strtoupper($ref) : null, 'sent_at' => $data['sent_at'] ?? null,
                'status' => FawranTransfer::SUBMITTED, 'source' => $source,
            ]);
            // Staff steps: the customer's timeline shows the payment itself, not how the team found it.
            $this->payments->setStatus($payment, PS::Processing, 'fawran_recorded', visible: false);
            app(OrderService::class)->history($order, null, 'fawran', null, 'fawran_recorded', $staff, null, ['transfer_id' => $t->id, 'source' => $source], visible: false);
            $this->audit->log('payment.fawran_recorded', $t, [], [
                'source' => $source, 'order' => $order->number, 'received_amount' => $got->toDecimal(), 'expected_amount' => $expected->toDecimal(),
                'attempt' => $payment->attempt, 'bank_reference' => $t->bank_reference,
            ], ['note' => $note], branchId: $branchId, actor: $staff);
            $raise = $this->settle($order, $payment, $t, $staff, $got, $note);
            if ($within !== null) {
                $within($t);
            }

            return $t;
        });

        foreach ($raise as [$code, $dedupe, $payment, $ref, $amount, $details]) {
            $this->alerts->raise($code, $dedupe, $payment, $ref, $amount, $details);
        }
        $this->announce($result);

        return $result;
    }

    /**
     * The confirmation itself, inside the caller's transaction with the order, the payment and the transfer locked: the transfer is verified, the payment
     * captures exactly what the order costs, the customer is told, and an overpayment goes to the customer's wallet or to finance. Answers the payment
     * alerts to raise once the transaction is committed.
     *
     * @return list<array{0: string, 1: string, 2: Payment, 3: ?string, 4: string, 5: array<string, mixed>}>
     */
    private function settle(Order $order, Payment $payment, FawranTransfer $t, User $staff, Money $got, ?string $note): array
    {
        $raise = [];
        $expected = $t->expected();
        $over = $got->minus($expected);

        $t->forceFill(['status' => FawranTransfer::VERIFIED, 'received_amount' => $got->toDecimal(), 'reviewed_by' => $staff->id, 'reviewed_at' => now(),
            'review_note' => $note, 'lock_version' => $t->lock_version + 1])->save();
        $facts = ['transfer_id' => $t->id, 'bank_reference' => $t->bank_reference, 'received' => $got->toDecimal(), 'verified_by' => $staff->id, 'at' => now()->toIso8601String()]
            + ($t->source !== FawranTransfer::SOURCE_CUSTOMER ? ['source' => $t->source] : []);
        $payment->forceFill(['metadata' => array_merge($payment->metadata ?? [], ['fawran' => $facts]
            + ($over->isPositive() ? ['fawran_overpaid' => ['expected' => $expected->toDecimal(), 'received' => $got->toDecimal(), 'difference' => $over->toDecimal()]] : []))]);
        $this->ledger($payment, 'capture', 'paid', $t, $got->toDecimal(), ['expected' => $expected->toDecimal(), 'note' => $note]);
        // The payment captures what the order costs, never more: the books show the order paid in full, and an overpayment is the customer's money.
        $this->payments->markPaid($payment, null, $expected);
        $this->audit->log('payment.fawran_verified', $t, ['status' => FawranTransfer::SUBMITTED], [
            'status' => FawranTransfer::VERIFIED, 'received_amount' => $got->toDecimal(), 'expected_amount' => $expected->toDecimal(),
        ], ['order' => $order->number, 'note' => $note, 'overpaid' => $over->isPositive() ? $over->toDecimal() : null, 'bank_reference' => $t->bank_reference, 'source' => $t->source],
            branchId: $t->branch_id, actor: $staff);
        if ($over->isPositive()) {
            $details = ['order' => $order->number, 'expected' => $expected->toDecimal(), 'received' => $got->toDecimal(), 'difference' => $over->toDecimal(), 'transfer_id' => $t->id];
            // With the wallet switched on, the difference goes straight to the customer's wallet (docs/api/WALLET.md) and finance gets a note for
            // the record; without it, a critical alert asks finance to send the difference back by bank transfer.
            $customer = $order->user_id !== null ? User::find($order->user_id) : null;
            $wallet = app(WalletService::class);
            if ($customer !== null && $wallet->enabled()) {
                $entry = $wallet->credit($customer, $over, 'fawran_overpayment', 'Fawran transfer was more than order '.$order->number, 'fawran-overpaid:'.$t->id, $staff,
                    ['order_id' => $order->id, 'reference_type' => 'fawran_transfer', 'reference_id' => $t->id]);
                $payment->forceFill(['metadata' => array_merge($payment->metadata ?? [], ['fawran_overpaid' => ($payment->metadata['fawran_overpaid'] ?? []) + ['wallet_entry_id' => $entry->id]])])->save();
                $raise[] = ['fawran_overpaid_to_wallet', $t->id, $payment, $t->bank_reference, $over->toDecimal(), $details + ['wallet_entry_id' => $entry->id]];
            } else {
                $raise[] = ['fawran_overpaid', $t->id, $payment, $t->bank_reference, $over->toDecimal(), $details];
            }
        }
        $this->tell($order, 'order.fawran_verified');

        return $raise;
    }

    /**
     * Turns the transfer down: the attempt fails, the order stays waiting for payment (never cancelled here), and the customer has retry_window_hours to
     * report again or pay another way; the stock stays held until then.
     *
     * @throws DomainException fawran_already_decided (409), branch_forbidden (403); ValidationException for an unknown reason or a missing note
     */
    public function reject(FawranTransfer $transfer, User $staff, string $reason, ?string $note = null): FawranTransfer
    {
        $this->authorize($staff, $transfer);
        if (! in_array($reason, FawranTransfer::REJECT_REASONS, true)) {
            throw ValidationException::withMessages(['reason' => __('validation.in', ['attribute' => __('fawran.field.reason')])]);
        }
        $note = $this->plain($note, 500);
        if ($reason === 'other' && $note === null) {
            throw ValidationException::withMessages(['note' => __('fawran.note_required')]);
        }

        $result = DB::transaction(function () use ($transfer, $staff, $reason, $note) {
            $order = Order::whereKey($transfer->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($transfer->payment_id)->lockForUpdate()->firstOrFail();
            $t = FawranTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if (! $t->isWaiting()) {
                throw $this->alreadyDecided($t);
            }
            $t->forceFill(['status' => FawranTransfer::REJECTED, 'reject_reason' => $reason, 'review_note' => $note, 'reviewed_by' => $staff->id,
                'reviewed_at' => now(), 'lock_version' => $t->lock_version + 1])->save();
            $this->ledger($payment, 'review', 'rejected', $t, null, ['reason' => $reason]);
            if ($payment->status === PS::Processing) {
                // The order's timeline shows "transfer not confirmed" (below), not a bare "failed".
                $this->payments->setStatus($payment, PS::Failed, 'fawran_rejected:'.$reason, visible: false);
            }
            $until = null;
            if ($order->status === OrderStatus::PendingPayment && $order->payment_method === self::METHOD && ! $order->payment_status->isSettled()) {
                $until = CarbonImmutable::now()->addHours($this->settings->retryWindowHours());
                $order->forceFill(['payment_due_at' => $until])->save();
                $this->holdStock($order, $until);
                app(OrderService::class)->history($order, null, 'fawran', null, 'fawran_rejected', $staff, $reason, ['transfer_id' => $t->id]);
                $this->tell($order, 'order.fawran_rejected', $reason, $until);
            }
            $this->audit->log('payment.fawran_rejected', $t, ['status' => FawranTransfer::SUBMITTED], ['status' => FawranTransfer::REJECTED, 'reason' => $reason],
                ['order' => $order->number, 'note' => $note, 'reported_amount' => $t->reported_amount, 'retry_until' => $until?->toIso8601String()],
                branchId: $t->branch_id, actor: $staff);

            return $t;
        });
        $this->closeAlert($result, $staff, 'rejected');
        $this->announce($result);

        return $result;
    }

    /**
     * The same bank reference on ANOTHER order's report: a reference is one transfer, so the same one twice is either a mistake or someone trying to
     * pay two orders with one transfer. For a list, pass every transfer at once (one query).
     *
     * @param  Collection<int, FawranTransfer>  $transfers
     * @return array<string, array{order_number: string, status: string}> transfer id => the other report
     */
    public function duplicates(Collection $transfers): array
    {
        $refs = $transfers->pluck('bank_reference')->filter()->map(fn ($r) => strtoupper((string) $r))->unique()->values();
        if ($refs->isEmpty()) {
            return [];
        }
        $others = FawranTransfer::query()->whereIn('bank_reference', $refs)->with('order:id,number')->orderByDesc('created_at')->orderByDesc('id')->get(['id', 'order_id', 'bank_reference', 'status', 'created_at']);
        $out = [];
        foreach ($transfers as $t) {
            if ($t->bank_reference === null) {
                continue;
            }
            $other = $others->first(fn (FawranTransfer $o) => $o->bank_reference === strtoupper((string) $t->bank_reference) && $o->order_id !== $t->order_id);
            if ($other !== null) {
                $out[$t->id] = ['order_number' => (string) $other->order?->number, 'status' => $other->status];
            }
        }

        return $out;
    }

    // ── The scheduler ───────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Cancels Fawran orders whose time to report ran out with no report waiting to be checked (never reported, or turned down and not reported again).
     * Like an unpaid card order: the attempt expires, the order is cancelled (payment_expired) and its stock released. No bank to ask.
     */
    public function expireUnreported(): int
    {
        $n = 0;
        Order::query()->where('status', OrderStatus::PendingPayment->value)->where('payment_method', self::METHOD)->where('payment_due_at', '<', now())
            ->whereNotExists(fn ($q) => $q->from('fawran_transfers')->whereColumn('fawran_transfers.order_id', 'orders.id')->where('fawran_transfers.status', FawranTransfer::SUBMITTED))
            ->orderBy('payment_due_at')->limit(200)->pluck('id')
            ->each(function (string $id) use (&$n) {
                try {
                    $n += DB::transaction(function () use ($id) {
                        $order = Order::whereKey($id)->lockForUpdate()->first();
                        if ($order === null || $order->status !== OrderStatus::PendingPayment || $order->payment_method !== self::METHOD
                            || $order->payment_status->isSettled() || ! ($order->payment_due_at?->isPast() ?? false)
                            || FawranTransfer::where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->exists()) {
                            return 0; // reported (or paid) in the meantime
                        }
                        Payment::where('order_id', $order->id)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get()
                            ->each(fn (Payment $p) => $this->payments->setStatus($p, PS::Expired, 'payment_window_elapsed'));
                        $order->forceFill(['payment_status' => PS::Expired])->save();
                        app(OrderService::class)->cancelOrder($order, null, 'payment_expired', null, system: true);

                        return 1;
                    });
                } catch (Throwable $e) {
                    report($e); // one order that cannot be cancelled never stops the others
                }
            });

        return $n;
    }

    /**
     * "Send your Fawran transfer": one reminder to a customer who chose Fawran and has not reported a transfer yet, a few minutes before the order
     * is released (a third of the report window, between 3 and 10 minutes before; never in the first two minutes after placing it). Claimed on
     * the order first (fawran_reminded_at), so two scheduler runs send it once. Sent through the notification pipeline (push, inbox, and WhatsApp
     * for a customer who said yes to WhatsApp updates: docs/api/WHATSAPP_UPDATES.md).
     *
     * @return int reminders sent
     */
    public function remindUnreported(): int
    {
        $lead = max(3, min(10, intdiv($this->settings()->reportWindowMinutes(), 3)));
        $n = 0;
        Order::query()->where('status', OrderStatus::PendingPayment->value)->where('payment_method', self::METHOD)->whereNull('fawran_reminded_at')
            ->whereNotNull('user_id')->where('payment_due_at', '>', now())->where('payment_due_at', '<=', now()->addMinutes($lead))
            ->where('created_at', '<=', now()->subMinutes(2))
            ->whereNotExists(fn ($q) => $q->from('fawran_transfers')->whereColumn('fawran_transfers.order_id', 'orders.id'))
            ->orderBy('payment_due_at')->limit(200)->pluck('id')
            ->each(function (string $id) use (&$n) {
                $claimed = Order::query()->whereKey($id)->whereNull('fawran_reminded_at')->update(['fawran_reminded_at' => now()]);
                if ($claimed === 0) {
                    return;
                }
                rescue(function () use ($id, &$n) {
                    $o = Order::with('user')->find($id);
                    if ($o?->user === null || $o->payment_status->isSettled() || $o->payment_due_at === null) {
                        return;
                    }
                    $locale = $o->user->preferredLocale();
                    app(NotificationService::class)->notify($o->user, 'payment.fawran_reminder', [
                        'order_number' => $o->number, 'total' => Money::of($o->grand_total)->format($locale), 'name' => Str::before((string) $o->customer_name, ' '),
                        'minutes_left' => (string) max(1, (int) ceil(now()->diffInSeconds($o->payment_due_at) / 60)),
                        'deep_link' => 'albahar://orders/'.$o->id, 'reference' => $o->id,
                    ]);
                    $n++;
                }, report: true);
            });

        return $n;
    }

    /**
     * Reports still waiting for a person: once after staff_alert_minutes, the branch's verifiers get a push and an inbox entry ({@see self::STAFF_EVENT});
     * once after admin_alert_minutes, a `fawran_unverified` payment alert for the admins. Each is claimed on the row first, so two scheduler runs send it once.
     *
     * @return array{staff: int, admin: int} people reached / alerts raised
     */
    public function alert(): array
    {
        $staffReached = 0;
        $raised = 0;
        $quiet = SlotOffers::quietNow();
        $staffAlerts = app(StaffAlerts::class);

        $due = FawranTransfer::query()->where('status', FawranTransfer::SUBMITTED)->whereNull('staff_alerted_at')
            ->where('created_at', '<=', now()->subMinutes($this->settings->staffAlertMinutes()))->with('order:id,number')->orderBy('created_at')->limit(100)->get();
        foreach ($due as $t) {
            if (! $this->claim($t, 'staff_alerted_at') || $t->branch_id === null || $t->order === null) {
                continue;
            }
            $number = $t->order->number;
            $amount = $t->expected();
            $staffReached += rescue(fn () => $staffAlerts->send($staffAlerts->recipients($t->branch_id, [self::PERMISSION]), self::STAFF_EVENT,
                fn (string $locale) => [
                    'title' => __('fawran.alert.staff_title', ['number' => $number], $locale),
                    'body' => __('fawran.alert.staff_body', ['number' => $number, 'amount' => $amount->format($locale)], $locale),
                ],
                ['kind' => 'fawran_transfer_waiting', 'order_id' => $t->order_id, 'number' => $number, 'branch_id' => $t->branch_id, 'transfer_id' => $t->id],
                route('admin.fawran.index', ['transfer' => $t->id], false), push: ! $quiet), 0, report: true);
        }

        $late = FawranTransfer::query()->where('status', FawranTransfer::SUBMITTED)->whereNull('admin_alerted_at')
            ->where('created_at', '<=', now()->subMinutes($this->settings->adminAlertMinutes()))->with(['order:id,number', 'payment'])->orderBy('created_at')->limit(100)->get();
        foreach ($late as $t) {
            if (! $this->claim($t, 'admin_alerted_at')) {
                continue;
            }
            $this->alerts->raise('fawran_unverified', $t->id, $t->payment, $t->bank_reference, $t->expected_amount, [
                'order' => $t->order?->number, 'transfer_id' => $t->id, 'branch_id' => $t->branch_id, 'waiting_minutes' => $t->waitingMinutes(),
            ]);
            $raised++;
        }

        return ['staff' => $staffReached, 'admin' => $raised];
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────────────────────────────

    /** Why the customer may not report now (an error code), or null when they may. */
    private function reportProblem(Order $order, ?FawranTransfer $latest = null): ?string
    {
        if ($order->payment_method !== self::METHOD || $order->status !== OrderStatus::PendingPayment || $order->payment_status->isSettled()) {
            return 'fawran_report_not_allowed';
        }
        $latest ??= $this->latest($order);
        if ($latest?->status === FawranTransfer::SUBMITTED) {
            return 'fawran_report_not_allowed';
        }
        if ($order->payment_due_at === null || $order->payment_due_at->isPast()) {
            return 'fawran_report_window_passed';
        }

        return null;
    }

    private function assertCanReport(Order $order): void
    {
        if (($code = $this->reportProblem($order)) !== null) {
            throw DomainException::make($code, 409);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{sender_name: string, sender_account_hint: string, sender_bank: ?string, bank_reference: ?string, reported_amount: string, sent_at: ?CarbonImmutable}
     */
    private function cleanReport(array $data): array
    {
        $hint = preg_replace('/\D+/', '', (string) ($data['sender_account_hint'] ?? '')) ?? '';
        $ref = $this->plain(isset($data['bank_reference']) ? (string) $data['bank_reference'] : null, 64);
        // ISO-8601 with its offset (the apps send +03:00), kept in UTC. Never in the future, with a little room for a phone's clock.
        $sentAt = ! empty($data['sent_at']) ? CarbonImmutable::parse((string) $data['sent_at'])->utc() : null;
        if ($sentAt !== null && $sentAt->greaterThan(CarbonImmutable::now()->addMinutes(self::CLOCK_SKEW_MINUTES))) {
            throw ValidationException::withMessages(['sent_at' => __('validation.before_or_equal', ['attribute' => __('fawran.field.sent_at'), 'date' => __('fawran.now')])]);
        }

        return [
            'sender_name' => (string) $this->plain((string) ($data['sender_name'] ?? ''), 120),
            'sender_account_hint' => substr($hint, -4),
            'sender_bank' => $this->plain(isset($data['sender_bank']) ? (string) $data['sender_bank'] : null, 60),
            'bank_reference' => $ref !== null ? strtoupper($ref) : null,
            'reported_amount' => $this->money((string) ($data['reported_amount'] ?? ''), 'reported_amount')->toDecimal(),
            'sent_at' => $sentAt,
        ];
    }

    /** Text typed by a person, kept as plain text: no markup, no control characters, one line, trimmed and cut to the column. */
    private function plain(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : Str::limit($value, $max, '');
    }

    private function money(string $value, string $field): Money
    {
        try {
            $m = Money::of(trim($value));
        } catch (InvalidMoney) {
            throw ValidationException::withMessages([$field => __('validation.numeric', ['attribute' => __('fawran.field.'.$field)])]);
        }
        if (! $m->isPositive()) {
            throw ValidationException::withMessages([$field => __('validation.gt.numeric', ['attribute' => __('fawran.field.'.$field), 'value' => 0])]);
        }

        return $m;
    }

    private function authorize(User $staff, FawranTransfer $t): void
    {
        if (! $this->mayDecide($staff, $t)) {
            throw DomainException::make('branch_forbidden', 403);
        }
    }

    /** Holds the order's stock: with no end while a report waits ($until null), or until the new time to pay (after a rejection, or a switch to Fawran). */
    public function holdStock(Order $order, ?CarbonImmutable $until): void
    {
        StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $order->items()->pluck('id'))
            ->where('status', 'active')->update(['expires_at' => $until]);
    }

    /** Takes the "sent once" mark of an alert on the row; false when someone else already did (or the transfer was decided meanwhile). */
    private function claim(FawranTransfer $t, string $column): bool
    {
        return FawranTransfer::query()->whereKey($t->id)->where('status', FawranTransfer::SUBMITTED)->whereNull($column)->update([$column => now()]) === 1;
    }

    /** A decision closes the "waiting too long" payment alert of that transfer, if one was raised. */
    private function closeAlert(FawranTransfer $t, User $by, string $decision): void
    {
        rescue(function () use ($t, $by, $decision) {
            $alert = PaymentAlert::query()->where('dedupe_key', 'fawran_unverified:'.$t->id)->whereNull('resolved_at')->first();
            if ($alert !== null) {
                $this->alerts->resolve($alert, $by, __('fawran.alert.resolved_'.$decision, [], 'en'));
            }
        }, report: true);
    }

    /** One line in the payment's ledger (what was decided, by whom), next to the card callbacks of other payments. */
    private function ledger(Payment $p, string $type, string $status, FawranTransfer $t, ?string $amount, array $response): void
    {
        rescue(fn () => DB::transaction(fn () => PaymentTransaction::create([
            'payment_id' => $p->id, 'type' => $type, 'gateway' => self::METHOD, 'transaction_reference' => $t->id, 'status' => $status, 'amount' => $amount,
            'request' => null, 'response' => array_filter($response + ['bank_reference' => $t->bank_reference], fn ($v) => $v !== null),
        ])), report: true);
    }

    /** Tells the customer after the commit (push and in-app, as the notification controls allow). Never breaks the decision. */
    private function tell(Order $order, string $event, ?string $reason = null, ?CarbonImmutable $until = null): void
    {
        $orderId = $order->id;
        DB::afterCommit(fn () => rescue(function () use ($orderId, $event, $reason, $until) {
            $o = Order::with('user')->find($orderId);
            if ($o?->user === null) {
                return;
            }
            $locale = $o->user->preferredLocale();
            $data = ['order_number' => $o->number, 'total' => Money::of($o->grand_total)->format($locale), 'name' => Str::before((string) $o->customer_name, ' '),
                'deep_link' => 'albahar://orders/'.$o->id, 'reference' => $o->id];
            if ($reason !== null) {
                $data['reason'] = __('fawran.reason.'.$reason, [], $locale);
                $data['until'] = (string) BusinessTime::local($until)?->locale($locale)->translatedFormat('j M, h:i A');
            }
            app(NotificationService::class)->notify($o->user, $event, $data);
        }, report: true));
    }
}

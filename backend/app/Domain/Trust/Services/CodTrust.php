<?php

namespace App\Domain\Trust\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Checkout\Data\Quote;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Settings\Services\Settings;
use App\Domain\Trust\Models\CustomerTrustEvent;
use App\Domain\Trust\Models\CustomerTrustOverride;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * COD trust rules (docs/api/COD_TRUST.md).
 *
 * Recording (always, even while the rules are off): a delivery the customer refused, a customer who could not be reached, a pickup never collected.
 * Enforcing (only with `cod_trust.enabled`): after N refused cash-on-delivery orders (default 2) within D days (default 90), cash on delivery is
 * paused for that customer: the quote marks it unavailable with the reason `cod_restricted` and a polite message suggesting card, Fawran or pickup.
 * Optionally a first order above an amount cannot be cash on delivery (`cod_first_order_limit`). An admin can override per customer
 * (automatic / always allow / always block), with a reason, audited.
 *
 * A failed attempt whose part was delivered in the end does not count (the customer took the order after all), and each order counts once.
 */
class CodTrust
{
    /** Delivery failure reasons that are the customer's doing. */
    public const REASON_KIND = ['refused' => 'refused', 'customer_unreachable' => 'unreachable', 'customer_absent' => 'unreachable'];

    /** The reason code staff pick when a pickup was never collected. */
    public const NO_SHOW = 'customer_no_show';

    /** Payment methods that leave money to collect at the door or the counter: the ones a refusal costs the business. */
    private const UNPAID_ON_ARRIVAL = ['cod', 'pay_at_pickup'];

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit, private readonly AccessControl $access) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('cod_trust.enabled', false);
    }

    /* ───────────────────────── recording ───────────────────────── */

    /** DeliveryService::fail: records a refused / unreachable attempt of the order's customer (other reasons are not the customer's doing). */
    public function deliveryFailed(OrderFulfillment $f, Delivery $d, string $reasonCode, ?User $actor): void
    {
        $kind = self::REASON_KIND[$reasonCode] ?? null;
        if ($kind === null) {
            return;
        }
        $this->record($f, $kind, $reasonCode, $actor, ['delivery_id' => $d->id, 'attempt' => (int) $d->attempt_count, 'amount' => $d->cod_amount]);
    }

    /** OrderService::transition: a pickup cancelled because the customer never came. */
    public function noShow(OrderFulfillment $f, ?User $actor): void
    {
        if ($f->type !== 'pickup') {
            return;
        }
        $this->record($f, 'no_show', self::NO_SHOW, $actor, []);
    }

    private function record(OrderFulfillment $f, string $kind, string $reasonCode, ?User $actor, array $extra): void
    {
        $order = Order::find($f->order_id);
        if ($order === null || $order->user_id === null) {
            return;
        }
        try {
            DB::transaction(fn () => CustomerTrustEvent::create([
                'user_id' => $order->user_id, 'order_id' => $order->id, 'order_fulfillment_id' => $f->id, 'kind' => $kind, 'reason_code' => $reasonCode,
                'payment_method' => $order->payment_method, 'recorded_by' => $actor?->id, 'occurred_at' => now(),
                'amount' => $extra['amount'] ?? Money::of($order->grand_total)->minus(Money::of($order->paid_total))->max(Money::zero())->toDecimal(),
            ] + array_intersect_key($extra, array_flip(['delivery_id', 'attempt']))));
        } catch (UniqueConstraintViolationException) {
            // The same attempt sent twice (a driver's outbox replay): counted once.
        }
    }

    /* ───────────────────────── the rule ───────────────────────── */

    /** @return array{mode: string, restricted: bool, reason: ?string, counted: int, threshold: int, window_days: int, first_order_max: ?Money} */
    public function status(User|string $user): array
    {
        $id = $user instanceof User ? $user->id : $user;
        $mode = CustomerTrustOverride::whereKey($id)->value('cod_mode') ?? 'auto';
        $threshold = max(1, (int) $this->settings->get('cod_trust.refusals', 2));
        $days = max(1, (int) $this->settings->get('cod_trust.window_days', 90));
        $counted = $this->countedOrders($id, $days);
        $max = Money::of((string) ($this->settings->get('cod_trust.first_order_max', '0.00') ?: '0'));
        // The master switch rules everything: while it is off, nothing changes at checkout (overrides included); the history is still kept.
        $restricted = $this->enabled() && match ($mode) {
            'block' => true,
            'allow' => false,
            default => $counted >= $threshold,
        };

        return ['mode' => $mode, 'restricted' => $restricted, 'reason' => $mode === 'block' ? 'blocked' : ($restricted ? 'refusals' : null),
            'counted' => $counted, 'threshold' => $threshold, 'window_days' => $days, 'first_order_max' => $max->isPositive() ? $max : null];
    }

    /** Distinct unpaid-on-arrival orders the customer refused (and, when set, could not be reached for / never collected) in the window. */
    private function countedOrders(string $userId, int $days): int
    {
        $kinds = ['refused'];
        if ($this->settings->get('cod_trust.count_unreachable', false)) {
            $kinds[] = 'unreachable';
        }
        if ($this->settings->get('cod_trust.count_no_shows', false)) {
            $kinds[] = 'no_show';
        }

        return (int) CustomerTrustEvent::where('customer_trust_events.user_id', $userId)->whereIn('kind', $kinds)
            ->whereIn('customer_trust_events.payment_method', self::UNPAID_ON_ARRIVAL)->where('occurred_at', '>=', now()->subDays($days))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_fulfillments')->whereColumn('order_fulfillments.id', 'customer_trust_events.order_fulfillment_id')
                ->whereIn('order_fulfillments.status', [FS::Delivered->value, FS::PickedUp->value]))
            ->distinct()->count('customer_trust_events.order_id');
    }

    /** QuoteService: cash on delivery unavailable for a restricted customer, or above the first-order limit. A no-op while the rules are off. */
    public function applyToQuote(Quote $q, User $user): void
    {
        $i = collect($q->paymentMethods)->search(fn ($m) => $m['code'] === 'cod');
        if ($i === false || ! $q->paymentMethods[$i]['available']) {
            return;
        }
        if (! $this->enabled()) {
            return;
        }
        $s = $this->status($user);
        if ($s['mode'] === 'allow') {
            return;
        }
        if ($s['restricted']) {
            $q->paymentMethods[$i] = ['code' => 'cod', 'available' => false, 'reason' => 'cod_restricted', 'message' => __('cod_trust.restricted', [], $user->preferredLocale())];

            return;
        }
        $max = $s['first_order_max'];
        $due = $q->grandTotal()->minus($q->walletApplied);
        if ($max !== null && $due->greaterThan($max) && ! Order::where('user_id', $user->id)->whereIn('status', ['completed', 'partially_cancelled'])->exists()) {
            $q->paymentMethods[$i] = ['code' => 'cod', 'available' => false, 'reason' => 'cod_first_order_limit',
                'message' => __('cod_trust.first_order_limit', ['amount' => $max->format($user->preferredLocale())], $user->preferredLocale()),
                'limits' => ['min' => null, 'max' => $max->jsonSerialize()]];
        }
    }

    /* ───────────────────────── staff ───────────────────────── */

    public function setOverride(User $customer, string $mode, string $reason, User $staff): void
    {
        if (! in_array($mode, CustomerTrustOverride::MODES, true)) {
            throw new \InvalidArgumentException("Unknown COD mode [{$mode}].");
        }
        if (! $this->access->allowsGlobally($staff, 'customers.override')) {
            throw DomainException::make('forbidden', 403);
        }
        DB::transaction(function () use ($customer, $mode, $reason, $staff) {
            $row = CustomerTrustOverride::whereKey($customer->id)->lockForUpdate()->first();
            $old = $row->cod_mode ?? 'auto';
            CustomerTrustOverride::updateOrCreate(['user_id' => $customer->id], ['cod_mode' => $mode, 'reason' => mb_substr(trim($reason), 0, 500), 'set_by' => $staff->id]);
            $this->audit->log('customer.cod_override', $customer, ['cod_mode' => $old], ['cod_mode' => $mode, 'reason' => mb_substr(trim($reason), 0, 500)], actor: $staff);
        });
    }

    /** The trust card on the customer page. */
    public function summary(User $customer): array
    {
        $orders = Order::where('user_id', $customer->id);
        $events = CustomerTrustEvent::where('user_id', $customer->id);
        $override = CustomerTrustOverride::with('setter:id,name')->find($customer->id);

        return [
            'status' => $this->status($customer),
            'orders' => (clone $orders)->count(),
            'completed' => (clone $orders)->whereIn('status', ['completed', 'partially_cancelled'])->count(),
            'refused' => (clone $events)->where('kind', 'refused')->count(),
            'unreachable' => (clone $events)->where('kind', 'unreachable')->count(),
            'no_shows' => (clone $events)->where('kind', 'no_show')->count(),
            'override' => $override,
            'recent' => (clone $events)->orderByDesc('occurred_at')->limit(8)->get(),
        ];
    }
}

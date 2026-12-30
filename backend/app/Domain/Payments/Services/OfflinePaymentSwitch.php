<?php

namespace App\Domain\Payments\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchDeliveryZone;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * After a card payment did not go through (or instead of a Fawran transfer, while nothing was paid and no transfer waits to be checked), the customer may pay on delivery (or at the showroom, for a pickup order) instead, when that order
 * could have been placed that way: the same rules as checkout (delivery only for cash, the branch and the delivery area offer it, the order is
 * inside the branch's cash limits; the branch offers payment at pickup). Auction wins keep their own payment rules and are never switched.
 *
 * The switch asks SADAD first whether an open attempt was in fact paid (then nothing is switched), closes every open card attempt, and confirms
 * the order like a cash order placed at checkout. Repeating it (a double tap, two devices) answers with the same result. A card payment that SADAD
 * confirms after the switch is `paid_after_cod`, handled in {@see PaymentService::apply()}: never a second order.
 */
final class OfflinePaymentSwitch
{
    public const OFFLINE = ['cod', 'pay_at_pickup'];

    /** The ways of paying before the order is prepared that can give way to paying on delivery / at pickup. */
    public const FROM = ['sadad', 'fawran'];

    public function __construct(private readonly PaymentService $payments, private readonly AuditLogger $audit) {}

    /**
     * What the order can switch to: method `cod` | `pay_at_pickup` with `reason` null, or method null with the reason it cannot.
     * Reasons: not_awaiting_payment, auction_order, delivery_only (a cash rule), not_offered_in_area, outside_cod_limits, not_offered_at_branch,
     * transfer_awaiting_verification (a Fawran transfer the customer reported is being checked: the money may already be with us).
     *
     * @return array{method: ?string, reason: ?string}
     */
    public function option(Order $order): array
    {
        if ($order->status !== OrderStatus::PendingPayment || ! in_array($order->payment_method, self::FROM, true) || $order->payment_status->isSettled() || $order->payment_due_at?->isPast()) {
            return ['method' => null, 'reason' => 'not_awaiting_payment'];
        }
        if ($order->payment_method === 'fawran' && FawranTransfer::query()->where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->exists()) {
            return ['method' => null, 'reason' => 'transfer_awaiting_verification'];
        }
        if ($order->auction_winner_id) {
            return ['method' => null, 'reason' => 'auction_order'];
        }

        return $this->offlineFor($order);
    }

    /**
     * The cash way of paying the order's branches and area allow, by the checkout rules: `pay_at_pickup` for a pickup order (when every branch offers it),
     * `cod` for a delivery order (the branch and the delivery area offer it, the order is inside the branch's cash limits). Used by the customer's switch
     * above and by staff changing the method ({@see StaffPaymentChange}).
     *
     * @return array{method: ?string, reason: ?string}
     */
    public function offlineFor(Order $order): array
    {
        $fulfillments = $order->fulfillments()->where('status', '!=', FS::Cancelled->value)->get();
        $branches = Branch::whereIn('id', $fulfillments->pluck('branch_id'))->get();
        if ($branches->isEmpty()) {
            return ['method' => null, 'reason' => 'not_offered_at_branch'];
        }
        if ($order->fulfillment_type === 'pickup') {
            return $branches->contains(fn (Branch $b) => ! $b->pay_at_pickup_enabled)
                ? ['method' => null, 'reason' => 'not_offered_at_branch'] : ['method' => 'pay_at_pickup', 'reason' => null];
        }
        if ($order->fulfillment_type !== 'delivery') {
            return ['method' => null, 'reason' => 'delivery_only'];
        }
        $grand = Money::of($order->grand_total);
        foreach ($fulfillments as $f) {
            $b = $branches->firstWhere('id', $f->branch_id);
            $zone = $f->delivery_zone_id ? BranchDeliveryZone::where('branch_id', $f->branch_id)->where('delivery_zone_id', $f->delivery_zone_id)->first() : null;
            if (! $b?->cod_enabled || ($zone && ! $zone->cod_enabled)) {
                return ['method' => null, 'reason' => 'not_offered_in_area'];
            }
            if (($b->cod_min_order && $grand->lessThan(Money::of($b->cod_min_order))) || ($b->cod_max_order && $grand->greaterThan(Money::of($b->cod_max_order)))) {
                return ['method' => null, 'reason' => 'outside_cod_limits'];
            }
        }

        return ['method' => 'cod', 'reason' => null];
    }

    /**
     * Switch the customer's unpaid card order to cash on delivery / payment at pickup.
     *
     * @return array{outcome: 'switched'|'already_switched'|'paid', order: Order, payment: Payment}
     */
    public function switch(Order $order, User $customer): array
    {
        if ($order->user_id !== $customer->id) {
            throw DomainException::make('not_found', 404);
        }

        return DB::transaction(function () use ($order, $customer) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            // Already switched (a double tap, or the other device): the same answer, nothing done twice.
            if (in_array($order->payment_method, self::OFFLINE, true)
                && ($offline = Payment::where('order_id', $order->id)->whereIn('method', self::OFFLINE)->orderByDesc('attempt')->first())
                && data_get($offline->metadata, 'switched_from_card') === true) {
                return ['outcome' => 'already_switched', 'order' => $order, 'payment' => $offline];
            }
            $option = $this->option($order);
            if ($option['method'] === null) {
                throw DomainException::make('payment_switch_not_allowed', 409, ['reason' => $option['reason']]);
            }

            // The customer may have paid after all (SADAD's answer was slow, the app was closed): ask before giving up on the card.
            $open = Payment::where('order_id', $order->id)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get();
            foreach ($open as $p) {
                if ($p->method === 'sadad' && ($result = $this->payments->gateway('sadad')->fetchStatus($p))) {
                    $this->payments->apply($p, $result, 'status_check');
                    if (($fresh = $p->fresh())->status->isSettled()) {
                        return ['outcome' => 'paid', 'order' => $order->fresh(), 'payment' => $fresh];
                    }
                }
            }
            foreach (Payment::where('order_id', $order->id)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get() as $p) {
                $this->payments->setStatus($p, PS::Cancelled, 'switched_to_'.$option['method']);
            }

            $from = $order->payment_method;
            $order->forceFill(['payment_method' => $option['method'], 'payment_due_at' => null]
                + ($from === 'fawran' && $order->payment_status === PS::Failed ? ['payment_status' => PS::Pending] : []))->save();
            $payment = $this->payments->createForOrder($order, 'switch:'.$order->id);
            // switched_from_card marks a payment made by this switch (whatever was given up: a card payment or a Fawran transfer).
            $payment->forceFill(['metadata' => ['switched_from_card' => true, 'switched_from' => $from, 'at' => now()->toIso8601String()]])->save();
            // A cash order keeps its stock until it is delivered or cancelled, like one placed with cash at checkout.
            StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $order->items()->pluck('id'))
                ->where('status', 'active')->update(['expires_at' => null]);
            $orders = app(OrderService::class);
            $orders->history($order, null, 'payment_method', $from, $option['method'], $customer, $from === 'fawran' ? 'switched_from_fawran' : 'switched_after_failed_card_payment', ['payment_id' => $payment->id]);
            // Confirmed like a cash order at checkout: the branch is told and the order goes on (OrderStatusChanged after the commit).
            $orders->refreshOrderStatus($order, $customer, 'switched_to_'.$option['method']);
            $this->audit->log('order.payment_switched', $order, ['payment_method' => $from], ['payment_method' => $option['method']], actor: $customer);

            return ['outcome' => 'switched', 'order' => $order->fresh(), 'payment' => $payment];
        });
    }
}

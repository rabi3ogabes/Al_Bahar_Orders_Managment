<?php

namespace App\Domain\Payments\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Fulfillment\Enums\DeliveryStatus as DS;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\CashCollection;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The branch or an admin changes how an unpaid order is paid: Fawran bank transfer ↔ cash (cash on delivery for a delivery order, payment at the
 * showroom for a pickup order). docs/api/FAWRAN.md, "Staff payment actions on the order".
 *
 * Never on an order with money on it (paid, or cash collected), a closed order, an auction win, or a Fawran report that still waits to be checked.
 * Cash follows the checkout rules ({@see OfflinePaymentSwitch::offlineFor()}); Fawran must be switched on and the order inside its limits. A Fawran
 * order waits for its payment before it is prepared (the owner's choice): switched before anything started, the order goes back to waiting for
 * payment with `retry_window_hours` to pay; switched while it is being prepared, it carries on and is only handed over once paid.
 * Every change: open attempts closed, a new attempt, the order's history, an audit row with the person and the note, and the customer is told.
 */
final class StaffPaymentChange
{
    public const METHODS = ['fawran', 'cod', 'pay_at_pickup'];

    private const CLOSED = [OrderStatus::Completed, OrderStatus::CancellationRequested, OrderStatus::Cancelled, OrderStatus::PartiallyCancelled,
        OrderStatus::Returned, OrderStatus::PartiallyFulfilled];

    /** A part that has started: the order is no longer "nothing prepared yet". */
    private const STARTED = [FS::Accepted, FS::Preparing, FS::Ready, FS::Dispatched, FS::OutForDelivery, FS::PickupReady, FS::Failed];

    public function __construct(
        private readonly PaymentService $payments,
        private readonly AuditLogger $audit,
        private readonly FawranSettings $fawran,
        private readonly OfflinePaymentSwitch $offline,
    ) {}

    /** Why the order's way of paying cannot be changed at all, or null. */
    public function blocker(Order $order): ?string
    {
        return match (true) {
            $this->paid($order) => 'already_paid',
            in_array($order->status, self::CLOSED, true) => 'order_closed',
            ! in_array($order->payment_method, self::METHODS, true) => 'method_not_changeable',
            (bool) $order->auction_winner_id => 'auction_order',
            default => null,
        };
    }

    /**
     * The methods this order could change to (the current one left out), each with whether it may now and why not: Fawran, plus `cod` for a delivery
     * order or `pay_at_pickup` for a pickup order.
     *
     * @return list<array{method: string, available: bool, reason: ?string}>
     */
    public function options(Order $order): array
    {
        $cash = $order->fulfillment_type === 'pickup' ? 'pay_at_pickup' : 'cod';
        $out = [];
        foreach (['fawran', $cash] as $method) {
            if ($method === $order->payment_method) {
                continue;
            }
            $reason = $this->problem($order, $method);
            $out[] = ['method' => $method, 'available' => $reason === null, 'reason' => $reason];
        }

        return $out;
    }

    /** Why the order cannot change to $method now, or null when it can. */
    public function problem(Order $order, string $method): ?string
    {
        if (! in_array($method, self::METHODS, true)) {
            return 'method_not_changeable';
        }
        if (($blocker = $this->blocker($order)) !== null) {
            return $blocker;
        }
        if ($method === $order->payment_method) {
            return 'current_method';
        }
        if ($method === 'fawran') {
            if ($this->cashCollected($order)) {
                return 'cash_collected';
            }
            if (! $this->fawran->available()) {
                return 'fawran_unavailable';
            }
            $grand = Money::of($order->grand_total, $order->currency);
            $min = $this->fawran->minOrder();
            $max = $this->fawran->maxOrder();

            return ($min !== null && $grand->lessThan($min)) || ($max !== null && $grand->greaterThan($max)) ? 'outside_limits' : null;
        }
        if ($method === 'cod' && $order->fulfillment_type === 'pickup') {
            return 'pickup_order';
        }
        if ($method === 'pay_at_pickup' && $order->fulfillment_type !== 'pickup') {
            return 'delivery_order';
        }
        if ($order->payment_method === 'fawran' && FawranTransfer::where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->exists()) {
            return 'transfer_awaiting_verification';
        }
        $cash = $this->offline->offlineFor($order);

        return $cash['method'] === $method ? null : ($cash['reason'] ?? 'not_offered_at_branch');
    }

    /**
     * Changes the order's way of paying. A repeat of the same change (a double tap) answers changed false and does nothing.
     *
     * @return array{changed: bool, order: Order}
     *
     * @throws DomainException payment_change_not_allowed (409, context reason)
     */
    public function change(Order $order, User $staff, string $method, ?string $note = null): array
    {
        $note = $note !== null ? (Str::of(strip_tags($note))->squish()->limit(300, '')->value() ?: null) : null;

        return DB::transaction(function () use ($order, $staff, $method, $note) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->payment_method === $method && $this->blocker($order) === null) {
                return ['changed' => false, 'order' => $order];
            }
            if (($reason = $this->problem($order, $method)) !== null) {
                throw DomainException::make('payment_change_not_allowed', 409, ['reason' => $reason, 'reason_label' => __('payment_change.reason.'.$reason)]);
            }
            foreach (Payment::where('order_id', $order->id)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get() as $p) {
                $this->payments->setStatus($p, PS::Cancelled, 'switched_to_'.$method, visible: false);
            }

            $from = $order->payment_method;
            $order->load('fulfillments');
            $started = $order->fulfillments->contains(fn ($f) => in_array($f->status, self::STARTED, true));
            $until = $method === 'fawran' && ! $started ? CarbonImmutable::now()->addHours($this->fawran->retryWindowHours()) : null;
            $order->forceFill(['payment_method' => $method, 'payment_due_at' => $until]
                + ($order->payment_status === PS::Failed ? ['payment_status' => PS::Pending] : [])
                + ($method === 'fawran' ? ['fawran_reminded_at' => null] : []))->save();
            $payment = $this->payments->createForOrder($order, 'staff-switch:'.$order->id.':'.Str::lower((string) Str::ulid()));
            $payment->forceFill(['metadata' => ['switched_by_staff' => true, 'switched_from' => $from, 'by' => $staff->id, 'at' => now()->toIso8601String()]])->save();

            // The stock: held until the time to pay runs out (a Fawran order not started), else until it is delivered or cancelled.
            StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $order->items()->pluck('id'))
                ->where('status', 'active')->update(['expires_at' => $until]);

            $orders = app(OrderService::class);
            // The customer's timeline says the team changed it; the team's note stays with the team (history metadata and the audit row).
            $orders->history($order, null, 'payment_method', $from, $method, $staff, 'changed_by_staff', ['payment_id' => $payment->id, 'note' => $note]);
            if ($method === 'fawran') {
                if (! $started) {
                    // Back to waiting for payment: a driver-led delivery offered for it is withdrawn (a new one is offered once it is paid).
                    foreach ($order->fulfillments as $f) {
                        app(DeliveryService::class)->cancelForFulfillment($f, $staff, (string) $note, 'waiting for Fawran payment', 'awaiting_payment');
                    }
                }
                // Nothing to collect in cash any more.
                Delivery::whereIn('order_fulfillment_id', $order->fulfillments->pluck('id'))
                    ->whereNotIn('status', [DS::Delivered->value, DS::Returned->value, DS::Cancelled->value])->update(['cod_amount' => '0.00']);
            } else {
                CodSplit::refresh($order);
            }
            $orders->refreshOrderStatus($order, $staff, 'payment_method_changed');
            $this->audit->log('order.payment_method_changed', $order, ['payment_method' => $from], ['payment_method' => $method],
                ['order' => $order->number, 'note' => $note, 'status' => $order->fresh()->status->value, 'pay_by' => BusinessTime::iso($until)],
                branchId: $order->fulfillments->first()?->branch_id, actor: $staff);
            $this->tell($order, $method, $until);

            return ['changed' => true, 'order' => $order->fresh()];
        });
    }

    /** Settled, or an attempt was paid (a wallet part alone is not a payment of the order's way of paying). */
    private function paid(Order $order): bool
    {
        return $order->payment_status->isSettled()
            || Payment::where('order_id', $order->id)->whereIn('method', ['fawran', 'cod', 'pay_at_pickup', 'sadad'])->where('status', PS::Paid->value)->exists();
    }

    private function cashCollected(Order $order): bool
    {
        return CashCollection::query()->whereIn('payment_id', Payment::where('order_id', $order->id)->select('id'))
            ->whereIn('status', ['collected', 'partial'])->where('amount_collected', '>', 0)->exists();
    }

    /** After the commit: the customer learns the new way of paying (for Fawran: how much, to whom and by when). */
    private function tell(Order $order, string $method, ?CarbonImmutable $until): void
    {
        $orderId = $order->id;
        DB::afterCommit(fn () => rescue(function () use ($orderId, $method, $until) {
            $o = Order::with('user')->find($orderId);
            if ($o?->user === null) {
                return;
            }
            $locale = $o->user->preferredLocale();
            $due = Money::of($o->grand_total, $o->currency)->minus(Money::of((string) ($o->paid_total ?? '0'), $o->currency))->max(Money::zero($o->currency));
            $data = ['order_number' => $o->number, 'total' => $due->format($locale), 'name' => Str::before((string) $o->customer_name, ' '),
                'method' => __('status.'.$method, [], $locale), 'deep_link' => 'albahar://orders/'.$o->id, 'reference' => $o->id];
            if ($method === 'fawran') {
                // Where to send it: the first way to reach the account in the bank app's order. A mobile number reads on its own (as before);
                // any other is named in the customer's language ("CR number 12345", "IBAN QA12 …"): a corporate account may have only a CR, ER
                // or CL number, with no mobile and no IBAN.
                $first = $this->fawran->methods()[0] ?? null;
                $data['pay_to'] = match (true) {
                    $first === null => '',
                    $first['type'] === 'mobile' => $first['value'],
                    default => __('fawran.method.'.$first['type'], [], $locale).' '.$first['value'],
                };
                $data['until'] = $until !== null ? (string) BusinessTime::local($until)?->locale($locale)->translatedFormat('j M, h:i A') : '';
                $data['detail'] = __('payment_change.detail.fawran', ['pay_to' => $data['pay_to'],
                    'until' => $data['until'] !== '' ? __('payment_change.detail.fawran_until', ['until' => $data['until']], $locale) : ''], $locale);
            } else {
                $data['detail'] = __('payment_change.detail.cash', [], $locale);
            }
            app(NotificationService::class)->notify($o->user, 'order.payment_method_changed', $data);
        }, report: true));
    }
}

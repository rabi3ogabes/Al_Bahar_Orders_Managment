<?php

namespace App\Domain\Orders\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Branches\Services\SlotService;
use App\Domain\Deals\Services\DealService;
use App\Domain\Fulfillment\Enums\DeliveryStatus;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Fulfillment\Services\DriverLed;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Services\InventoryLedger;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Marketing\Services\LoyaltyService;
use App\Domain\Marketing\Services\PromotionEngine;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Enums\OrderStatus as OS;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderCancellation;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderNote;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Trust\Services\CodTrust;
use App\Support\DomainException;
use App\Support\Money;
use App\Support\StepTime;
use Illuminate\Support\Facades\DB;

/**
 * Order & fulfillment lifecycle.
 *
 * STOCK DEDUCTION POINT (documented policy): stock is RESERVED when the order is placed and DEDUCTED from on-hand
 * (reservation consumed) when goods physically leave the branch — delivery: on dispatch; pickup: on handover.
 * Cancelling before that point releases the reservation (exactly once); returns re-add stock as customer_return.
 *
 * CUSTOMER CANCELLATION POLICY: auto-approved while every fulfillment is pending/accepted; once any branch is
 * preparing/ready the request needs staff approval (orders.approve); after dispatch/handover → use a return.
 */
class OrderService
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly InventoryLedger $ledger,
        private readonly SlotService $slots,
        private readonly AccessControl $access,
        private readonly AuditLogger $audit,
    ) {}

    /** The steps that hand goods over (to a driver, a courier or the customer): refused while a cancellation request waits for a manager. */
    private const HANDOVER = [FS::Dispatched, FS::OutForDelivery, FS::Delivered, FS::PickedUp];

    /**
     * The permission a staff member needs, at the fulfillment's branch, to move a fulfillment to $to:
     * the order desk (orders.edit) accepts, prepares and readies it; the delivery steps need deliveries.edit; collecting a pickup is a pickup right;
     * cancelling a part or marking it returned (stock goes back on the shelf) is a manager's decision (orders.approve).
     */
    public static function permissionFor(FS $to): string
    {
        return match ($to) {
            FS::Dispatched, FS::OutForDelivery, FS::Delivered, FS::Failed => 'deliveries.edit',
            FS::Cancelled, FS::Returned => 'orders.approve',
            FS::PickupReady => 'pickup.edit',
            FS::PickedUp => 'pickup.approve',
            default => 'orders.edit',
        };
    }

    /**
     * Staff-driven fulfillment transition (authorized for the fulfillment's branch). A staff member (not the system) cannot mark a cash-on-delivery
     * order delivered before the cash is recorded: the delivery flow (driver, with proof and the collection) is the way, and it passes `system: true`
     * after it has recorded the collection.
     */
    public function transition(OrderFulfillment $fulfillment, FS $to, ?User $actor, ?string $reason = null, array $meta = [], bool $system = false, bool $moneySettled = false): OrderFulfillment
    {
        if (! $system && ! $this->access->allows($actor, self::permissionFor($to), $fulfillment->branch_id)) {
            throw DomainException::make('branch_forbidden', 403);
        }

        if (! $system && ! in_array($to, [FS::Cancelled, FS::Returned], true)) {
            app(DriverLed::class)->assertBranchMayAct($fulfillment, $actor); // a driver-led part is moved by its driver, not by the branch
        }

        return DB::transaction(function () use ($fulfillment, $to, $actor, $reason, $meta, $system, $moneySettled) {
            /** @var OrderFulfillment $f */
            $f = OrderFulfillment::whereKey($fulfillment->id)->lockForUpdate()->firstOrFail();
            $order = Order::whereKey($f->order_id)->lockForUpdate()->firstOrFail();
            $from = $f->status;
            if ($from === $to) {
                return $f;
            }
            if (! $from->canTransitionTo($to)) {
                throw DomainException::make('invalid_state_transition', 409, ['from' => __('status.'.$from->value)]);
            }
            if ($to !== FS::Cancelled && $order->payment_method === 'sadad' && ! $order->payment_status->isSettled()) {
                throw DomainException::make('order_awaiting_payment', 409);
            }
            if (in_array($to, self::HANDOVER, true)) {
                $this->assertHandoverAllowed($order);
            }
            // A replacement the customer was asked about and has not answered: the rest can be prepared, but this part cannot leave until they answer or the time is up.
            if (in_array($to, [FS::Ready, FS::PickupReady, FS::Dispatched, FS::OutForDelivery, FS::Delivered, FS::PickedUp], true) && app(SubstitutionService::class)->isWaiting($f->id)) {
                throw OpsError::make('substitution_pending', 409);
            }
            if ($to === FS::Delivered && ! $system && $order->payment_method === 'cod' && ! $order->payment_status->isSettled()) {
                throw DomainException::make('cod_collection_required', 409, ['amount' => Money::of($order->grand_total)->minus(Money::of($order->paid_total))->format()]);
            }
            if (in_array($to, [FS::Ready, FS::Dispatched, FS::OutForDelivery, FS::Delivered], true) && $f->type === 'pickup') {
                throw DomainException::make('invalid_state_transition', 409, ['from' => __('status.'.$from->value)]);
            }
            if ($to === FS::PickupReady && $f->type !== 'pickup') {
                throw DomainException::make('invalid_state_transition', 409, ['from' => __('status.'.$from->value)]);
            }

            if ($to === FS::Cancelled && $this->goodsAreOut($f)) {
                // A failed attempt: the goods are still with the driver or the courier. They are recorded back at the branch first (which puts them on the shelf again).
                throw OpsError::make('order_partly_handed_over', 409);
            }

            // Side-effects.
            if (in_array($to, [FS::Dispatched, FS::OutForDelivery], true) && ! $from->stockHandedOver()) {
                $this->consumeAll($f, $actor);
            }
            if ($to === FS::Delivered && ! $from->stockHandedOver()) {
                $this->consumeAll($f, $actor);
            }
            if (in_array($to, [FS::Cancelled, FS::Returned], true)) {
                // A parcel that is cancelled (the customer, staff, an unpaid-order expiry, an adjustment that emptied it, a delivery that failed for good) or comes
                // back (returned) gives its deal units back too, once: the deal rows are locked before any stock row, the same order checkout uses, so the two never
                // wait for each other. The units are released below, once the parcel itself says cancelled / returned.
                app(DealService::class)->lockForOrder($order->id);
            }
            if ($to === FS::Cancelled) {
                if ($from === FS::Failed) {
                    $this->restockReturn($f, $actor); // the failed attempt had taken the goods off the shelf and they are at the branch again
                }
                $this->releaseAll($f, $actor, $reason ?? 'cancelled');
                // The delivery that has not left the branch is cancelled with the parcel, so no driver is sent for goods that are no longer going anywhere.
                app(DeliveryService::class)->cancelForFulfillment($f, $actor, $reason ?? '');
            }
            if ($to === FS::Returned) {
                $this->restockReturn($f, $actor);
            }

            $timestamps = [
                FS::Accepted->value => 'accepted_at', FS::Ready->value => 'ready_at', FS::PickupReady->value => 'ready_at',
                FS::Dispatched->value => 'dispatched_at', FS::Delivered->value => 'delivered_at', FS::PickedUp->value => 'picked_up_at',
                FS::Cancelled->value => 'cancelled_at',
            ];
            $f->status = $to;
            if (isset($timestamps[$to->value]) && ! $f->{$timestamps[$to->value]}) {
                $f->{$timestamps[$to->value]} = StepTime::now(); // a driver's step sent late from his outbox: the time he pressed
            }
            if ($to === FS::Accepted && $actor) {
                $f->assigned_to = $f->assigned_to ?? $actor->id;
            }
            $f->save();
            if (in_array($to, [FS::Cancelled, FS::Returned], true)) {
                app(DealService::class)->release($order->id);
            }

            $this->history($order, $f, 'fulfillment', $from->value, $to->value, $actor, $reason, $meta);
            $this->audit->log('order.fulfillment_'.$to->value, $f, ['status' => $from->value], ['status' => $to->value], ['order' => $order->number, 'reason' => $reason], branchId: $f->branch_id, actor: $actor);
            $this->refreshOrderStatus($order, $actor);
            if ($to === FS::Cancelled && ! $moneySettled) {
                $this->settleCancelledParcel($f, $order, $actor, $reason ?? 'cancelled');
            }
            if ($to === FS::Cancelled && $reason === CodTrust::NO_SHOW) {
                app(CodTrust::class)->noShow($f, $actor); // a pickup never collected, for the COD trust rules
            }
            if ($to === FS::Returned && $from === FS::Failed) {
                // The customer never got it: the money follows as for a cancelled part. (A return after the delivery has its own refund flow.)
                $this->settleCancelledParcel($f, $order, $actor, $reason ?? 'returned_to_branch', 'order.returned_undelivered');
            }
            if ($to === FS::Ready && $f->type === 'delivery') {
                // Auto-dispatch branches hand the delivery to a driver as soon as it is ready; a failure never blocks the order.
                DB::afterCommit(fn () => rescue(fn () => app(DispatchService::class)->onFulfillmentReady($f->fresh()), report: true));
            }

            return $f;
        });
    }

    /**
     * While a customer's cancellation request waits for a manager, no goods may leave the branch (dispatch, out for delivery, delivery, pickup hand-over):
     * once they are out the request could never be honoured. Preparing and readying stay allowed. 409 `cancellation_pending`.
     */
    public function assertHandoverAllowed(Order $order): void
    {
        if ($order->cancellations()->where('status', 'requested')->exists()) {
            throw OpsError::make('cancellation_pending', 409);
        }
    }

    /**
     * True when goods of the order already left the branch: a part dispatched, out for delivery, delivered or collected, or a pickup part handed
     * over in part (the part stays `pickup_ready` until everything is collected). A part whose delivery failed counts until its goods are back
     * (see goodsAreOut). Cancelled parts do not count.
     */
    public function partlyHandedOver(Order $order): bool
    {
        if (OrderFulfillment::where('order_id', $order->id)->where('status', FS::Failed->value)->get()->contains(fn (OrderFulfillment $f) => $this->goodsAreOut($f))) {
            return true;
        }

        return OrderFulfillment::where('order_id', $order->id)->where('status', '!=', FS::Cancelled->value)->where(function ($q) {
            $q->whereIn('status', [FS::Dispatched->value, FS::OutForDelivery->value, FS::Delivered->value, FS::PickedUp->value])
                ->orWhere(fn ($p) => $p->where('status', FS::PickupReady->value)->whereHas('items', fn ($i) => $i->where('quantity_handed_over', '>', 0)));
        })->exists();
    }

    /**
     * A part whose delivery failed and whose goods are still with the driver or the courier. False once the job was given out again from the branch
     * (a rescheduled delivery that waits for a driver, or has one who has not collected it) or has no delivery under way.
     */
    public function goodsAreOut(OrderFulfillment $f): bool
    {
        return $f->status === FS::Failed && in_array($f->deliveries()->latest('created_at')->first()?->status,
            [DeliveryStatus::PickedUp, DeliveryStatus::OutForDelivery, DeliveryStatus::Failed, DeliveryStatus::Rescheduled, DeliveryStatus::Returning], true);
    }

    /**
     * Move a DELIVERY fulfillment forward to $target, passing through intermediate states
     * (pending → accepted → preparing → ready → dispatched → out_for_delivery → delivered). Used by drivers and couriers.
     */
    public function advanceTo(OrderFulfillment $f, FS $target, ?User $actor, ?string $reason = null): OrderFulfillment
    {
        $path = [FS::Accepted, FS::Preparing, FS::Ready, FS::Dispatched, FS::OutForDelivery, FS::Delivered];
        $targetIndex = array_search($target, $path, true);
        foreach ($path as $i => $step) {
            if ($targetIndex === false || $i > $targetIndex) {
                break;
            }
            $f = $f->fresh();
            if ($f->status === $step || ($i < $targetIndex && array_search($f->status, $path, true) > $i)) {
                continue;
            }
            if ($f->status->canTransitionTo($step)) {
                $f = $this->transition($f, $step, $actor, $step === $target ? $reason : null, system: true);
            }
        }

        return $f->fresh();
    }

    /** Recompute the parent status from its fulfillments (cancellation_requested is sticky until decided). */
    public function refreshOrderStatus(Order $order, ?User $actor = null, ?string $reason = null): Order
    {
        $order->load('fulfillments');
        $from = $order->status;
        $to = $this->derive($order);
        if ($from === OS::CancellationRequested && ! in_array($to, [OS::Cancelled, OS::PartiallyCancelled], true)
            && $order->cancellations()->where('status', 'requested')->exists()) {
            return $order;
        }
        if ($from !== $to) {
            $order->status = $to;
            if ($to === OS::Completed && ! $order->completed_at) {
                $order->completed_at = StepTime::now();
            }
            if ($to === OS::Cancelled && ! $order->cancelled_at) {
                $order->cancelled_at = now();
            }
            if ($to === OS::Confirmed && ! $order->confirmed_at) {
                $order->confirmed_at = now();
            }
            $order->save();
            $this->history($order, null, 'order', $from->value, $to->value, $actor, $reason);
            // The customer's apps hear about the new status from the Order model itself (OrderRealtime), after the commit.
            DB::afterCommit(fn () => event(new OrderStatusChanged($order->id, $from->value, $to->value)));
        }

        return $order;
    }

    public function derive(Order $order): OS
    {
        $statuses = $order->fulfillments->map(fn ($f) => $f->status);
        $active = $statuses->reject(fn (FS $s) => $s === FS::Cancelled);
        $anyCancelled = $statuses->contains(FS::Cancelled);
        $done = fn (FS $s) => in_array($s, [FS::Delivered, FS::PickedUp], true);

        return match (true) {
            $active->isEmpty() => OS::Cancelled,
            $active->every(fn (FS $s) => $s === FS::Returned) => OS::Returned,
            $active->every(fn (FS $s) => $done($s) || $s === FS::Returned) => $anyCancelled ? OS::PartiallyCancelled : OS::Completed,
            $active->contains($done) => OS::PartiallyFulfilled,
            $active->contains(fn (FS $s) => in_array($s, [FS::Dispatched, FS::OutForDelivery, FS::Failed], true)) => OS::OutForDelivery,
            $active->every(fn (FS $s) => $s === FS::PickupReady) => OS::ReadyForPickup,
            $active->contains(fn (FS $s) => in_array($s, [FS::Accepted, FS::Preparing, FS::Ready, FS::PickupReady], true)) => OS::Processing,
            $order->payment_method === 'sadad' && ! $order->payment_status->isSettled() => OS::PendingPayment,
            default => OS::Confirmed,
        };
    }

    /** @return array{status: string, cancellation?: OrderCancellation} */
    public function requestCancellation(Order $order, User $customer, string $reasonCode, ?string $reason = null): array
    {
        if ($order->user_id !== $customer->id) {
            throw DomainException::make('not_found', 404);
        }

        // One transaction under the order's row lock: a double tap (or two devices) must never create two requests.
        return DB::transaction(function () use ($order, $customer, $reasonCode, $reason) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->load('fulfillments');
            $statuses = $order->fulfillments->reject(fn ($f) => $f->status === FS::Cancelled)->map(fn ($f) => $f->status);
            if ($statuses->isEmpty() || $statuses->contains(fn (FS $s) => $s->stockHandedOver() || $s->isTerminal()) || $this->partlyHandedOver($order)) {
                throw DomainException::make('order_not_cancellable', 409);
            }
            if ($order->cancellations()->where('status', 'requested')->exists()) {
                throw DomainException::make('cancellation_pending', 409);
            }
            $auto = $statuses->every(fn (FS $s) => in_array($s, [FS::Pending, FS::Accepted], true));
            $request = OrderCancellation::create(['order_id' => $order->id, 'requested_by' => $customer->id, 'requested_by_type' => 'customer',
                'reason_code' => $reasonCode, 'reason' => $reason, 'status' => $auto ? 'approved' : 'requested', 'decided_at' => $auto ? now() : null]);
            if ($auto) {
                $this->cancelOrder($order, null, $reasonCode, $reason, system: true);

                return ['status' => 'approved', 'cancellation' => $request];
            }
            $from = $order->status;
            $order->update(['status' => OS::CancellationRequested]);
            $this->history($order, null, 'order', $from->value, OS::CancellationRequested->value, $customer, $reasonCode);

            return ['status' => 'requested', 'cancellation' => $request];
        });
    }

    public function decideCancellation(OrderCancellation $request, User $staff, bool $approve, ?string $note = null): void
    {
        $order = $request->order()->with('fulfillments')->first();
        foreach ($order->fulfillments as $f) {
            if (! $this->access->allows($staff, 'orders.approve', $f->branch_id)) {
                throw DomainException::make('branch_forbidden', 403);
            }
        }
        DB::transaction(function () use ($request, $order, $staff, $approve, $note) {
            // Two staff members deciding the same request at once: the second one must see it already decided.
            $request = OrderCancellation::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'requested') {
                throw DomainException::make('invalid_state_transition', 409, ['from' => $request->status]);
            }
            if ($approve && $this->partlyHandedOver($order)) {
                // Goods already left: the request stays open (the manager can decline it, or cancel the parts still at the branch one by one).
                throw OpsError::make('order_partly_handed_over', 409);
            }
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $staff->id, 'decided_at' => now(), 'decision_note' => $note]);
            if ($approve) {
                $this->cancelOrder($order, $staff, $request->reason_code, $note);
            } else {
                $this->refreshOrderStatus($order->fresh(), $staff, 'cancellation_rejected');
            }
            $this->audit->log('order.cancellation_'.($approve ? 'approved' : 'rejected'), $order, [], ['note' => $note], actor: $staff);
        });
    }

    /**
     * Cancel every not-yet-handed-over fulfillment: releases stock & slots once, voids/refunds payment,
     * reverses loyalty and promotion usage. Never deletes history.
     */
    public function cancelOrder(Order $order, ?User $actor, string $reasonCode, ?string $reason = null, bool $system = false): Order
    {
        DB::transaction(function () use ($order, $actor, $reasonCode, $reason, $system) {
            // The same lock order as transition(): the parcels first (by id), then the order. A tap on one parcel and a whole-order cancel
            // can then never each hold what the other one is waiting for (a deadlock the database would answer by killing one of them).
            OrderFulfillment::where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get(['id']);
            $order = Order::whereKey($order->id)->lockForUpdate()->with('fulfillments')->firstOrFail();
            if ($this->partlyHandedOver($order)) {
                throw OpsError::make('order_partly_handed_over', 409);
            }
            foreach ($order->fulfillments as $f) {
                if ($f->status->canTransitionTo(FS::Cancelled)) {
                    $this->transition($f, FS::Cancelled, $actor, $reasonCode, ['reason' => $reason], system: $system || $actor === null, moneySettled: true);
                }
            }
            $order->refresh();
            $this->finishOrderCancellation($order, $actor, $reasonCode, $reason);
        });

        return $order->fresh(['fulfillments']);
    }

    /** What the cancellation of a whole order does once its parts are cancelled: the payment is voided or refunded, loyalty and coupon use are reversed. */
    private function finishOrderCancellation(Order $order, ?User $actor, string $reasonCode, ?string $reason, string $auditEvent = 'order.cancelled'): void
    {
        app(PaymentService::class)->onOrderCancelled($order, $actor, $reasonCode);
        if ($order->user) {
            app(LoyaltyService::class)->reverseForOrder($order->user, $order->id, 'Order cancelled');
        }
        app(PromotionEngine::class)->reverseUsage($order->id);
        $this->audit->log($auditEvent, $order, [], ['reason_code' => $reasonCode, 'reason' => $reason], actor: $actor);
    }

    /**
     * One part of the order was cancelled on its own (a manager, in the dashboard or the staff API), or came back to the branch without ever reaching
     * the customer. The money follows: when no other part is still to come or was received, the whole order is cancelled and ends like cancelOrder(); otherwise PaymentService::parcelCancelled() takes that part's share off what is owed
     * (cash on delivery) or asks finance to refund it (already paid), never more than the part's share.
     */
    private function settleCancelledParcel(OrderFulfillment $f, Order $order, ?User $actor, string $reason, string $auditEvent = 'order.cancelled'): void
    {
        $order = Order::findOrFail($order->id);
        $live = OrderFulfillment::where('order_id', $order->id)->where('status', '!=', FS::Cancelled->value)->get();
        $neverReceived = fn (OrderFulfillment $p) => $p->status === FS::Returned && $p->delivered_at === null && $p->picked_up_at === null;
        if ($live->every($neverReceived)) {
            $this->finishOrderCancellation($order, $actor, $reason, null, $auditEvent);

            return;
        }
        app(PaymentService::class)->parcelCancelled($order, $f, $live, $actor, $reason);
    }

    public function addNote(Order $order, User $staff, string $body, ?string $fulfillmentId = null, bool $internal = true): OrderNote
    {
        $branchIds = $order->branchIds();
        if (! collect($branchIds)->contains(fn ($b) => $this->access->allows($staff, 'orders.view', $b))) {
            throw DomainException::make('branch_forbidden', 403);
        }

        return OrderNote::create(['order_id' => $order->id, 'order_fulfillment_id' => $fulfillmentId, 'author_id' => $staff->id, 'body' => $body, 'is_internal' => $internal]);
    }

    /** Append an immutable status-history entry (order, fulfillment or payment timeline). */
    public function history(Order $order, ?OrderFulfillment $f, string $kind, ?string $from, string $to, ?User $actor, ?string $reason = null, array $meta = [], bool $visible = true): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id, 'order_fulfillment_id' => $f?->id, 'kind' => $kind, 'from_status' => $from, 'to_status' => $to,
            'actor_id' => $actor?->id, 'actor_type' => $actor ? $actor->type->value : 'system', 'reason' => $reason,
            'metadata' => $meta ?: null, 'is_customer_visible' => $visible, 'created_at' => StepTime::now(),
        ]);
    }

    private function consumeAll(OrderFulfillment $f, ?User $actor): void
    {
        foreach (OrderItem::where('order_fulfillment_id', $f->id)->get() as $item) {
            if ($r = $this->reservations->forReference('order_item', $item->id)) {
                // The whole fulfillment leaves the branch: consume what is still reserved for this line.
                $this->reservations->consume($r, null, MovementType::SaleDeduction, $actor?->id, 'order', $f->order_id);
            }
            $item->update(['quantity_handed_over' => $item->activeQuantity()]);
        }
    }

    private function releaseAll(OrderFulfillment $f, ?User $actor, string $reason): void
    {
        foreach (OrderItem::where('order_fulfillment_id', $f->id)->get() as $item) {
            if ($r = $this->reservations->forReference('order_item', $item->id)) {
                $this->reservations->release($r, $reason, actorId: $actor?->id);
            }
            $item->update(['quantity_cancelled' => $item->quantity - $item->quantity_handed_over]);
        }
        $this->slots->release($f->delivery_slot_id, $f->slot_date?->toDateString());
        $f->pickup?->update(['status' => 'cancelled']);
    }

    private function restockReturn(OrderFulfillment $f, ?User $actor): void
    {
        foreach (OrderItem::where('order_fulfillment_id', $f->id)->get() as $item) {
            $qty = $item->quantity_handed_over - $item->quantity_returned;
            if ($qty > 0 && $item->product_variant_id) {
                $this->ledger->apply($f->branch_id, $item->product_variant_id, MovementType::CustomerReturn, $qty, 0, 'order', $f->order_id, 'Fulfillment returned', $actor?->id);
                $item->update(['quantity_returned' => $item->quantity_returned + $qty]);
            }
        }
    }
}

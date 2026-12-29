<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Checkout\Support\Assembly;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Models\PickupReservation;
use App\Domain\Fulfillment\Services\AssemblyFacts;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Fulfillment\Services\DeliveryStepReplay;
use App\Domain\Fulfillment\Services\DriverGps;
use App\Domain\Fulfillment\Services\PickupService;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Identity\Services\FreshTwoFactor;
use App\Domain\Orders\Enums\FulfillmentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderCancellation;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Orders\Services\OrderPresenter;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Orders\Support\ParcelAccess;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\CodSplit;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Payments\Services\RefundService;
use App\Domain\Wallet\Services\WalletRefunds;
use App\Http\Controllers\Api\V1\ApiController;
use App\Support\AlternatePhone;
use App\Support\BluePlate;
use App\Support\BoundedPage;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff order operations. Orders are visible to staff of ANY branch that fulfills part of them; every mutation is
 * authorized for the specific fulfillment's branch inside the domain services.
 *
 * @tags Admin · Orders
 */
class OrderOpsController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $scope = $this->scope('orders.view', $request->query('branch_id'));
        $parcels = ParcelAccess::scope($this->user());
        // The parcels listed with each order are the viewer's own: an order split with another branch does not show that branch's parcel.
        $q = Order::query()->with(['fulfillments' => fn ($f) => $parcels->apply($f->getQuery(), 'branch_id'), 'fulfillments.branch:id,code'])
            ->when(! $scope->all, fn ($q) => $q->whereIn('id', $scope->apply(OrderFulfillment::query()->select('order_id')->getQuery(), 'branch_id')))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('payment_status'), fn ($q, $s) => $q->where('payment_status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'ilike', "%{$s}%")->orWhere('customer_phone', 'like', "%{$s}%")->orWhere('customer_name', 'ilike', "%{$s}%")))
            ->orderByDesc('placed_at');

        return response()->json(BoundedPage::paginate($q, $this->perPage($request)));
    }

    public function show(Order $order, OrderPresenter $presenter): JsonResponse
    {
        $this->assertCanSee($order);
        // A branch-limited member reads their own branches' parcels of a split order, never another branch's (ParcelAccess).
        $scope = ParcelAccess::scope($this->user());
        $order->loadMissing(['notes.author:id,name', 'history']);
        ParcelAccess::narrow($order, $scope);

        // The customer's second number (for the driver) is shown to staff only, never by the presenter the customer's own app uses.
        return response()->json(['data' => ParcelAccess::detail($presenter->detail($order), $scope) + ['alternate_phone' => AlternatePhone::visible($order->alternate_phone)] + [
            'internal_notes' => $order->notes->sortByDesc('created_at')->values(),
            'history' => $order->history->values(),
            'payments' => Payment::where('order_id', $order->id)->with('refunds', 'collections')->get(),
            'cancellations' => $order->cancellations()->get(),
        ]]);
    }

    public function transition(Request $request, OrderFulfillment $fulfillment, OrderService $orders): JsonResponse
    {
        $data = $request->validate(['status' => 'required|in:accepted,preparing,ready,dispatched,out_for_delivery,delivered,cancelled,returned', 'reason' => 'nullable|string|max:500']);
        $f = $orders->transition($fulfillment, FulfillmentStatus::from($data['status']), $this->user(), $data['reason'] ?? null);

        return response()->json(['data' => ['id' => $f->id, 'status' => $f->status->value, 'order_status' => $f->order->fresh()->status->value]]);
    }

    public function decideCancellation(Request $request, OrderCancellation $cancellation, OrderService $orders): JsonResponse
    {
        $data = $request->validate(['approve' => 'required|boolean', 'note' => 'nullable|string|max:500']);
        $orders->decideCancellation($cancellation, $this->user(), (bool) $data['approve'], $data['note'] ?? null);

        return response()->json(['data' => $cancellation->fresh()]);
    }

    public function cancel(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate(['reason_code' => 'required|string|max:48', 'reason' => 'required|string|max:500']);
        foreach ($order->fulfillments as $f) {
            $this->authorizeBranch('orders.approve', $f->branch_id);
        }

        return response()->json(['data' => ['status' => $orders->cancelOrder($order, $this->user(), $data['reason_code'], $data['reason'])->status->value]]);
    }

    public function note(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate(['body' => 'required|string|max:2000', 'fulfillment_id' => ['nullable', 'uuid', Rule::exists('order_fulfillments', 'id')->where('order_id', $order->id)]]);

        return response()->json(['data' => $orders->addNote($order, $this->user(), $data['body'], $data['fulfillment_id'] ?? null)], 201);
    }

    public function pickupReady(OrderFulfillment $fulfillment, PickupService $pickup): JsonResponse
    {
        $r = $pickup->markReady($fulfillment, $this->user());

        return response()->json(['data' => ['status' => $r->status, 'token_expires_at' => $r->token_expires_at?->toIso8601String()]]);
    }

    public function pickupVerify(Request $request, PickupService $pickup): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:200', 'branch_id' => 'required|uuid']);
        $res = $pickup->verify($data['code'], $this->user(), $data['branch_id']);
        $f = $res['fulfillment'];

        return response()->json(['data' => [
            'result' => $res['result'],
            'reservation_id' => $res['reservation']?->id,
            'order' => $f ? ['number' => $f->order->number, 'customer_name' => $f->order->customer_name, 'payment_method' => $f->order->payment_method,
                'payment_status' => $f->order->payment_status->value, 'amount_due' => Money::of($f->order->grand_total)->minus(Money::of($f->order->paid_total))->jsonSerialize()] : null,
            'items' => $f ? $f->items->where('quantity', '>', 0)->map(fn ($i) => ['id' => $i->id, 'name' => $i->name(), 'variant' => $i->variantName(), 'sku' => $i->sku,
                'quantity' => $i->activeQuantity(), 'handed_over' => $i->quantity_handed_over, 'assembly_ordered' => Assembly::placedFee($i) !== null]) : [],
        ]], $res['result'] === 'success' ? 200 : 422);
    }

    public function pickupHandover(Request $request, PickupReservation $reservation, PickupService $pickup): JsonResponse
    {
        $data = $request->validate(['items' => 'nullable|array', 'items.*' => 'integer|min:0', 'collector_name' => 'nullable|string|max:120',
            'alternate_collector' => 'boolean', 'collection' => 'nullable|array', 'collection.tender' => 'required_with:collection|in:cash,card_terminal',
            'collection.amount' => 'required_with:collection|numeric|min:0', 'collection.receipt_reference' => 'nullable|string|max:120']);
        $r = $pickup->handover($reservation, $this->user(), $data['items'] ?? [], $data['collector_name'] ?? null, (bool) ($data['alternate_collector'] ?? false), $data['collection'] ?? null);

        return response()->json(['data' => ['status' => $r->status]]);
    }

    public function createDelivery(Request $request, OrderFulfillment $fulfillment, DeliveryService $deliveries): JsonResponse
    {
        $data = $request->validate(['mode' => 'required|in:internal,provider', 'provider_id' => 'required_if:mode,provider|nullable|uuid|exists:delivery_providers,id',
            'scheduled_for' => 'nullable|date', 'driver_id' => 'nullable|uuid|exists:users,id']);
        $d = $deliveries->create($fulfillment, $this->user(), $data['mode'], $data['provider_id'] ?? null, $data['scheduled_for'] ?? null);
        if (! empty($data['driver_id'])) {
            $d = $deliveries->assignDriver($d, User::findOrFail($data['driver_id']), $this->user());
        }

        return response()->json(['data' => $d], 201);
    }

    public function deliveryAction(Request $request, Delivery $delivery, string $action, DeliveryService $svc, DeliveryStepReplay $replay): JsonResponse
    {
        // The steps the driver app may send later from its outbox: safe to send again (Idempotency-Key) and recorded at the time he pressed (acted_at).
        if (in_array($action, DeliveryStepReplay::ACTIONS, true)) {
            return $replay->run($request, $this->user(), $delivery, $action, $this->idempotencyKey($request, required: false),
                fn () => $this->deliveryStep($request, $delivery, $action, $svc));
        }

        return response()->json(['data' => $this->deliveryStep($request, $delivery, $action, $svc)]);
    }

    private function deliveryStep(Request $request, Delivery $delivery, string $action, DeliveryService $svc): Delivery
    {
        $u = $this->user();

        return match ($action) {
            'assign' => $svc->assignDriver($delivery, User::findOrFail($request->validate(['driver_id' => 'required|uuid'])['driver_id']), $u),
            'accept' => $svc->accept($delivery, $u),
            'pickup' => $svc->pickUp($delivery, $u),
            'out-for-delivery' => $svc->outForDelivery($delivery, $u, $request->float('latitude') ?: null, $request->float('longitude') ?: null),
            'deliver' => $svc->deliver($delivery, $u, $request->input('recipient_name'), $request->file('proof'), $request->input('proof_type', 'photo'),
                $request->has('cod') ? $request->validate(['cod.tender' => 'required|in:cash,card_terminal', 'cod.amount' => 'required|numeric|min:0', 'cod.receipt_reference' => 'nullable|string'])['cod'] : null,
                DriverGps::from($request), $request->boolean('answers_assembly')),
            // The driver's "could not deliver": a reason, a note (required for other / damaged), an optional photo and position (DriverGps::failure).
            'fail' => $svc->fail($delivery, $u, ...DriverGps::failure($request)),
            // Either onto a delivery slot (capacity-safe) or, for branches without slots, to a free time (Qatar time unless an offset is given).
            'reschedule' => $request->filled('slot_id')
                ? $svc->rescheduleToSlot($delivery, $u, ...array_values($request->validate(['slot_id' => 'required|uuid', 'date' => 'required|date_format:Y-m-d|after_or_equal:'.BusinessTime::now()->toDateString()])))
                : $svc->reschedule($delivery, $u, $request->validate(['scheduled_for' => ['required', 'date', fn ($a, $v, $fail) => BusinessTime::toUtc((string) $v)->isFuture() ?: $fail(__('validation.after', ['attribute' => $a, 'date' => 'now']))]])['scheduled_for']),
            // The driver's answer for the paid assembly of this parcel: done, or not done with a reason (docs/guides/DELIVERY_FOLLOW_UPS.md).
            'assembly' => $this->assembly($request, $delivery, $svc),
            'return' => $svc->returnToBranch($delivery, $u),
            'cancel' => $svc->cancel($delivery, $u, $request->validate(['reason' => 'required|string|max:500'])['reason']),
            'retry-booking' => $svc->book($delivery),
            default => abort(404),
        };
    }

    private function assembly(Request $request, Delivery $delivery, DeliveryService $svc): Delivery
    {
        $d = $request->validate([
            'status' => 'required|in:done,not_done',
            'reason' => ['nullable', 'string', Rule::in(AssemblyFacts::REASONS), 'required_if:status,not_done'],
            'note' => 'nullable|string|max:300|required_if:reason,other',
            'photo' => 'nullable|file|mimetypes:image/jpeg,image/png,image/webp|max:8192',
        ]);

        return $svc->answerAssembly($delivery, $this->user(), $d['status'], $d['reason'] ?? null, $d['note'] ?? null, $request->file('photo'));
    }

    /** Driver's own task list (mobile). */
    public function myDeliveries(Request $request): JsonResponse
    {
        $rows = Delivery::with(['fulfillment.order:id,number,customer_name,customer_phone,alternate_phone,address_snapshot,payment_method,payment_status,grand_total', 'fulfillment.branch:id,name_en,name_ar'])
            ->where('driver_id', $this->user()->id)->whereNotIn('status', ['delivered', 'returned', 'cancelled'])
            ->orderBy('scheduled_for')->get();
        // Orders hide the second number from raw dumps; the assigned driver is exactly who may see it (and nobody does while the dashboard switch is off).
        $enabled = AlternatePhone::enabled();
        $rows->each(function (Delivery $d) use ($enabled) {
            $order = $d->fulfillment?->order;
            $order?->makeVisible('alternate_phone');
            if (! $enabled) {
                $order?->setAttribute('alternate_phone', null);
            }
            // The blue plate as one line for the driver (in memory only, nothing is saved): docs/api/BLUE_PLATE.md.
            $order?->setAttribute('address_snapshot', BluePlate::withPlate($order->address_snapshot));
        });

        return response()->json(['data' => $rows]);
    }

    public function collect(Request $request, Payment $payment, PaymentService $payments): JsonResponse
    {
        $data = $request->validate(['fulfillment_id' => 'required|uuid', 'tender' => 'required|in:cash,card_terminal', 'amount' => 'required|numeric|min:0',
            'receipt_reference' => 'nullable|string|max:120']);
        $f = OrderFulfillment::where('order_id', $payment->order_id)->findOrFail($data['fulfillment_id']);
        $collection = $payments->recordCollection($payment, $f, $this->user(), $data['tender'], (string) $data['amount'], $data['receipt_reference'] ?? null);
        CodSplit::refresh(Order::findOrFail($payment->order_id)); // what is left for the drivers still on the road

        return response()->json(['data' => $collection], 201);
    }

    public function requestRefund(Request $request, Payment $payment, RefundService $refunds): JsonResponse
    {
        $data = $request->validate(['amount' => 'required|numeric|min:0.01', 'reason_code' => 'required|string|max:48', 'reason' => 'nullable|string|max:1000',
            'method' => 'nullable|in:'.implode(',', WalletRefunds::staffMethods())]); // `wallet`: to the customer's wallet, instant once approved
        $key = $this->idempotencyKey($request, required: false);

        return response()->json(['data' => $refunds->request($payment, Money::of((string) $data['amount']), $data['reason_code'], $data['reason'] ?? null, $this->user(), $key, $data['method'] ?? 'original')], 201);
    }

    public function refundAction(Request $request, Refund $refund, string $action, RefundService $refunds): JsonResponse
    {
        $r = match ($action) {
            'approve' => $this->approveRefund($request, $refund, $refunds),
            'reject' => $refunds->reject($refund, $this->user(), $request->validate(['note' => 'required|string|max:500'])['note']),
            'processed' => $refunds->markProcessed($refund, $this->user(), $request->validate(['reference' => 'required|string|max:128'])['reference']),
            default => abort(404),
        };

        return response()->json(['data' => $r]);
    }

    /** Approving your own request needs a written reason and a fresh two-factor code in the request (the staff API has no browser session). */
    private function approveRefund(Request $request, Refund $refund, RefundService $refunds): Refund
    {
        $user = $this->user();
        if ($refund->requested_by !== $user->id) {
            return $refunds->approve($refund, $user);
        }
        $data = $request->validate(['reason' => 'nullable|string|max:500', 'two_factor_code' => 'nullable|string|max:32']);
        $fresh = isset($data['two_factor_code']) && app(FreshTwoFactor::class)->verifyCode($user, $data['two_factor_code']);

        return $refunds->approve($refund, $user, $data['reason'] ?? null, $fresh);
    }

    private function assertCanSee(Order $order): void
    {
        $ok = collect($order->branchIds())->contains(fn ($b) => app(AccessControl::class)->allows($this->user(), 'orders.view', $b));
        abort_unless($ok, 403);
    }
}

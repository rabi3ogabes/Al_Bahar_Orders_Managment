<?php

namespace App\Domain\Payments\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Payments\Models\FawranTransfer;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The payment picture of one order for the team (staff API and dashboard): who pays how much and how, and the two staff actions with whether they
 * are allowed and why not (docs/api/FAWRAN.md, "Staff payment actions on the order"); and the list of orders waiting for a Fawran payment.
 */
final class OrderPaymentPresenter
{
    /** Waiting for a Fawran payment: not yet prepared, or switched to Fawran by staff while being prepared or on its way. */
    public const AWAITING_STATUSES = [OrderStatus::PendingPayment, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyForPickup, OrderStatus::OutForDelivery];

    public function __construct(private readonly FawranService $fawran, private readonly StaffPaymentChange $change) {}

    /** @return array<string, mixed> */
    public function detail(Order $order): array
    {
        $order->loadMissing('fulfillments');
        $branch = Branch::find($order->fulfillments->sortBy('number')->first()?->branch_id);
        $waiting = FawranTransfer::where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->value('id');
        $confirm = $this->confirmProblem($order, $waiting);

        return [
            'order' => ['id' => $order->id, 'number' => $order->number, 'status' => $order->status->value, 'status_label' => __('status.'.$order->status->value),
                'payment_status' => $order->payment_status->value, 'payment_method' => $order->payment_method,
                'payment_method_label' => __('status.'.$order->payment_method), 'fulfillment_type' => $order->fulfillment_type,
                'customer_name' => $order->customer_name, 'customer_phone' => $order->customer_phone,
                'branch' => $branch === null ? null : ['id' => $branch->id, 'code' => $branch->code, 'name' => $branch->localized('name')]],
            'amount_due' => $this->due($order)->jsonSerialize(),
            'paid_total' => Money::of((string) ($order->paid_total ?? '0'), $order->currency)->jsonSerialize(),
            'fawran' => [
                'confirm' => ['allowed' => $confirm === null, 'reason' => $confirm, 'reason_label' => $confirm !== null ? __('payment_change.reason.'.$confirm) : null],
                'waiting_transfer_id' => $waiting,
                'pay_to' => $order->payment_method === FawranService::METHOD ? $this->fawran->payTo() : null,
            ],
            'change_to' => array_map(fn (array $o) => $o + ['label' => __('status.'.$o['method']),
                'reason_label' => $o['reason'] !== null ? __('payment_change.reason.'.$o['reason']) : null], $this->change->options($order)),
        ];
    }

    /** Why staff cannot confirm a Fawran payment on this order now, or null. */
    public function confirmProblem(Order $order, ?string $waitingTransfer = null): ?string
    {
        return match (true) {
            $order->payment_method !== FawranService::METHOD => 'not_fawran',
            $order->payment_status->isSettled() => 'already_paid',
            ! $this->fawran->awaitsPayment($order) => 'order_closed',
            ($waitingTransfer ?? FawranTransfer::where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->value('id')) !== null => 'fawran_report_waiting',
            default => null,
        };
    }

    /** The orders waiting for a Fawran payment with no report waiting to be checked, in the person's branches (the oldest first). */
    public function awaitingQuery(User $user, ?string $branchId = null): Builder
    {
        $scope = $this->fawran->scope($user)->narrow($branchId);

        return Order::query()->where('payment_method', FawranService::METHOD)
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, self::AWAITING_STATUSES))
            ->whereNotIn('payment_status', ['paid', 'partially_refunded', 'refunded'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fawran_transfers')->whereColumn('fawran_transfers.order_id', 'orders.id')
                ->where('fawran_transfers.status', FawranTransfer::SUBMITTED))
            // The order's payment belongs to the branch of its first part (as for the transfers the customer reports), so a split order shows once,
            // to the branch that can confirm it.
            ->when(! $scope->all, fn ($q) => $q->whereIn('id', $scope->apply(OrderFulfillment::query()->select('order_id')
                ->whereRaw('order_fulfillments.number = (select min(f2.number) from order_fulfillments f2 where f2.order_id = order_fulfillments.order_id)')
                ->getQuery(), 'branch_id')))
            ->orderBy('created_at')->orderBy('id');
    }

    /**
     * @param  Collection<int, Order>  $orders  loaded with fulfillments
     * @return list<array<string, mixed>>
     */
    public function awaitingRows(Collection $orders): array
    {
        $branches = Branch::whereIn('id', $orders->flatMap(fn (Order $o) => $o->fulfillments->pluck('branch_id'))->unique())->get()->keyBy('id');
        $rejections = FawranTransfer::whereIn('order_id', $orders->pluck('id'))->where('status', FawranTransfer::REJECTED)
            ->orderByDesc('reviewed_at')->get()->unique('order_id')->keyBy('order_id');

        return $orders->map(function (Order $o) use ($branches, $rejections) {
            $b = $branches->get($o->fulfillments->sortBy('number')->first()?->branch_id);
            $r = $rejections->get($o->id);

            return [
                'id' => $o->id, 'number' => $o->number, 'status' => $o->status->value, 'status_label' => __('status.'.$o->status->value),
                'payment_status' => $o->payment_status->value, 'fulfillment_type' => $o->fulfillment_type,
                'customer_name' => $o->customer_name, 'customer_phone' => $o->customer_phone,
                'branch' => $b === null ? null : ['id' => $b->id, 'code' => $b->code, 'name' => $b->localized('name')],
                'amount_due' => $this->due($o)->jsonSerialize(),
                'placed_at' => BusinessTime::iso($o->created_at),
                'payment_due_at' => BusinessTime::iso($o->payment_due_at),
                'waiting_minutes' => (int) max(0, $o->created_at?->diffInMinutes(now()) ?? 0),
                'last_rejection' => $r === null ? null : ['reason' => $r->reject_reason, 'reason_label' => __('fawran.reason.'.$r->reject_reason),
                    'at' => BusinessTime::iso($r->reviewed_at)],
            ];
        })->values()->all();
    }

    private function due(Order $order): Money
    {
        return Money::of($order->grand_total, $order->currency)->minus(Money::of((string) ($order->paid_total ?? '0'), $order->currency))->max(Money::zero($order->currency));
    }
}

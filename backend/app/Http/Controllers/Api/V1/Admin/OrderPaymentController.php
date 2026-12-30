<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Payments\Services\OrderPaymentPresenter;
use App\Domain\Payments\Services\StaffPaymentChange;
use App\Http\Controllers\Api\V1\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The team's payment actions on an order (docs/api/FAWRAN.md, "Staff payment actions on the order"): the payment picture, confirming a Fawran
 * payment after checking the bank account, changing the way of paying (Fawran ↔ cash), and the orders waiting for a Fawran payment. Permission
 * `payments.verify_transfer`, scoped to the person's branches (admins see all): an order outside the scope is "not found".
 */
class OrderPaymentController extends ApiController
{
    public function __construct(private readonly FawranService $fawran, private readonly OrderPaymentPresenter $presenter) {}

    public function awaiting(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => 'nullable|uuid']);
        $page = $this->presenter->awaitingQuery($this->user(), $data['branch_id'] ?? null)->with('fulfillments:id,order_id,branch_id,number')
            ->paginate($this->perPage($request, 50));

        /** @var Collection<int, Order> $orders */
        $orders = $page->getCollection();

        return response()->json(['data' => $this->presenter->awaitingRows($orders),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]])
            ->header('Cache-Control', 'no-store');
    }

    public function show(string $order): JsonResponse
    {
        return response()->json(['data' => $this->presenter->detail($this->find($order))])->header('Cache-Control', 'no-store');
    }

    public function confirmFawran(Request $request, string $order): JsonResponse
    {
        $o = $this->find($order);
        $data = $request->validate([
            'received_amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'confirm_checked_bank' => 'accepted',
            'note' => 'nullable|string|max:500',
            'bank_reference' => 'nullable|string|max:64',
            'sender_name' => 'nullable|string|max:120',
        ], ['confirm_checked_bank.accepted' => __('fawran.confirm_required')],
            ['received_amount' => __('fawran.field.received_amount'), 'note' => __('fawran.field.note')]);
        $this->fawran->confirmOnOrder($o, $this->user(), (string) $data['received_amount'],
            ['bank_reference' => $data['bank_reference'] ?? null, 'sender_name' => $data['sender_name'] ?? null, 'sent_at' => CarbonImmutable::now()],
            $data['note'] ?? null);

        return response()->json(['data' => $this->presenter->detail($o->fresh())]);
    }

    public function changeMethod(Request $request, string $order, StaffPaymentChange $change): JsonResponse
    {
        $o = $this->find($order);
        $data = $request->validate(['method' => ['required', Rule::in(StaffPaymentChange::METHODS)], 'note' => 'nullable|string|max:300']);
        $result = $change->change($o, $this->user(), $data['method'], $data['note'] ?? null);

        return response()->json(['data' => $this->presenter->detail($result['order']), 'meta' => ['changed' => $result['changed']]]);
    }

    /** The order, when it exists and its branch is one where this person may act on payments; otherwise "not found". */
    private function find(string $id): Order
    {
        abort_unless(Str::isUuid($id), 404);
        $order = Order::with('fulfillments')->find($id);
        $branch = $order?->fulfillments->sortBy('number')->first()?->branch_id;
        abort_unless($order !== null && $this->fawran->scope($this->user())->contains($branch), 404);

        return $order;
    }
}

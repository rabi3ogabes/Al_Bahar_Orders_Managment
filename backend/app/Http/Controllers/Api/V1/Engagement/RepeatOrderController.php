<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Domain\Checkout\Services\CartService;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Services\RepeatOrderService;
use App\Domain\RepeatOrders\Services\RepeatOrderSettings;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Repeat orders («طلب متكرر», subscribe & save): the customer's own plans, from a past order or the cart. docs/api/REPEAT_ORDERS.md.
 * Everything answers 404 `repeat_orders_off` while the feature is switched off, and another customer's plan is "not found".
 *
 * @tags Engagement
 */
class RepeatOrderController extends ApiController
{
    public function __construct(private readonly RepeatOrderService $plans, private readonly RepeatOrderSettings $settings) {}

    /** Public: whether repeat orders are offered, the saving and the choices (so the apps show the button only when it can work). */
    public function config(): JsonResponse
    {
        return response()->json(['data' => $this->settings->forApi()])->header('Cache-Control', 'public, max-age=60');
    }

    public function index(): JsonResponse
    {
        $this->plans->assertEnabled();
        $rows = $this->plans->listFor($this->user())->map(fn (RepeatOrder $p) => $this->plans->present($p))->values();

        return response()->json(['data' => $rows, 'meta' => ['count' => $rows->count()] + $this->settings->forApi()])->header('Cache-Control', 'private, no-store');
    }

    /** The set-up sheet, filled in from a past order (?order_id=) or the cart (?source=cart). */
    public function draft(Request $request, CartService $carts): JsonResponse
    {
        $this->plans->assertEnabled();
        // From a past order, the cart, or a few chosen items ("Running low?" → "Make it a repeat order").
        $data = $request->validate(['order_id' => 'nullable|uuid', 'source' => 'nullable|in:cart,order,items',
            'items' => 'required_if:source,items|array|max:'.RepeatOrderService::MAX_LINES, 'items.*.variant_id' => 'required|uuid', 'items.*.quantity' => 'required|integer|min:1|max:999']);
        $source = empty($data['order_id']) ? ($data['source'] ?? null) : 'order';

        return response()->json(['data' => $this->plans->draft($this->user(), $data['order_id'] ?? null, $source === 'cart', $carts, $source === 'items' ? array_values($data['items'] ?? []) : null)])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Today's estimate for the plan being set up or edited. Nothing is saved. */
    public function preview(Request $request): JsonResponse
    {
        $this->plans->assertEnabled();

        return response()->json(['data' => $this->plans->preview($this->user(), $this->rules($request, false), strict: false)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->plans->assertEnabled();
        $plan = $this->plans->create($this->user(), $this->rules($request, true));

        return response()->json(['data' => $this->plans->present($plan, true)], 201);
    }

    public function show(string $id): JsonResponse
    {
        $this->plans->assertEnabled();

        return response()->json(['data' => $this->plans->present($this->plans->findOwn($this->user(), $id), true)])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->plans->assertEnabled();
        $plan = $this->plans->findOwn($this->user(), $id);

        return response()->json(['data' => $this->plans->present($this->plans->update($this->user(), $plan, $this->rules($request, false)), true)]);
    }

    public function skip(string $id): JsonResponse
    {
        return $this->act($id, fn (RepeatOrder $p) => $this->plans->skipNext($this->user(), $p));
    }

    public function pause(string $id): JsonResponse
    {
        return $this->act($id, fn (RepeatOrder $p) => $this->plans->pause($this->user(), $p));
    }

    public function resume(string $id): JsonResponse
    {
        return $this->act($id, fn (RepeatOrder $p) => $this->plans->resume($this->user(), $p));
    }

    public function cancel(string $id): JsonResponse
    {
        return $this->act($id, fn (RepeatOrder $p) => $this->plans->cancel($this->user(), $p));
    }

    /** @param callable(RepeatOrder): RepeatOrder $fn */
    private function act(string $id, callable $fn): JsonResponse
    {
        $this->plans->assertEnabled();

        return response()->json(['data' => $this->plans->present($fn($this->plans->findOwn($this->user(), $id)), true)]);
    }

    /** @return array<string, mixed> */
    private function rules(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'items' => [$req, 'array', 'min:1', 'max:'.RepeatOrderService::MAX_LINES],
            'items.*.variant_id' => 'required_with:items|uuid',
            'items.*.quantity' => 'required_with:items|integer|min:1|max:999',
            'fulfillment_type' => [$req, Rule::in(['delivery', 'pickup'])],
            'address_id' => 'nullable|uuid',
            'branch_id' => 'nullable|uuid',
            'payment_method' => [$creating ? 'required' : 'sometimes', 'nullable', 'string', Rule::in(RepeatOrderService::METHODS)],
            'frequency_weeks' => [$req, 'integer', Rule::in(RepeatOrder::FREQUENCIES)],
            'start_date' => [$creating ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'next_date' => ['sometimes', 'date_format:Y-m-d'],
            'slot_window' => ['sometimes', Rule::in(RepeatOrder::WINDOWS)],
            'source_order_id' => 'nullable|uuid',
        ]);
    }
}

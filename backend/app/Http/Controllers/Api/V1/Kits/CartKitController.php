<?php

namespace App\Http\Controllers\Api\V1\Kits;

use App\Domain\Checkout\Services\CartService;
use App\Domain\Kits\Services\KitCart;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kits in the customer's cart: add, change the number of kits, remove. Every answer is the whole cart (as GET /cart).
 *
 * @tags Kits
 */
class CartKitController extends ApiController
{
    public function __construct(private readonly KitCart $kits, private readonly CartService $carts) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['kit_id' => 'required|string|max:120', 'quantity' => 'nullable|integer|min:1|max:20']);

        return response()->json(['data' => $this->carts->present($this->kits->add($this->user(), $data['kit_id'], (int) ($data['quantity'] ?? 1)))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['quantity' => 'required|integer|min:0|max:20']);

        return response()->json(['data' => $this->carts->present($this->kits->update($this->user(), $id, (int) $data['quantity']))]);
    }

    public function destroy(string $id): JsonResponse
    {
        return response()->json(['data' => $this->carts->present($this->kits->remove($this->user(), $id))]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Kits;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Kits\Services\KitCatalog;
use App\Http\Controllers\Api\V1\ApiController;
use App\Support\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ready-made kits for the store and the app (docs/api/KITS.md section 2). Public; a signed-in customer also sees how many they may still buy.
 *
 * @tags Kits
 */
class KitController extends ApiController
{
    public function __construct(private readonly KitCatalog $kits) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['branch_id' => 'nullable|uuid', 'home' => 'nullable|boolean', 'category' => 'nullable|string|max:120',
            'product_id' => 'nullable|uuid', 'limit' => 'nullable|integer|min:1|max:50']);

        return response()->json(['data' => $this->kits->list($this->branch($f['branch_id'] ?? null), $this->customer($request),
            ['home' => (bool) ($f['home'] ?? false), 'category' => $f['category'] ?? null, 'product' => $f['product_id'] ?? null, 'limit' => (int) ($f['limit'] ?? 24)])]);
    }

    public function show(Request $request, string $idOrSlug): JsonResponse
    {
        $f = $request->validate(['branch_id' => 'nullable|uuid']);
        $kit = $this->kits->find($idOrSlug);
        $card = $kit ? ($this->kits->present(collect([$kit]), $this->branch($f['branch_id'] ?? null), $this->customer($request), true)[0] ?? null) : null;
        if ($card === null) {
            throw new DomainException('kit_not_found', __('kits.errors.kit_not_found'), 404);
        }

        return response()->json(['data' => $card]);
    }

    private function branch(?string $id): ?Branch
    {
        return $id ? Branch::active()->find($id) : null;
    }

    private function customer(Request $request): ?User
    {
        $u = $request->user('sanctum');

        return $u instanceof User && $u->tokenCan('customer') ? $u : null;
    }
}

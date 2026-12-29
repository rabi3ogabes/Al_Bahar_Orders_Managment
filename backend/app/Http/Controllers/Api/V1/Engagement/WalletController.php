<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Domain\Wallet\Services\WalletService;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * The signed-in customer's Al Bahar wallet (docs/api/WALLET.md): balance, what was added in total, the next expiry and the latest movements.
 * `{ "enabled": false }` while the wallet is switched off in Settings > Wallet.
 *
 * @tags Engagement
 */
class WalletController extends ApiController
{
    public function show(WalletService $wallet): JsonResponse
    {
        return response()->json(['data' => $wallet->summary($this->user())])->header('Cache-Control', 'private, no-store');
    }
}

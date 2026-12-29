<?php

namespace App\Domain\Payments\Http;

use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Services\FawranReceiptStore;
use App\Domain\Payments\Services\FawranService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The receipt of a Fawran transfer, for the dashboard: reached only through a short-lived signed link (FawranReceiptStore::url) AND only by someone
 * who may verify transfers at the order's branch. Everyone else gets the same 404, so nothing is learned by guessing.
 */
class FawranReceiptController extends Controller
{
    public function show(Request $request, FawranService $fawran, FawranReceiptStore $receipts, string $transfer): Response
    {
        abort_unless(Str::isUuid($transfer), 404);
        $t = FawranTransfer::query()->find($transfer);
        abort_unless($t !== null && $request->user() !== null && $fawran->mayDecide($request->user(), $t), 404);

        return $receipts->response($t);
    }
}

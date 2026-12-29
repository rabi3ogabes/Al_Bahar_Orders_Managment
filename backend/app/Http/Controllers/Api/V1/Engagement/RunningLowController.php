<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Services\CatalogPresenter;
use App\Domain\Checkout\Services\CartService;
use App\Domain\RunningLow\Services\RunningLowService;
use App\Domain\RunningLow\Services\RunningLowSettings;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Running low?" («قرب يخلص؟»): the one-tap "Reorder these" screen behind the reminder, and the customer's mutes. docs/api/RUNNING_LOW.md.
 * Everything answers 404 `running_low_off` while the feature is switched off; a customer only ever sees and changes their own.
 *
 * @tags Engagement
 */
class RunningLowController extends ApiController
{
    public function __construct(private readonly RunningLowService $service, private readonly RunningLowSettings $settings) {}

    public function config(): JsonResponse
    {
        return response()->json(['data' => $this->settings->forApi()])->header('Cache-Control', 'public, max-age=60');
    }

    /** What is running low now, with today's prices and stock (?reminder_id= marks the reminder as opened). */
    public function index(Request $request, CatalogPresenter $catalog): JsonResponse
    {
        $this->service->assertEnabled();
        $in = $request->validate(['reminder_id' => 'nullable|uuid', 'branch_id' => 'nullable|uuid']);
        $branch = ($in['branch_id'] ?? null) ? Branch::active()->find($in['branch_id']) : null;

        return response()->json(['data' => $this->service->screen($this->user(), $in['reminder_id'] ?? null, $branch, $catalog)])->header('Cache-Control', 'private, no-store');
    }

    /** "Reorder these": adds the chosen items to the cart at today's prices; what cannot be added comes back in `skipped` with a note. */
    public function reorder(Request $request, CartService $carts): JsonResponse
    {
        $this->service->assertEnabled();
        $in = $request->validate([
            'items' => 'required|array|min:1|max:'.RunningLowService::MAX_ITEMS,
            'items.*.variant_id' => 'required|uuid',
            'items.*.quantity' => 'required|integer|min:1|max:99',
            'reminder_id' => 'nullable|uuid',
        ]);

        return response()->json(['data' => $this->service->reorder($this->user(), array_values($in['items']), $in['reminder_id'] ?? null, $carts)]);
    }

    public function opened(Request $request): JsonResponse
    {
        $this->service->assertEnabled();
        $in = $request->validate(['reminder_id' => 'required|uuid']);
        $this->service->opened($this->user(), $in['reminder_id']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function preferences(): JsonResponse
    {
        $this->service->assertEnabled();

        return response()->json(['data' => $this->service->preferences($this->user())])->header('Cache-Control', 'private, no-store');
    }

    /** All "Running low?" reminders on or off. */
    public function updatePreferences(Request $request): JsonResponse
    {
        $this->service->assertEnabled();
        $in = $request->validate(['all_muted' => 'required|boolean']);
        $in['all_muted'] ? $this->service->mute($this->user(), null) : $this->service->unmute($this->user(), null);

        return response()->json(['data' => $this->service->preferences($this->user())]);
    }

    /** No more reminders about one product. */
    public function mute(Request $request): JsonResponse
    {
        $this->service->assertEnabled();
        $in = $request->validate(['product_id' => 'required|uuid|exists:products,id']);
        $this->service->mute($this->user(), $in['product_id']);

        return response()->json(['data' => $this->service->preferences($this->user())]);
    }

    public function unmute(string $productId): JsonResponse
    {
        $this->service->assertEnabled();
        $this->service->unmute($this->user(), $productId);

        return response()->json(['data' => $this->service->preferences($this->user())]);
    }
}

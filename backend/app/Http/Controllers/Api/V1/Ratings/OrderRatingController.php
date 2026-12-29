<?php

namespace App\Http\Controllers\Api\V1\Ratings;

use App\Domain\Orders\Models\Order;
use App\Domain\Ratings\Models\OrderRating;
use App\Domain\Ratings\Services\RatingPresenter;
use App\Domain\Ratings\Services\RatingService;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * "How was your order?" for the signed-in customer (docs/api/RATINGS.md section 2): read the card, rate the order and its driver.
 * The products are rated with the existing product reviews (POST products/{id}/reviews, with an optional photo).
 *
 * @tags Ratings
 */
class OrderRatingController extends ApiController
{
    public function __construct(private readonly RatingService $ratings, private readonly RatingPresenter $presenter) {}

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->presenter->forOrder($this->own($id))]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'tags' => 'nullable|array|max:7', 'tags.*' => ['string', Rule::in(OrderRating::ORDER_TAGS)],
            'comment' => 'nullable|string|max:1000',
            'driver_rating' => 'nullable|integer|min:1|max:5',
            'driver_tags' => 'nullable|array|max:7', 'driver_tags.*' => ['string', Rule::in(OrderRating::DRIVER_TAGS)],
            'driver_comment' => 'nullable|string|max:500',
        ]);
        $order = $this->own($id);
        $this->ratings->submit($this->user(), $order, $data);

        return response()->json(['data' => $this->presenter->forOrder($order->fresh())], 201);
    }

    private function own(string $id): Order
    {
        abort_unless(Str::isUuid($id), 404);

        return Order::where('user_id', $this->user()->id)->findOrFail($id);
    }
}

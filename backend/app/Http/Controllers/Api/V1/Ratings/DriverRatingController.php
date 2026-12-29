<?php

namespace App\Http\Controllers\Api\V1\Ratings;

use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Ratings\Services\RatingPresenter;
use App\Http\Controllers\Api\V1\ApiController;
use App\Support\DomainException;
use Illuminate\Http\JsonResponse;

/**
 * The driver's own ratings in the driver app (docs/api/RATINGS.md section 4): only his own, never another driver's, and of each customer only the first name.
 *
 * @tags Ratings
 */
class DriverRatingController extends ApiController
{
    public function index(RatingPresenter $presenter, DispatchService $dispatch): JsonResponse
    {
        $u = $this->user();
        if (! $dispatch->isDriver($u)) {
            throw DomainException::make('driver_not_eligible', 403);
        }

        return response()->json(['data' => $presenter->forDriver($u)]);
    }
}

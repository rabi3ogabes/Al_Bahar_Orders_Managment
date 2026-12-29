<?php

namespace App\Domain\Ratings\Services;

use App\Domain\Identity\Models\User;
use App\Domain\Marketing\Models\Review;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderPresenter;
use App\Domain\Ratings\Models\OrderRating;
use App\Domain\Ratings\Support\RatingSettings;
use App\Support\BusinessTime;

/** What the customer's order page and the driver app show about ratings (docs/api/RATINGS.md sections 2 and 4). */
final class RatingPresenter
{
    public function __construct(private readonly RatingService $ratings, private readonly RatingSettings $settings) {}

    /**
     * The "How was your order?" card of one order, or null when ratings are switched off and the order was never rated.
     *
     * @return array<string, mixed>|null
     */
    public function forOrder(Order $o): ?array
    {
        $rating = OrderRating::where('order_id', $o->id)->first();
        $arrival = $this->ratings->arrival($o);
        $state = $this->ratings->state($o, $arrival, $rating);
        if ($state === RatingService::OFF) {
            return null;
        }
        $driver = $arrival['delivery'] ?? null;
        $driverName = $driver?->driver_id ? RatingService::firstName(User::query()->whereKey($driver->driver_id)->value('name')) : null;

        return [
            'state' => $state,
            'type' => $arrival['type'] ?? null,
            'expires_at' => $arrival !== null ? BusinessTime::iso($arrival['at']->addDays($this->settings->windowDays())) : null,
            // Only the first name of the driver, and only once the order arrived.
            'driver' => $state !== RatingService::WAITING && $driverName ? ['first_name' => $driverName] : null,
            'tags' => ['order' => self::tagList(OrderRating::ORDER_TAGS), 'driver' => self::tagList(OrderRating::DRIVER_TAGS)],
            'given' => $rating === null ? null : [
                'rating' => $rating->rating, 'tags' => $rating->tags ?? [], 'comment' => $rating->comment,
                'driver_rating' => $rating->driver_rating, 'driver_tags' => $rating->driver_tags ?? [], 'driver_comment' => $rating->driver_comment,
                'created_at' => BusinessTime::iso($rating->created_at),
                // A low rating our team follows up: the thank-you says sorry and that we may get in touch.
                'follow_up' => $rating->follow_up_status !== null,
            ],
            'products' => in_array($state, [RatingService::OPEN, RatingService::RATED], true) ? $this->products($o) : [],
        ];
    }

    /**
     * The driver's own ratings: average, how many, the spread and the latest comments. Never the customer's phone or full name: the first name only.
     *
     * @return array<string, mixed>
     */
    public function forDriver(User $driver, int $recent = 20): array
    {
        $base = OrderRating::query()->where('driver_id', $driver->id)->whereNotNull('driver_rating');
        $stats = (clone $base)->selectRaw('count(*) as n, avg(driver_rating) as avg')->toBase()->first();
        $since = now()->subDays(30);
        $month = (clone $base)->where('created_at', '>=', $since)->selectRaw('count(*) as n, avg(driver_rating) as avg')->toBase()->first();
        $spread = (clone $base)->selectRaw('driver_rating as stars, count(*) as n')->groupBy('driver_rating')->pluck('n', 'stars');
        $rows = (clone $base)->with('customer:id,name')->latest()->limit($recent)->get();

        return [
            'average' => $stats && $stats->n > 0 ? round((float) $stats->avg, 1) : null,
            'count' => (int) ($stats->n ?? 0),
            'last_30_days' => ['average' => $month && $month->n > 0 ? round((float) $month->avg, 1) : null, 'count' => (int) ($month->n ?? 0)],
            'distribution' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [(string) $s => (int) ($spread[$s] ?? 0)])->all(),
            'recent' => $rows->map(fn (OrderRating $r) => [
                'id' => $r->id,
                'rating' => $r->driver_rating,
                'tags' => collect($r->driver_tags ?? [])->map(fn ($t) => ['key' => $t, 'label' => __('ratings.driver_tags.'.$t)])->values()->all(),
                'comment' => $r->comment_hidden ? null : $r->driver_comment,
                'customer' => RatingService::firstName($r->customer?->name) ?: null,
                'at' => BusinessTime::iso($r->created_at),
            ])->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, label: string, positive: bool}>
     */
    private static function tagList(array $keys): array
    {
        $file = $keys === OrderRating::DRIVER_TAGS ? 'driver_tags' : 'tags';

        return array_map(fn ($k) => ['key' => $k, 'label' => __('ratings.'.$file.'.'.$k), 'positive' => ! in_array($k, ['late', 'damaged', 'missing_item', 'rude', 'careless'], true)], $keys);
    }

    /**
     * The products of the order the customer can review (the existing product reviews, verified purchase), with the ones already reviewed.
     *
     * @return list<array<string, mixed>>
     */
    private function products(Order $o): array
    {
        $o->loadMissing('items');
        $items = $o->items->filter(fn ($i) => $i->product_id !== null && (int) $i->quantity_handed_over > 0)->unique('product_id')->take(12)->values();
        if ($items->isEmpty()) {
            return [];
        }
        $reviews = Review::query()->where('user_id', $o->user_id)->whereIn('product_id', $items->pluck('product_id'))->get(['product_id', 'rating', 'status'])->keyBy('product_id');
        $presenter = app(OrderPresenter::class);

        return $items->map(fn ($i) => [
            'product_id' => $i->product_id, 'name' => $i->name(), 'variant_name' => $i->variantName(), 'image_url' => $presenter->imageUrl($i->image_path),
            'reviewed' => isset($reviews[$i->product_id]), 'review' => isset($reviews[$i->product_id]) ? ['rating' => (int) $reviews[$i->product_id]->rating, 'status' => $reviews[$i->product_id]->status] : null,
        ])->all();
    }
}

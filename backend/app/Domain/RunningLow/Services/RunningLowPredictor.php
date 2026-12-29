<?php

namespace App\Domain\RunningLow\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\User;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * When will a customer run out of something they buy? For every product the customer bought in the last 400 days:
 *  - learned: bought on 2 or more different days → the median gap between those days (their own rhythm wins);
 *  - else the product's "typically reordered after N days";
 *  - else its category's (or the nearest parent category's) value;
 *  - else no prediction.
 * The run-out date is the last purchase day + that interval. docs/api/RUNNING_LOW.md section 2.
 */
class RunningLowPredictor
{
    public const LOOKBACK_DAYS = 400;

    /** A learned rhythm is never shorter than this (two orders on two days in a row are a forgotten item, not a habit). */
    public const MIN_LEARNED_DAYS = 3;

    /** Order statuses that do not count as a purchase. */
    private const NOT_BOUGHT = ['pending_payment', 'cancelled', 'cancellation_requested', 'returned'];

    /**
     * @return Collection<string, array{product_id: string, variant_id: string, last_on: string, last_quantity: int, purchases: int, interval_days: int, basis: string, due_on: string}>
     *                                                                                                                                                                                   keyed by product id; only products with a prediction
     */
    public function forUser(User $user, ?CarbonImmutable $today = null): Collection
    {
        $today ??= BusinessTime::now();
        $rows = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.user_id', $user->id)->whereNotIn('o.status', self::NOT_BOUGHT)
            ->whereNotNull('oi.product_id')->where('oi.quantity', '>', 0)
            ->where('o.placed_at', '>=', $today->subDays(self::LOOKBACK_DAYS))
            ->orderBy('o.placed_at')
            ->get(['oi.product_id', 'oi.product_variant_id', 'oi.quantity', 'o.placed_at']);
        if ($rows->isEmpty()) {
            return collect();
        }

        $byProduct = [];
        foreach ($rows as $r) {
            $day = BusinessTime::local((string) $r->placed_at)?->toDateString();
            if (! $day) {
                continue;
            }
            $id = (string) $r->product_id;
            $days = $byProduct[$id]['days'] ?? [];
            $days[$day] = ($days[$day] ?? 0) + (int) $r->quantity;
            $byProduct[$id] = ['days' => $days, 'variant' => (string) $r->product_variant_id]; // the latest variant bought (rows are oldest first)
        }

        $defaults = $this->defaults(array_keys($byProduct));
        $out = collect();
        foreach ($byProduct as $productId => $p) {
            $days = array_keys($p['days']);
            sort($days);
            $last = end($days);
            [$interval, $basis] = count($days) >= 2
                ? [max(self::MIN_LEARNED_DAYS, (int) round(self::median(self::gaps($days)))), 'learned']
                : [$defaults[$productId]['days'] ?? null, $defaults[$productId]['basis'] ?? null];
            if (! $interval || ! $basis) {
                continue;
            }
            $out[$productId] = [
                'product_id' => (string) $productId, 'variant_id' => $p['variant'], 'last_on' => $last, 'last_quantity' => (int) $p['days'][$last],
                'purchases' => count($days), 'interval_days' => (int) $interval, 'basis' => $basis,
                'due_on' => CarbonImmutable::parse($last)->addDays((int) $interval)->toDateString(),
            ];
        }

        return $out;
    }

    /**
     * The catalogue's value for each product: its own, else its category's or the nearest parent's.
     *
     * @param  list<string>  $productIds
     * @return array<string, array{days: int, basis: string}>
     */
    public function defaults(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $products = Product::whereIn('id', $productIds)->get(['id', 'category_id', 'reorder_after_days']);
        $categories = Category::query()->get(['id', 'parent_id', 'reorder_after_days'])->keyBy('id');
        $out = [];
        foreach ($products as $product) {
            if ($product->reorder_after_days) {
                $out[$product->id] = ['days' => (int) $product->reorder_after_days, 'basis' => 'product'];

                continue;
            }
            $cat = $product->category_id ? $categories->get($product->category_id) : null;
            for ($depth = 0; $cat && $depth < 8; $depth++) {
                if ($cat->reorder_after_days) {
                    $out[$product->id] = ['days' => (int) $cat->reorder_after_days, 'basis' => 'category'];

                    break;
                }
                $cat = $cat->parent_id ? $categories->get($cat->parent_id) : null;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $days  sorted Y-m-d dates
     * @return list<int> the day gaps between them
     */
    public static function gaps(array $days): array
    {
        $gaps = [];
        for ($i = 1; $i < count($days); $i++) {
            $gaps[] = (int) CarbonImmutable::parse($days[$i - 1])->diffInDays(CarbonImmutable::parse($days[$i]));
        }

        return $gaps;
    }

    /** @param list<int|float> $values */
    public static function median(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}

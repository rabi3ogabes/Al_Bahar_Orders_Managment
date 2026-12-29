<?php

namespace App\Domain\Ratings\Services;

use App\Domain\Ratings\Models\OrderRating;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The numbers of the ratings page and of the driver scorecard: averages, spread, the most chosen tags, per branch and per driver. */
final class RatingStats
{
    /**
     * @param  Builder<OrderRating>  $query  already narrowed to the viewer's branches and the filters
     * @return array<string, mixed>
     */
    public function summary(Builder $query, int $low): array
    {
        $t = (clone $query)->toBase()->selectRaw('count(*) as n, avg(rating) as avg, count(driver_rating) as dn, avg(driver_rating) as davg,
            sum(case when needs_attention then 1 else 0 end) as low, sum(case when follow_up_status = ? then 1 else 0 end) as open', [OrderRating::OPEN])->first();
        $spread = (clone $query)->toBase()->selectRaw('rating as stars, count(*) as n')->groupBy('rating')->pluck('n', 'stars');
        $n = (int) ($t->n ?? 0);

        return [
            'count' => $n,
            'average' => $n > 0 ? round((float) $t->avg, 2) : null,
            'driver_count' => (int) ($t->dn ?? 0),
            'driver_average' => (int) ($t->dn ?? 0) > 0 ? round((float) $t->davg, 2) : null,
            'low' => (int) ($t->low ?? 0),
            'low_share' => $n > 0 ? (int) round(100 * (int) $t->low / $n) : null,
            'open' => (int) ($t->open ?? 0),
            'distribution' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => (int) ($spread[$s] ?? 0)])->all(),
            'tags' => $this->tags($query, 'tags'),
            'driver_tags' => $this->tags($query, 'driver_tags'),
            'threshold' => $low,
        ];
    }

    /**
     * @param  Builder<OrderRating>  $query
     * @return list<array{branch_id: string, n: int, average: float, driver_average: ?float, low: int}>
     */
    public function byBranch(Builder $query): array
    {
        return (clone $query)->toBase()->whereNotNull('branch_id')
            ->selectRaw('branch_id, count(*) as n, avg(rating) as avg, avg(driver_rating) as davg, sum(case when needs_attention then 1 else 0 end) as low')
            ->groupBy('branch_id')->orderByDesc('n')->get()
            ->map(fn ($r) => ['branch_id' => (string) $r->branch_id, 'n' => (int) $r->n, 'average' => round((float) $r->avg, 2),
                'driver_average' => $r->davg !== null ? round((float) $r->davg, 2) : null, 'low' => (int) $r->low])->all();
    }

    /**
     * @param  Builder<OrderRating>  $query
     * @return list<array{driver_id: string, n: int, average: float, low: int}>
     */
    public function byDriver(Builder $query): array
    {
        return (clone $query)->toBase()->whereNotNull('driver_id')->whereNotNull('driver_rating')
            ->selectRaw('driver_id, count(*) as n, avg(driver_rating) as avg, sum(case when driver_rating <= 2 then 1 else 0 end) as low')
            ->groupBy('driver_id')->orderBy('avg')->get()
            ->map(fn ($r) => ['driver_id' => (string) $r->driver_id, 'n' => (int) $r->n, 'average' => round((float) $r->avg, 2), 'low' => (int) $r->low])->all();
    }

    /**
     * Each driver's average for the scorecard (rated deliveries of these branches in the window).
     *
     * @param  list<string>  $branchIds
     * @param  list<string>  $driverIds
     * @return array<string, array{average: float, count: int}>
     */
    public function driverAverages(array $branchIds, array $driverIds, DateTimeInterface $from, DateTimeInterface $to): array
    {
        if ($branchIds === [] || $driverIds === []) {
            return [];
        }

        return OrderRating::query()->toBase()->whereIn('branch_id', $branchIds)->whereIn('driver_id', $driverIds)->whereNotNull('driver_rating')
            ->whereBetween('created_at', [$from, $to])->selectRaw('driver_id, count(*) as n, avg(driver_rating) as avg')->groupBy('driver_id')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->driver_id => ['average' => round((float) $r->avg, 1), 'count' => (int) $r->n]])->all();
    }

    /**
     * @param  Builder<OrderRating>  $query
     * @return array<string, int> tag => times chosen, most chosen first
     */
    private function tags(Builder $query, string $column): array
    {
        $sub = (clone $query)->toBase()->whereNotNull($column)->select($column);

        return DB::query()->fromRaw('('.$sub->toSql().') as r cross join jsonb_array_elements_text(r.'.$column.') as t(tag)', $sub->getBindings())
            ->selectRaw('t.tag as tag, count(*) as n')->groupBy('t.tag')->orderByDesc('n')->limit(8)->pluck('n', 'tag')->map(fn ($n) => (int) $n)->all();
    }
}

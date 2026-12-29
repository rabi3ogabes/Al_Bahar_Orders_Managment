<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\StockAlert;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Notifications\Services\NotificationRules;
use App\Domain\Pricing\Services\PriceResolver;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Tells customers what they asked to be told. Two jobs, both safe to run twice and at the same time:
 *
 *  - {@see self::backInStock()}: an alert whose variant can be bought again (stock in the alert's branch, or in any branch when the customer named none)
 *    is claimed with one UPDATE (`notified_at` is still empty) and only then announced, once, with a link to the product. It looks at the stock NOW, so a
 *    variant that sold out again before the job ran is never announced; the alert simply keeps waiting.
 *  - {@see self::priceDrops()}: a price alert is announced when the price the customer would pay now (sale and running deal included) is lower than the
 *    price they last saw by at least the percentage AND the minimum amount of the settings. The announcement moves the alert's `reference_price` to that new
 *    price in the same UPDATE that claims it, so the same price is never announced twice; a price that rises moves the reference up, so the next fall is a
 *    new drop. Never more than the weekly cap per customer, never while the product is out of stock.
 *
 * Nothing goes out in the quiet hours, while the store's switch or the notification control of the event is off, or (for a price drop, which is
 * marketing-style) to a customer who has not agreed to marketing messages: the alert is left untouched and the next pass decides again. Nothing here calls
 * out to a provider inside a transaction: the push is queued after the commit by NotificationService.
 */
final class StockAlertNotifier
{
    /** Alerts handled per back-in-stock pass; the rest follows on the next pass. */
    private const BATCH = 200;

    public function __construct(
        private readonly StockAlertSettings $settings,
        private readonly StockAlertPricing $pricing,
        private readonly StockAlertDigest $digest,
        private readonly NotificationRules $rules,
        private readonly PriceResolver $prices,
    ) {}

    /** One scheduler pass: both kinds together, so a customer with news of both gets one message. @return array{back_in_stock: int, price_drop: int} alerts announced */
    public function run(): array
    {
        return $this->digest->send([...$this->backInStockFound(), ...$this->priceDropsFound()]);
    }

    // ── Back in stock ────────────────────────────────────────────────────────────────────────────────────────────────

    /** @param  ?string  $variantId  only the alerts of this variant (the job a stock movement queues); null = every pending alert (the scheduler) */
    public function backInStock(?string $variantId = null): int
    {
        return $this->digest->send($this->backInStockFound($variantId))[StockAlert::BACK_IN_STOCK];
    }

    /** @return list<array{alert: StockAlert, type: string}> alerts whose variant can be bought again now */
    private function backInStockFound(?string $variantId = null): array
    {
        if (! $this->settings->enabled(StockAlert::BACK_IN_STOCK) || ! $this->rules->enabled('stock.back_in_stock') || $this->quiet()) {
            return [];
        }
        $alerts = StockAlert::query()->where('type', StockAlert::BACK_IN_STOCK)->whereNull('notified_at')->where('expires_at', '>', now())
            ->when($variantId, fn ($q) => $q->where('product_variant_id', $variantId))
            ->whereExists(fn ($s) => $s->from('branch_inventory as bi')->join('branches as b', 'b.id', '=', 'bi.branch_id')
                ->whereColumn('bi.product_variant_id', 'stock_alerts.product_variant_id')->where('b.status', 'active')->whereRaw('bi.on_hand - bi.reserved > 0')
                ->where(fn ($w) => $w->whereNull('stock_alerts.branch_id')->orWhereColumn('bi.branch_id', 'stock_alerts.branch_id')))
            ->with(['user', 'variant.product.translations'])->orderBy('created_at')->orderBy('id')->limit(self::BATCH)->get();
        $stocked = $this->stockedBranches($alerts);
        $branches = Branch::whereIn('id', collect($stocked)->flatten()->unique()->values())->get()->keyBy('id');
        foreach ($branches as $branch) {
            $this->prices->prime($alerts->pluck('variant')->filter(), $branch->id); // branch settings of the whole batch in two queries, not one per alert
        }
        $found = [];
        foreach ($alerts as $alert) {
            if ($alert->user !== null && $this->canBeBought($alert, $stocked[$alert->product_variant_id] ?? [], $branches)) {
                $found[] = ['alert' => $alert, 'type' => StockAlert::BACK_IN_STOCK]; // otherwise still waiting: switched off, or not sold where the customer shops
            }
        }

        return $found;
    }

    /**
     * Branches that have the variant on the shelf (active branches, units above zero), per variant.
     *
     * @param  Collection<int, StockAlert>  $alerts
     * @return array<string, list<string>>
     */
    private function stockedBranches(Collection $alerts): array
    {
        if ($alerts->isEmpty()) {
            return [];
        }

        return BranchInventory::query()->whereIn('product_variant_id', $alerts->pluck('product_variant_id')->unique()->values())->whereRaw('on_hand - reserved > 0')
            ->whereHas('branch', fn ($b) => $b->where('status', 'active'))->get(['branch_id', 'product_variant_id'])
            ->groupBy('product_variant_id')->map(fn (Collection $g) => $g->pluck('branch_id')->all())->all();
    }

    /**
     * @param  list<string>  $stockedBranchIds
     * @param  Collection<string, Branch>  $branches
     */
    private function canBeBought(StockAlert $alert, array $stockedBranchIds, Collection $branches): bool
    {
        $variant = $alert->variant;
        if ($variant === null || $variant->product === null) {
            return false;
        }
        $branchIds = $alert->branch_id !== null ? array_values(array_intersect([$alert->branch_id], $stockedBranchIds)) : $stockedBranchIds;
        foreach ($branchIds as $branchId) {
            $branch = $branches->get($branchId);
            if ($branch !== null && $this->prices->availability($variant, $branch)->purchasable) {
                return true;
            }
        }

        return false;
    }

    // ── Price drops ──────────────────────────────────────────────────────────────────────────────────────────────────

    /** @param  ?string  $productId  only the alerts of this product (the job a price change queues); null = every price alert (the scheduler) */
    public function priceDrops(?string $productId = null): int
    {
        return $this->digest->send($this->priceDropsFound($productId))[StockAlert::PRICE_DROP];
    }

    /** @return list<array{alert: StockAlert, type: string, now: Money, was: Money, ratio: float}> */
    private function priceDropsFound(?string $productId = null): array
    {
        if (! $this->settings->enabled(StockAlert::PRICE_DROP) || ! $this->rules->enabled('stock.price_drop') || $this->quiet()) {
            return [];
        }
        $found = [];
        StockAlert::query()->where('type', StockAlert::PRICE_DROP)->where('expires_at', '>', now())->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->with(['user', 'variant.product.translations'])->chunkById(200, function (Collection $alerts) use (&$found) {
                array_push($found, ...$this->scanPrices($alerts));
            });

        return $found;
    }

    /**
     * @param  Collection<int, StockAlert>  $alerts
     * @return list<array{alert: StockAlert, type: string, now: Money, was: Money, ratio: float}>
     */
    private function scanPrices(Collection $alerts): array
    {
        $state = $this->pricing->forAlerts($alerts);
        $percent = $this->settings->dropPercent();
        $minMinor = $this->settings->minAmount()->minor;
        $dealCounts = $this->digest->dealStartCounts();
        $found = [];
        foreach ($alerts as $alert) {
            $now = $state[$alert->id]['price'] ?? null;
            if ($now === null || ! ($state[$alert->id]['in_stock'] ?? false)) {
                continue; // cannot be bought there, or not in stock: a cheaper price nobody can use is not news
            }
            $was = $alert->reference_price === null ? null : Money::of($alert->reference_price);
            if ($was === null || $now->greaterThan($was)) {
                // The customer's picture of the price follows it up: the next fall is a new drop.
                StockAlert::whereKey($alert->id)->when($was === null, fn ($q) => $q->whereNull('reference_price'), fn ($q) => $q->where('reference_price', $alert->reference_price))
                    ->update(['reference_price' => $now->toDecimal()]);

                continue;
            }
            $cut = $was->minus($now)->minor;
            $big = $cut * 100 >= $was->minor * $percent && $cut >= $minMinor;
            $deal = $dealCounts && ($state[$alert->id]['deal'] ?? false); // a deal that starts is news even when the cut is small
            $user = $alert->user;
            if ($cut <= 0 || ! ($big || $deal) || $user === null || ! $user->isActive() || ! $user->marketing_consent_at) {
                continue; // price drops are marketing-style: only for customers who agreed to hear from us
            }
            $found[] = ['alert' => $alert, 'type' => StockAlert::PRICE_DROP, 'now' => $now, 'was' => $was, 'ratio' => $cut / max(1, $was->minor)];
        }

        return $found;
    }

    private function quiet(): bool
    {
        return $this->settings->quietHours()->contains(CarbonImmutable::now());
    }
}

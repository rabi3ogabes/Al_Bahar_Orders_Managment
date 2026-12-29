<?php

namespace App\Domain\Kits\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CatalogPresenter;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Kits\Models\Kit;
use App\Domain\Kits\Support\KitPricing;
use App\Domain\Kits\Support\KitSettings;
use App\Domain\Pricing\Services\PriceResolver;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the store and the app show of the kits (docs/api/KITS.md section 2): the kits on sale with their price at the chosen branch, what the
 * customer saves compared with buying the components separately, and whether the branch holds every component in the quantity the kit needs
 * (with no branch chosen: the best active branch). A disabled branch never counts.
 */
final class KitCatalog
{
    public function __construct(
        private readonly PriceResolver $prices,
        private readonly CatalogPresenter $catalog,
        private readonly KitSettings $settings,
        private readonly KitLimits $limits,
    ) {}

    /** @return Builder<Kit> */
    public function onSale(): Builder
    {
        return Kit::query()->onSale()->whereHas('items')->with(self::RELATIONS)->orderBy('sort_order')->orderByDesc('created_at');
    }

    public const RELATIONS = ['items.variant.product.translations', 'items.variant.product.images', 'items.variant.images', 'items.variant.attributeValues.attribute'];

    /**
     * @param  array{category?: ?string, home?: bool, product?: ?string, limit?: int}  $filters
     * @return list<array<string, mixed>>
     */
    public function list(?Branch $branch, ?User $user, array $filters = []): array
    {
        if (! $this->settings->enabled()) {
            return [];
        }
        $q = $this->onSale();
        if (! empty($filters['home'])) {
            $q->where('show_on_home', true);
        }
        if (! empty($filters['category'])) {
            $category = Category::query()->where(fn ($w) => $w->whereKey(Str::isUuid($filters['category']) ? $filters['category'] : null)->orWhere('slug', $filters['category']))->first();
            if (! $category) {
                return [];
            }
            $ids = Category::where('parent_id', $category->id)->pluck('id')->push($category->id)->all();
            $q->whereHas('items.product', fn ($p) => $p->whereIn('category_id', $ids));
        }
        if (! empty($filters['product']) && Str::isUuid($filters['product'])) {
            $q->whereHas('items', fn ($i) => $i->where('product_id', $filters['product']));
        }
        $kits = $q->limit(max(1, min(50, (int) ($filters['limit'] ?? 24))))->get();

        return $this->present($kits, $branch, $user);
    }

    /**
     * @param  Collection<int, Kit>  $kits
     * @return list<array<string, mixed>>
     */
    public function present(Collection $kits, ?Branch $branch, ?User $user, bool $detail = false): array
    {
        if ($kits->isEmpty()) {
            return [];
        }
        $kits = (new EloquentCollection($kits->values()->all()))->loadMissing(self::RELATIONS);
        $variants = $kits->flatMap(fn (Kit $k) => $k->items->pluck('variant'))->filter()->unique('id')->values();
        $this->prices->prime($variants, $branch?->id);
        $stock = $this->availability($kits, $branch);
        $used = $user ? $this->limits->usedBy($user->id, $kits->pluck('id')->all()) : [];

        return $kits->map(fn (Kit $k) => $this->card($k, $branch, $stock[$k->id] ?? 0, $user ? ($used[$k->id] ?? 0) : null, $detail))->filter()->values()->all();
    }

    /** @return ?array<string, mixed> null when a component is no longer sold */
    public function card(Kit $kit, ?Branch $branch, int $available, ?int $used, bool $detail = false): ?array
    {
        $items = [];
        $perKit = Money::zero();
        $priced = true;
        foreach ($kit->items as $item) {
            $v = $item->variant;
            $p = $v?->product;
            if (! $v || ! $p || ! $p->isActive() || ! $v->isActive()) {
                return null;
            }
            $price = $this->prices->resolve($v, $branch);
            $priced = $priced && $price !== null;
            $unit = $price?->final() ?? Money::zero();
            $perKit = $perKit->plus($unit->times($item->quantity));
            $items[] = ['product_id' => $p->id, 'slug' => $p->trans('slug') ?: $p->id, 'variant_id' => $v->id, 'name' => $p->trans('name'),
                'variant_name' => $v->displayName(), 'image_url' => ($v->images->first() ?? $p->images->first())?->url(320), 'quantity' => $item->quantity,
                'unit_price' => $unit->jsonSerialize(), 'rating' => ['average' => (float) $p->rating_average, 'count' => (int) $p->rating_count]];
        }
        $sum = KitPricing::summary($kit, $perKit);
        $max = $priced ? $available : 0;
        $limit = $kit->per_customer_limit;
        $left = $limit !== null && $used !== null ? max(0, $limit - $used) : null;
        $images = $kit->imageUrls();

        return array_filter([
            'id' => $kit->id,
            'slug' => $kit->slug,
            'name' => $kit->localized('name'),
            'description' => $detail ? $kit->localized('description') : Str::limit((string) $kit->localized('description'), 160),
            'image_url' => $images[0] ?? ($items[0]['image_url'] ?? null),
            'images' => $images,
            'items' => $items,
            'items_count' => array_sum(array_column($items, 'quantity')),
            'price' => $sum['price']->jsonSerialize(),
            'components_total' => $sum['components']->jsonSerialize(),
            'saving' => $sum['saving']->jsonSerialize(),
            'saving_percent' => $sum['percent'],
            'pricing_type' => $kit->pricing_type,
            'available' => $max > 0 && ($left === null || $left > 0),
            'available_quantity' => min($this->settings->maxPerLine(), $max, $left ?? PHP_INT_MAX),
            'limit' => ['per_customer' => $limit, 'left' => $left],
            'starts_at' => BusinessTime::iso($kit->starts_at),
            'ends_at' => BusinessTime::iso($kit->ends_at),
            'share_url' => rtrim((string) config('app.url'), '/').'/kits/'.$kit->slug,
        ], fn ($v, $k) => $k !== 'description' || $v !== '', ARRAY_FILTER_USE_BOTH);
    }

    /**
     * How many whole kits can be put together now: at the chosen branch, or (no branch) at the best active branch.
     *
     * @param  Collection<int, Kit>  $kits
     * @return array<string, int> kitId → kits
     */
    public function availability(Collection $kits, ?Branch $branch): array
    {
        $variantIds = $kits->flatMap(fn (Kit $k) => $k->items->pluck('product_variant_id'))->unique()->values()->all();
        if ($variantIds === []) {
            return [];
        }
        if ($branch) {
            $byBranch = [$branch->id => $this->catalog->stockMap($variantIds, $branch->id)];
        } else {
            $byBranch = [];
            BranchInventory::whereIn('product_variant_id', $variantIds)->whereHas('branch', fn ($b) => $b->where('status', 'active'))
                ->get(['branch_id', 'product_variant_id', 'on_hand', 'reserved'])
                ->each(function ($r) use (&$byBranch) {
                    $byBranch[$r->branch_id][$r->product_variant_id] = (int) $r->on_hand - (int) $r->reserved;
                });
        }
        $out = [];
        foreach ($kits as $kit) {
            $best = 0;
            foreach ($byBranch as $stock) {
                $n = PHP_INT_MAX;
                foreach ($kit->items as $item) {
                    $n = min($n, intdiv(max(0, $stock[$item->product_variant_id] ?? 0), max(1, $item->quantity)));
                }
                $best = max($best, $n === PHP_INT_MAX ? 0 : $n);
            }
            $out[$kit->id] = $best;
        }

        return $out;
    }

    public function find(string $idOrSlug): ?Kit
    {
        return $this->onSale()->where(fn ($w) => $w->whereKey(Str::isUuid($idOrSlug) ? $idOrSlug : null)->orWhere('slug', $idOrSlug))->first();
    }
}

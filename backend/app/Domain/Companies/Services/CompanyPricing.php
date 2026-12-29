<?php

namespace App\Domain\Companies\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyPriceRule;
use App\Domain\Companies\Models\CompanyProductPrice;
use App\Domain\Pricing\Data\EffectivePrice;
use App\Support\Money;

/**
 * A company's prices (docs/api/COMPANY_ACCOUNTS.md, section "Company prices"), worked out on the server only.
 *
 * For one variant, the first of these that exists gives the company price:
 *   1. a fixed price for the variant;  2. a fixed price for the product;
 *   3. the percentage of the product's category, or of the nearest category above it that has one;  4. the company's percentage for everything.
 * Then two guards: never above the normal price, and never below the floor — the cost (rounded up to the dirham fils) when the cost is known,
 * otherwise the normal price less Company::MAX_PERCENT. A price that ends up no lower than the normal price is no company price at all.
 */
final class CompanyPricing
{
    /** @var array<string, array{rules: array<string, string>, fixed: array<string, string>, paths: array<string, string>}> */
    private array $loaded = [];

    /**
     * Reads what the company's prices need for these products in three small queries (call before pricing many lines).
     *
     * @param  iterable<ProductVariant>  $variants  with their product loaded
     */
    public function prime(Company $company, iterable $variants): void
    {
        $productIds = [];
        $categoryIds = [];
        foreach ($variants as $v) {
            $productIds[] = $v->product_id;
            if ($v->product?->category_id) {
                $categoryIds[] = $v->product->category_id;
            }
        }
        $fixed = [];
        foreach (CompanyProductPrice::where('company_id', $company->id)->whereIn('product_id', array_unique($productIds))->get(['product_id', 'product_variant_id', 'price']) as $p) {
            $fixed[$p->product_variant_id !== null ? 'v:'.$p->product_variant_id : 'p:'.$p->product_id] = (string) $p->price;
        }
        $this->loaded[$company->id] = [
            'rules' => CompanyPriceRule::where('company_id', $company->id)->pluck('percent', 'category_id')->map(fn ($v) => (string) $v)->all(),
            'fixed' => $fixed,
            'paths' => Category::whereIn('id', array_unique($categoryIds))->pluck('path', 'id')->map(fn ($v) => (string) $v)->all(),
        ];
    }

    /**
     * The company's price for one variant as an EffectivePrice (source "company", `regular` = the normal price struck through), or null when the
     * company gets nothing lower than the normal price.
     */
    public function price(Company $company, ProductVariant $variant, EffectivePrice $normal): ?EffectivePrice
    {
        $base = $normal->final();
        $price = $this->unitPrice($company, $variant, $base);

        return $price === null ? null : new EffectivePrice($base, $price, EffectivePrice::COMPANY);
    }

    public function unitPrice(Company $company, ProductVariant $variant, Money $normal): ?Money
    {
        if (! $normal->isPositive()) {
            return null;
        }
        if (! isset($this->loaded[$company->id])) {
            $this->prime($company, [$variant]);
        }
        $data = $this->loaded[$company->id];
        $fixed = $data['fixed']['v:'.$variant->id] ?? $data['fixed']['p:'.$variant->product_id] ?? null;
        if ($fixed !== null) {
            $price = Money::of($fixed, $normal->currency);
        } else {
            $percent = $this->percentFor($company, $variant, $data);
            if ($percent === null || ! Money::of($percent)->isPositive()) {
                return null;
            }
            $price = $normal->percent(Money::ofMinor(10000 - Money::of($percent)->minor)->toDecimal());
        }
        $price = $price->min($normal)->max($this->floor($variant, $normal));

        return $price->lessThan($normal) ? $price : null;
    }

    /** The lowest a company price may go: the cost rounded up when it is known, else the normal price less the largest percentage allowed. */
    public function floor(ProductVariant $variant, Money $normal): Money
    {
        $cost = $variant->cost_price ?? $variant->product?->cost_price;
        if ($cost !== null && (string) $cost !== '' && ($minor = self::ceilMinor((string) $cost)) > 0) {
            return Money::ofMinor($minor, $normal->currency);
        }

        return $normal->percent((string) (100 - Company::MAX_PERCENT));
    }

    /** "12.3401" → 1235 (fils, rounded UP so a price never lands under the cost). */
    public static function ceilMinor(string $amount): int
    {
        if (! preg_match('/^(\d{1,13})(?:\.(\d+))?$/', trim($amount), $m)) {
            return 0;
        }
        $fraction = $m[2] ?? '';
        $minor = ((int) $m[1]) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $minor + (trim(substr($fraction, 2), '0') !== '' ? 1 : 0);
    }

    /** @param  array{rules: array<string, string>, fixed: array<string, string>, paths: array<string, string>}  $data */
    private function percentFor(Company $company, ProductVariant $variant, array $data): ?string
    {
        $categoryId = $variant->product?->category_id;
        if ($categoryId !== null && $data['rules'] !== []) {
            // The product's own category first, then each parent up to the top ("/a/b/" lists the ancestors, top first).
            $path = $data['paths'][$categoryId] ?? (string) Category::whereKey($categoryId)->value('path');
            $chain = array_merge([$categoryId], array_reverse(array_values(array_filter(explode('/', $path)))));
            foreach ($chain as $id) {
                if (isset($data['rules'][$id])) {
                    return $data['rules'][$id];
                }
            }
        }

        return Money::of((string) $company->discount_percent)->isPositive() ? (string) $company->discount_percent : null;
    }
}

<?php

namespace App\Domain\Companies\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyPriceRule;
use App\Domain\Companies\Models\CompanyProductPrice;
use App\Domain\Identity\Models\User;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * What staff change on an approved company in the dashboard (docs/api/COMPANY_ACCOUNTS.md): its terms, its status and its prices. Every change is
 * audited with the values before and after. Prices are checked again at every quote (never under the cost, never more than 50 % off), so a
 * price typed here can never sell below what the guard allows.
 */
class CompanyAdminService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{discount_percent: string|int|float, credit_limit: string|int|float, payment_terms_days: int|string, on_account_enabled: bool, status: string}  $terms
     */
    public function updateTerms(Company $company, User $staff, array $terms): Company
    {
        $percent = (string) $terms['discount_percent'];
        $limit = (string) $terms['credit_limit'];
        $days = (int) $terms['payment_terms_days'];
        if (! is_numeric($percent) || (float) $percent < 0 || (float) $percent > Company::MAX_PERCENT || ! is_numeric($limit) || (float) $limit < 0
            || ! in_array($days, Company::TERMS, true) || ! in_array($terms['status'], Company::STATUSES, true)) {
            throw DomainException::make('validation_failed');
        }

        return DB::transaction(function () use ($company, $staff, $terms, $percent, $limit, $days) {
            $c = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $keys = ['discount_percent', 'credit_limit', 'payment_terms_days', 'on_account_enabled', 'status'];
            $before = $c->only($keys);
            $c->forceFill([
                'discount_percent' => Money::of($percent)->toDecimal(), 'credit_limit' => Money::of($limit)->toDecimal(), 'payment_terms_days' => $days,
                'on_account_enabled' => (bool) $terms['on_account_enabled'], 'status' => $terms['status'], 'lock_version' => $c->lock_version + 1,
            ])->save();
            $after = $c->only($keys);
            if ($before != $after) {
                $this->audit->log('company.terms_updated', $c, $before, $after, actor: $staff);
            }

            return $c;
        });
    }

    /** A category's percentage for this company (it covers the sub-categories too); null removes it. */
    public function setCategoryPercent(Company $company, User $staff, string $categoryId, ?string $percent): void
    {
        if (! Category::whereKey($categoryId)->exists() || ($percent !== null && (! is_numeric($percent) || (float) $percent <= 0 || (float) $percent > Company::MAX_PERCENT))) {
            throw DomainException::make('validation_failed');
        }
        DB::transaction(function () use ($company, $staff, $categoryId, $percent) {
            $rule = CompanyPriceRule::where('company_id', $company->id)->where('category_id', $categoryId)->lockForUpdate()->first();
            $old = $rule?->percent;
            if ($percent === null) {
                $rule?->delete();
            } else {
                CompanyPriceRule::updateOrCreate(['company_id' => $company->id, 'category_id' => $categoryId], ['percent' => Money::of($percent)->toDecimal()]);
            }
            $this->audit->log('company.price_rule_changed', $company, ['category_id' => $categoryId, 'percent' => $old], ['category_id' => $categoryId, 'percent' => $percent], actor: $staff);
        });
    }

    /** A fixed company price for a product (every variant) or one variant; null removes it. */
    public function setFixedPrice(Company $company, User $staff, string $productId, ?string $variantId, ?string $price): void
    {
        $product = Product::find($productId);
        $variantOk = $variantId === null || ProductVariant::whereKey($variantId)->where('product_id', $productId)->exists();
        if ($product === null || ! $variantOk || ($price !== null && (! is_numeric($price) || ! Money::of($price)->isPositive()))) {
            throw DomainException::make('validation_failed');
        }
        DB::transaction(function () use ($company, $staff, $productId, $variantId, $price) {
            $row = CompanyProductPrice::where('company_id', $company->id)->where('product_id', $productId)
                ->when($variantId, fn ($q) => $q->where('product_variant_id', $variantId), fn ($q) => $q->whereNull('product_variant_id'))->lockForUpdate()->first();
            $old = $row?->price;
            if ($price === null) {
                $row?->delete();
            } elseif ($row !== null) {
                $row->forceFill(['price' => Money::of($price)->toDecimal()])->save();
            } else {
                CompanyProductPrice::create(['company_id' => $company->id, 'product_id' => $productId, 'product_variant_id' => $variantId, 'price' => Money::of($price)->toDecimal()]);
            }
            $this->audit->log('company.fixed_price_changed', $company, ['product_id' => $productId, 'variant_id' => $variantId, 'price' => $old],
                ['product_id' => $productId, 'variant_id' => $variantId, 'price' => $price], actor: $staff);
        });
    }
}

<?php

namespace App\Domain\Companies\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fixed company price for one product (every variant) or one variant. A variant's own price wins over the product's.
 *
 * @property string $id
 * @property string $company_id
 * @property string $product_id
 * @property string|null $product_variant_id
 * @property string $price
 */
class CompanyProductPrice extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['price' => 'decimal:2'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}

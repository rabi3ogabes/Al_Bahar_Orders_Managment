<?php

namespace App\Domain\Kits\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One component of a kit: a product variant and how many of it go into ONE kit.
 *
 * @property string $id
 * @property string $kit_id
 * @property string $product_id
 * @property string $product_variant_id
 * @property int $quantity
 */
class KitItem extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'sort_order' => 'integer'];

    /** @return BelongsTo<Kit, $this> */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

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

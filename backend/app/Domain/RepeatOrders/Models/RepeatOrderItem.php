<?php

namespace App\Domain\RepeatOrders\Models;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $repeat_order_id
 * @property string $product_variant_id
 * @property int $quantity
 */
class RepeatOrderItem extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer'];

    /** @return BelongsTo<RepeatOrder, $this> */
    public function repeatOrder(): BelongsTo
    {
        return $this->belongsTo(RepeatOrder::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}

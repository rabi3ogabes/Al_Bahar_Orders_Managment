<?php

namespace App\Domain\Kits\Models;

use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One kit bought in an order (a "bundle": the components of these kits share `bundle_id` on order_items).
 *
 * @property string $id
 * @property string $kit_id
 * @property string $order_id
 * @property ?string $user_id
 * @property string $bundle_id
 * @property int $quantity
 * @property string $components_total
 * @property string $kit_total
 * @property string $savings
 */
class KitSale extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'created_at' => 'immutable_datetime'];

    /** @return BelongsTo<Kit, $this> */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}

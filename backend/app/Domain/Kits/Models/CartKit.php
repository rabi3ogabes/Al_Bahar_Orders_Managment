<?php

namespace App\Domain\Kits\Models;

use App\Domain\Orders\Models\Cart;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A kit in a cart: one line, `quantity` kits.
 *
 * @property string $id
 * @property string $cart_id
 * @property string $kit_id
 * @property int $quantity
 * @property ?string $price_at_add
 */
class CartKit extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer'];

    /** @return BelongsTo<Kit, $this> */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }
}

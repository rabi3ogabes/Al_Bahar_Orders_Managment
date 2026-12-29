<?php

namespace App\Domain\RepeatOrders\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\UserAddress;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's standing order ("Repeat order", subscribe & save): what to send, how often, where, and how it is paid. The scheduler places it on
 * `next_date` through the normal quote and place path (RepeatOrderRunner). docs/api/REPEAT_ORDERS.md.
 *
 * @property string $id
 * @property string $user_id
 * @property string $status
 * @property int $frequency_weeks
 * @property CarbonImmutable $next_date
 * @property string $fulfillment_type
 * @property ?string $address_id
 * @property ?string $branch_id
 * @property string $slot_window
 * @property string $payment_method
 * @property int $consecutive_failures
 */
class RepeatOrder extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const CANCELLED = 'cancelled';

    public const FREQUENCIES = [1, 2, 4, 6, 8];

    public const WINDOWS = ['any', 'morning', 'afternoon', 'evening'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::ACTIVE, 'slot_window' => 'any', 'source' => 'order', 'consecutive_failures' => 0];

    protected $casts = ['next_date' => 'immutable_date', 'frequency_weeks' => 'integer', 'consecutive_failures' => 'integer',
        'paused_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<RepeatOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RepeatOrderItem::class);
    }

    /** @return HasMany<RepeatOrderRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(RepeatOrderRun::class);
    }

    /** @return BelongsTo<UserAddress, $this> */
    public function address(): BelongsTo
    {
        return $this->belongsTo(UserAddress::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function sourceOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'source_order_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function lastOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'last_order_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    /** The date after $from on this plan's rhythm. */
    public function dateAfter(string $from): string
    {
        return CarbonImmutable::parse($from)->addWeeks($this->frequency_weeks)->toDateString();
    }
}

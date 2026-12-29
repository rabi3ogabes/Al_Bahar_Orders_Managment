<?php

namespace App\Domain\Ratings\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The customer's rating of a delivered or collected order, and of its driver (docs/api/RATINGS.md).
 *
 * @property string $id
 * @property string $order_id
 * @property ?string $user_id
 * @property ?string $branch_id
 * @property ?string $driver_id
 * @property string $fulfillment_type
 * @property int $rating
 * @property ?array $tags
 * @property ?string $comment
 * @property ?int $driver_rating
 * @property ?array $driver_tags
 * @property ?string $driver_comment
 * @property bool $comment_hidden
 * @property bool $needs_attention
 * @property ?string $follow_up_status
 * @property ?string $resolution_note
 * @property ?CarbonInterface $resolved_at
 * @property ?CarbonInterface $apology_sent_at
 * @property CarbonInterface $created_at
 */
class OrderRating extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    /** Quick tags the customer can tick (texts in lang/*\/ratings.php: tags.<tag>). */
    public const ORDER_TAGS = ['on_time', 'well_packed', 'accurate', 'friendly', 'late', 'damaged', 'missing_item'];

    public const DRIVER_TAGS = ['friendly', 'on_time', 'careful', 'professional', 'late', 'rude', 'careless'];

    protected $guarded = ['id'];

    protected $casts = ['tags' => 'array', 'driver_tags' => 'array', 'rating' => 'integer', 'driver_rating' => 'integer', 'comment_hidden' => 'boolean',
        'needs_attention' => 'boolean', 'resolved_at' => 'immutable_datetime', 'apology_sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The lowest of the two stars given (the order, and the driver when rated). */
    public function lowest(): int
    {
        return min($this->rating, $this->driver_rating ?? 5);
    }
}

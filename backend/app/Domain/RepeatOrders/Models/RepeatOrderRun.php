<?php

namespace App\Domain\RepeatOrders\Models;

use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One date of a repeat order: the reminder the day before and what happened on the day. (repeat_order_id, run_date) is unique, which is
 * what makes a date impossible to order twice, whatever runs twice.
 *
 * @property string $repeat_order_id
 * @property CarbonImmutable $run_date
 * @property string $status
 * @property ?string $reason
 * @property ?string $order_id
 */
class RepeatOrderRun extends Model
{
    use HasUuids;

    public const SCHEDULED = 'scheduled';

    public const PLACED = 'placed';

    public const PARTIAL = 'partial';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    /** Nothing more happens to a run in one of these. */
    public const FINAL = [self::PLACED, self::PARTIAL, self::SKIPPED, self::FAILED];

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::SCHEDULED];

    protected $casts = ['run_date' => 'immutable_date', 'missing' => 'array', 'reminded_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];

    /** @return BelongsTo<RepeatOrder, $this> */
    public function repeatOrder(): BelongsTo
    {
        return $this->belongsTo(RepeatOrder::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL, true);
    }
}

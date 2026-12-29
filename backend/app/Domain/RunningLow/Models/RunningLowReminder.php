<?php

namespace App\Domain\RunningLow\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One grouped "Running low?" reminder sent to a customer (at most one a day: unique user + date, and the weekly cap on top), with the products it named.
 *
 * @property string $user_id
 * @property CarbonImmutable $sent_at
 * @property ?CarbonImmutable $opened_at
 * @property ?CarbonImmutable $reordered_at
 */
class RunningLowReminder extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['sent_on' => 'immutable_date', 'sent_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'reordered_at' => 'immutable_datetime', 'channels' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<RunningLowReminderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RunningLowReminderItem::class, 'reminder_id');
    }
}

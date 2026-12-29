<?php

namespace App\Domain\RunningLow\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $reminder_id
 * @property string $product_id
 */
class RunningLowReminderItem extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'reminder_id';

    protected $guarded = [];

    protected $casts = ['due_on' => 'immutable_date', 'interval_days' => 'integer'];
}

<?php

namespace App\Domain\Ratings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The "How was your order?" message of one order: sent once, with one reminder (RatingPrompter).
 *
 * @property string $id
 * @property string $order_id
 * @property ?string $user_id
 */
class RatingPrompt extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['arrived_at' => 'immutable_datetime', 'requested_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime'];
}

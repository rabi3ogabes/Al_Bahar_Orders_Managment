<?php

namespace App\Domain\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One WhatsApp order update: the lock that makes each event of an order go out once, and where it stands. No message text, no phone number:
 * the delivery details are on the notification log row (masked recipient, provider, message id).
 *
 * @property string $id
 * @property string $order_id
 * @property string|null $user_id
 * @property string $event
 * @property string|null $notification_log_id
 * @property string $status queued | sent | failed | skipped | sms_fallback
 * @property string|null $reason
 * @property CarbonImmutable|null $send_after
 */
class WhatsAppUpdateSend extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_update_sends';

    protected $guarded = ['id'];

    protected $casts = ['send_after' => 'immutable_datetime'];
}

<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The customer's own answer to "Order updates on WhatsApp" (docs/api/WHATSAPP_UPDATES.md): yes or no, when, and where they said it.
 *
 * @property string $user_id
 * @property bool $opted_in
 * @property CarbonImmutable|null $opted_in_at
 * @property CarbonImmutable|null $opted_out_at
 * @property string $source store_account | store_checkout | app_account | app_checkout
 */
class WhatsAppUpdateConsent extends Model
{
    protected $table = 'whatsapp_update_consents';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['opted_in' => 'boolean', 'opted_in_at' => 'immutable_datetime', 'opted_out_at' => 'immutable_datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

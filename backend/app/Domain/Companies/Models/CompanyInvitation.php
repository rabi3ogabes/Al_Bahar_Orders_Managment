<?php

namespace App\Domain\Companies\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company admin asked a colleague (by phone) to join. The colleague sees it once signed in with that phone number (an existing customer
 * account or a new one) and accepts or declines it. pending → accepted | declined | revoked; a pending one past expires_at is simply not offered.
 *
 * @property string $id
 * @property string $company_id
 * @property string $phone
 * @property string $role
 * @property string $status
 * @property string|null $invited_by
 * @property string|null $user_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $responded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CompanyInvitation extends Model
{
    use HasUuids;

    public const DAYS = 14;

    protected $guarded = ['id'];

    protected $casts = ['expires_at' => 'immutable_datetime', 'responded_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isLive(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }
}

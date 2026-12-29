<?php

namespace App\Domain\Companies\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person in a company account: `buyer` places orders for the company, `admin` also manages the people and sees the account.
 * The owner (who applied) is an admin who cannot be removed. Removed members keep their row (removed_at) for the history.
 *
 * @property string $id
 * @property string $company_id
 * @property string $user_id
 * @property string $role
 * @property bool $is_owner
 * @property string|null $added_by
 * @property CarbonImmutable|null $removed_at
 * @property string|null $removed_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CompanyMember extends Model
{
    use HasUuids;

    public const ROLES = ['admin', 'buyer'];

    protected $guarded = ['id'];

    protected $casts = ['is_owner' => 'boolean', 'removed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}

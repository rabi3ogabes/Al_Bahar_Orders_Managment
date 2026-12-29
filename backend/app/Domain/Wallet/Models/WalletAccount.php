<?php

namespace App\Domain\Wallet\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One customer's wallet: the cached balance of its ledger (wallet_entries), changed only by WalletService under a row lock. */
class WalletAccount extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['lock_version' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WalletEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(WalletEntry::class);
    }
}

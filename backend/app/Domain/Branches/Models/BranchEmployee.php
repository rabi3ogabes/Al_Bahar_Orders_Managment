<?php

namespace App\Domain\Branches\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchEmployee extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'is_delivery_driver' => 'boolean', 'direct_orders' => 'boolean'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

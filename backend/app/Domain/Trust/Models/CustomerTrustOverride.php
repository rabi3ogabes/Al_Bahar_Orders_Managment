<?php

namespace App\Domain\Trust\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An admin's cash-on-delivery decision for one customer: auto (the rules decide), allow (always) or block (never). */
class CustomerTrustOverride extends Model
{
    public const MODES = ['auto', 'allow', 'block'];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}

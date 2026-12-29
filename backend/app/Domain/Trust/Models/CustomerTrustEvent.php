<?php

namespace App\Domain\Trust\Models;

use Illuminate\Database\Eloquent\Model;

/** A refused or unreachable delivery, or a pickup never collected, of one customer (docs/api/COD_TRUST.md). */
class CustomerTrustEvent extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['refused', 'unreachable', 'no_show'];

    protected $guarded = ['id'];

    protected $casts = ['occurred_at' => 'immutable_datetime', 'attempt' => 'integer'];
}

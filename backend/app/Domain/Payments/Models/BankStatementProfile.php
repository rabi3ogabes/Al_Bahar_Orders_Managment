<?php

namespace App\Domain\Payments\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The columns finance chose for one bank's statements, offered again on the next statement of that bank (docs/api/FAWRAN.md,
 * "Bank statement matching"). Kept by column name, so a statement whose columns moved is still read right; by position when it has no names.
 *
 * @property string $id
 * @property string $bank_key
 * @property string $bank_name
 * @property array<string, array{index: int, label: string}> $mapping
 * @property string|null $date_order
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class BankStatementProfile extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['mapping' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
}

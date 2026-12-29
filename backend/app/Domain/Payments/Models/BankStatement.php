<?php

namespace App\Domain\Payments\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bank statement finance uploaded to match Fawran transfers (docs/api/FAWRAN.md, "Bank statement matching"): mapping (the columns are being
 * chosen) → matched (the lines are read and the suggestions made; people confirm them). Kept with its counts for the history.
 *
 * @property string $id
 * @property string|null $uploaded_by
 * @property string $bank_name
 * @property string $bank_key
 * @property string $original_name
 * @property string $file_disk
 * @property string $file_path
 * @property string $file_hash
 * @property int $file_bytes
 * @property string $format
 * @property string|null $encoding
 * @property string|null $delimiter
 * @property int $header_row
 * @property array<string, int>|null $mapping
 * @property string $date_order
 * @property string $status
 * @property int $lines_count
 * @property int $credits_count
 * @property int $matched_count
 * @property int $confirmed_count
 * @property int $unmatched_count
 * @property int $duplicates_count
 * @property int $ignored_count
 * @property int $invalid_count
 * @property string $confirmed_total
 * @property CarbonImmutable|null $period_from
 * @property CarbonImmutable|null $period_to
 * @property string|null $matched_by
 * @property CarbonImmutable|null $matched_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class BankStatement extends Model
{
    use HasUuids;

    public const MAPPING = 'mapping';

    public const MATCHED = 'matched';

    protected $guarded = ['id'];

    /** The file's place on the private disk never leaves the server (Livewire state, API, logs). */
    protected $hidden = ['file_disk', 'file_path'];

    protected $attributes = ['status' => self::MAPPING, 'date_order' => 'dmy', 'header_row' => 1];

    protected $casts = [
        'mapping' => 'array', 'header_row' => 'integer', 'file_bytes' => 'integer',
        'lines_count' => 'integer', 'credits_count' => 'integer', 'matched_count' => 'integer', 'confirmed_count' => 'integer',
        'unmatched_count' => 'integer', 'duplicates_count' => 'integer', 'ignored_count' => 'integer', 'invalid_count' => 'integer',
        'period_from' => 'immutable_date', 'period_to' => 'immutable_date', 'matched_at' => 'immutable_datetime',
        'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
    ];

    /** @return HasMany<BankStatementLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isMatched(): bool
    {
        return $this->status === self::MATCHED;
    }
}

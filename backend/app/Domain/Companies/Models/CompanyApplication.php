<?php

namespace App\Domain\Companies\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's request for a company account. submitted (under review) → approved | changes_requested | declined; a customer who was asked
 * for changes sends it again (submitted). One open application (submitted or changes_requested) per customer.
 *
 * @property string $id
 * @property string $user_id
 * @property string $status
 * @property string $name_en
 * @property string|null $name_ar
 * @property string $cr_number
 * @property string $contact_name
 * @property string $contact_phone
 * @property string $contact_email
 * @property string|null $address_id
 * @property array<string, mixed>|null $address_snapshot
 * @property string $monthly_spend
 * @property string|null $document_disk
 * @property string|null $document_path
 * @property string|null $document_mime
 * @property int|null $document_size
 * @property string|null $review_note
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $submitted_at
 * @property string|null $company_id
 * @property int $lock_version
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CompanyApplication extends Model
{
    use HasUuids;

    public const STATUSES = ['submitted', 'changes_requested', 'approved', 'declined'];

    public const OPEN = ['submitted', 'changes_requested'];

    public const SPEND_BANDS = ['under_5k', '5k_20k', '20k_50k', 'over_50k'];

    protected $guarded = ['id'];

    protected $casts = [
        'address_snapshot' => 'array', 'document_size' => 'integer', 'lock_version' => 'integer',
        'reviewed_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function hasDocument(): bool
    {
        return $this->document_path !== null && $this->document_disk !== null;
    }
}

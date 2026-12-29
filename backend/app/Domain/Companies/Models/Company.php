<?php

namespace App\Domain\Companies\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An approved company account (docs/api/COMPANY_ACCOUNTS.md): its members buy for it at its prices and, when the owner allows it, pay on account.
 *
 * @property string $id
 * @property string $name_en
 * @property string|null $name_ar
 * @property string $cr_number
 * @property string $contact_name
 * @property string $contact_phone
 * @property string $contact_email
 * @property array<string, mixed>|null $address_snapshot
 * @property string|null $monthly_spend
 * @property string $status
 * @property string $owner_id
 * @property string|null $application_id
 * @property string $discount_percent
 * @property bool $on_account_enabled
 * @property string $credit_limit
 * @property int $payment_terms_days
 * @property string|null $internal_note
 * @property string|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int $lock_version
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Company extends Model
{
    use HasUuids;

    public const STATUSES = ['active', 'suspended'];

    public const TERMS = [7, 15, 30];

    /** The deepest discount any company price may give when the product's cost is not known (percent of the normal price). */
    public const MAX_PERCENT = 50;

    protected $guarded = ['id'];

    protected $casts = [
        'address_snapshot' => 'array', 'discount_percent' => 'decimal:2', 'credit_limit' => 'decimal:2', 'on_account_enabled' => 'boolean', 'payment_terms_days' => 'integer', 'lock_version' => 'integer',
        'approved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<CompanyApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(CompanyApplication::class, 'application_id');
    }

    /** @return HasMany<CompanyMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class)->whereNull('removed_at');
    }

    /** @return HasMany<CompanyInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    /** @return HasMany<CompanyPriceRule, $this> */
    public function priceRules(): HasMany
    {
        return $this->hasMany(CompanyPriceRule::class);
    }

    /** @return HasMany<CompanyProductPrice, $this> */
    public function productPrices(): HasMany
    {
        return $this->hasMany(CompanyProductPrice::class);
    }

    /** @return HasMany<CompanyLedgerEntry, $this> */
    public function ledger(): HasMany
    {
        return $this->hasMany(CompanyLedgerEntry::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** The name in the reader's language (Arabic falls back to English). */
    public function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'ar' && filled($this->name_ar) ? (string) $this->name_ar : $this->name_en;
    }

    /** What an order keeps of the company (the invoice prints it; a later rename never changes an issued invoice). */
    public function snapshot(): array
    {
        return ['id' => $this->id, 'name_en' => $this->name_en, 'name_ar' => $this->name_ar, 'cr_number' => $this->cr_number];
    }
}

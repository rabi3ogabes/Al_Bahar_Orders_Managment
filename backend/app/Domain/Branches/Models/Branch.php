<?php

namespace App\Domain\Branches\Models;

use App\Domain\Branches\Services\BranchLists;
use App\Domain\Identity\Models\User;
use App\Domain\Shared\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use HasFactory, HasTranslations, HasUuids;

    protected $guarded = ['id'];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'pickup_enabled' => 'boolean',
        'delivery_enabled' => 'boolean',
        'cod_enabled' => 'boolean',
        'pay_at_pickup_enabled' => 'boolean',
        'is_fulfillment_hub' => 'boolean',
        'pay_at_pickup_tenders' => 'array',
    ];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Branches that are switched off (`status` is anything but active). */
    public function scopeDisabled(Builder $q): Builder
    {
        return $q->where('status', '!=', 'active');
    }

    /**
     * The branches a list shows people to look at or pick: the active ones, plus the ones in `$keep` (a disabled branch the record being edited is
     * already linked to, or one that still holds work to finish, see {@see BranchLists}). Looking up the branch of an
     * existing record (an order, a payment, a log line) never goes through this: old records keep their branch name.
     *
     * @param  iterable<int, string|null>  $keep
     */
    public function scopeListed(Builder $q, iterable $keep = []): Builder
    {
        $keep = collect($keep)->filter(fn ($id) => is_string($id) && $id !== '')->unique()->values()->all();

        return $keep === [] ? $q->where('branches.status', 'active') : $q->where(fn ($w) => $w->where('branches.status', 'active')->orWhereIn('branches.id', $keep));
    }

    /** A disabled branch whose status was read (a query that did not select `status` never marks a branch disabled by mistake). */
    public function isDisabled(): bool
    {
        return array_key_exists('status', $this->attributes) && $this->attributes['status'] !== 'active';
    }

    /** " (disabled)" after the name of a disabled branch a picker keeps, '' for an active one. */
    public function disabledTag(): string
    {
        return $this->isDisabled() ? ' ('.__('branches.disabled_tag').')' : '';
    }

    /** @return HasMany<BranchHour, $this> */
    public function hours(): HasMany
    {
        return $this->hasMany(BranchHour::class)->orderBy('day_of_week');
    }

    /** @return HasMany<BranchHoliday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(BranchHoliday::class)->orderBy('starts_at');
    }

    /** @return HasMany<BranchSetting, $this> */
    public function settings(): HasMany
    {
        return $this->hasMany(BranchSetting::class);
    }

    /** @return HasMany<BranchEmployee, $this> */
    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(BranchEmployee::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_employees')->withPivot(['job_title', 'is_active', 'is_delivery_driver'])->withTimestamps();
    }

    /** @return BelongsToMany<DeliveryZone, $this, BranchDeliveryZone, 'pivot'> */
    public function deliveryZones(): BelongsToMany
    {
        return $this->belongsToMany(DeliveryZone::class, 'branch_delivery_zones')->using(BranchDeliveryZone::class)
            ->withPivot(['id', 'delivery_fee', 'max_order_amount', 'oversized_surcharge',
                'cod_enabled', 'express_enabled', 'express_fee', 'estimated_minutes', 'priority', 'is_active'])->withTimestamps();
    }

    /** @return HasMany<BranchDeliveryZone, $this> */
    public function zoneConfigs(): HasMany
    {
        return $this->hasMany(BranchDeliveryZone::class);
    }

    /** @return HasMany<DeliverySlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(DeliverySlot::class);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings->firstWhere('key', $key)?->value['v'] ?? $default;
    }
}

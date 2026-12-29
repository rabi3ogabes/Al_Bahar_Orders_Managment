<?php

namespace App\Domain\Kits\Models;

use App\Domain\Shared\HasTranslations;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A ready-made kit (docs/api/KITS.md): products sold together at one price, either a fixed kit price or a percentage off the components' total.
 *
 * @property string $id
 * @property string $slug
 * @property string $name_en
 * @property string $name_ar
 * @property ?string $description_en
 * @property ?string $description_ar
 * @property ?array $images
 * @property string $pricing_type
 * @property ?string $price
 * @property ?string $percent_off
 * @property ?CarbonInterface $starts_at
 * @property ?CarbonInterface $ends_at
 * @property ?int $per_customer_limit
 * @property bool $is_active
 * @property bool $show_on_home
 * @property int $sort_order
 */
class Kit extends Model
{
    use HasTranslations, HasUuids;

    public const FIXED = 'fixed';

    public const PERCENT = 'percent';

    public const PRICING = [self::FIXED, self::PERCENT];

    /** Phases shown on the dashboard (computed, never stored). */
    public const LIVE = 'live';

    public const SCHEDULED = 'scheduled';

    public const ENDED = 'ended';

    public const OFF = 'off';

    protected $guarded = ['id'];

    protected $casts = ['images' => 'array', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'is_active' => 'boolean',
        'show_on_home' => 'boolean', 'per_customer_limit' => 'integer', 'sort_order' => 'integer'];

    /** @return HasMany<KitItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(KitItem::class)->orderBy('sort_order')->orderBy('created_at');
    }

    /** @return HasMany<KitSale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(KitSale::class);
    }

    /** Switched on and inside its dates. */
    public function scopeOnSale(Builder $q, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();

        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    public function phase(?CarbonInterface $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->ends_at !== null && $this->ends_at->lte($now) => self::ENDED,
            ! $this->is_active => self::OFF,
            $this->starts_at !== null && $this->starts_at->gt($now) => self::SCHEDULED,
            default => self::LIVE,
        };
    }

    public function isOnSale(?CarbonInterface $now = null): bool
    {
        return $this->phase($now) === self::LIVE;
    }

    /** @return list<string> */
    public function imageUrls(): array
    {
        $disk = Storage::disk(config('platform.media.disk'));

        return array_values(array_map(fn (string $p) => str_starts_with($p, 'http') ? $p : $disk->url($p), array_filter((array) ($this->images ?? []), 'is_string')));
    }
}

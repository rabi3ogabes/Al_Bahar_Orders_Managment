<?php

namespace App\Domain\Kits\Support;

use App\Domain\Orders\Models\OrderItem;
use App\Support\Money;
use Illuminate\Support\Collection;

/** The kit blocks of a placed order (customer order page, staff app, dashboard, invoice): read from the line snapshots, never from the live kit. */
final class KitBlocks
{
    /** @return ?array<string, mixed> */
    public static function item(OrderItem $i): ?array
    {
        if ($i->bundle_id === null) {
            return null;
        }

        return ['bundle_id' => $i->bundle_id, 'kit_id' => $i->kit_id, 'name' => self::name($i), 'kits' => (int) $i->kit_quantity,
            'per_kit' => (int) $i->kit_component_quantity, 'saving' => Money::of((string) ($i->kit_discount ?? '0'))->jsonSerialize()];
    }

    /**
     * One entry per kit bought: its name, how many, the lines inside it and what the kit saved.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return list<array<string, mixed>>
     */
    public static function bundles(Collection $items): array
    {
        return $items->whereNotNull('bundle_id')->groupBy('bundle_id')->map(function (Collection $lines, string $bundle) {
            $first = $lines->first();

            return ['bundle_id' => $bundle, 'kit_id' => $first->kit_id, 'name' => self::name($first), 'kits' => (int) $first->kit_quantity,
                'item_ids' => $lines->pluck('id')->values()->all(),
                'saving' => $lines->reduce(fn (Money $c, $l) => $c->plus(Money::of((string) ($l->kit_discount ?? '0'))), Money::zero())->jsonSerialize(),
                'total' => $lines->reduce(fn (Money $c, $l) => $c->plus(Money::of((string) $l->line_total)), Money::zero())->jsonSerialize()];
        })->values()->all();
    }

    public static function name(OrderItem $i, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($locale === 'ar' ? ($i->kit_name_ar ?: $i->kit_name_en) : $i->kit_name_en);
    }
}

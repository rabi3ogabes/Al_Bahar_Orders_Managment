<?php

namespace App\Domain\Kits\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Models\User;
use App\Domain\Kits\Models\Kit;
use App\Domain\Kits\Models\KitItem;
use App\Domain\Kits\Models\KitSale;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The dashboard's writes on kits (Marketing > Ready-made kits): create / edit, switch on and off, delete. Every change is in the audit log. */
final class KitAdmin
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated kit fields
     * @param  list<array{variant_id: string, quantity: int}>  $items
     */
    public function save(User $staff, ?Kit $kit, array $data, array $items): Kit
    {
        $units = array_sum(array_map(fn ($i) => (int) $i['quantity'], $items));
        if ($items === [] || $units < 2) {
            throw new DomainException('kit_too_small', __('kits.admin.err_too_small'), 422);
        }
        $variants = ProductVariant::whereIn('id', array_column($items, 'variant_id'))->get(['id', 'product_id'])->keyBy('id');
        if ($variants->count() !== count(array_unique(array_column($items, 'variant_id')))) {
            throw new DomainException('kit_items_invalid', __('kits.admin.err_items'), 422);
        }

        return DB::transaction(function () use ($staff, $kit, $data, $items, $variants) {
            $before = $kit?->only(['name_en', 'pricing_type', 'price', 'percent_off', 'is_active', 'per_customer_limit']) ?? [];
            $data['slug'] = $this->slug($data['slug'] ?? null, (string) $data['name_en'], $kit?->id);
            $data['price'] = $data['pricing_type'] === Kit::FIXED ? $data['price'] : null;
            $data['percent_off'] = $data['pricing_type'] === Kit::PERCENT ? $data['percent_off'] : null;
            if ($kit) {
                $kit->update($data);
            } else {
                $kit = Kit::create($data + ['created_by' => $staff->id]);
            }
            $kit->items()->delete();
            foreach (array_values($items) as $n => $item) {
                KitItem::create(['kit_id' => $kit->id, 'product_variant_id' => $item['variant_id'], 'product_id' => $variants[$item['variant_id']]->product_id,
                    'quantity' => max(1, min(99, (int) $item['quantity'])), 'sort_order' => $n]);
            }
            $this->audit->log($before === [] ? 'kit.created' : 'kit.updated', $kit, $before,
                $kit->only(['name_en', 'pricing_type', 'price', 'percent_off', 'is_active', 'per_customer_limit']) + ['items' => count($items)], actor: $staff);

            return $kit->fresh(['items']);
        });
    }

    public function toggle(User $staff, Kit $kit): Kit
    {
        $kit->update(['is_active' => ! $kit->is_active]);
        $this->audit->log('kit.toggled', $kit, ['is_active' => ! $kit->is_active], ['is_active' => $kit->is_active], actor: $staff);

        return $kit;
    }

    /** A kit that was sold stays (its orders and numbers point at it): it can only be switched off. */
    public function delete(User $staff, Kit $kit): void
    {
        if (KitSale::where('kit_id', $kit->id)->exists()) {
            throw new DomainException('kit_has_sales', __('kits.admin.err_has_sales'), 422);
        }
        $this->audit->log('kit.deleted', $kit, $kit->only(['name_en', 'slug']), [], actor: $staff);
        $kit->delete();
    }

    private function slug(?string $wanted, string $name, ?string $ignore): string
    {
        $base = Str::slug($wanted ?: $name) ?: 'kit';
        $base = Str::limit($base, 100, '');
        $slug = $base;
        for ($n = 2; Kit::where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}

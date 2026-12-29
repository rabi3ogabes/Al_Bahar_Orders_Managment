<?php

namespace App\Domain\Kits\Services;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Kits\Models\CartKit;
use App\Domain\Kits\Models\Kit;
use Illuminate\Support\Collection;

/** The kits of one quote while it is being built (KitQuoter). */
final class KitQuoteState
{
    /** Kit lines in the cart, sellable or not. */
    public int $count = 0;

    /** @var list<array{row: CartKit, kit: Kit, quantity: int, needs: array<string, int>, branch_id: ?string}> */
    public array $entries = [];

    public function add(CartKit $row, Kit $kit): void
    {
        $needs = [];
        foreach ($kit->items as $item) {
            $needs[$item->product_variant_id] = ($needs[$item->product_variant_id] ?? 0) + $item->quantity * $row->quantity;
        }
        $this->entries[] = ['row' => $row, 'kit' => $kit, 'quantity' => $row->quantity, 'needs' => $needs, 'branch_id' => null];
    }

    /** No kit line in the cart at all. */
    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    /** @return array<string, int> variantId → units every sellable kit of the cart needs */
    public function wanted(): array
    {
        $wanted = [];
        foreach ($this->entries as $e) {
            foreach ($e['needs'] as $vid => $n) {
                $wanted[$vid] = ($wanted[$vid] ?? 0) + $n;
            }
        }

        return $wanted;
    }

    /** @return Collection<string, ProductVariant> the component variants, by id */
    public function variants(): Collection
    {
        return collect($this->entries)->flatMap(fn (array $e) => $e['kit']->items->map(fn ($i) => $i->variant))->filter()->keyBy('id');
    }
}

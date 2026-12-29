<?php

namespace App\Domain\Kits\Data;

use App\Domain\Kits\Models\Kit;
use App\Support\Money;

/**
 * What a kit did to one component line of a quote: the line belongs to the kit bought in cart line `cartKitId` (the order's "bundle"), holds
 * `perKit` units for each of the `kits` kits, and carries `share` of the kit saving (already inside the line's discount). Set by KitQuoter.
 */
final class KitLine
{
    public function __construct(
        public readonly Kit $kit,
        public readonly string $cartKitId,
        public readonly string $bundleId,
        public readonly int $kits,
        public readonly int $perKit,
        public readonly Money $componentsTotal,
        public readonly Money $kitTotal,
        public Money $share,
    ) {}

    public function saving(): Money
    {
        return $this->componentsTotal->minus($this->kitTotal)->max(Money::zero());
    }

    /** @return array<string, mixed> the `kit` block of a quote line */
    public function toArray(): array
    {
        return [
            'kit_id' => $this->kit->id,
            'bundle_key' => $this->cartKitId,
            'name' => $this->kit->localized('name'),
            'kits' => $this->kits,
            'per_kit' => $this->perKit,
            'saving' => $this->share->jsonSerialize(),
            'kit_total' => $this->kitTotal->jsonSerialize(),
            'components_total' => $this->componentsTotal->jsonSerialize(),
        ];
    }

    /** The order_items columns that keep the kit with the placed line (invoices never read the live kit). */
    public function orderColumns(): array
    {
        return ['bundle_id' => $this->bundleId, 'kit_id' => $this->kit->id, 'kit_name_en' => $this->kit->name_en, 'kit_name_ar' => $this->kit->name_ar,
            'kit_quantity' => $this->kits, 'kit_component_quantity' => $this->perKit, 'kit_discount' => $this->share->toDecimal()];
    }

    /** Joins the quote hash only on kit lines, so a quote without kits keeps the hash it always had. */
    public function hashPart(): array
    {
        return ['kit' => $this->kit->id, 'n' => $this->kits, 'p' => $this->kitTotal->minor];
    }
}

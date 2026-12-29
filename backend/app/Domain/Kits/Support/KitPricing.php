<?php

namespace App\Domain\Kits\Support;

use App\Domain\Kits\Models\Kit;
use App\Support\Money;

/**
 * The price of ONE kit from the total of its components at the chosen branch:
 *  - fixed: the kit price, never more than buying the components separately;
 *  - percent: the components' total less the percentage (rounded half-up to the cent).
 * The saving is what the customer keeps compared with buying the same components one by one.
 */
final class KitPricing
{
    public static function kitPrice(Kit $kit, Money $componentsTotal): Money
    {
        if ($kit->pricing_type === Kit::FIXED) {
            return Money::of((string) $kit->price)->min($componentsTotal);
        }

        return $componentsTotal->minus($componentsTotal->percent((string) $kit->percent_off))->max(Money::zero());
    }

    /** @return array{components: Money, price: Money, saving: Money, percent: int} for $quantity kits */
    public static function summary(Kit $kit, Money $componentsTotalPerKit, int $quantity = 1): array
    {
        $price = self::kitPrice($kit, $componentsTotalPerKit);
        $components = $componentsTotalPerKit->times($quantity);
        $total = $price->times($quantity);
        $saving = $components->minus($total)->max(Money::zero());
        $percent = $components->isPositive() ? (int) floor($saving->minor * 100 / $components->minor) : 0;

        return ['components' => $components, 'price' => $total, 'saving' => $saving, 'percent' => $percent];
    }

    /**
     * The kit saving shared out over the component lines in proportion to what each line costs (largest remainder: the shares add up to the saving
     * to the cent, and no line gets more than its own cost).
     *
     * @param  array<string, Money>  $lineTotals  key → line subtotal
     * @return array<string, Money>
     */
    public static function allocate(Money $saving, array $lineTotals): array
    {
        if ($lineTotals === []) {
            return [];
        }
        $out = [];
        foreach ($saving->allocate(array_map(fn (Money $m) => max(0, $m->minor), $lineTotals)) as $key => $share) {
            $out[$key] = $share->min($lineTotals[$key]);
        }

        return $out;
    }
}

<?php

namespace App\Domain\Kits\Services;

use App\Domain\Kits\Models\KitSale;
use App\Domain\Orders\Enums\OrderStatus;

/**
 * "At most N of this kit per customer": the kits a customer already bought, counted from the kits of their orders that were not cancelled
 * (a cancelled order gives its kits back to the allowance).
 */
final class KitLimits
{
    /**
     * @param  list<string>  $kitIds
     * @return array<string, int> kitId → kits bought
     */
    public function usedBy(string $userId, array $kitIds, ?string $exceptOrderId = null): array
    {
        if ($kitIds === []) {
            return [];
        }

        return KitSale::query()->where('kit_sales.user_id', $userId)->whereIn('kit_sales.kit_id', $kitIds)
            ->join('orders', 'orders.id', '=', 'kit_sales.order_id')->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($exceptOrderId, fn ($q) => $q->where('kit_sales.order_id', '!=', $exceptOrderId))
            ->groupBy('kit_sales.kit_id')->selectRaw('kit_sales.kit_id, sum(kit_sales.quantity) as used')
            ->pluck('used', 'kit_id')->map(fn ($v) => (int) $v)->all();
    }
}

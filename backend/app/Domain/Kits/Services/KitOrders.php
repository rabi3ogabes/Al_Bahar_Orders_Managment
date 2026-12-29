<?php

namespace App\Domain\Kits\Services;

use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Data\QuoteLine;
use App\Domain\Identity\Models\User;
use App\Domain\Kits\Models\KitSale;
use App\Domain\Orders\Models\Order;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Called by CheckoutService inside the order transaction, after the component lines were saved: one kit_sales row per kit bought (the bundle).
 * The limit per customer is checked again under a lock per customer and kit, so two orders placed at the same moment cannot both pass it.
 */
final class KitOrders
{
    public function __construct(private readonly KitLimits $limits) {}

    public function record(Order $order, User $user, Quote $quote): void
    {
        $bundles = $quote->lines()->filter(fn (QuoteLine $l) => $l->kit !== null)->groupBy(fn (QuoteLine $l) => $l->kit->bundleId);
        foreach ($bundles as $bundleId => $lines) {
            $kit = $lines->first()->kit;
            if ($kit->kit->per_customer_limit !== null) {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['kit:'.$kit->kit->id.':'.$user->id]);
                $used = $this->limits->usedBy($user->id, [$kit->kit->id], $order->id)[$kit->kit->id] ?? 0;
                if ($used + $kit->kits > $kit->kit->per_customer_limit) {
                    throw new DomainException('kit_limit', __('kits.errors.kit_limit', ['name' => $kit->kit->localized('name'), 'limit' => (string) $kit->kit->per_customer_limit]), 409, ['kit_id' => $kit->kit->id]);
                }
            }
            KitSale::create(['kit_id' => $kit->kit->id, 'order_id' => $order->id, 'user_id' => $user->id, 'bundle_id' => (string) $bundleId,
                'quantity' => $kit->kits, 'components_total' => $kit->componentsTotal->toDecimal(), 'kit_total' => $kit->kitTotal->toDecimal(),
                'savings' => $lines->reduce(fn (Money $c, QuoteLine $l) => $c->plus($l->discount), Money::zero())->toDecimal()]);
        }
    }
}

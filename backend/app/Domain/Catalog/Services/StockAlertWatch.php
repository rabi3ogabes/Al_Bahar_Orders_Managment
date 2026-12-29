<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\StockAlert;
use App\Domain\Identity\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The quiet side of alerts (docs/api/STOCK_ALERTS.md): the store watching the price of what a customer saved to the wishlist, and the customer stopping
 * alerts for one product or for everything.
 *
 *  - Saving a product to the wishlist starts a price alert for it (source `wishlist`), when the owner keeps "Watch wishlist prices" on, price alerts are
 *    offered, and the customer has not stopped all alerts. Nothing is said to the customer at that moment; a drop is told like any price alert (marketing
 *    consent, quiet hours, weekly cap, one message a day).
 *  - Taking the product off the wishlist removes that alert, never one the customer asked for by hand.
 *  - "Stop alerts for this product" removes every alert of the customer for it; "Stop all alerts" removes them all and stops the wishlist watching until the
 *    customer asks for an alert again by hand.
 */
final class StockAlertWatch
{
    public function __construct(private readonly StockAlertSettings $settings, private readonly StockAlertDigest $digest, private readonly StockAlertPricing $pricing) {}

    /** A product saved to the wishlist. Never fails the wishlist itself: a problem here only means the price is not watched. */
    public function wishlistAdded(User $user, string $productId, ?string $variantId): void
    {
        if (! $this->digest->watchWishlist() || ! $this->settings->enabled(StockAlert::PRICE_DROP) || $this->optedOut($user)) {
            return;
        }
        try {
            $variant = ProductVariant::where('product_id', $productId)->where('status', 'active')
                ->when($variantId, fn ($q) => $q->whereKey($variantId), fn ($q) => $q->orderByDesc('is_default')->orderBy('sort_order'))->first();
            if ($variant === null || StockAlert::where(['user_id' => $user->id, 'product_variant_id' => $variant->id, 'type' => StockAlert::PRICE_DROP])->exists()
                || StockAlert::active()->where('user_id', $user->id)->count() >= StockAlertSettings::MAX_PER_CUSTOMER) {
                return;
            }
            $price = $this->pricing->forPairs(['now' => ['variant_id' => $variant->id, 'branch_id' => null]])['now']['price'] ?? null;
            StockAlert::create(['user_id' => $user->id, 'product_id' => $productId, 'product_variant_id' => $variant->id, 'type' => StockAlert::PRICE_DROP,
                'source' => StockAlert::FROM_WISHLIST, 'reference_price' => $price?->toDecimal(), 'expires_at' => now()->addDays($this->settings->retentionDays())]);
        } catch (UniqueConstraintViolationException) {
            // the same product saved twice at the same moment: the other request made it
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A product taken off the wishlist: the price watching it started goes with it. */
    public function wishlistRemoved(User $user, string $productId): void
    {
        StockAlert::where(['user_id' => $user->id, 'product_id' => $productId, 'source' => StockAlert::FROM_WISHLIST])->delete();
    }

    /** "Stop alerts for this product": every alert of the customer for it, both kinds, every variant. @return int alerts removed */
    public function stopProduct(User $user, string $productId): int
    {
        return StockAlert::where('user_id', $user->id)->where('product_id', $productId)->delete();
    }

    /** "Stop all alerts". @return int alerts removed */
    public function stopAll(User $user): int
    {
        return DB::transaction(function () use ($user) {
            DB::table('stock_alert_optouts')->insertOrIgnore(['user_id' => $user->id, 'created_at' => now()]);

            return StockAlert::where('user_id', $user->id)->delete();
        });
    }

    /** The customer asked for an alert by hand: whatever they stopped before, they want alerts again. */
    public function optIn(User $user): void
    {
        DB::table('stock_alert_optouts')->where('user_id', $user->id)->delete();
    }

    public function optedOut(User $user): bool
    {
        return DB::table('stock_alert_optouts')->where('user_id', $user->id)->exists();
    }
}

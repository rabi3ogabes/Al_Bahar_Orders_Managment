<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\Checkout\Data\AppliedDiscount;
use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Services\QuoteService;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Cart;
use App\Domain\Orders\Models\CartItem;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Support\Money;

/**
 * Quotes a repeat order exactly the way the scheduler will place it: the normal QuoteService, today's prices, the customer's own address or
 * pickup branch, no coupon, no points, no deal prices, and the subscribe & save percentage. A preview or a reminder quotes an in-memory cart
 * (nothing is written); only the placement uses a real draft cart (RepeatOrderPlacer).
 *
 * The options are built here, on the server, and never come from a client: `repeat_discount_percent` cannot be sent to the checkout.
 */
class RepeatOrderQuoter
{
    public function __construct(private readonly QuoteService $quotes, private readonly RepeatOrderSettings $settings) {}

    /**
     * @param  array<string, int>  $items  variant id => quantity
     * @param  array{fulfillment_type: string, address_id?: ?string, branch_id?: ?string}  $plan
     */
    public function quote(User $user, array $items, array $plan, ?string $paymentMethod = null, array $slot = [], bool $withDiscount = true): Quote
    {
        $cart = new Cart(['user_id' => $user->id, 'status' => Cart::REPEAT_DRAFT, 'fulfillment_type' => $plan['fulfillment_type'],
            'address_id' => $plan['fulfillment_type'] === 'delivery' ? ($plan['address_id'] ?? null) : null,
            'branch_id' => $plan['fulfillment_type'] === 'pickup' ? ($plan['branch_id'] ?? null) : null]);
        $cart->setRelation('items', collect($items)->map(fn (int $qty, string $variantId) => new CartItem(['product_variant_id' => $variantId, 'quantity' => $qty, 'assembly' => false]))->values());

        return $this->quotes->quote($user, $cart, $this->options($plan, $paymentMethod, $slot, $withDiscount));
    }

    /** The checkout options of a repeat order (also what RepeatOrderPlacer places with). */
    public function options(array $plan, ?string $paymentMethod, array $slot = [], bool $withDiscount = true): array
    {
        $pickup = $plan['fulfillment_type'] === 'pickup';

        return array_filter([
            'fulfillment_type' => $plan['fulfillment_type'],
            'address_id' => $pickup ? null : ($plan['address_id'] ?? null),
            'branch_id' => $pickup ? ($plan['branch_id'] ?? null) : null,
            'payment_method' => $paymentMethod,
            'coupon_code' => '',            // never the coupon of the customer's live cart
            'loyalty_points' => 0,          // points are the customer's to spend by hand
            'apply_deals' => false,         // limited deal prices are for orders the customer places themselves
            'skip_branch_rules' => true,    // booked ahead by the customer: the branch's order hours and daily limit do not refuse it
            'allow_split' => true,
            'delivery_slot_id' => ! $pickup ? ($slot['id'] ?? null) : null,
            'delivery_date' => ! $pickup ? ($slot['date'] ?? null) : null,
            'repeat_discount_percent' => $withDiscount ? $this->settings->discountPercent() : 0,
        ], fn ($v) => $v !== null);
    }

    /** @return array{subtotal: array, repeat_saving: array, other_discounts: array, delivery_fee: array, total: array, discount_percent: int} */
    public function summary(Quote $q): array
    {
        $repeat = collect($q->discounts)->first(fn ($d) => $d->source() === AppliedDiscount::REPEAT);
        $saving = $repeat?->amount ?? Money::zero();

        return [
            'subtotal' => $q->subtotal()->jsonSerialize(),
            'repeat_saving' => $saving->jsonSerialize(),
            'other_discounts' => $q->discountTotal()->minus($saving)->jsonSerialize(),
            'delivery_fee' => $q->deliveryFeeTotal()->minus($q->deliveryDiscountTotal())->jsonSerialize(),
            'total' => $q->grandTotal()->jsonSerialize(),
            'discount_percent' => $repeat ? $this->settings->discountPercent() : 0,
        ];
    }

    /** @return array<string, int> the plan's lines as variant id => quantity */
    public static function itemsOf(RepeatOrder $plan): array
    {
        return $plan->items->mapWithKeys(fn ($i) => [$i->product_variant_id => (int) $i->quantity])->all();
    }

    /** @return array{fulfillment_type: string, address_id: ?string, branch_id: ?string} */
    public static function planOf(RepeatOrder $plan): array
    {
        return ['fulfillment_type' => $plan->fulfillment_type, 'address_id' => $plan->address_id, 'branch_id' => $plan->branch_id];
    }
}

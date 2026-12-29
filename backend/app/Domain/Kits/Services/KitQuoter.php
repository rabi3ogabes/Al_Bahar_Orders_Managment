<?php

namespace App\Domain\Kits\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Data\QuoteLine;
use App\Domain\Identity\Models\User;
use App\Domain\Kits\Data\KitLine;
use App\Domain\Kits\Models\CartKit;
use App\Domain\Kits\Support\KitPricing;
use App\Domain\Kits\Support\KitSettings;
use App\Domain\Orders\Models\Cart;
use App\Domain\Pricing\Data\EffectivePrice;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * The kits of a cart inside a checkout quote (docs/api/KITS.md section 4). QuoteService calls it at three points:
 *
 *  1. begin(): reads the cart's kits, says plainly why one cannot be bought (switched off, not on sale, a component no longer sold, over the limit
 *     per customer) and adds the units of every component to what the allocator must find.
 *  2. assign(): after the allocator chose branches, each kit goes WHOLE to one branch that holds all of its components; those units are taken out of
 *     the ordinary lines. A kit no branch can hold whole is reported as `kit_unavailable`.
 *  3. lines(): builds the component lines of the kits of a branch at that branch's prices and shares the kit saving over them (KitPricing::allocate,
 *     exact to the cent). Those lines carry a KitLine and are kept away from deals and promotions: the kit price is the price.
 */
final class KitQuoter
{
    public function __construct(private readonly KitSettings $settings, private readonly KitLimits $limits) {}

    public function begin(User $user, Cart $cart, Quote $q): KitQuoteState
    {
        $state = new KitQuoteState;
        if ($cart->status === Cart::STAFF_DRAFT) {
            return $state;
        }
        $rows = CartKit::where('cart_id', $cart->id)->with(['kit.items.variant.product.translations', 'kit.items.variant.product.images',
            'kit.items.variant.images', 'kit.items.variant.attributeValues.attribute'])->orderBy('created_at')->get();
        if ($rows->isEmpty()) {
            return $state;
        }
        $used = $this->limits->usedBy($user->id, $rows->pluck('kit_id')->all());
        foreach ($rows as $row) {
            $kit = $row->kit;
            $state->count++;
            $name = $kit?->localized('name') ?? '';
            if (! $kit || ! $this->settings->enabled() || ! $kit->isOnSale() || $kit->items->isEmpty()
                || $kit->items->contains(fn ($i) => ! $i->variant || ! $i->variant->isActive() || ! $i->variant->product?->isActive())) {
                self::error($q, 'kit_unavailable', ['kit_id' => $row->kit_id, 'name' => $name]);

                continue;
            }
            if ($kit->per_customer_limit !== null && ($used[$kit->id] ?? 0) + $row->quantity > $kit->per_customer_limit) {
                self::error($q, 'kit_limit', ['kit_id' => $kit->id, 'name' => $name, 'limit' => $kit->per_customer_limit,
                    'left' => max(0, $kit->per_customer_limit - ($used[$kit->id] ?? 0))]);

                continue;
            }
            $state->add($row, $kit);
        }

        return $state;
    }

    /**
     * Give every kit to one branch that holds all of it, taking its units out of the allocation (by reference) so they do not show again as
     * ordinary lines. Branches are tried in the allocator's order (its first choice first).
     *
     * @param  array<string, array<string, int>>  $allocations  branchId → (variantId → units)
     */
    public function assign(KitQuoteState $state, array &$allocations, Quote $q): void
    {
        foreach ($state->entries as $i => $entry) {
            $needs = $entry['needs'];
            $chosen = null;
            foreach ($allocations as $branchId => $lines) {
                if (collect($needs)->every(fn (int $n, string $vid) => ($lines[$vid] ?? 0) >= $n)) {
                    $chosen = $branchId;
                    break;
                }
            }
            if ($chosen === null) {
                self::error($q, 'kit_unavailable', ['kit_id' => $entry['kit']->id, 'name' => $entry['kit']->localized('name')]);
            }
            foreach ($needs as $vid => $n) {
                $left = $n;
                foreach ($chosen !== null ? [$chosen] : array_keys($allocations) as $branchId) {
                    $take = min($left, $allocations[$branchId][$vid] ?? 0);
                    if ($take > 0) {
                        $allocations[$branchId][$vid] -= $take;
                        $left -= $take;
                    }
                }
            }
            $state->entries[$i]['branch_id'] = $chosen;
        }
        foreach ($allocations as $branchId => $lines) {
            $allocations[$branchId] = array_filter($lines, fn (int $n) => $n > 0);
        }
    }

    /**
     * The priced component lines of the kits given to $branch, with the kit saving shared over them.
     *
     * @param  callable(string): ?EffectivePrice  $price  variantId → price at this branch
     * @return list<QuoteLine>
     */
    public function lines(KitQuoteState $state, Branch $branch, callable $price, Quote $q): array
    {
        $out = [];
        foreach ($state->entries as $entry) {
            if ($entry['branch_id'] !== $branch->id) {
                continue;
            }
            $kit = $entry['kit'];
            $prices = [];
            foreach ($kit->items as $item) {
                $prices[$item->product_variant_id] = $price($item->product_variant_id);
            }
            if (in_array(null, $prices, true)) {
                self::error($q, 'kit_unavailable', ['kit_id' => $kit->id, 'name' => $kit->localized('name')]);

                continue;
            }
            $perKit = $kit->items->reduce(fn (Money $c, $item) => $c->plus($prices[$item->product_variant_id]->final()->times($item->quantity)), Money::zero());
            $summary = KitPricing::summary($kit, $perKit, $entry['quantity']);
            $bundle = (string) Str::uuid();
            $lines = [];
            foreach ($kit->items as $item) {
                $line = new QuoteLine($item->product_variant_id.'|'.$branch->id.'|kit:'.$entry['row']->id, $item->variant, $branch, $item->quantity * $entry['quantity'], $prices[$item->product_variant_id]);
                $line->kit = new KitLine($kit, $entry['row']->id, $bundle, $entry['quantity'], $item->quantity, $summary['components'], $summary['price'], Money::zero());
                $lines[$line->key] = $line;
            }
            foreach (KitPricing::allocate($summary['saving'], array_map(fn (QuoteLine $l) => $l->subtotal(), $lines)) as $key => $share) {
                $lines[$key]->discount = $share;
                $lines[$key]->kit->share = $share;
            }
            array_push($out, ...array_values($lines));
        }

        return $out;
    }

    /** @param array<string, mixed> $context */
    private static function error(Quote $q, string $code, array $context): void
    {
        $q->errors[] = ['code' => $code, 'message' => __('kits.errors.'.$code, array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $context))] + $context;
    }
}

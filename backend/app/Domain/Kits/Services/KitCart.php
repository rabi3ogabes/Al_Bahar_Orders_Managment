<?php

namespace App\Domain\Kits\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Checkout\Services\CartService;
use App\Domain\Identity\Models\User;
use App\Domain\Kits\Models\CartKit;
use App\Domain\Kits\Models\Kit;
use App\Domain\Kits\Support\KitSettings;
use App\Domain\Orders\Models\Cart;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Kits in the customer's cart: one line per kit (its quantity is the number of kits). The checkout quote decides the final price (KitQuoter);
 * this only keeps the lines and shows them in the cart with today's price, saving and availability at the cart's branch.
 */
final class KitCart
{
    public function __construct(private readonly CartService $carts, private readonly KitCatalog $catalog, private readonly KitSettings $settings) {}

    public function add(User $user, string $kitId, int $quantity): Cart
    {
        $cart = $this->carts->current($user);
        $kit = $this->catalog->find($kitId);
        if (! $kit || ! $this->settings->enabled()) {
            throw new DomainException('kit_unavailable', __('kits.errors.kit_not_found'), 404);
        }

        return DB::transaction(function () use ($cart, $kit, $quantity, $user) {
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $row = CartKit::where('cart_id', $cart->id)->where('kit_id', $kit->id)->first();
            $wanted = ($row?->quantity ?? 0) + $quantity;
            $this->check($kit, $wanted, $cart, $user);
            $price = $this->priceNow($kit, $cart);
            $row ? $row->update(['quantity' => $wanted]) : CartKit::create(['cart_id' => $cart->id, 'kit_id' => $kit->id, 'quantity' => $wanted, 'price_at_add' => $price?->toDecimal()]);
            $cart->touch();

            return $cart->fresh();
        });
    }

    public function update(User $user, string $id, int $quantity): Cart
    {
        $cart = $this->carts->current($user);
        $row = CartKit::where('cart_id', $cart->id)->whereKey($id)->first() ?? throw new DomainException('kit_unavailable', __('kits.errors.line_not_found'), 404);
        if ($quantity <= 0) {
            $row->delete();
        } else {
            $kit = $row->kit()->first();
            if ($kit && $quantity > $row->quantity) {
                $this->check($kit, $quantity, $cart, $user);
            }
            $row->update(['quantity' => $quantity]);
        }
        $cart->touch();

        return $cart->fresh();
    }

    public function remove(User $user, string $id): Cart
    {
        $cart = $this->carts->current($user);
        CartKit::where('cart_id', $cart->id)->whereKey($id)->delete();
        $cart->touch();

        return $cart->fresh();
    }

    /**
     * The `kits` block of the cart (CartService::present).
     *
     * @return array{kits: list<array<string, mixed>>, subtotal: Money, count: int, savings: Money}
     */
    public function present(Cart $cart, ?Branch $branch, ?User $customer): array
    {
        $rows = CartKit::where('cart_id', $cart->id)->with('kit')->orderBy('created_at')->get();
        $out = ['kits' => [], 'subtotal' => Money::zero(), 'count' => 0, 'savings' => Money::zero()];
        if ($rows->isEmpty()) {
            return $out;
        }
        $kits = $rows->pluck('kit')->filter()->unique('id')->values();
        $cards = collect($this->catalog->present($kits, $branch, $customer, false))->keyBy('id');
        foreach ($rows as $row) {
            $card = $cards[$row->kit_id] ?? null;
            $onSale = $row->kit && $row->kit->isOnSale() && $this->settings->enabled() && $card !== null;
            $unit = $card ? Money::of($card['price']['amount']) : Money::zero();
            $saving = $card ? Money::of($card['saving']['amount']) : Money::zero();
            $left = $card['limit']['left'] ?? null;
            $issue = match (true) {
                ! $onSale => 'unavailable',
                $left !== null && $row->quantity > $left => 'limit',
                ($card['available_quantity'] ?? 0) < $row->quantity && ! ($left !== null && $left < $row->quantity) => 'insufficient_stock',
                default => null,
            };
            $line = $unit->times($row->quantity);
            if ($issue === null) {
                $out['subtotal'] = $out['subtotal']->plus($line);
                $out['savings'] = $out['savings']->plus($saving->times($row->quantity));
            }
            $out['count'] += $row->quantity;
            $out['kits'][] = ['id' => $row->id, 'kit_id' => $row->kit_id, 'kit' => $card, 'quantity' => $row->quantity, 'unit_price' => $unit->jsonSerialize(),
                'line_total' => $line->jsonSerialize(), 'saving' => $saving->times($row->quantity)->jsonSerialize(), 'available' => $issue === null, 'issue' => $issue,
                'price_changed' => $row->price_at_add !== null && $card !== null && ! Money::of($row->price_at_add)->equals($unit)];
        }

        return $out;
    }

    private function check(Kit $kit, int $wanted, Cart $cart, User $user): void
    {
        if ($wanted > $this->settings->maxPerLine()) {
            throw new DomainException('kit_quantity', __('kits.errors.max_per_line', ['max' => (string) $this->settings->maxPerLine()]), 422);
        }
        if ($kit->per_customer_limit !== null) {
            $used = app(KitLimits::class)->usedBy($user->id, [$kit->id])[$kit->id] ?? 0;
            if ($used + $wanted > $kit->per_customer_limit) {
                throw new DomainException('kit_limit', __('kits.errors.kit_limit', ['name' => $kit->localized('name'), 'limit' => (string) $kit->per_customer_limit]), 422,
                    ['limit' => $kit->per_customer_limit, 'left' => max(0, $kit->per_customer_limit - $used)]);
            }
        }
        $branch = $cart->branch_id ? Branch::active()->find($cart->branch_id) : null;
        $available = $this->catalog->availability(collect([$kit]), $branch)[$kit->id] ?? 0;
        if ($available < $wanted) {
            throw new DomainException('insufficient_stock', __('kits.errors.not_enough', ['name' => $kit->localized('name'), 'available' => (string) $available]), 422, ['available' => $available]);
        }
    }

    private function priceNow(Kit $kit, Cart $cart): ?Money
    {
        $branch = $cart->branch_id ? Branch::active()->find($cart->branch_id) : null;
        $card = $this->catalog->present(collect([$kit]), $branch, null)[0] ?? null;

        return $card ? Money::of($card['price']['amount']) : null;
    }
}

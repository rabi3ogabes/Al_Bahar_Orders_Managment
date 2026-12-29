<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\Branches\Services\SlotService;
use App\Domain\Checkout\Data\FulfillmentPlan;
use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Services\CheckoutService;
use App\Domain\Checkout\Services\QuoteService;
use App\Domain\Orders\Models\Cart;
use App\Domain\Orders\Models\CartItem;
use App\Domain\Orders\Models\Order;
use App\Domain\Pricing\Services\PriceResolver;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Models\RepeatOrderItem;
use App\Domain\RepeatOrders\Models\RepeatOrderRun;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Places one date of a repeat order, as the customer, through the normal checkout: a short-lived draft cart (Cart::REPEAT_DRAFT) with the
 * plan's lines, QuoteService to price it with today's prices, then CheckoutService::placeCart with the idempotency key `repeat:{plan}:{date}`,
 * so the same date can never become two orders, whatever runs twice. docs/api/REPEAT_ORDERS.md section 4.
 *
 *  - A line that is no longer sold, or short, is left out (or lowered to what is there); the rest is placed and the customer is told what is missing.
 *  - Nothing left, the payment method no longer offered, no delivery time, the address or branch gone: the date is skipped, the customer is told
 *    why, and after `max_failures` dates in a row the plan pauses itself.
 */
class RepeatOrderPlacer
{
    /** Errors that only mean "not every line can go": handled by leaving the line out. */
    private const LINE_ERRORS = ['item_unavailable', 'insufficient_stock'];

    public function __construct(
        private readonly QuoteService $quotes,
        private readonly CheckoutService $checkout,
        private readonly RepeatOrderQuoter $quoter,
        private readonly RepeatOrderSettings $settings,
        private readonly RepeatOrderNotifier $notifier,
        private readonly PriceResolver $prices,
        private readonly SlotService $slots,
    ) {}

    public static function idempotencyKey(RepeatOrder $plan, string $date): string
    {
        return 'repeat:'.$plan->id.':'.$date;
    }

    /** Places the plan's order for $date (once). Returns the run as it ends. */
    public function place(RepeatOrder $plan, string $date): RepeatOrderRun
    {
        $run = RepeatOrderRun::firstOrCreate(['repeat_order_id' => $plan->id, 'run_date' => $date]);
        if ($run->isFinal()) {
            // Already decided (placed, skipped or failed): the plan only moves past it, nothing is placed again.
            RepeatOrder::whereKey($plan->id)->whereDate('next_date', '<=', $date)->update(['next_date' => $plan->dateAfter($date)]);

            return $run;
        }
        $user = $plan->user;
        if (! $user || ! $user->isActive()) {
            return $this->fail($plan, $run, $date, 'account_inactive', []);
        }
        $plan->loadMissing('items.variant.product');

        // 1. The lines still sold today.
        $wanted = [];
        $missing = [];
        foreach ($plan->items as $item) {
            $v = $item->variant;
            if (! $v || ! $v->product || $v->product->status !== 'active' || ! $this->prices->availability($v, null)->purchasable) {
                $missing[$item->product_variant_id] = $this->missingRow($item, 0);

                continue;
            }
            $wanted[$item->product_variant_id] = (int) $item->quantity;
        }
        if ($wanted === []) {
            return $this->fail($plan, $run, $date, 'nothing_available', array_values($missing));
        }

        $draft = null;
        try {
            $draft = $this->draft($plan, $wanted);
            $options = $this->quoter->options(RepeatOrderQuoter::planOf($plan), null);

            // 2. Leave out (or lower) what is not there: the rest goes.
            for ($i = 0; $i < 3; $i++) {
                $quote = $this->quotes->quote($user, $draft, $options);
                $changed = false;
                foreach ($quote->errors as $e) {
                    if (! in_array($e['code'], self::LINE_ERRORS, true) || ! isset($e['variant_id'], $wanted[$e['variant_id']])) {
                        continue;
                    }
                    $vid = (string) $e['variant_id'];
                    $available = $e['code'] === 'insufficient_stock' ? max(0, (int) ($e['available'] ?? 0)) : 0;
                    $item = $plan->items->firstWhere('product_variant_id', $vid);
                    $missing[$vid] = $this->missingRow($item, $available);
                    if ($available > 0) {
                        $wanted[$vid] = $available;
                        CartItem::where('cart_id', $draft->id)->where('product_variant_id', $vid)->update(['quantity' => $available]);
                    } else {
                        unset($wanted[$vid]);
                        CartItem::where('cart_id', $draft->id)->where('product_variant_id', $vid)->delete();
                    }
                    $changed = true;
                }
                if (! $changed) {
                    break;
                }
                $draft->unsetRelation('items');
            }
            if ($wanted === []) {
                return $this->fail($plan, $run, $date, 'nothing_available', array_values($missing));
            }
            $quote = $this->quotes->quote($user, $draft->unsetRelation('items'), $options);
            if ($reason = $this->blocking($quote, ['slot_required'])) {
                return $this->fail($plan, $run, $date, $reason, array_values($missing));
            }

            // 3. The payment method must still be offered for this order.
            if (! collect($quote->paymentMethods)->contains(fn ($m) => $m['code'] === $plan->payment_method && $m['available'])) {
                return $this->fail($plan, $run, $date, 'payment_unavailable', array_values($missing));
            }

            // 4. A delivery time when the branch works with times: the customer's window on the day, else any time that day, else the next two days.
            $slot = [];
            if (collect($quote->errors)->contains('code', 'slot_required') && isset($quote->plans[0])) {
                $slot = $this->pickSlot($quote->plans[0], $date, $plan->slot_window);
                if ($slot === null) {
                    return $this->fail($plan, $run, $date, 'no_slot', array_values($missing));
                }
            }
            $options = $this->quoter->options(RepeatOrderQuoter::planOf($plan), $plan->payment_method, $slot);
            $quote = $this->quotes->quote($user, $draft->unsetRelation('items'), $options);
            if ($reason = $this->blocking($quote)) {
                return $this->fail($plan, $run, $date, $reason, array_values($missing));
            }

            // 5. Place it, as the customer, once.
            try {
                $result = $this->checkout->placeCart($user, $draft->fresh(), $options, (string) $quote->hash, self::idempotencyKey($plan, $date));
            } catch (DomainException $e) {
                return $this->fail($plan, $run, $date, $this->reasonFor($e->errorCode), array_values($missing));
            }

            return $this->succeed($plan, $run, $date, $result['order'], array_values($missing));
        } finally {
            if ($draft) {
                Cart::whereKey($draft->id)->delete(); // converted or not, the draft has done its job (its lines go with it)
            }
        }
    }

    /** @param array<string, int> $wanted */
    private function draft(RepeatOrder $plan, array $wanted): Cart
    {
        return DB::transaction(function () use ($plan, $wanted) {
            $cart = Cart::create(['user_id' => $plan->user_id, 'status' => Cart::REPEAT_DRAFT, 'fulfillment_type' => $plan->fulfillment_type,
                'address_id' => $plan->fulfillment_type === 'delivery' ? $plan->address_id : null, 'branch_id' => $plan->fulfillment_type === 'pickup' ? $plan->branch_id : null,
                'last_activity_at' => now(), 'expires_at' => now()->addDay()]);
            foreach ($wanted as $variantId => $qty) {
                CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variantId, 'quantity' => $qty, 'assembly' => false]);
            }

            return $cart;
        });
    }

    /** The first open slot of the branch on $date in the customer's window, else any that day, else the next two days. */
    private function pickSlot(FulfillmentPlan $plan, string $date, string $window): ?array
    {
        $day = CarbonImmutable::parse($date);
        $earliest = $plan->earliestDate !== '' ? $plan->earliestDate : $date;
        for ($i = 0; $i < 3; $i++) {
            $d = $day->addDays($i)->toDateString();
            if ($d < $earliest) {
                continue;
            }
            $open = collect($this->slots->available($plan->branch, 'delivery', $d))->filter(fn ($s) => ($s['unavailable_reason'] ?? null) === null && ! ($s['is_full'] ?? false));
            $inWindow = $open->first(fn ($s) => self::inWindow((string) $s['starts_at'], $window));
            $pick = $inWindow ?? $open->first();
            if ($pick) {
                return ['id' => $pick['id'], 'date' => $d];
            }
        }

        return null;
    }

    public static function inWindow(string $startsAt, string $window): bool
    {
        $t = substr($startsAt, 0, 5);

        return match ($window) {
            'morning' => $t < '12:00',
            'afternoon' => $t >= '12:00' && $t < '17:00',
            'evening' => $t >= '17:00',
            default => true,
        };
    }

    /**
     * The reason a quote cannot be placed, in the plan's own words, ignoring the codes listed.
     *
     * @param  list<string>  $ignore
     */
    private function blocking(Quote $quote, array $ignore = []): ?string
    {
        foreach ($quote->errors as $e) {
            if (in_array($e['code'], $ignore, true) || in_array($e['code'], self::LINE_ERRORS, true)) {
                continue;
            }

            return $this->reasonFor((string) $e['code']);
        }

        return $quote->lines()->isEmpty() ? 'nothing_available' : null;
    }

    private function reasonFor(string $code): string
    {
        return match (true) {
            in_array($code, self::LINE_ERRORS, true), $code === 'cart_empty' => 'nothing_available',
            $code === 'payment_method_unavailable' => 'payment_unavailable',
            in_array($code, ['slot_required', 'slot_unavailable', 'slot_too_soon'], true) => 'no_slot',
            str_contains($code, 'address') || str_contains($code, 'zone') || str_contains($code, 'delivery') => 'address_unavailable',
            str_contains($code, 'branch') || str_contains($code, 'pickup') => 'branch_unavailable',
            default => 'cannot_place',
        };
    }

    private function missingRow(?RepeatOrderItem $item, int $placed): array
    {
        $p = $item?->variant?->product;

        return ['variant_id' => $item?->product_variant_id, 'name_en' => (string) ($p?->trans('name', 'en') ?? ''), 'name_ar' => (string) ($p?->trans('name', 'ar') ?? $p?->trans('name', 'en') ?? ''),
            'requested' => (int) ($item?->quantity ?? 0), 'placed' => $placed];
    }

    /** @param list<array<string, mixed>> $missing */
    private function succeed(RepeatOrder $plan, RepeatOrderRun $run, string $date, Order $order, array $missing): RepeatOrderRun
    {
        $order = $order->fresh(['fulfillments']) ?? $order;
        DB::transaction(function () use ($plan, $run, $date, $order, $missing) {
            Order::whereKey($order->id)->whereNull('repeat_order_id')->update(['repeat_order_id' => $plan->id]); // the "Repeat" badge
            $run->update(['status' => $missing === [] ? RepeatOrderRun::PLACED : RepeatOrderRun::PARTIAL, 'order_id' => $order->id, 'total' => $order->grand_total,
                'missing' => $missing ?: null, 'reason' => null, 'finished_at' => now()]);
            $locked = RepeatOrder::whereKey($plan->id)->lockForUpdate()->first();
            $changes = ['consecutive_failures' => 0, 'last_failure_reason' => null, 'last_order_id' => $order->id, 'last_estimated_total' => $order->grand_total];
            if ($locked && $locked->next_date->toDateString() <= $date) {
                $changes['next_date'] = $locked->dateAfter($date);
            }
            if ($locked && $locked->fulfillment_type === 'delivery' && ($branch = $order->fulfillments->first()?->branch_id)) {
                $changes['branch_id'] = $branch; // the branch that serves it: the team of that branch sees the plan and plans its stock
            }
            $locked?->update($changes);
        });
        rescue(fn () => $this->notifier->placed($plan->fresh() ?? $plan, $order, $missing), report: true);

        return $run->fresh() ?? $run;
    }

    /** @param list<array<string, mixed>> $missing */
    private function fail(RepeatOrder $plan, RepeatOrderRun $run, string $date, string $reason, array $missing): RepeatOrderRun
    {
        $paused = false;
        DB::transaction(function () use ($plan, $run, $date, $reason, $missing, &$paused) {
            $run->update(['status' => RepeatOrderRun::FAILED, 'reason' => $reason, 'missing' => $missing ?: null, 'finished_at' => now()]);
            $locked = RepeatOrder::whereKey($plan->id)->lockForUpdate()->first();
            if (! $locked) {
                return;
            }
            $failures = (int) $locked->consecutive_failures + 1;
            $changes = ['consecutive_failures' => $failures, 'last_failure_reason' => $reason];
            if ($locked->next_date->toDateString() <= $date) {
                $changes['next_date'] = $locked->dateAfter($date);
            }
            if ($locked->isActive() && ($failures >= $this->settings->maxFailures() || $reason === 'account_inactive')) {
                $changes += ['status' => RepeatOrder::PAUSED, 'paused_reason' => 'failures', 'paused_at' => now()];
                $paused = true;
            }
            $locked->update($changes);
        });
        $fresh = $plan->fresh() ?? $plan;
        if ($reason !== 'account_inactive') {
            rescue(fn () => $paused ? $this->notifier->paused($fresh, $reason) : $this->notifier->skipped($fresh, $date, $reason), report: true);
        }

        return $run->fresh() ?? $run;
    }

    /** What a plan costs today in Money, for the reminder (null when nothing can be quoted). */
    public function estimate(RepeatOrder $plan): ?array
    {
        $user = $plan->user;
        if (! $user) {
            return null;
        }
        $plan->loadMissing('items.variant.product');
        $items = [];
        $unavailable = [];
        foreach ($plan->items as $item) {
            $v = $item->variant;
            if (! $v || ! $v->product || $v->product->status !== 'active' || ! $this->prices->availability($v, null)->purchasable) {
                $unavailable[] = $this->missingRow($item, 0);

                continue;
            }
            $items[$item->product_variant_id] = (int) $item->quantity;
        }
        if ($items === []) {
            return ['total' => null, 'unavailable' => $unavailable];
        }
        $quote = $this->quoter->quote($user, $items, RepeatOrderQuoter::planOf($plan));
        foreach ($quote->errors as $e) {
            if (in_array($e['code'], self::LINE_ERRORS, true) && isset($e['variant_id'])) {
                $unavailable[] = $this->missingRow($plan->items->firstWhere('product_variant_id', $e['variant_id']), (int) ($e['available'] ?? 0));
            }
        }

        return ['total' => $quote->lines()->isEmpty() ? null : $quote->grandTotal(), 'unavailable' => $unavailable];
    }

    /** True when $now differs from $before by more than the setting's percentage. */
    public function changedMuch(?Money $before, ?Money $now): bool
    {
        if (! $before || ! $now || ! $before->isPositive()) {
            return false;
        }
        $diff = abs($now->minor - $before->minor);

        return $diff * 100 > $before->minor * $this->settings->priceChangePercent();
    }
}

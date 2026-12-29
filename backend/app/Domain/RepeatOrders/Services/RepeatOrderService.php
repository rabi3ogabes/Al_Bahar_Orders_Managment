<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Services\CartService;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\UserAddress;
use App\Domain\Orders\Services\OrderPresenter;
use App\Domain\Pricing\Services\PriceResolver;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Models\RepeatOrderItem;
use App\Domain\RepeatOrders\Models\RepeatOrderRun;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a customer (and the team, from the dashboard) does with a repeat order: set one up from a past order or the cart, see it, change its
 * items, rhythm, address or payment, skip the next date, pause, resume and cancel. Every call works on the customer's own plans only; a plan
 * of someone else answers 404 like one that does not exist. docs/api/REPEAT_ORDERS.md.
 */
class RepeatOrderService
{
    /** The payment methods a plan may use; which of them is open for the plan is decided by the checkout's own quote. */
    public const METHODS = ['sadad', 'cod', 'pay_at_pickup', 'fawran'];

    public const MAX_LINES = 30;

    public function __construct(
        private readonly RepeatOrderSettings $settings,
        private readonly RepeatOrderQuoter $quoter,
        private readonly PriceResolver $prices,
        private readonly AuditLogger $audit,
    ) {}

    public function assertEnabled(): void
    {
        if (! $this->settings->enabled()) {
            throw new DomainException('repeat_orders_off', __('repeat_orders.err.off'), 404);
        }
    }

    /** @return Collection<int, RepeatOrder> the customer's plans, live ones first, newest first */
    public function listFor(User $user): Collection
    {
        return RepeatOrder::where('user_id', $user->id)->with($this->relations())
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")->orderBy('next_date')->latest()->limit(50)->get();
    }

    public function findOwn(User $user, string $id): RepeatOrder
    {
        $plan = RepeatOrder::where('user_id', $user->id)->whereKey($id)->with($this->relations())->first();
        if (! $plan) {
            throw new DomainException('repeat_order_not_found', __('repeat_orders.err.not_found'), 404);
        }

        return $plan;
    }

    // ── Setting one up ───────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Everything the "Repeat this order" / "Make it a repeat order" sheet needs, filled in from a past order or the live cart: the lines, where
     * it went, how it was paid, a suggested rhythm and first date, the customer's addresses, the pickup branches, and today's estimate.
     */
    /** @param list<array{variant_id: string, quantity: int|string}>|null $chosen a few chosen items instead of an order or the cart */
    public function draft(User $user, ?string $orderId, bool $fromCart, CartService $carts, ?array $chosen = null): array
    {
        $items = [];
        $fulfillment = ['fulfillment_type' => 'delivery', 'address_id' => null, 'branch_id' => null];
        $method = null;
        $today = BusinessTime::now()->startOfDay();
        $start = $today->addWeek();
        $skipped = [];
        if ($orderId) {
            $order = Order::where('user_id', $user->id)->whereKey($orderId)->with('items.variant.product')->first()
                ?? throw new DomainException('order_not_found', __('repeat_orders.err.order_not_found'), 404);
            foreach ($order->items->where('quantity', '>', 0) as $line) {
                if ($line->variant && $line->variant->product && $line->variant->product->status === 'active') {
                    $items[$line->product_variant_id] = min($this->maxQty(), ($items[$line->product_variant_id] ?? 0) + (int) $line->quantity);
                } else {
                    $skipped[] = ['name' => $line->name()];
                }
            }
            $addressId = data_get($order->address_snapshot, 'address_id');
            $fulfillment = $order->fulfillment_type === 'pickup'
                ? ['fulfillment_type' => 'pickup', 'address_id' => null, 'branch_id' => data_get($order->address_snapshot, 'pickup_branch_id')]
                : ['fulfillment_type' => 'delivery', 'address_id' => $addressId && UserAddress::where('user_id', $user->id)->whereKey($addressId)->exists() ? $addressId : null, 'branch_id' => null];
            $method = in_array($order->payment_method, self::METHODS, true) ? $order->payment_method : null;
            $placed = BusinessTime::local($order->placed_at)?->startOfDay() ?? $today;
            $start = $placed->addWeeks(4)->greaterThan($today) ? $placed->addWeeks(4) : $today->addDay();
        } elseif ($chosen !== null) {
            $items = $this->normaliseItems($chosen);
        } elseif ($fromCart) {
            $cart = $carts->current($user)->load('items.variant.product');
            foreach ($cart->items as $line) {
                if ($line->variant?->product?->status === 'active') {
                    $items[$line->product_variant_id] = min($this->maxQty(), (int) $line->quantity);
                }
            }
            $fulfillment = ['fulfillment_type' => $cart->fulfillment_type === 'pickup' ? 'pickup' : 'delivery', 'address_id' => $cart->address_id, 'branch_id' => $cart->branch_id];
        }
        if ($items === []) {
            throw new DomainException('repeat_order_empty', __('repeat_orders.err.nothing_to_repeat'), 422);
        }
        if ($fulfillment['fulfillment_type'] === 'delivery' && ! $fulfillment['address_id']) {
            $fulfillment['address_id'] = UserAddress::where('user_id', $user->id)->orderByDesc('is_default')->latest()->value('id');
        }
        $data = $fulfillment + ['items' => $items, 'frequency_weeks' => 4, 'start_date' => $start->toDateString(), 'slot_window' => 'any', 'payment_method' => $method];
        $preview = $this->preview($user, $data, strict: false);
        if ($method === null || ! collect($preview['payment_methods'])->contains(fn ($m) => $m['code'] === $method && $m['available'])) {
            $data['payment_method'] = collect($preview['payment_methods'])->firstWhere('available', true)['code'] ?? null;
        }

        return [
            'items' => $this->presentLines($items),
            'skipped' => $skipped,
            'fulfillment_type' => $data['fulfillment_type'], 'address_id' => $data['address_id'], 'branch_id' => $data['branch_id'],
            'payment_method' => $data['payment_method'], 'frequency_weeks' => 4, 'start_date' => $data['start_date'], 'slot_window' => 'any',
            'source' => $orderId ? 'order' : ($chosen !== null ? 'items' : 'cart'), 'source_order_id' => $orderId,
            'addresses' => UserAddress::where('user_id', $user->id)->orderByDesc('is_default')->latest()->limit(20)->get()
                ->map(fn (UserAddress $a) => ['id' => $a->id, 'label' => $a->label, 'line' => $a->oneLine(), 'is_default' => (bool) $a->is_default])->values()->all(),
            'pickup_branches' => Branch::active()->where('pickup_enabled', true)->orderBy('sort_order')->get()
                ->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->localized('name')])->values()->all(),
            'preview' => $preview,
        ] + $this->settings->forApi();
    }

    /**
     * Today's estimate of a plan as the customer is setting it up: totals with the subscribe & save saving, the payment methods the checkout
     * would offer, what is not available right now and the next three dates. Nothing is saved.
     *
     * @param  array<string, mixed>  $data  items (variant id => qty, or a list of {variant_id, quantity}), fulfillment_type, address_id, branch_id, payment_method, frequency_weeks, start_date
     */
    public function preview(User $user, array $data, bool $strict = true): array
    {
        $items = $this->normaliseItems($data['items'] ?? []);
        $plan = $this->checkFulfillment($user, $data, $strict);
        $quote = $this->quoter->quote($user, $items, $plan);
        $methods = $quote->paymentMethods;
        $warnings = [];
        $method = $data['payment_method'] ?? null;
        if ($method && collect($methods)->contains(fn ($m) => $m['code'] === $method && $m['available'])) {
            $quote = $this->quoter->quote($user, $items, $plan, $method);
        } elseif ($method && $methods !== []) {
            $warnings[] = ['code' => 'payment_method_unavailable', 'message' => __('repeat_orders.err.payment_unavailable')];
        }
        $freq = in_array((int) ($data['frequency_weeks'] ?? 4), RepeatOrder::FREQUENCIES, true) ? (int) ($data['frequency_weeks'] ?? 4) : 4;
        $start = isset($data['start_date']) && is_string($data['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['start_date'])
            ? CarbonImmutable::parse($data['start_date']) : BusinessTime::now()->startOfDay()->addDay();

        return [
            'estimate' => $this->quoter->summary($quote),
            'payment_methods' => array_values(array_map(fn ($m) => ['code' => $m['code'], 'available' => (bool) $m['available'], 'reason' => $m['reason'] ?? null], $methods)),
            'unavailable' => $this->unavailableOf($quote),
            'warnings' => $warnings,
            'next_dates' => [$start->toDateString(), $start->addWeeks($freq)->toDateString(), $start->addWeeks(2 * $freq)->toDateString()],
        ];
    }

    /** @param array<string, mixed> $data validated by the controller */
    public function create(User $user, array $data): RepeatOrder
    {
        $this->assertEnabled();
        $items = $this->normaliseItems($data['items'] ?? []);
        $plan = $this->checkFulfillment($user, $data, true);
        $start = $this->checkStartDate((string) $data['start_date']);
        $this->checkPayment($user, $items, $plan, (string) $data['payment_method']);
        $sourceOrder = isset($data['source_order_id']) ? Order::where('user_id', $user->id)->whereKey($data['source_order_id'])->value('id') : null;

        return DB::transaction(function () use ($user, $data, $items, $plan, $start, $sourceOrder) {
            // One writer per customer, so two taps cannot go past the limit together.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['repeat-orders:'.$user->id]);
            if (RepeatOrder::where('user_id', $user->id)->where('status', '!=', RepeatOrder::CANCELLED)->count() >= $this->settings->maxPerCustomer()) {
                throw new DomainException('repeat_order_limit', __('repeat_orders.err.limit', ['max' => $this->settings->maxPerCustomer()]), 422);
            }
            $order = RepeatOrder::create($plan + [
                'user_id' => $user->id, 'status' => RepeatOrder::ACTIVE, 'frequency_weeks' => (int) $data['frequency_weeks'], 'next_date' => $start,
                'slot_window' => $data['slot_window'] ?? 'any', 'payment_method' => $data['payment_method'],
                'source' => $sourceOrder ? 'order' : 'cart', 'source_order_id' => $sourceOrder,
            ]);
            foreach ($items as $variantId => $qty) {
                RepeatOrderItem::create(['repeat_order_id' => $order->id, 'product_variant_id' => $variantId, 'quantity' => $qty]);
            }
            $this->refreshEstimate($user, $order->load('items'));
            $this->audit->log('repeat_order.created', $order, [], ['frequency_weeks' => $order->frequency_weeks, 'next_date' => $start, 'lines' => count($items)], actor: $user);

            return $order->load($this->relations());
        });
    }

    /** @param array<string, mixed> $data only the keys sent change */
    public function update(User $user, RepeatOrder $plan, array $data, ?User $actor = null): RepeatOrder
    {
        if ($plan->isCancelled()) {
            throw new DomainException('repeat_order_cancelled', __('repeat_orders.err.cancelled'), 409);
        }
        $items = array_key_exists('items', $data) ? $this->normaliseItems($data['items']) : RepeatOrderQuoter::itemsOf($plan);
        $merged = ['fulfillment_type' => $data['fulfillment_type'] ?? $plan->fulfillment_type,
            'address_id' => array_key_exists('address_id', $data) ? $data['address_id'] : $plan->address_id,
            'branch_id' => array_key_exists('branch_id', $data) ? $data['branch_id'] : $plan->branch_id];
        $fulfillment = $this->checkFulfillment($user, $merged, true);
        $method = (string) ($data['payment_method'] ?? $plan->payment_method);
        if (array_key_exists('payment_method', $data) || array_key_exists('fulfillment_type', $data) || array_key_exists('items', $data)) {
            $this->checkPayment($user, $items, $fulfillment, $method);
        }
        $changes = $fulfillment + ['payment_method' => $method];
        if (isset($data['frequency_weeks'])) {
            $changes['frequency_weeks'] = (int) $data['frequency_weeks'];
        }
        if (isset($data['slot_window'])) {
            $changes['slot_window'] = (string) $data['slot_window'];
        }
        if (isset($data['next_date'])) {
            $changes['next_date'] = $this->checkStartDate((string) $data['next_date']);
        }

        return DB::transaction(function () use ($user, $plan, $data, $items, $changes, $actor) {
            $locked = RepeatOrder::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $before = $locked->only(array_keys($changes));
            $locked->update($changes);
            if (array_key_exists('items', $data)) {
                RepeatOrderItem::where('repeat_order_id', $locked->id)->whereNotIn('product_variant_id', array_keys($items))->delete();
                foreach ($items as $variantId => $qty) {
                    RepeatOrderItem::updateOrCreate(['repeat_order_id' => $locked->id, 'product_variant_id' => $variantId], ['quantity' => $qty]);
                }
            }
            $locked->load('items');
            $this->refreshEstimate($user, $locked);
            $this->audit->log('repeat_order.updated', $locked, $before, $changes + (array_key_exists('items', $data) ? ['lines' => count($items)] : []), actor: $actor ?? $user);

            return $locked->load($this->relations());
        });
    }

    /** Skips the next date only: the plan carries on from the date after. */
    public function skipNext(User $user, RepeatOrder $plan, ?User $actor = null): RepeatOrder
    {
        return DB::transaction(function () use ($user, $plan, $actor) {
            $locked = RepeatOrder::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isActive()) {
                throw new DomainException('repeat_order_not_active', __('repeat_orders.err.not_active'), 409);
            }
            $date = $locked->next_date->toDateString();
            $run = RepeatOrderRun::firstOrCreate(['repeat_order_id' => $locked->id, 'run_date' => $date]);
            if ($run->isFinal()) {
                throw new DomainException('repeat_order_already_placed', __('repeat_orders.err.already_placed'), 409); // today's order is already on its way
            }
            $run->update(['status' => RepeatOrderRun::SKIPPED, 'reason' => 'customer', 'finished_at' => now()]);
            $locked->update(['next_date' => $locked->dateAfter($date)]);
            $this->audit->log('repeat_order.skipped', $locked, ['next_date' => $date], ['next_date' => $locked->next_date->toDateString()], actor: $actor ?? $user);

            return $locked->load($this->relations());
        });
    }

    public function pause(User $user, RepeatOrder $plan, string $reason = 'customer', ?User $actor = null): RepeatOrder
    {
        return $this->setStatus($user, $plan, RepeatOrder::PAUSED, $reason, $actor);
    }

    /** Back on: the next date is the plan's next date that is still ahead (tomorrow at the earliest), and the failure count starts again. */
    public function resume(User $user, RepeatOrder $plan, ?User $actor = null): RepeatOrder
    {
        return $this->setStatus($user, $plan, RepeatOrder::ACTIVE, null, $actor);
    }

    public function cancel(User $user, RepeatOrder $plan, ?User $actor = null): RepeatOrder
    {
        return $this->setStatus($user, $plan, RepeatOrder::CANCELLED, null, $actor);
    }

    private function setStatus(User $user, RepeatOrder $plan, string $status, ?string $reason, ?User $actor): RepeatOrder
    {
        return DB::transaction(function () use ($user, $plan, $status, $reason, $actor) {
            $locked = RepeatOrder::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($locked->isCancelled()) {
                throw new DomainException('repeat_order_cancelled', __('repeat_orders.err.cancelled'), 409);
            }
            if ($locked->status === $status) {
                return $locked->load($this->relations()); // already so: nothing changes, nothing is logged
            }
            $before = $locked->only(['status', 'next_date']);
            $changes = ['status' => $status];
            if ($status === RepeatOrder::PAUSED) {
                $changes += ['paused_at' => now(), 'paused_reason' => $reason];
            } elseif ($status === RepeatOrder::ACTIVE) {
                $tomorrow = BusinessTime::now()->startOfDay()->addDay()->toDateString();
                $next = $locked->next_date->toDateString();
                while ($next < $tomorrow) {
                    $next = $locked->dateAfter($next);
                }
                $changes += ['next_date' => $next, 'paused_at' => null, 'paused_reason' => null, 'consecutive_failures' => 0, 'last_failure_reason' => null];
            } else {
                $changes += ['cancelled_at' => now(), 'cancelled_by' => ($actor ?? $user)->id];
            }
            $locked->update($changes);
            $this->audit->log('repeat_order.'.match ($status) {
                RepeatOrder::PAUSED => 'paused', RepeatOrder::ACTIVE => 'resumed', default => 'cancelled'
            },
                $locked, $before, $changes, actor: $actor ?? $user);

            return $locked->load($this->relations());
        });
    }

    // ── Presenting ───────────────────────────────────────────────────────────────────────────────────────────────────

    public function present(RepeatOrder $plan, bool $withHistory = false): array
    {
        $plan->loadMissing($this->relations());
        $lines = $this->presentLines(RepeatOrderQuoter::itemsOf($plan), $plan->items);
        $itemsTotal = collect($lines)->reduce(fn (Money $c, array $l) => $l['line_total'] ? $c->plus(Money::of($l['line_total']['amount'])) : $c, Money::zero());
        $pct = $this->settings->discountPercent();
        $saving = $itemsTotal->percent($pct);
        $next = $plan->next_date;
        $last = $plan->lastOrder;

        return [
            'id' => $plan->id, 'status' => $plan->status, 'status_label' => __('repeat_orders.status.'.$plan->status),
            'frequency_weeks' => $plan->frequency_weeks, 'frequency_label' => trans_choice('repeat_orders.every_weeks', $plan->frequency_weeks, ['count' => $plan->frequency_weeks]),
            'next_date' => $next->toDateString(), 'next_date_label' => $next->locale(app()->getLocale())->translatedFormat('l j F'),
            'next_dates' => $plan->isActive() ? [$next->toDateString(), $next->addWeeks($plan->frequency_weeks)->toDateString(), $next->addWeeks(2 * $plan->frequency_weeks)->toDateString()] : [],
            'fulfillment_type' => $plan->fulfillment_type, 'slot_window' => $plan->slot_window, 'slot_window_label' => __('repeat_orders.window.'.$plan->slot_window),
            'address' => $plan->fulfillment_type === 'delivery' && $plan->address ? ['id' => $plan->address->id, 'label' => $plan->address->label, 'line' => $plan->address->oneLine()] : null,
            'branch' => $plan->fulfillment_type === 'pickup' && $plan->branch ? ['id' => $plan->branch->id, 'name' => $plan->branch->localized('name')] : null,
            'payment_method' => $plan->payment_method, 'payment_method_label' => __('repeat_orders.method.'.$plan->payment_method),
            'discount_percent' => $pct,
            'items' => $lines,
            'estimate' => ['items_total' => $itemsTotal->jsonSerialize(), 'saving' => $saving->jsonSerialize(), 'total_before_delivery' => $itemsTotal->minus($saving)->jsonSerialize(),
                'last_total' => $plan->last_estimated_total !== null ? Money::of((string) $plan->last_estimated_total)->jsonSerialize() : null],
            'paused_reason' => $plan->paused_reason,
            'attention' => $this->attention($plan),
            'consecutive_failures' => (int) $plan->consecutive_failures,
            'last_order' => $last ? ['id' => $last->id, 'number' => $last->number, 'status' => $last->status->value, 'placed_at' => BusinessTime::iso($last->placed_at)] : null,
            'can_edit' => ! $plan->isCancelled(),
            'created_at' => BusinessTime::iso($plan->created_at),
        ] + ($withHistory ? ['history' => $this->history($plan)] : []);
    }

    /** A plain sentence when the plan needs the customer (paused by failures, last date skipped for a reason), else null. */
    private function attention(RepeatOrder $plan): ?string
    {
        if ($plan->status === RepeatOrder::PAUSED && $plan->paused_reason === 'failures') {
            return __('repeat_orders.attention.paused_failures', ['reason' => __('repeat_orders.reason.'.($plan->last_failure_reason ?? 'cannot_place'))]);
        }
        if ($plan->status === RepeatOrder::PAUSED && $plan->paused_reason === 'staff') {
            return __('repeat_orders.attention.paused_staff');
        }
        if ($plan->isActive() && $plan->last_failure_reason) {
            return __('repeat_orders.attention.last_skipped', ['reason' => __('repeat_orders.reason.'.$plan->last_failure_reason)]);
        }

        return null;
    }

    /** @return list<array<string, mixed>> the last dates, newest first */
    public function history(RepeatOrder $plan): array
    {
        return RepeatOrderRun::where('repeat_order_id', $plan->id)->whereIn('status', RepeatOrderRun::FINAL)->with('order:id,number,status')
            ->orderByDesc('run_date')->limit(10)->get()
            ->map(fn (RepeatOrderRun $r) => ['date' => $r->run_date->toDateString(), 'status' => $r->status, 'status_label' => __('repeat_orders.run_status.'.$r->status),
                'reason' => $r->reason, 'reason_label' => $r->reason ? __('repeat_orders.reason.'.$r->reason) : null,
                'order' => $r->order ? ['id' => $r->order->id, 'number' => $r->order->number] : null,
                'missing' => array_values(array_map(fn ($m) => ['name' => app()->getLocale() === 'ar' ? ($m['name_ar'] ?? $m['name_en'] ?? '') : ($m['name_en'] ?? ''),
                    'requested' => (int) ($m['requested'] ?? 0), 'placed' => (int) ($m['placed'] ?? 0)], (array) $r->missing)),
                'total' => $r->total !== null ? Money::of((string) $r->total)->jsonSerialize() : null])->all();
    }

    /**
     * @param  array<string, int>  $items  variant id => qty
     * @param  Collection<int, RepeatOrderItem>|null  $loaded
     * @return list<array<string, mixed>>
     */
    public function presentLines(array $items, ?Collection $loaded = null): array
    {
        $variants = $loaded
            ? $loaded->keyBy('product_variant_id')->map(fn ($i) => $i->variant)
            : ProductVariant::whereIn('id', array_keys($items))->with(['product.translations', 'product.images', 'images'])->get()->keyBy('id');
        $presenter = app(OrderPresenter::class);
        $out = [];
        foreach ($items as $variantId => $qty) {
            $v = $variants[$variantId] ?? null;
            if (! $v || ! $v->product) {
                continue;
            }
            $price = $this->prices->resolve($v, null)?->final();
            $available = $v->product->status === 'active' && $this->prices->availability($v, null)->purchasable;
            $out[] = [
                'variant_id' => $v->id, 'product_id' => $v->product_id, 'name' => (string) $v->product->trans('name'), 'variant_name' => $v->displayName(),
                'sku' => $v->sku, 'image_url' => $presenter->imageUrl(($v->images->first() ?? $v->product->images->first())?->path),
                'quantity' => (int) $qty, 'unit_price' => $price?->jsonSerialize(), 'line_total' => $price?->times((int) $qty)->jsonSerialize(), 'available' => $available,
            ];
        }

        return $out;
    }

    // ── Checks ───────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * @param  mixed  $raw  a list of {variant_id, quantity} or a map variant id => quantity
     * @return array<string, int>
     */
    public function normaliseItems(mixed $raw): array
    {
        $items = [];
        foreach ((array) $raw as $k => $row) {
            [$variantId, $qty] = is_array($row) ? [(string) ($row['variant_id'] ?? ''), (int) ($row['quantity'] ?? 0)] : [(string) $k, (int) $row];
            if ($variantId === '' || $qty < 1) {
                continue;
            }
            $items[$variantId] = min($this->maxQty(), ($items[$variantId] ?? 0) + $qty);
        }
        if ($items === []) {
            throw new DomainException('repeat_order_empty', __('repeat_orders.err.no_items'), 422);
        }
        if (count($items) > self::MAX_LINES) {
            throw new DomainException('repeat_order_too_many', __('repeat_orders.err.too_many', ['max' => self::MAX_LINES]), 422);
        }
        $known = ProductVariant::whereIn('id', array_keys($items))->whereHas('product', fn ($p) => $p->where('status', 'active'))->pluck('id')->all();
        if (count($known) !== count($items)) {
            throw new DomainException('repeat_order_item_unknown', __('repeat_orders.err.item_unknown'), 422);
        }

        return $items;
    }

    /**
     * Delivery needs one of the customer's own addresses; pickup needs a branch that is open and offers pickup. A disabled branch is never offered.
     *
     * @return array{fulfillment_type: string, address_id: ?string, branch_id: ?string}
     */
    private function checkFulfillment(User $user, array $data, bool $strict): array
    {
        $type = ($data['fulfillment_type'] ?? 'delivery') === 'pickup' ? 'pickup' : 'delivery';
        if ($type === 'delivery') {
            $address = isset($data['address_id']) && is_string($data['address_id']) ? UserAddress::where('user_id', $user->id)->whereKey($data['address_id'])->first() : null;
            if (! $address && $strict) {
                throw new DomainException('address_required', __('repeat_orders.err.address'), 422);
            }

            return ['fulfillment_type' => 'delivery', 'address_id' => $address?->id, 'branch_id' => null];
        }
        $branch = isset($data['branch_id']) && is_string($data['branch_id']) ? Branch::active()->where('pickup_enabled', true)->whereKey($data['branch_id'])->first() : null;
        if (! $branch && $strict) {
            throw new DomainException('branch_required', __('repeat_orders.err.branch'), 422);
        }

        return ['fulfillment_type' => 'pickup', 'address_id' => null, 'branch_id' => $branch?->id];
    }

    private function checkStartDate(string $date): string
    {
        $today = BusinessTime::now()->startOfDay();
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::parse($date, BusinessTime::zone())->startOfDay() : null;
        if (! $d || $d->lessThanOrEqualTo($today) || $d->greaterThan($today->addDays(90))) {
            throw new DomainException('repeat_order_date', __('repeat_orders.err.date'), 422);
        }

        return $d->toDateString();
    }

    /** The method must be one the checkout offers for this plan today (the same quote the scheduler uses). */
    private function checkPayment(User $user, array $items, array $plan, string $method): void
    {
        if (! in_array($method, self::METHODS, true)) {
            throw new DomainException('payment_method_unavailable', __('repeat_orders.err.payment_unavailable'), 422);
        }
        $quote = $this->quoter->quote($user, $items, $plan);
        $offered = collect($quote->paymentMethods);
        if ($offered->isNotEmpty() && ! $offered->contains(fn ($m) => $m['code'] === $method && $m['available'])) {
            throw new DomainException('payment_method_unavailable', __('repeat_orders.err.payment_unavailable'), 422);
        }
        if ($offered->isEmpty() && ! in_array($method, $plan['fulfillment_type'] === 'pickup' ? ['sadad', 'pay_at_pickup', 'fawran'] : ['sadad', 'cod', 'fawran'], true)) {
            throw new DomainException('payment_method_unavailable', __('repeat_orders.err.payment_unavailable'), 422);
        }
    }

    /**
     * Saves today's total of a plan (with its saving and delivery), which the reminder compares against, and for delivery the branch that would
     * serve it, so that branch's team sees the plan and plans its stock before the first order (the placer keeps it up to date afterwards).
     */
    private function refreshEstimate(User $user, RepeatOrder $plan): void
    {
        $quote = $this->quoter->quote($user, RepeatOrderQuoter::itemsOf($plan), RepeatOrderQuoter::planOf($plan));
        $changes = ['last_estimated_total' => $quote->lines()->isEmpty() ? null : $quote->grandTotal()->toDecimal()];
        if ($plan->fulfillment_type === 'delivery' && isset($quote->plans[0])) {
            $changes['branch_id'] = $quote->plans[0]->branch->id;
        }
        $plan->update($changes);
    }

    /** @return list<array{variant_id: string, name: string, requested: int, available: int}> */
    private function unavailableOf(Quote $q): array
    {
        return collect($q->errors)->filter(fn ($e) => in_array($e['code'], ['item_unavailable', 'insufficient_stock'], true))
            ->map(fn ($e) => ['variant_id' => (string) ($e['variant_id'] ?? ''), 'name' => (string) ($e['name'] ?? ''),
                'requested' => (int) ($e['requested'] ?? 0), 'available' => (int) ($e['available'] ?? 0)])->values()->all();
    }

    private function maxQty(): int
    {
        return (int) config('platform.checkout.max_quantity_per_line');
    }

    /** @return array<int|string, mixed> */
    private function relations(): array
    {
        return ['items.variant.product.translations', 'items.variant.product.images', 'items.variant.images', 'address', 'branch', 'lastOrder'];
    }
}

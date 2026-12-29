<?php

namespace App\Domain\RunningLow\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CatalogPresenter;
use App\Domain\Checkout\Services\CartService;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Services\NotificationRules;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Pricing\Services\PriceResolver;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Services\RepeatOrderSettings;
use App\Domain\RunningLow\Models\RunningLowMute;
use App\Domain\RunningLow\Models\RunningLowReminder;
use App\Domain\RunningLow\Models\RunningLowReminderItem;
use App\Support\BusinessTime;
use App\Support\DomainException;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Running low?" (قرب يخلص؟): a gentle, grouped reminder when things a customer buys again and again are about to run out, and a one-tap
 * "Reorder these" screen. docs/api/RUNNING_LOW.md.
 *
 *  - At most one reminder per customer per `min_gap_days` (default 7), never in the quiet hours (default 22:00 to 09:00 Qatar), one a day at
 *    the very most whatever runs twice (unique customer + date).
 *  - A product is named once per purchase cycle: after a reminder, it waits for the next purchase.
 *  - Muted products, or all reminders muted, are never named; nor is a product the customer's active repeat order already brings.
 *  - Messages go through NotificationService: the admin's Notification controls and the customer's consent decide what is sent.
 */
class RunningLowService
{
    public const EVENT = 'running_low.reminder';

    /** At most this many products in one reminder and on the screen. */
    public const MAX_ITEMS = 12;

    public function __construct(
        private readonly RunningLowSettings $settings,
        private readonly RunningLowPredictor $predictor,
        private readonly NotificationService $notifications,
        private readonly PriceResolver $prices,
    ) {}

    public function assertEnabled(): void
    {
        if (! $this->settings->enabled()) {
            throw new DomainException('running_low_off', __('reminders.err.off'), 404);
        }
    }

    /**
     * The customer's products running low now (due within the lead days, or up to three weeks overdue), soonest first, each with whether the
     * customer muted it. Muted products (or everything, when all reminders are muted) are left out unless `$withMuted`.
     *
     * @return Collection<string, array{product_id: string, variant_id: string, last_on: string, last_quantity: int, purchases: int, interval_days: int, basis: string, due_on: string, muted: bool}>
     */
    public function due(User $user, ?CarbonImmutable $today = null, bool $withMuted = false): Collection
    {
        $today ??= BusinessTime::now();
        $from = $today->subDays(RunningLowSettings::STALE_DAYS)->toDateString();
        $until = $today->addDays($this->settings->leadDays())->toDateString();
        $predicted = $this->predictor->forUser($user, $today)->filter(fn ($p) => $p['due_on'] >= $from && $p['due_on'] <= $until);
        $muted = $predicted->isEmpty() ? collect() : RunningLowMute::where('user_id', $user->id)->pluck('product_id');
        $allMuted = $muted->contains(fn ($v) => $v === null);
        // Nothing to look up when nothing is due, or when every reminder is muted and muted ones are not wanted.
        $ids = $predicted->isEmpty() || ($allMuted && ! $withMuted) ? [] : $predicted->keys()->all();
        $active = $ids === [] ? collect() : Product::whereIn('id', $ids)->where('status', 'active')->pluck('id')->flip();
        $covered = $ids === [] ? collect() : DB::table('repeat_order_items as ri')->join('repeat_orders as r', 'r.id', '=', 'ri.repeat_order_id')
            ->join('product_variants as v', 'v.id', '=', 'ri.product_variant_id')
            ->where('r.user_id', $user->id)->where('r.status', RepeatOrder::ACTIVE)->pluck('v.product_id')->flip();

        return $predicted->filter(fn ($p, $id) => $active->has($id) && ! $covered->has($id) && ($withMuted || ! $muted->contains(fn ($v) => $v === $id)))
            ->map(fn ($p) => $p + ['muted' => $allMuted || $muted->contains(fn ($v) => $v === $p['product_id'])])
            ->sortBy('due_on')->take(self::MAX_ITEMS);
    }

    /** What a reminder today would name: due, and not already named since the customer last bought it. */
    public function remindable(User $user, ?CarbonImmutable $today = null): Collection
    {
        $due = $this->due($user, $today);
        if ($due->isEmpty()) {
            return $due;
        }
        $named = DB::table('running_low_reminder_items as i')->join('running_low_reminders as r', 'r.id', '=', 'i.reminder_id')
            ->where('r.user_id', $user->id)->whereIn('i.product_id', $due->keys())->groupBy('i.product_id')
            ->selectRaw('i.product_id, max(r.sent_on) as last_named')->pluck('last_named', 'i.product_id');

        return $due->filter(fn ($p, $id) => ! isset($named[$id]) || substr((string) $named[$id], 0, 10) < $p['last_on']);
    }

    // ── The daily job ────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array{checked: int, sent: int} */
    public function tick(?CarbonImmutable $now = null, int $limit = 2000): array
    {
        $out = ['checked' => 0, 'sent' => 0];
        $now = ($now ?? BusinessTime::now())->setTimezone(BusinessTime::zone());
        if (! $this->settings->enabled() || ! app(NotificationRules::class)->enabled(self::EVENT) || $this->settings->quietAt($now)) {
            return $out;
        }
        $today = $now->toDateString();
        $gapSince = $now->subDays($this->settings->minGapDays());
        // Customers who bought in the last 400 days, agreed to offers, have not muted everything and had no reminder within the gap.
        $users = User::query()->whereNotNull('marketing_consent_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('orders')->whereColumn('orders.user_id', 'users.id')
                ->where('orders.placed_at', '>=', $now->subDays(RunningLowPredictor::LOOKBACK_DAYS)))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('running_low_mutes')->whereColumn('running_low_mutes.user_id', 'users.id')->whereNull('running_low_mutes.product_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('running_low_reminders')->whereColumn('running_low_reminders.user_id', 'users.id')
                ->where(fn ($w) => $w->where('running_low_reminders.sent_at', '>', $gapSince)->orWhere('running_low_reminders.sent_on', $today)))
            ->orderBy('users.id')->limit($limit * 4)->get();
        foreach ($users as $user) {
            if ($out['checked'] >= $limit) {
                break;
            }
            // Checked once a day: a customer with nothing running low is not looked at again every hour.
            if (! Cache::add('running-low:checked:'.$user->id.':'.$today, 1, now()->addHours(20))) {
                continue;
            }
            $out['checked']++;
            if (! $user->isActive()) {
                continue;
            }
            if ($this->remind($user, $now)) {
                $out['sent']++;
            }
        }

        return $out;
    }

    /** Sends the customer's grouped reminder now, if anything is running low. True when something went out. */
    public function remind(User $user, ?CarbonImmutable $now = null): bool
    {
        $now ??= BusinessTime::now();
        $items = $this->remindable($user, $now);
        if ($items->isEmpty()) {
            return false;
        }
        try {
            $reminder = DB::transaction(function () use ($user, $now, $items) {
                $r = RunningLowReminder::create(['user_id' => $user->id, 'sent_on' => $now->toDateString(), 'sent_at' => now()]);
                foreach ($items as $p) {
                    RunningLowReminderItem::create(['reminder_id' => $r->id, 'product_id' => $p['product_id'], 'due_on' => $p['due_on'], 'interval_days' => $p['interval_days'], 'basis' => $p['basis']]);
                }

                return $r;
            });
        } catch (UniqueConstraintViolationException) {
            return false; // another run reminded this customer today
        }
        $names = Product::with('translations')->whereIn('id', $items->keys())->get()->keyBy('id');
        $byLocale = [];
        foreach ((array) config('platform.supported_locales', ['en', 'ar']) as $l) {
            $list = $items->keys()->map(fn ($id) => (string) $names->get($id)?->trans('name', $l))->filter()->values();
            $byLocale[$l] = ['products' => $list->take(2)->implode($l === 'ar' ? ' و' : ' and ').($list->count() > 2 ? ' '.trans('reminders.notify.and_more', ['count' => $list->count() - 2], $l) : ''),
                'count' => $list->count()];
        }
        $mine = $byLocale[$user->preferredLocale()] ?? reset($byLocale) ?: [];
        $channels = $this->notifications->notify($user, self::EVENT, $mine + ['deep_link' => 'albahar://running-low?r='.$reminder->id, 'reference' => $reminder->id, 'by_locale' => $byLocale]);
        if ($channels === []) {
            $reminder->delete(); // nothing reached the customer (switched off, no consent): it does not count against the weekly cap

            return false;
        }
        $reminder->update(['channels' => $channels]);

        return true;
    }

    // ── The "Reorder these" screen ───────────────────────────────────────────────────────────────────────────────────

    public function screen(User $user, ?string $reminderId, ?Branch $branch, CatalogPresenter $catalog): array
    {
        if ($reminderId) {
            $this->opened($user, $reminderId);
        }
        $due = $this->due($user);
        $products = Product::active()->whereIn('id', $due->keys())
            ->with(['translations', 'brand', 'images' => fn ($i) => $i->limit(1), 'variants' => fn ($v) => $v->where('status', 'active')])->get()->keyBy('id');
        $cards = collect($catalog->cards($products->values(), $branch))->keyBy('id');
        $stock = $catalog->stockMap($products->flatMap(fn ($p) => $p->variants->pluck('id'))->all(), $branch?->id);
        $today = BusinessTime::now()->startOfDay();
        $rows = [];
        foreach ($due as $id => $p) {
            $product = $products->get($id);
            if (! $product || ! isset($cards[$id])) {
                continue;
            }
            $variant = $product->variants->firstWhere('id', $p['variant_id']) ?? $product->variants->first();
            $available = $variant && $this->prices->availability($variant, $branch)->purchasable && ($stock[$variant->id] ?? 0) > 0;
            $days = (int) $today->diffInDays(CarbonImmutable::parse($p['due_on']), false);
            $rows[] = ['product' => $cards[$id], 'variant_id' => $variant?->id, 'quantity' => max(1, $p['last_quantity']), 'last_ordered_on' => $p['last_on'],
                'due_on' => $p['due_on'], 'days_left' => $days, 'due_label' => $days < 0 ? __('reminders.screen.overdue') : trans_choice('reminders.screen.days_left', $days, ['count' => $days]),
                'basis' => $p['basis'], 'interval_days' => $p['interval_days'], 'available' => $available,
                'note' => $available ? null : __('reminders.screen.unavailable')];
        }

        return ['items' => $rows, 'can_repeat' => app(RepeatOrderSettings::class)->enabled(), 'all_muted' => $this->allMuted($user)];
    }

    /**
     * "Reorder these": puts the chosen items in the cart at today's prices; anything that cannot be added is skipped with a plain note.
     *
     * @param  list<array{variant_id: string, quantity: int}>  $items
     */
    public function reorder(User $user, array $items, ?string $reminderId, CartService $carts): array
    {
        $added = 0;
        $skipped = [];
        // Out of stock everywhere: not put in the cart (the cart itself would take it and the checkout would refuse it later).
        $stock = app(CatalogPresenter::class)->stockMap(array_map(fn ($r) => (string) $r['variant_id'], $items), null);
        foreach ($items as $row) {
            if (($stock[(string) $row['variant_id']] ?? 0) <= 0) {
                $name = ProductVariant::with('product.translations')->find($row['variant_id'])?->product?->trans('name');
                $skipped[] = ['variant_id' => (string) $row['variant_id'], 'name' => (string) $name, 'reason' => __('reminders.screen.unavailable')];

                continue;
            }
            try {
                $carts->add($user, (string) $row['variant_id'], max(1, (int) $row['quantity']));
                $added++;
            } catch (DomainException $e) {
                $name = ProductVariant::with('product.translations')->find($row['variant_id'])?->product?->trans('name');
                $skipped[] = ['variant_id' => (string) $row['variant_id'], 'name' => (string) $name, 'reason' => $e->getMessage()];
            }
        }
        if ($reminderId && $added > 0) {
            RunningLowReminder::where('user_id', $user->id)->whereKey($reminderId)->whereNull('reordered_at')->update(['reordered_at' => now(), 'opened_at' => DB::raw('coalesce(opened_at, now())')]);
        }

        return ['added' => $added, 'skipped' => $skipped, 'cart' => $carts->present($carts->current($user))];
    }

    public function opened(User $user, string $reminderId): void
    {
        RunningLowReminder::where('user_id', $user->id)->whereKey($reminderId)->whereNull('opened_at')->update(['opened_at' => now()]);
    }

    // ── Mutes ────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function preferences(User $user): array
    {
        $mutes = RunningLowMute::where('user_id', $user->id)->with('product.translations')->latest('created_at')->get();

        return ['all_muted' => $mutes->contains(fn ($m) => $m->product_id === null),
            'muted_products' => $mutes->filter(fn ($m) => $m->product_id !== null && $m->product)->map(fn ($m) => ['product_id' => $m->product_id, 'name' => (string) $m->product->trans('name')])->values()->all()];
    }

    public function allMuted(User $user): bool
    {
        return RunningLowMute::where('user_id', $user->id)->whereNull('product_id')->exists();
    }

    public function mute(User $user, ?string $productId): void
    {
        try {
            RunningLowMute::firstOrCreate(['user_id' => $user->id, 'product_id' => $productId]);
        } catch (UniqueConstraintViolationException) {
            // already muted (a double tap)
        }
    }

    public function unmute(User $user, ?string $productId): void
    {
        RunningLowMute::where('user_id', $user->id)->when($productId === null, fn ($q) => $q->whereNull('product_id'), fn ($q) => $q->where('product_id', $productId))->delete();
    }

    // ── Dashboard numbers ────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array{sent: int, opened: int, reordered: int, open_rate: float, reorder_rate: float, top: list<array{product_id: string, name: string, count: int}>} */
    public function stats(int $days = 30): array
    {
        $since = now()->subDays($days);
        $base = RunningLowReminder::where('sent_at', '>=', $since);
        $sent = (clone $base)->count();
        $opened = (clone $base)->whereNotNull('opened_at')->count();
        // Reordered: the customer placed an order with one of the named products within 7 days of the reminder.
        $reordered = (int) DB::table('running_low_reminders as r')->where('r.sent_at', '>=', $since)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('orders as o')->join('order_items as oi', 'oi.order_id', '=', 'o.id')
                ->join('running_low_reminder_items as ri', fn ($j) => $j->on('ri.product_id', '=', 'oi.product_id')->on('ri.reminder_id', '=', 'r.id'))
                ->whereColumn('o.user_id', 'r.user_id')->whereColumn('o.placed_at', '>=', 'r.sent_at')
                ->whereRaw("o.placed_at <= r.sent_at + interval '7 days'")->whereNotIn('o.status', ['pending_payment', 'cancelled']))
            ->count();
        $top = DB::table('running_low_reminder_items as i')->join('running_low_reminders as r', 'r.id', '=', 'i.reminder_id')->where('r.sent_at', '>=', $since)
            ->groupBy('i.product_id')->selectRaw('i.product_id, count(*) as n')->orderByDesc('n')->limit(8)->get();
        $names = Product::with('translations')->whereIn('id', $top->pluck('product_id'))->get()->keyBy('id');

        return ['sent' => $sent, 'opened' => $opened, 'reordered' => $reordered,
            'open_rate' => $sent ? round($opened * 100 / $sent, 1) : 0.0, 'reorder_rate' => $sent ? round($reordered * 100 / $sent, 1) : 0.0,
            'top' => $top->map(fn ($t) => ['product_id' => (string) $t->product_id, 'name' => (string) $names->get($t->product_id)?->trans('name'), 'count' => (int) $t->n])->all()];
    }
}

<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\Notifications\Services\NotificationRules;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Services\PaymentLinks;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The customer's messages about a repeat order. Each goes through NotificationService, so the admin's Notification controls (per event and
 * channel) and the customer's own preferences decide what is sent; the words are in lang/{en,ar}/notifications.php (`repeat_order.*`).
 * Every message carries both languages (a phone shows the language of its app) and a link to the plan or the order.
 */
class RepeatOrderNotifier
{
    public function __construct(private readonly NotificationService $notifications, private readonly RepeatOrderSettings $settings) {}

    /**
     * The day before: what goes out tomorrow, today's total, a note when the total moved a lot or something is missing, and Skip / Edit.
     *
     * @param  list<array<string, mixed>>  $unavailable
     */
    public function reminder(RepeatOrder $plan, string $date, ?Money $total, ?Money $before, bool $changedMuch, array $unavailable): array
    {
        $items = (int) $plan->items->sum('quantity');

        return $this->send($plan, 'repeat_order.reminder', fn (string $l) => [
            'date' => $this->day($date, $l),
            'time' => $this->settings->placeTime(),
            'count' => $items,
            'total' => $total?->format($l) ?? '—',
            'note' => trim(($changedMuch && $before && $total ? trans('repeat_orders.notify.total_changed', ['before' => $before->format($l), 'now' => $total->format($l)], $l).' ' : '')
                .($unavailable !== [] ? trans('repeat_orders.notify.unavailable', ['items' => $this->names($unavailable, $l)], $l) : '')),
        ], ['deep_link' => 'albahar://repeat-orders/'.$plan->id, 'reference' => $plan->id]);
    }

    /** @param list<array<string, mixed>> $missing */
    public function placed(RepeatOrder $plan, Order $order, array $missing): array
    {
        $sent = $this->send($plan, 'repeat_order.placed', fn (string $l) => [
            'order_number' => $order->number,
            'total' => Money::of((string) $order->grand_total)->format($l),
            'note' => $missing !== [] ? trans('repeat_orders.notify.missing', ['items' => $this->names($missing, $l)], $l) : '',
        ], ['deep_link' => 'albahar://orders/'.$order->id, 'reference' => $order->id]);
        $this->paymentLink($order);

        return $sent;
    }

    public function skipped(RepeatOrder $plan, string $date, string $reason): array
    {
        return $this->send($plan, 'repeat_order.skipped', fn (string $l) => [
            'date' => $this->day($date, $l), 'reason' => trans('repeat_orders.reason.'.$reason, [], $l), 'next' => $this->day($plan->next_date->toDateString(), $l),
        ], ['deep_link' => 'albahar://repeat-orders/'.$plan->id, 'reference' => $plan->id]);
    }

    public function paused(RepeatOrder $plan, string $reason): array
    {
        return $this->send($plan, 'repeat_order.paused', fn (string $l) => ['reason' => trans('repeat_orders.reason.'.$reason, [], $l)],
            ['deep_link' => 'albahar://repeat-orders/'.$plan->id, 'reference' => $plan->id]);
    }

    /** The team stopped the plan (dashboard): the customer hears it from us, never finds out by a missing order. */
    public function cancelledByStaff(RepeatOrder $plan): array
    {
        return $this->send($plan, 'repeat_order.cancelled', fn (string $l) => [], ['deep_link' => 'albahar://repeat-orders/'.$plan->id, 'reference' => $plan->id]);
    }

    /** A card order waits for its payment: the usual payment link (push, inbox and SMS), on the normal card window. */
    private function paymentLink(Order $order): void
    {
        if ($order->payment_method !== 'sadad' || ! $order->user || ! app(NotificationRules::class)->enabled('payment.link')) {
            return;
        }
        $link = app(PaymentLinks::class)->for($order);
        if (! $link) {
            return;
        }
        $this->notifications->notify($order->user, 'payment.link', ['order_number' => $order->number, 'name' => $order->customer_name,
            'total' => Money::of((string) $order->grand_total)->format(), 'link' => $link['url'], 'deep_link' => 'albahar://orders/'.$order->id, 'reference' => $order->id],
            ['push', 'in_app', 'sms']);
    }

    /**
     * @param  callable(string): array<string, mixed>  $words  placeholders in one language
     * @param  array<string, mixed>  $common
     */
    private function send(RepeatOrder $plan, string $event, callable $words, array $common): array
    {
        $user = $plan->user;
        if (! $user) {
            return [];
        }
        $byLocale = [];
        foreach ((array) config('platform.supported_locales', ['en', 'ar']) as $locale) {
            $byLocale[$locale] = $words($locale);
        }
        $mine = $byLocale[$user->preferredLocale()] ?? reset($byLocale) ?: [];

        return $this->notifications->notify($user, $event, $mine + $common + ['by_locale' => $byLocale]);
    }

    private function day(string $date, string $locale): string
    {
        return CarbonImmutable::parse($date)->locale($locale)->translatedFormat('l j F');
    }

    /** @param list<array<string, mixed>> $rows */
    private function names(array $rows, string $locale): string
    {
        $names = collect($rows)->map(fn ($r) => (string) ($locale === 'ar' ? ($r['name_ar'] ?? $r['name_en'] ?? '') : ($r['name_en'] ?? '')))->filter()->unique()->values();
        $shown = $names->take(3)->implode($locale === 'ar' ? '، ' : ', ');

        return $names->count() > 3 ? $shown.' '.trans('repeat_orders.notify.and_more', ['count' => $names->count() - 3], $locale) : $shown;
    }
}

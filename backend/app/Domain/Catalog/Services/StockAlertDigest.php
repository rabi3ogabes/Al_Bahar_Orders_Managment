<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\StockAlert;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationRules;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Settings\Services\Settings;
use App\Support\BusinessTime;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends what {@see StockAlertNotifier} found, the calm way (docs/api/STOCK_ALERTS.md):
 *
 *  - At most ONE stock message per customer per day (Qatar day), when "One message a day" is on (default). Everything that came true for the customer in the
 *    same pass goes in that one message: one item = the usual "Back in stock" or "Price drop" message, several = one "Good news on N items" message
 *    (`stock.digest`) that opens the customer's alerts. A customer already told today keeps their alerts untouched; the next pass after midnight decides
 *    again with the stock and prices of that moment.
 *  - The weekly cap of price drops still holds (biggest fall first), counted in messages, a digest included.
 *  - Claiming and the message are one transaction: an alert is announced once even when two passes run at the same time, and a message that fails to be
 *    made gives its alerts back.
 *
 * Also the owner's switches of this step (Settings > Notifications): one message a day, watch the prices of wishlist products, and treat the start of a deal
 * as news on its own.
 */
final class StockAlertDigest
{
    public const DAILY = 'alerts.daily_digest';

    public const WISHLIST = 'alerts.wishlist_watch';

    public const DEAL_START = 'alerts.deal_start';

    private const STOCK_EVENTS = ['stock.back_in_stock', 'stock.price_drop', 'stock.digest'];

    /** Product names written out in a digest; the rest is "and N more". */
    private const NAMES_SHOWN = 3;

    public function __construct(
        private readonly Settings $settings,
        private readonly StockAlertSettings $alertSettings,
        private readonly NotificationService $notify,
        private readonly NotificationRules $rules,
    ) {}

    public function dailyDigest(): bool
    {
        return (bool) $this->settings->get(self::DAILY, true);
    }

    public function watchWishlist(): bool
    {
        return (bool) $this->settings->get(self::WISHLIST, true);
    }

    public function dealStartCounts(): bool
    {
        return (bool) $this->settings->get(self::DEAL_START, true);
    }

    /**
     * Settings > Notifications rows (after the quiet hours of the alerts).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        return [
            self::DAILY => ['type' => 'bool', 'rules' => ['boolean'], 'default' => true, 'label' => 'stock_alerts.setting.daily_digest', 'hint' => 'stock_alerts.setting_hint.daily_digest', 'messages' => []],
            self::WISHLIST => ['type' => 'bool', 'rules' => ['boolean'], 'default' => true, 'label' => 'stock_alerts.setting.wishlist_watch', 'hint' => 'stock_alerts.setting_hint.wishlist_watch', 'messages' => []],
            self::DEAL_START => ['type' => 'bool', 'rules' => ['boolean'], 'default' => true, 'label' => 'stock_alerts.setting.deal_start', 'hint' => 'stock_alerts.setting_hint.deal_start', 'messages' => []],
        ];
    }

    /**
     * @param  list<array{alert: StockAlert, type: string, now?: Money, was?: Money, ratio?: float}>  $found  alerts whose news is true now
     * @return array{back_in_stock: int, price_drop: int} alerts announced
     */
    public function send(array $found): array
    {
        $out = [StockAlert::BACK_IN_STOCK => 0, StockAlert::PRICE_DROP => 0];
        if ($found === []) {
            return $out;
        }
        $byUser = [];
        foreach ($found as $c) {
            $byUser[$c['alert']->user_id][] = $c;
        }
        $userIds = array_map('strval', array_keys($byUser));
        $week = $this->messagesSince($userIds, ['stock.price_drop', 'stock.digest'], now()->subDays(7));
        $today = $this->dailyDigest() ? $this->messagesSince($userIds, self::STOCK_EVENTS, BusinessTime::now()->startOfDay()) : [];
        foreach ($byUser as $userId => $list) {
            if (($today[$userId] ?? 0) > 0) {
                continue; // already told today: the news waits for tomorrow (and is only sent if it is still true then)
            }
            $back = array_values(array_filter($list, fn (array $c) => $c['type'] === StockAlert::BACK_IN_STOCK));
            $drops = array_values(array_filter($list, fn (array $c) => $c['type'] === StockAlert::PRICE_DROP));
            usort($drops, fn (array $a, array $b) => ($b['ratio'] ?? 0) <=> ($a['ratio'] ?? 0)); // the biggest fall first when the cap allows only some
            $drops = array_slice($drops, 0, max(0, $this->alertSettings->weeklyCap() - ($week[$userId] ?? 0)));
            $list = [...$back, ...$drops];
            if ($list === []) {
                continue;
            }
            $groups = $this->dailyDigest() ? [$list] : array_map(fn (array $c) => [$c], $list);
            foreach ($groups as $group) {
                foreach ($this->deliver($group) as $type) {
                    $out[$type]++;
                }
            }
        }

        return $out;
    }

    /**
     * Claims the alerts of one customer and makes ONE message about those this pass won.
     *
     * @param  non-empty-list<array{alert: StockAlert, type: string, now?: Money, was?: Money, ratio?: float}>  $group
     * @return list<string> the types of the alerts announced
     */
    private function deliver(array $group): array
    {
        $digestOn = count($group) > 1 && $this->rules->enabled('stock.digest');
        if (count($group) > 1 && ! $digestOn) {
            $group = [$group[0]]; // the grouped message is switched off: the most important item today, the rest another day
        }
        try {
            return DB::transaction(function () use ($group) {
                $won = array_values(array_filter($group, fn (array $c) => $this->claim($c) === 1));
                if ($won === []) {
                    return [];
                }
                $user = $won[0]['alert']->user;
                count($won) === 1 ? $this->notifyOne($user, $won[0]) : $this->notifyMany($user, $won);

                return array_map(fn (array $c) => $c['type'], $won);
            });
        } catch (Throwable $e) {
            report($e); // the transaction gave the alerts back: they are tried again on the next pass

            return [];
        }
    }

    /** One UPDATE that only matches an alert nobody else has handled; 1 = this pass won it. @param  array{alert: StockAlert, type: string, now?: Money}  $c */
    private function claim(array $c): int
    {
        $alert = $c['alert'];
        if ($c['type'] === StockAlert::BACK_IN_STOCK) {
            return StockAlert::whereKey($alert->id)->whereNull('notified_at')->update(['notified_at' => now()]);
        }

        return StockAlert::whereKey($alert->id)->where('reference_price', $alert->reference_price)
            ->update(['reference_price' => $c['now']?->toDecimal(), 'notified_at' => now()]);
    }

    /** @param  array{alert: StockAlert, type: string, now?: Money, was?: Money}  $c */
    private function notifyOne(User $user, array $c): void
    {
        $product = $c['alert']->variant->product;
        $byLocale = [];
        foreach ($this->locales() as $locale) {
            $byLocale[$locale] = ['product' => (string) $product->trans('name', $locale)]
                + (isset($c['now'], $c['was']) ? ['price' => $c['now']->format($locale), 'was' => $c['was']->format($locale),
                    'percent' => (string) (int) floor(($c['was']->minor - $c['now']->minor) * 100 / max(1, $c['was']->minor))] : []);
        }
        $event = $c['type'] === StockAlert::BACK_IN_STOCK ? 'stock.back_in_stock' : 'stock.price_drop';
        $this->notify->notify($user, $event, ['deep_link' => 'albahar://products/'.$product->id, 'reference' => $c['alert']->id, 'by_locale' => $byLocale]
            + $byLocale[$user->preferredLocale()]);
    }

    /** @param  list<array{alert: StockAlert, type: string}>  $won */
    private function notifyMany(User $user, array $won): void
    {
        $byLocale = [];
        foreach ($this->locales() as $locale) {
            $names = array_values(array_unique(array_map(fn (array $c) => (string) $c['alert']->variant->product->trans('name', $locale), $won)));
            $shown = implode($locale === 'ar' ? '، ' : ', ', array_slice($names, 0, self::NAMES_SHOWN));
            $more = count($names) - self::NAMES_SHOWN;
            $byLocale[$locale] = ['count' => (string) count($won),
                'products' => $more > 0 ? __('stock_alerts.notifications.more', ['names' => $shown, 'count' => $more], $locale) : $shown];
        }
        $this->notify->notify($user, 'stock.digest', ['deep_link' => 'albahar://alerts', 'reference' => $won[0]['alert']->id,
            'alerts' => array_map(fn (array $c) => $c['alert']->id, $won), 'by_locale' => $byLocale] + $byLocale[$user->preferredLocale()]);
    }

    /** @return list<string> */
    private function locales(): array
    {
        return array_values((array) config('platform.supported_locales'));
    }

    /**
     * Stock messages each customer got since a moment, whichever way they were reached (the inbox entry or the push), so the limits hold for a customer who
     * switched the inbox off too.
     *
     * @param  list<string>  $userIds
     * @param  list<string>  $events
     * @return array<string, int>
     */
    private function messagesSince(array $userIds, array $events, DateTimeInterface $since): array
    {
        $inbox = Notification::whereIn('user_id', $userIds)->whereIn('event', $events)->where('created_at', '>=', $since)->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');
        $push = DB::table('notification_logs')->whereIn('user_id', $userIds)->whereIn('event', $events)->where('channel', 'push')->where('created_at', '>=', $since)
            ->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');
        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = max((int) ($inbox[$id] ?? 0), (int) ($push[$id] ?? 0));
        }

        return $out;
    }
}

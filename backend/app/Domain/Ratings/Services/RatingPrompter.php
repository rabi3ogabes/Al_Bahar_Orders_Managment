<?php

namespace App\Domain\Ratings\Services;

use App\Domain\Catalog\Services\StockAlertSettings;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Orders\Enums\FulfillmentStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Ratings\Models\OrderRating;
use App\Domain\Ratings\Models\RatingPrompt;
use App\Domain\Ratings\Support\RatingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "How was your order?" (scheduler `ratings:prompt`, every 10 minutes): asked once, the set number of minutes after the order was delivered or
 * collected, with one reminder after the set days when there is still no rating. Nothing goes out during the quiet hours of Settings > Notifications
 * (it waits for the next pass), and a question more than 48 hours late (the scheduler was down) is dropped, never sent late.
 */
final class RatingPrompter
{
    private const GRACE_HOURS = 48;

    private const BATCH = 200;

    public function __construct(private readonly RatingSettings $settings, private readonly NotificationService $notify) {}

    /** @return array{requested: int, reminded: int, skipped?: string} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (! $this->settings->enabled()) {
            return ['requested' => 0, 'reminded' => 0, 'skipped' => 'off'];
        }
        if (app(StockAlertSettings::class)->quietHours()->contains($now)) {
            return ['requested' => 0, 'reminded' => 0, 'skipped' => 'quiet'];
        }

        return ['requested' => $this->requests($now), 'reminded' => $this->reminders($now)];
    }

    private function requests(CarbonImmutable $now): int
    {
        $cut = $now->subMinutes($this->settings->delayMinutes());
        $floor = $cut->subHours(self::GRACE_HOURS);
        $orderIds = OrderFulfillment::query()
            ->where(fn ($w) => $w->where(fn ($d) => $d->where('status', FulfillmentStatus::Delivered->value)->whereBetween('delivered_at', [$floor, $cut]))
                ->orWhere(fn ($p) => $p->where('status', FulfillmentStatus::PickedUp->value)->whereBetween('picked_up_at', [$floor, $cut])))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rating_prompts')->whereColumn('rating_prompts.order_id', 'order_fulfillments.order_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_ratings')->whereColumn('order_ratings.order_id', 'order_fulfillments.order_id'))
            ->distinct()->limit(self::BATCH)->pluck('order_id');
        $sent = 0;
        foreach (Order::query()->with('user')->whereIn('id', $orderIds)->whereNotNull('user_id')
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Returned->value])->get() as $order) {
            $claimed = DB::table('rating_prompts')->insertOrIgnore(['id' => (string) str()->uuid(), 'order_id' => $order->id, 'user_id' => $order->user_id,
                'arrived_at' => $cut, 'requested_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            if ($claimed === 1 && $order->user instanceof User) {
                $sent += $this->send($order->user, $order, 'rating.request');
            }
        }

        return $sent;
    }

    private function reminders(CarbonImmutable $now): int
    {
        $days = $this->settings->reminderDays();
        if ($days === 0) {
            return 0;
        }
        $due = RatingPrompt::query()->whereNull('reminded_at')->whereNotNull('requested_at')
            ->where('requested_at', '<=', $now->subDays($days))->where('requested_at', '>=', $now->subDays($this->settings->windowDays())->addHours(12))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_ratings')->whereColumn('order_ratings.order_id', 'rating_prompts.order_id'))
            ->limit(self::BATCH)->get();
        $sent = 0;
        foreach ($due as $prompt) {
            if (RatingPrompt::whereKey($prompt->id)->whereNull('reminded_at')->update(['reminded_at' => $now]) !== 1) {
                continue;
            }
            $order = Order::query()->with('user')->find($prompt->order_id);
            if ($order?->user instanceof User && ! OrderRating::where('order_id', $order->id)->exists()) {
                $sent += $this->send($order->user, $order, 'rating.reminder');
            }
        }

        return $sent;
    }

    private function send(User $user, Order $order, string $event): int
    {
        try {
            $channels = $this->notify->notify($user, $event, ['name' => RatingService::firstName($user->name), 'order_number' => (string) $order->number,
                'deep_link' => 'albahar://orders/'.$order->id.'?rate=1', 'reference' => $order->id]);

            return $channels === [] ? 0 : 1;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}

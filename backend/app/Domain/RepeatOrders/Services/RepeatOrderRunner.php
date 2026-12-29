<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\Orders\Models\Cart;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Models\RepeatOrderRun;
use App\Support\BusinessTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The repeat-order scheduler (`repeat-orders:tick`, every five minutes). Two jobs, both idempotent per plan and date:
 *  - the day before, from the reminder time (default 18:00 Qatar): one reminder per plan and date (repeat_order_runs.reminded_at);
 *  - on the day, from the placing time (default 08:00 Qatar): the order, through RepeatOrderPlacer (unique run per date + the checkout's
 *    idempotency key `repeat:{plan}:{date}`), so running twice, or on two servers, never makes two orders.
 * A date the scheduler missed entirely (the server was down all day) is not placed late: it is recorded as skipped and the plan moves on.
 */
class RepeatOrderRunner
{
    public function __construct(
        private readonly RepeatOrderSettings $settings,
        private readonly RepeatOrderPlacer $placer,
        private readonly RepeatOrderNotifier $notifier,
    ) {}

    /** @return array{reminded: int, placed: int, failed: int, missed: int} */
    public function tick(?CarbonImmutable $now = null): array
    {
        $out = ['reminded' => 0, 'placed' => 0, 'failed' => 0, 'missed' => 0];
        if (! $this->settings->enabled()) {
            return $out;
        }
        $now = ($now ?? BusinessTime::now())->setTimezone(BusinessTime::zone());
        $today = $now->toDateString();
        $clock = $now->format('H:i');

        $out['missed'] = $this->rollMissed($today);
        if ($clock >= $this->settings->placeTime()) {
            foreach (RepeatOrder::where('status', RepeatOrder::ACTIVE)->whereDate('next_date', $today)->orderBy('id')->limit(500)->pluck('id') as $id) {
                $run = $this->locked($id, fn () => $this->placeOne($id, $today));
                if ($run instanceof RepeatOrderRun) {
                    $out[in_array($run->status, [RepeatOrderRun::PLACED, RepeatOrderRun::PARTIAL], true) ? 'placed' : 'failed']++;
                }
            }
        }
        if ($clock >= $this->settings->reminderTime()) {
            $tomorrow = $now->addDay()->toDateString();
            foreach (RepeatOrder::where('status', RepeatOrder::ACTIVE)->whereDate('next_date', $tomorrow)->orderBy('id')->limit(1000)->pluck('id') as $id) {
                if ($this->locked($id, fn () => $this->remindOne($id, $tomorrow))) {
                    $out['reminded']++;
                }
            }
        }
        // Drafts a crash left behind (the placer deletes its own): never shown anywhere, cleared after a day.
        Cart::where('status', Cart::REPEAT_DRAFT)->where('created_at', '<', now()->subDay())->delete();

        return $out;
    }

    private function placeOne(string $id, string $today): ?RepeatOrderRun
    {
        $plan = RepeatOrder::with(['user', 'items.variant.product'])->find($id);
        if (! $plan || ! $plan->isActive() || $plan->next_date->toDateString() !== $today) {
            return null; // paused, skipped or placed by another worker in the meantime
        }
        try {
            return $this->placer->place($plan, $today);
        } catch (Throwable $e) {
            report($e); // unexpected (not a business refusal): the run stays open and the next tick tries again; the idempotency key keeps it to one order

            return null;
        }
    }

    private function remindOne(string $id, string $date): bool
    {
        $plan = RepeatOrder::with(['user', 'items.variant.product'])->find($id);
        if (! $plan || ! $plan->isActive() || $plan->next_date->toDateString() !== $date) {
            return false;
        }
        $run = RepeatOrderRun::firstOrCreate(['repeat_order_id' => $plan->id, 'run_date' => $date]);
        if ($run->reminded_at !== null || $run->isFinal()) {
            return false;
        }
        $estimate = $this->placer->estimate($plan);
        $total = $estimate['total'] ?? null;
        $before = $plan->last_estimated_total !== null ? Money::of((string) $plan->last_estimated_total) : null;
        $run->update(['reminded_at' => now(), 'estimated_total' => $total?->toDecimal()]);
        rescue(fn () => $this->notifier->reminder($plan, $date, $total, $before, $this->placer->changedMuch($before, $total), $estimate['unavailable'] ?? []), report: true);
        if ($total) {
            $plan->update(['last_estimated_total' => $total->toDecimal()]); // what the customer was last told
        }

        return true;
    }

    /** Active plans whose date passed without a run: recorded as skipped ("missed"), the plan moves to its next date ahead. */
    private function rollMissed(string $today): int
    {
        $n = 0;
        foreach (RepeatOrder::where('status', RepeatOrder::ACTIVE)->whereDate('next_date', '<', $today)->limit(500)->get() as $plan) {
            $this->locked($plan->id, function () use ($plan, $today, &$n) {
                $fresh = RepeatOrder::find($plan->id);
                if (! $fresh || ! $fresh->isActive() || $fresh->next_date->toDateString() >= $today) {
                    return;
                }
                $date = $fresh->next_date->toDateString();
                $run = RepeatOrderRun::firstOrCreate(['repeat_order_id' => $fresh->id, 'run_date' => $date]);
                if (! $run->isFinal()) {
                    $run->update(['status' => RepeatOrderRun::SKIPPED, 'reason' => 'missed', 'finished_at' => now()]);
                }
                $next = $date;
                while ($next < $today) {
                    $next = $fresh->dateAfter($next);
                }
                $fresh->update(['next_date' => $next]);
                $n++;
            });
        }

        return $n;
    }

    /** One worker per plan at a time (the run row and the idempotency key make a second pass harmless anyway). */
    private function locked(string $id, callable $fn): mixed
    {
        return Cache::lock('repeat-order:'.$id, 600)->get($fn) ?: null;
    }
}

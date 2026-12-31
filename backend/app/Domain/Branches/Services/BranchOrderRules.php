<?php

namespace App\Domain\Branches\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchSetting;
use App\Domain\Checkout\Data\FulfillmentPlan;
use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Services\DeliveryPromise;
use App\Domain\Orders\Enums\FulfillmentStatus;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Support\BusinessTime;
use App\Support\DomainException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * When a branch takes customer orders (docs/api/BRANCH_ORDER_RULES.md). Two settings per branch, set by the admin in Branches > Opening hours
 * and kept in `branch_settings`:
 *
 *  - orders.outside_hours: what checkout does while the branch is closed (outside its weekly hours, on a holiday, or switched to
 *    "temporarily closed"): `allow` takes orders as before (the default), `block` refuses them and says when ordering opens again,
 *    `preorder` takes them ahead: a delivery that needs a time slot gets one inside the opening hours (SlotService only offers those), and the
 *    branch team is alerted when the branch opens, not at night (OrderAlerts). With no known opening time (temporarily closed) both refuse.
 *  - orders.daily_open_limit: at most this many of today's orders (Qatar day) open at the branch at once: placed today and not delivered,
 *    collected, cancelled or returned. Each finished order frees a place. Empty means no limit.
 *
 * Checked in the quote (so the customer sees it before paying) and again, under a per-branch lock, in the checkout transaction, so two
 * customers in the same second cannot both take the last place. Orders made by staff and scheduled repeat orders are never refused
 * (`skip_branch_rules`, a server-only quote option), but they do count towards the limit.
 */
final class BranchOrderRules
{
    public const KEY_MODE = 'orders.outside_hours';

    public const KEY_LIMIT = 'orders.daily_open_limit';

    public const ALLOW = 'allow';

    public const BLOCK = 'block';

    public const PREORDER = 'preorder';

    public const MODES = [self::ALLOW, self::BLOCK, self::PREORDER];

    public function __construct(private readonly BranchHoursService $hours, private readonly DeliveryPromise $promise) {}

    public function mode(Branch $branch): string
    {
        $mode = $branch->loadMissing('settings')->setting(self::KEY_MODE);

        return in_array($mode, self::MODES, true) ? $mode : self::ALLOW;
    }

    /** Read without loading the branch (the alert path has only its id). */
    public function modeOf(string $branchId): string
    {
        $mode = BranchSetting::query()->where('branch_id', $branchId)->where('key', self::KEY_MODE)->value('value')['v'] ?? null;

        return in_array($mode, self::MODES, true) ? $mode : self::ALLOW;
    }

    public function dailyLimit(Branch $branch): ?int
    {
        $limit = $branch->loadMissing('settings')->setting(self::KEY_LIMIT);

        return is_numeric($limit) && (int) $limit > 0 ? (int) $limit : null;
    }

    /** Today's (Qatar day) orders of the branch that are still open: placed today and not delivered, collected, cancelled or returned. */
    public function openToday(string $branchId, ?CarbonImmutable $now = null): int
    {
        $start = ($now ?? BusinessTime::now())->setTimezone(BusinessTime::zone())->startOfDay()->utc();
        $done = array_map(fn (FulfillmentStatus $s) => $s->value, array_filter(FulfillmentStatus::cases(), fn (FulfillmentStatus $s) => $s->isTerminal()));

        return OrderFulfillment::query()->where('branch_id', $branchId)->where('created_at', '>=', $start)->whereNotIn('status', $done)->count();
    }

    /** The quote's view: errors that stop the order, or a plain notice for a pre-order. Never called for staff or repeat orders. */
    public function apply(FulfillmentPlan $plan, Quote $q, ?CarbonImmutable $now = null): void
    {
        $branch = $plan->branch;
        $name = $branch->localized('name');
        $mode = $this->mode($branch);
        if ($mode !== self::ALLOW) {
            $status = $this->hours->status($branch, $now);
            if (! $status['is_open']) {
                $opens = $status['next_open_at'] !== null ? CarbonImmutable::parse($status['next_open_at'])->setTimezone(BusinessTime::zone()) : null;
                if ($opens === null) {
                    // Switched to "temporarily closed", or no opening in the next two weeks: nobody can say when, so no order either way.
                    $q->errors[] = ['code' => 'branch_closed_now', 'message' => __('checkout.branch_closed_unknown', ['branch' => $name]), 'branch_id' => $branch->id, 'opens_at' => null];
                } elseif ($mode === self::BLOCK) {
                    $q->error('branch_closed_now', $this->opening($branch, $name, $opens, $now));
                } elseif ($plan->slotInfo === null && ! $plan->slotRequired) {
                    // A pre-order with no time chosen (pickup, or a branch without delivery slots): it is prepared when the branch opens.
                    // A delivery that needs a slot is already asked for one (slot_required), and the slots offered are inside the hours.
                    $q->warning('preorder_notice', $this->opening($branch, $name, $opens, $now));
                }
            }
        }
        $limit = $this->dailyLimit($branch);
        if ($limit !== null && $this->openToday($branch->id, $now) >= $limit) {
            $q->error('branch_daily_limit', ['branch' => $name, 'branch_id' => $branch->id]);
        }
    }

    /**
     * The checkout transaction's view of the limit: takes the branch's lock (held until the transaction ends) and counts again, so the
     * order that took the last place is committed and counted before anyone else's count runs.
     */
    public function claimPlace(Branch $branch, ?CarbonImmutable $now = null): void
    {
        $limit = $this->dailyLimit($branch);
        if ($limit === null) {
            return;
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['branch-open-orders:'.$branch->id]);
        if ($this->openToday($branch->id, $now) >= $limit) {
            throw DomainException::make('branch_daily_limit', 409, ['branch' => $branch->localized('name'), 'branch_id' => $branch->id]);
        }
    }

    /** A pre-order branch that is closed now: its "new order" alert waits for the opening (OrderAlerts::announceHeld). */
    public function holdsAlerts(string $branchId, bool $branchOpen): bool
    {
        return ! $branchOpen && $this->modeOf($branchId) === self::PREORDER;
    }

    /** @return array{branch: string, branch_id: string, day: string, time: string, opens_at: string} */
    private function opening(Branch $branch, string $name, CarbonImmutable $opens, ?CarbonImmutable $now): array
    {
        $today = ($now ?? BusinessTime::now())->setTimezone(BusinessTime::zone())->startOfDay();
        $day = $this->promise->dayLabel($opens->toDateString(), $today);
        if (! $opens->startOfDay()->lessThanOrEqualTo($today->addDay())) {
            $day = __('checkout.on_day', ['date' => $day]); // "on Sat 2 Jan" / "يوم السبت 2 يناير"; today and tomorrow need no word before them
        }

        return ['branch' => $name, 'branch_id' => $branch->id, 'day' => $day, 'time' => $this->promise->timeLabel($opens), 'opens_at' => $opens->toIso8601String()];
    }
}

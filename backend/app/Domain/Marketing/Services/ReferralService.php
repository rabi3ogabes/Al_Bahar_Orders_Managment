<?php

namespace App\Domain\Marketing\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Models\UserDevice;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Marketing\Models\Referral;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\UserAddress;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Services\WalletService;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Referral programme (switched on by an admin in Marketing → Referrals; off by default).
 *
 * Fraud controls: no self-referral, one referrer per friend, the friend must be a NEW phone number (setting `new_phone_only`),
 * and a reward only after the friend's FIRST order is completed (delivered or collected), still paid for, AND the return window
 * (`return_window_days`, default 7) has passed without a cancellation or refund. Never on sign-up alone.
 * Same phone / device / address as the referrer, or a referrer past the monthly cap (`monthly_cap`, default 10), send the referral to
 * the dashboard review queue (status `review`), where staff approve or reject it (audited).
 *
 * Statuses: pending (signed up) → qualified (first order done, waiting for eligible_at) → rewarded | review | rejected.
 *
 * Rewards per side are either a balance (credited to the Al Bahar wallet while it is switched on, otherwise loyalty points
 * worth the QAR amount) or a personal single-use coupon of a promotion. The invited friend's coupon is given at sign-up
 * (`friend_coupon_at_signup`) so it is a welcome discount on the first order. A referral is rewarded at most once.
 * docs/api/REFERRALS.md
 */
class ReferralService
{
    public const SIDES = ['referrer', 'friend'];

    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly Settings $settings,
        private readonly NotificationService $notify,
        private readonly PersonalCouponIssuer $coupons,
        private readonly AuditLogger $audit,
        private readonly WalletService $wallet,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('referrals.enabled', false);
    }

    public function setting(string $key): mixed
    {
        return $this->settings->get('referrals.'.$key);
    }

    /** @return array{type: string, amount: Money, promotion_id: ?string, prefix: string, valid_hours: int} type: balance|coupon|none */
    public function reward(string $side): array
    {
        $type = (string) $this->setting($side.'_type');
        $amount = Money::of((string) ($this->setting($side.'_amount') ?: '0'));
        $promotionId = $this->setting($side.'_promotion_id') ?: null;
        $type = match (true) {
            $type === 'balance' && $amount->isPositive() => 'balance',
            $type === 'coupon' && $promotionId !== null => 'coupon',
            default => 'none',
        };

        return ['type' => $type, 'amount' => $amount, 'promotion_id' => $promotionId, 'prefix' => (string) ($this->setting($side.'_prefix') ?: 'FRIEND'), 'valid_hours' => (int) ($this->setting($side.'_valid_hours') ?: 168)];
    }

    public function minOrder(): Money
    {
        return Money::of((string) ($this->setting('min_order_amount') ?: '0'));
    }

    public function attach(User $referee, string $code, ?string $deviceId = null): ?Referral
    {
        if (! $this->enabled()) {
            return null;
        }
        $referrer = User::where('referral_code', strtoupper(trim($code)))->where('type', 'customer')->first();
        if (! $referrer || $referrer->id === $referee->id || Referral::where('referee_id', $referee->id)->exists()) {
            return null;
        }
        // A friend signing up on the referrer's own phone is flagged: the referral waits for staff review instead of paying out on its own.
        $flags = $deviceId && UserDevice::where('user_id', $referrer->id)->where('device_id', $deviceId)->exists() ? ['shared_device'] : [];
        $base = ['referrer_id' => $referrer->id, 'referee_id' => $referee->id, 'code' => $referrer->referral_code];
        if ($this->rule('new_phone_only', true) && ! $this->phoneIsNew($referee)) {
            return Referral::create($base + ['status' => 'rejected', 'rejection_reason' => 'phone_not_new', 'rejected_at' => now(), 'fraud_flags' => [...$flags, 'phone_not_new']]);
        }
        $ref = Referral::create($base + ['status' => 'pending', 'fraud_flags' => $flags]);
        $this->welcomeCoupon($ref, $referee);

        return $ref;
    }

    /** The invited friend's welcome discount: their coupon is issued at sign-up so it is used on the first order (not for a flagged sign-up). */
    private function welcomeCoupon(Referral $ref, User $referee): void
    {
        if (($ref->fraud_flags ?? []) !== [] || ! $this->rule('friend_coupon_at_signup', true) || $this->reward('friend')['type'] !== 'coupon') {
            return;
        }
        try {
            $r = $this->grant('friend', $referee, $ref);
            $ref->update(['referee_reward_type' => $r['type'], 'referee_coupon_code' => $r['code']]);
            $this->audit->log('marketing.referral_welcome_coupon', $ref, [], ['referee' => $referee->id, 'coupon' => $r['code']]);
        } catch (DomainException) {
            // The promotion is off or missing: the friend gets the coupon when the referral is rewarded instead (as before).
        }
    }

    /** True when the friend's phone was never on another account's order or address (a new customer, not a returning one under a new name). */
    private function phoneIsNew(User $u): bool
    {
        $phone = Phone::normalize($u->phone);
        if ($phone === null) {
            return true;
        }
        $otherOrders = Order::where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $u->id))
            ->where(fn ($q) => $q->where('customer_phone', $phone)->orWhere('alternate_phone', $phone));

        return ! $otherOrders->exists() && ! UserAddress::where('user_id', '!=', $u->id)->where('recipient_phone', $phone)->exists();
    }

    private function rule(string $key, mixed $default = null): mixed
    {
        return $this->settings->get('referrals.'.$key, $default ?? config('platform.referrals.'.$key));
    }

    /**
     * Called when an order completes: the friend's first order QUALIFIES the referral (every rule checked here), and the reward waits for the
     * return window (eligible_at). With a window of 0 days it is settled at once.
     */
    public function qualify(Order $order): void
    {
        if (! $order->user_id || ! $this->enabled()) {
            return;
        }
        $granted = DB::transaction(function () use ($order): ?array {
            $ref = Referral::where('referee_id', $order->user_id)->where('status', 'pending')->lockForUpdate()->first();
            $order->refresh();
            if (! $ref || ! in_array($order->status->value, ['completed', 'partially_cancelled'], true)) {
                return null;
            }
            if (! $this->stillPaid($order)) {
                return null; // refunded or unpaid: nothing to reward (a later order may still qualify)
            }
            if (Order::where('user_id', $order->user_id)->whereKeyNot($order->id)->whereIn('status', ['completed', 'partially_cancelled'])->exists()) {
                return $this->close($ref, 'not_first_order');
            }
            if ($this->net($order)->lessThan($this->minOrder())) {
                return $this->close($ref, 'below_minimum');
            }
            if (($order->placed_at ?? $order->created_at)->gt($ref->created_at->copy()->addDays(max(1, (int) $this->setting('validity_days'))))) {
                return $this->close($ref, 'expired');
            }
            $referrer = User::whereKey($ref->referrer_id)->lockForUpdate()->first(); // serialises the per-referrer caps
            $referee = User::find($ref->referee_id);
            $days = max(0, (int) $this->rule('return_window_days', 7));
            $ref->update(['status' => 'qualified', 'qualifying_order_id' => $order->id, 'eligible_at' => now()->addDays($days),
                'fraud_flags' => array_values(array_unique(array_merge($ref->fraud_flags ?? [], $this->fraudFlags($referrer, $referee))))]);
            $this->audit->log('marketing.referral_qualified', $ref, ['status' => 'pending'], ['status' => 'qualified', 'order' => $order->id, 'eligible_at' => $ref->eligible_at?->toIso8601String()]);

            return $days === 0 ? $this->settle($ref, $order, $referrer, $referee) : null;
        });

        if ($granted) {
            $this->announce($granted['ref'], $granted['given'], $granted['referrer'], $granted['referee']);
        }
    }

    /**
     * Scheduled (referrals:release): settles every qualified referral whose return window has passed. The order must still be completed and paid
     * for (a cancellation or refund in the window closes it); a flagged one, or a referrer past the monthly cap, goes to the review queue.
     */
    public function releaseDue(int $limit = 200): int
    {
        $done = 0;
        foreach (Referral::where('status', 'qualified')->where('eligible_at', '<=', now())->orderBy('eligible_at')->limit($limit)->pluck('id') as $id) {
            $granted = DB::transaction(function () use ($id): ?array {
                $ref = Referral::whereKey($id)->where('status', 'qualified')->lockForUpdate()->first();
                if (! $ref) {
                    return null;
                }
                $referrer = User::whereKey($ref->referrer_id)->lockForUpdate()->first();
                $order = Order::find($ref->qualifying_order_id);

                return $this->settle($ref, $order, $referrer, User::find($ref->referee_id));
            });
            if ($granted) {
                $this->announce($granted['ref'], $granted['given'], $granted['referrer'], $granted['referee']);
            }
            $done++;
        }

        return $done;
    }

    /** Staff decision on a referral in the review queue: pay it out (the order is checked again). */
    public function approve(Referral $ref, User $staff, ?string $note = null): void
    {
        $granted = DB::transaction(function () use ($ref, $staff, $note): array {
            $locked = Referral::whereKey($ref->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'review') {
                throw new DomainException('referral_not_in_review', __('referrals.errors.not_in_review'), 409);
            }
            $order = Order::find($locked->qualifying_order_id);
            if ($order === null || ! in_array($order->status->value, ['completed', 'partially_cancelled'], true) || ! $this->stillPaid($order)) {
                throw new DomainException('referral_order_not_valid', __('referrals.errors.order_not_valid'), 409);
            }
            $locked->update(['reviewed_by' => $staff->id, 'reviewed_at' => now(), 'review_note' => $note !== null ? Str::limit(trim($note), 250, '') : null]);
            $this->audit->log('marketing.referral_approved', $locked, ['status' => 'review'], ['status' => 'rewarded', 'note' => $locked->review_note], actor: $staff);

            return $this->payOut($locked, $order, User::whereKey($locked->referrer_id)->lockForUpdate()->firstOrFail(), User::findOrFail($locked->referee_id), $staff);
        });
        $this->announce($granted['ref'], $granted['given'], $granted['referrer'], $granted['referee']);
    }

    /** Settles a qualified referral (in its transaction, the referral and the referrer locked): closes, sends to review, or pays out. */
    private function settle(Referral $ref, ?Order $order, User $referrer, ?User $referee): ?array
    {
        if ($order === null || $referee === null || ! in_array($order->status->value, ['completed', 'partially_cancelled'], true)) {
            return $this->close($ref, 'order_cancelled');
        }
        if (! $this->stillPaid($order)) {
            return $this->close($ref, 'order_refunded');
        }
        $cap = (int) $this->setting('max_rewards_per_referrer');
        if ($cap > 0 && Referral::where('referrer_id', $ref->referrer_id)->where('status', 'rewarded')->count() >= $cap) {
            return $this->close($ref, 'referrer_cap_reached');
        }
        $flags = $ref->fraud_flags ?? [];
        $monthly = (int) $this->rule('monthly_cap', 10);
        if ($monthly > 0 && Referral::where('referrer_id', $ref->referrer_id)->where('status', 'rewarded')->where('rewarded_at', '>=', BusinessTime::toUtc(BusinessTime::now()->startOfMonth()))->count() >= $monthly) {
            $flags[] = 'monthly_cap';
        }
        if (in_array('monthly_cap', $flags, true) || ($flags !== [] && $this->rule('review_flagged', true))) {
            $ref->update(['status' => 'review', 'fraud_flags' => array_values(array_unique($flags))]);
            $this->audit->log('marketing.referral_flagged', $ref, ['status' => 'qualified'], ['status' => 'review', 'flags' => $ref->fraud_flags]);

            return null;
        }

        return $this->payOut($ref, $order, $referrer, $referee);
    }

    /** Gives both sides their reward (the friend's coupon only when not already given at sign-up) and marks the referral rewarded. */
    private function payOut(Referral $ref, Order $order, User $referrer, User $referee, ?User $staff = null): array
    {
        $update = ['status' => 'rewarded', 'qualifying_order_id' => $order->id, 'rewarded_at' => now()];
        $given = [];
        foreach (self::SIDES as $side) {
            $col = $side === 'friend' ? 'referee' : 'referrer';
            if ($side === 'friend' && $ref->referee_reward_type !== null) {
                $given[$side] = ['type' => null, 'points' => null, 'value' => null, 'code' => null, 'expires' => null]; // the welcome coupon, given at sign-up

                continue;
            }
            $r = $this->grant($side, $side === 'friend' ? $referee : $referrer, $ref);
            $given[$side] = $r;
            $update += [$col.'_reward_type' => $r['type'], $col.'_reward_points' => $r['points'], $col.'_reward_value' => $r['value'], $col.'_coupon_code' => $r['code']];
        }
        $ref->update($update);
        $this->audit->log('marketing.referral_rewarded', $ref, [], ['referrer' => $ref->referrer_id, 'referee' => $ref->referee_id, 'order' => $order->id], ['referrer_reward' => $given['referrer']['type'], 'friend_reward' => $given['friend']['type']], actor: $staff);

        return ['ref' => $ref, 'given' => $given, 'referrer' => $referrer, 'referee' => $referee];
    }

    /** What the friend paid for the order, less refunds and delivery. */
    private function net(Order $order): Money
    {
        $paid = Money::of($order->paid_total);

        return ($paid->isPositive() ? $paid : Money::of($order->grand_total))->minus(Money::of($order->refunded_total))->minus(Money::of($order->delivery_fee_total));
    }

    private function stillPaid(Order $order): bool
    {
        return $this->net($order)->isPositive() && ! in_array($order->payment_status->value, ['refunded', 'failed', 'cancelled', 'expired'], true);
    }

    /** Staff decision: stop a referral that is not rewarded yet (signed up, waiting for the window, or in review) from ever being rewarded. */
    public function reject(Referral $ref, User $staff, string $reason): void
    {
        DB::transaction(function () use ($ref, $staff, $reason) {
            $locked = Referral::whereKey($ref->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending', 'qualified', 'review'], true)) {
                throw DomainException::make('referral_not_pending');
            }
            $from = $locked->status;
            $locked->update(['status' => 'rejected', 'rejection_reason' => Str::limit(trim($reason), 250, ''), 'rejected_by' => $staff->id, 'rejected_at' => now()]
                + ($from === 'review' ? ['reviewed_by' => $staff->id, 'reviewed_at' => now()] : []));
            $this->audit->log('marketing.referral_rejected', $locked, ['status' => $from], ['status' => 'rejected', 'reason' => $locked->rejection_reason], actor: $staff);
        });
    }

    /** @return list<string> shared_device (set when the friend signed up) | same_phone | same_address */
    public function fraudFlags(User $a, User $b): array
    {
        $flags = [];
        $phones = fn (User $u) => collect([$u->phone])->merge($u->addresses()->limit(20)->pluck('recipient_phone'))->map(fn ($p) => preg_replace('/\D+/', '', (string) $p))->filter(fn ($p) => strlen($p) >= 7)->unique();
        if ($phones($a)->intersect($phones($b))->isNotEmpty()) {
            $flags[] = 'same_phone';
        }
        $places = fn (User $u) => $u->addresses()->limit(20)->get()->toBase()->map(fn ($x) => $x->zone_number && $x->street_number && $x->building_number
            ? strtolower("{$x->zone_number}|{$x->street_number}|{$x->building_number}|{$x->unit_number}")
            : ($x->latitude !== null && $x->longitude !== null ? round((float) $x->latitude, 4).','.round((float) $x->longitude, 4) : null))->filter()->unique();
        if ($places($a)->intersect($places($b))->isNotEmpty()) {
            $flags[] = 'same_address';
        }

        return $flags;
    }

    /** @return array{type: ?string, points: ?int, value: ?string, code: ?string, expires: ?string} */
    private function grant(string $side, User $to, Referral $ref): array
    {
        $r = $this->reward($side);
        $none = ['type' => null, 'points' => null, 'value' => null, 'code' => null, 'expires' => null];
        if ($r['type'] === 'balance' && $this->wallet->enabled()) {
            // The Al Bahar wallet is on: the reward is money in the wallet (once per referral and side), not loyalty points.
            $this->wallet->credit($to, $r['amount'], 'referral_reward', $side === 'referrer' ? 'Referral reward: friend\'s first order' : 'Welcome reward: invited by a friend',
                'referral:'.$ref->id.':'.$side, null, ['reference_type' => 'referral', 'reference_id' => $ref->id], notify: false);

            return ['type' => 'wallet', 'points' => null, 'value' => $r['amount']->toDecimal(), 'code' => null, 'expires' => null];
        }
        if ($r['type'] === 'balance') {
            $perPoint = $this->loyalty->pointValue()->minor;
            $points = $perPoint > 0 ? (int) round($r['amount']->minor / $perPoint) : 0;
            if ($points <= 0) {
                return $none;
            }
            $this->loyalty->award($to, $points, 'referral', $side === 'referrer' ? 'Referral reward: friend\'s first order' : 'Welcome reward: invited by a friend', 'referral', $ref->id);

            return ['type' => 'balance', 'points' => $points, 'value' => $this->loyalty->valueOf($points)->toDecimal(), 'code' => null, 'expires' => null];
        }
        if ($r['type'] === 'coupon') {
            $promotion = Promotion::find($r['promotion_id']);
            if (! $promotion || ! $promotion->is_active || ! $promotion->requires_coupon) {
                throw DomainException::make('referral_reward_unavailable'); // keeps the referral pending; fix the promotion and it is retried on the next trigger
            }
            $coupon = $this->coupons->issue($promotion->id, $to, $r['prefix'], $r['valid_hours']);

            return ['type' => 'coupon', 'points' => null, 'value' => null, 'code' => $coupon->code, 'expires' => BusinessTime::display($coupon->ends_at)];
        }

        return $none;
    }

    private function close(Referral $ref, string $reason): null
    {
        $ref->update(['status' => 'rejected', 'rejection_reason' => $reason, 'rejected_at' => now()]);

        return null;
    }

    /** In-app + push notification to each rewarded side, in the customer's own language. */
    private function announce(Referral $ref, array $given, User $referrer, User $referee): void
    {
        foreach ([['referrer', $referrer, 'referral.rewarded'], ['friend', $referee, 'referral.friend_rewarded']] as [$side, $user, $event]) {
            $g = $given[$side];
            if (! $g['type']) {
                continue;
            }
            $locale = $user->preferredLocale();
            $reward = $g['type'] === 'coupon'
                ? __('referrals.value_coupon', ['code' => $g['code'], 'date' => $g['expires']], $locale)
                : __($g['type'] === 'wallet' ? 'referrals.value_wallet' : 'referrals.value_balance', ['amount' => Money::of($g['value'])->format($locale)], $locale);
            $this->notify->notify($user, $event, ['friend' => Str::before(trim($referee->name), ' '), 'reward' => $reward, 'deep_link' => 'albahar://referral']);
        }
    }

    /* ───────────────────────── customer-facing text ───────────────────────── */

    /** One sentence describing a side's reward in the customer's language; null when that side gets nothing. */
    public function rewardText(string $side, string $locale): ?string
    {
        $r = $this->reward($side);
        if ($r['type'] === 'none') {
            return null;
        }
        $name = $r['type'] === 'coupon' ? (Promotion::find($r['promotion_id'])?->localized('name', $locale) ?? '') : '';
        $key = $r['type'] === 'balance' && $this->wallet->enabled() ? "referrals.{$side}_wallet" : "referrals.{$side}_{$r['type']}";
        $text = __($key, ['amount' => $r['amount']->format($locale), 'name' => $name], $locale);
        $min = $this->minOrder();

        return $min->isPositive() ? $text.' '.__('referrals.min_order', ['amount' => $min->format($locale)], $locale) : $text;
    }

    public function shareUrl(string $code): string
    {
        $base = trim((string) $this->setting('share_link')) ?: (string) config('app.url');
        $base = parse_url($base, PHP_URL_PATH) === null ? rtrim($base, '/').'/' : $base;

        return $base.(str_contains($base, '?') ? '&' : '?').'ref='.rawurlencode($code);
    }

    public function shareMessage(string $code, string $locale): string
    {
        $tpl = (string) ($this->setting('share_message_'.($locale === 'ar' ? 'ar' : 'en')) ?: config('platform.referrals.share_message_'.($locale === 'ar' ? 'ar' : 'en')));

        return $this->fillMessage($tpl, ['code' => $code, 'link' => $this->shareUrl($code), 'reward' => (string) $this->rewardText('friend', $locale)]);
    }

    /** Replaces {{code}} {{link}} {{reward}}; collapses the gap left by an empty placeholder. */
    public function fillMessage(string $template, array $vars): string
    {
        $out = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', fn ($m) => (string) ($vars[$m[1]] ?? ''), $template);

        return trim(preg_replace('/[ \t]{2,}/', ' ', (string) $out));
    }

    /** Counts for the staff customer page; independent of whether the programme is on. */
    public function staffSummary(User $user): array
    {
        return ['code' => $user->referral_code, 'referred_count' => Referral::where('referrer_id', $user->id)->count(), 'rewarded_count' => Referral::where('referrer_id', $user->id)->where('status', 'rewarded')->count(),
            'review_count' => Referral::where('referrer_id', $user->id)->where('status', 'review')->count()];
    }

    /** Customer API payload. Hidden entirely while the programme is off. */
    public function summary(User $user): array
    {
        if (! $this->enabled()) {
            return ['enabled' => false];
        }
        $locale = $user->preferredLocale();
        $rows = Referral::where('referrer_id', $user->id)->orderByDesc('created_at')->limit(50)->get(['id', 'referee_id', 'status', 'created_at', 'rewarded_at', 'eligible_at', 'referrer_reward_type', 'referrer_reward_value', 'referrer_coupon_code']);
        $names = User::whereIn('id', $rows->pluck('referee_id'))->pluck('name', 'id');
        $counts = Referral::where('referrer_id', $user->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $reward = $this->reward('referrer');
        $earned = Money::of((string) Referral::where('referrer_id', $user->id)->where('status', 'rewarded')->sum('referrer_reward_value'));
        $pending = (int) ($counts['pending'] ?? 0);
        $ordered = (int) ($counts['qualified'] ?? 0) + (int) ($counts['review'] ?? 0); // first order done, reward on its way
        $cap = (int) $this->setting('max_rewards_per_referrer');
        $welcome = Referral::where('referee_id', $user->id)->whereNotNull('referee_coupon_code')->whereIn('status', ['pending', 'qualified', 'review'])->value('referee_coupon_code');

        return [
            'enabled' => true,
            'code' => $user->referral_code,
            'share_url' => $this->shareUrl((string) $user->referral_code),
            'share_message' => $this->shareMessage((string) $user->referral_code, $locale),
            'referrer_reward' => ['type' => $reward['type'], 'text' => $this->rewardText('referrer', $locale), 'amount' => $reward['type'] === 'balance' ? $reward['amount']->jsonSerialize() : null],
            'friend_reward' => ($f = $this->reward('friend'))['type'] === 'none' ? null : ['type' => $f['type'], 'text' => $this->rewardText('friend', $locale), 'amount' => $f['type'] === 'balance' ? $f['amount']->jsonSerialize() : null],
            'min_order' => $this->minOrder()->isPositive() ? $this->minOrder()->jsonSerialize() : null,
            'validity_days' => max(1, (int) $this->setting('validity_days')),
            'max_rewards' => $cap > 0 ? $cap : null,
            'referred_count' => (int) $counts->sum(),
            'pending_count' => $pending,
            'ordered_count' => $ordered,
            'rewarded_count' => (int) ($counts['rewarded'] ?? 0),
            'earned_total' => $earned->jsonSerialize(),
            'pending_total' => $reward['type'] === 'balance' ? Money::ofMinor($reward['amount']->minor * ($pending + $ordered))->jsonSerialize() : null,
            'return_window_days' => max(0, (int) $this->rule('return_window_days', 7)),
            'reward_to' => $reward['type'] === 'balance' ? ($this->wallet->enabled() ? 'wallet' : 'points') : $reward['type'],
            // The friend's own welcome coupon for their first order, when they joined with a code (null otherwise).
            'welcome_coupon' => $welcome,
            'friends' => $rows->map(fn (Referral $r) => [
                'name' => Str::before(trim((string) ($names[$r->referee_id] ?? '')), ' ') ?: '—',
                'status' => match ($r->status) {
                    'rewarded' => 'rewarded', 'pending' => 'pending', 'qualified', 'review' => 'ordered', default => 'closed'
                },
                'joined_at' => BusinessTime::iso($r->created_at),
                'rewarded_at' => BusinessTime::iso($r->rewarded_at),
                'reward_expected_at' => $r->status === 'qualified' ? BusinessTime::iso($r->eligible_at) : null,
                'reward' => $r->status === 'rewarded' ? ($r->referrer_reward_type === 'coupon' ? ['type' => 'coupon', 'code' => $r->referrer_coupon_code] : (in_array($r->referrer_reward_type, ['balance', 'wallet'], true) ? ['type' => 'balance', 'amount' => Money::of($r->referrer_reward_value)->jsonSerialize(), 'to' => $r->referrer_reward_type === 'wallet' ? 'wallet' : 'points'] : null)) : null,
            ])->values()->all(),
        ];
    }
}

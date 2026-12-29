<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Models\UserDevice;
use App\Domain\Marketing\Models\Referral;
use App\Domain\Marketing\Services\LoyaltyService;
use App\Domain\Marketing\Services\ReferralService;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Models\WalletEntry;
use App\Domain\Wallet\Services\WalletService;
use App\Livewire\Admin\Marketing\ReferralIndex;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/**
 * Refer a friend: when rewards are paid and when they are held (docs/api/REFERRALS.md). The reward waits for the friend's first order to be
 * delivered AND the return window to pass; a cancellation or refund in the window voids it; caps and fraud signals send it to review.
 */
function rrSet(array $s): void
{
    foreach ($s as $k => $v) {
        app(Settings::class)->set('referrals.'.$k, $v);
    }
}

/** The friend's first order, delivered (completed), as the order flow would finish it. */
function rrDelivered(object $t, array $attrs = []): Order
{
    $order = Order::find(quoteAndPlace($t->opts)->assertCreated()->json('data.order.id'));
    $order->forceFill(['status' => 'completed'] + $attrs)->save();

    return $order->fresh();
}

beforeEach(function () {
    $this->w = commerceWorld();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v1->id, 'quantity' => 1]);
    $this->opts = ['address_id' => $this->w->address->id, 'payment_method' => 'cod'];
    $this->referrer = User::factory()->create(['referral_code' => 'ABREFER1']);
    $this->svc = app(ReferralService::class);
    rrSet(['enabled' => true]);
});

it('rewards only after the friend\'s order is delivered and the return window has passed', function () {
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $this->svc->qualify(rrDelivered($this));
    $ref->refresh();
    expect($ref->status)->toBe('qualified')->and($ref->eligible_at->isSameDay(now()->addDays(7)))->toBeTrue()
        ->and(app(LoyaltyService::class)->account($this->referrer)->fresh()->balance)->toBe(0);

    $this->travel(6)->days();
    expect($this->svc->releaseDue())->toBe(0)->and($ref->fresh()->status)->toBe('qualified');

    $this->travel(2)->days();
    expect(Artisan::call('referrals:release'))->toBe(0)->and($ref->fresh()->status)->toBe('rewarded')
        ->and(app(LoyaltyService::class)->account($this->referrer)->fresh()->balance)->toBe(500);
    expect($this->svc->releaseDue())->toBe(0); // paid once
});

it('voids the reward when the order is cancelled or refunded inside the window', function (array $after, string $reason) {
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $order = rrDelivered($this);
    $this->svc->qualify($order);
    $order->forceFill($after)->save();
    $this->travel(8)->days();
    $this->svc->releaseDue();
    expect($ref->fresh())->status->toBe('rejected')->rejection_reason->toBe($reason)
        ->and(app(LoyaltyService::class)->account($this->referrer)->fresh()->balance)->toBe(0);
})->with([
    'cancelled' => [['status' => 'cancelled'], 'order_cancelled'],
    'refunded' => [['paid_total' => '1015.00', 'refunded_total' => '1015.00', 'payment_status' => 'refunded'], 'order_refunded'],
]);

it('holds rewards past the monthly cap for review, and staff can approve them', function () {
    rrSet(['monthly_cap' => 1, 'return_window_days' => 0]);
    Referral::create(['referrer_id' => $this->referrer->id, 'referee_id' => User::factory()->create()->id, 'code' => 'ABREFER1', 'status' => 'rewarded', 'rewarded_at' => now()]);
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $this->svc->qualify(rrDelivered($this));
    expect($ref->fresh())->status->toBe('review')->fraud_flags->toContain('monthly_cap');

    $mgr = staffWithRole('marketing_manager');
    $this->actingAs($mgr);
    Livewire::test(ReferralIndex::class)->set('tab', 'review')->assertSee(__('referrals.admin.flag.monthly_cap'))->call('approve', $ref->id)->assertHasNoErrors();
    expect($ref->fresh())->status->toBe('rewarded')->reviewed_by->toBe($mgr->id)
        ->and(app(LoyaltyService::class)->account($this->referrer)->fresh()->balance)->toBe(500)
        ->and(AuditLog::where('action', 'marketing.referral_approved')->where('actor_id', $mgr->id)->exists())->toBeTrue();
});

it('flags a friend at the referrer\'s own address or device for review, and staff can reject it', function () {
    rrSet(['return_window_days' => 0]);
    $this->referrer->addresses()->create(['recipient_name' => 'Home', 'recipient_phone' => '+97455000001', 'zone_number' => '66', 'street_number' => '850', 'building_number' => '12']);
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $this->svc->qualify(rrDelivered($this));
    expect($ref->fresh())->status->toBe('review')->fraud_flags->toContain('same_address');

    $mgr = staffWithRole('marketing_manager');
    $this->actingAs($mgr);
    Livewire::test(ReferralIndex::class)->call('askReject', $ref->id)->set('rejectReason', 'Same household')->call('reject')->assertHasNoErrors();
    expect($ref->fresh())->status->toBe('rejected')->reviewed_by->toBe($mgr->id)
        ->and(app(LoyaltyService::class)->account($this->referrer)->fresh()->balance)->toBe(0);

    // A shared device is flagged at sign-up: no welcome coupon, and the reward waits for review.
    UserDevice::create(['user_id' => $this->referrer->id, 'device_id' => 'dev-9', 'platform' => 'android', 'push_token' => 'tok-9']);
    $shared = $this->svc->attach(User::factory()->create(), 'ABREFER1', 'dev-9');
    expect($shared->fraud_flags)->toBe(['shared_device'])->and($shared->referee_coupon_code)->toBeNull();
});

it('pays every flagged referral without review when review is switched off (except over the cap)', function () {
    rrSet(['return_window_days' => 0, 'review_flagged' => false]);
    $this->referrer->addresses()->create(['recipient_name' => 'Home', 'recipient_phone' => '+97455000001', 'zone_number' => '66', 'street_number' => '850', 'building_number' => '12']);
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $this->svc->qualify(rrDelivered($this));
    expect($ref->fresh()->status)->toBe('rewarded');
});

it('only accepts friends with a new phone number', function () {
    $other = User::factory()->create();
    $other->addresses()->create(['recipient_name' => 'Old', 'recipient_phone' => $this->w->customer->phone, 'zone_number' => '66', 'street_number' => '1', 'building_number' => '1']);
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    expect($ref)->status->toBe('rejected')->rejection_reason->toBe('phone_not_new');

    rrSet(['new_phone_only' => false]);
    $friend = User::factory()->create();
    $friend->forceFill(['phone' => $this->w->customer->phone.'9'])->save();
    expect($this->svc->attach($friend, 'ABREFER1')->status)->toBe('pending');
});

it('pays the referrer into the Al Bahar wallet while the wallet is on', function () {
    rrSet(['return_window_days' => 0]);
    app(Settings::class)->set('wallet.enabled', true);
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $this->svc->qualify(rrDelivered($this));
    expect($ref->fresh())->status->toBe('rewarded')->referrer_reward_type->toBe('wallet')->referrer_reward_value->toBe('25.00')
        ->and(app(WalletService::class)->balance($this->referrer)->toDecimal())->toBe('25.00')
        ->and(app(WalletService::class)->balance($this->w->customer)->toDecimal())->toBe('12.50') // the friend's welcome reward, also to the wallet
        ->and(WalletEntry::where('source', 'referral_reward')->count())->toBe(2)
        ->and(app(LoyaltyService::class)->account($this->referrer)->fresh()->balance)->toBe(0);

    Sanctum::actingAs($this->referrer, ['customer']);
    $d = $this->getJson('/api/v1/me/referral')->assertOk()->json('data');
    expect($d['reward_to'])->toBe('wallet')->and($d['rewarded_count'])->toBe(1)->and($d['friends'][0]['reward']['to'])->toBe('wallet');
});

it('shows the referrer how far each friend got: invited, ordered, rewarded', function () {
    $friend = User::factory()->create(['name' => 'Huda Al Thani']);
    $this->svc->attach($friend, 'ABREFER1');
    $ref = $this->svc->attach($this->w->customer, 'ABREFER1');
    $this->svc->qualify(rrDelivered($this));
    Sanctum::actingAs($this->referrer, ['customer']);
    $d = $this->getJson('/api/v1/me/referral')->assertOk()->json('data');
    expect($d['referred_count'])->toBe(2)->and($d['pending_count'])->toBe(1)->and($d['ordered_count'])->toBe(1)->and($d['rewarded_count'])->toBe(0)
        ->and($d['return_window_days'])->toBe(7)->and(collect($d['friends'])->pluck('status')->sort()->values()->all())->toBe(['ordered', 'pending'])
        ->and(collect($d['friends'])->firstWhere('status', 'ordered')['reward_expected_at'])->not->toBeNull()
        ->and(json_encode($d))->not->toContain('Thani');
    expect($ref->fresh()->status)->toBe('qualified');
});

it('keeps the timing and protection rules editable in the dashboard, audited', function () {
    $mgr = staffWithRole('marketing_manager');
    $this->actingAs($mgr);
    Livewire::test(ReferralIndex::class)->set('rules.return_window_days', '14')->set('rules.monthly_cap', '5')->set('rules.new_phone_only', false)
        ->call('saveRules')->assertHasNoErrors();
    expect((int) $this->svc->setting('return_window_days'))->toBe(14)->and((int) $this->svc->setting('monthly_cap'))->toBe(5)
        ->and((bool) $this->svc->setting('new_phone_only'))->toBeFalse()
        ->and(AuditLog::where('action', 'marketing.referrals_rules_updated')->where('actor_id', $mgr->id)->exists())->toBeTrue();
    Livewire::test(ReferralIndex::class)->set('rules.return_window_days', '90')->call('saveRules')->assertHasErrors(['rules.return_window_days']);
});

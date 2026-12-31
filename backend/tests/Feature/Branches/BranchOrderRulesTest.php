<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchSetting;
use App\Domain\Branches\Models\DeliverySlot;
use App\Domain\Branches\Services\BranchOrderRules;
use App\Domain\Branches\Services\BranchService;
use App\Domain\Checkout\Services\QuoteService;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Models\UserDevice;
use App\Domain\Orders\Models\Cart;
use App\Livewire\Admin\Branches\BranchEditor;
use App\Support\BusinessTime;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Operations/OpsSupport.php';
require_once __DIR__.'/../Commerce/LiveOrderHelpers.php';

/**
 * When a branch takes customer orders (BranchOrderRules): the admin's choice for closed hours (as before, no orders, or pre-orders) and the
 * daily limit of open orders. Real checkout through the API. commerceWorld()'s branches open Sat–Thu 10:00–22:00 and Fri 14:00–22:00, and
 * branch A fulfils the world's delivery orders. Monday 23 Nov 2026 is the test day; Qatar is UTC+3.
 */
function rulesSet(Branch $branch, string $mode, ?int $limit = null): void
{
    app(BranchService::class)->setSetting($branch, BranchOrderRules::KEY_MODE, $mode);
    app(BranchService::class)->setSetting($branch, BranchOrderRules::KEY_LIMIT, $limit);
}

function rulesAt(string $time): void
{
    test()->travelTo(qatar('2026-11-23 '.$time));
}

/** The world's customer, with one unit of product 2 in the cart. */
function rulesCart(object $w): void
{
    actingAsCustomer($w->customer);
    Cart::where('user_id', $w->customer->id)->delete();
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => 1])->assertCreated();
}

function rulesQuote(object $w, array $extra = [], array $headers = []): array
{
    return test()->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id, 'payment_method' => 'cod'] + $extra, $headers)->assertOk()->json('data');
}

function rulesIssue(array $quote, string $code, string $list = 'errors'): ?array
{
    return collect($quote[$list])->firstWhere('code', $code);
}

it('takes orders at any hour while the branch is left as before, so nothing changes until the admin chooses', function () {
    $w = commerceWorld();
    rulesAt('23:30'); // closed since 22:00
    rulesCart($w);

    $q = rulesQuote($w);
    expect($q['fulfillments'][0]['branch']['id'])->toBe($w->a->id)
        ->and($q['can_place_order'])->toBeTrue()->and($q['errors'])->toBe([])->and(rulesIssue($q, 'preorder_notice', 'warnings'))->toBeNull();
    quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();
});

it('refuses orders while the branch is closed and says when ordering opens, in English and Arabic', function () {
    $w = commerceWorld();
    rulesSet($w->a, BranchOrderRules::BLOCK);
    rulesAt('08:00'); // Monday, opens at 10:00
    rulesCart($w);

    $q = rulesQuote($w);
    $e = rulesIssue($q, 'branch_closed_now');
    expect($q['can_place_order'])->toBeFalse()
        ->and($e['message'])->toBe($w->a->localized('name').' isn\'t taking orders right now. Ordering opens again today at 10 am.')
        ->and($e['branch_id'])->toBe($w->a->id)
        ->and($e['opens_at'])->toBe(qatar('2026-11-23 10:00')->toIso8601String());

    $ar = rulesIssue(rulesQuote($w, [], ['Accept-Language' => 'ar']), 'branch_closed_now');
    expect($ar['message'])->toBe($w->a->localized('name', 'ar').' لا يستقبل الطلبات الآن. يبدأ استقبال الطلبات اليوم الساعة 10 ص.');

    // Placing is refused the same way (the quote is checked again inside the checkout).
    $r = test()->postJson('/api/v1/checkout/orders', ['address_id' => $w->address->id, 'payment_method' => 'cod', 'quote_hash' => $q['quote_hash']], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422);
    expect($r->json('code') ?? $r->json('error.code'))->toBe('checkout_invalid');
    expect(DB::table('orders')->count())->toBe(0);

    // After closing time it is tomorrow's opening; with Friday closed, on Thursday night it is Saturday's, named by its day.
    rulesAt('22:30');
    expect(rulesIssue(rulesQuote($w), 'branch_closed_now')['message'])->toEndWith('Ordering opens again tomorrow at 10 am.');
    $hours = app(BranchService::class)->defaultHours();
    $hours[5]['is_closed'] = true;
    app(BranchService::class)->setWeeklyHours($w->a, $hours, audit: false);
    test()->travelTo(qatar('2026-11-26 23:00'));
    expect(rulesIssue(rulesQuote($w), 'branch_closed_now')['message'])->toEndWith('Ordering opens again on Sat 28 Nov at 10 am.')
        ->and(rulesIssue(rulesQuote($w, [], ['Accept-Language' => 'ar']), 'branch_closed_now')['message'])->toEndWith('يبدأ استقبال الطلبات يوم السبت 28 نوفمبر الساعة 10 ص.');

    // Inside the hours the order goes through.
    rulesAt('10:00');
    quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();
});

it('refuses with no time when the branch is switched to temporarily closed, whatever the choice', function () {
    $w = commerceWorld();
    rulesSet($w->a, BranchOrderRules::PREORDER);
    $w->a->update(['opening_status' => 'temporarily_closed']);
    rulesAt('12:00');
    rulesCart($w);

    $e = rulesIssue(rulesQuote($w), 'branch_closed_now');
    expect($e['message'])->toBe($w->a->localized('name').' isn\'t taking orders right now. Please try again later.')->and($e['opens_at'])->toBeNull();
});

it('takes pre-orders while closed and tells the customer it is prepared when the branch opens', function () {
    $w = commerceWorld();
    rulesSet($w->a, BranchOrderRules::PREORDER);
    rulesAt('23:00');
    rulesCart($w);

    $q = rulesQuote($w);
    expect($q['can_place_order'])->toBeTrue()
        ->and(rulesIssue($q, 'preorder_notice', 'warnings')['message'])
        ->toBe($w->a->localized('name').' is closed now, but you can order ahead: your order will be prepared when it opens tomorrow at 10 am.');
    quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();

    // Open again: no notice.
    rulesAt('11:00');
    rulesCart($w);
    expect(rulesIssue(rulesQuote($w), 'preorder_notice', 'warnings'))->toBeNull();
});

it('asks a pre-order for a delivery time when the branch has slots, and only offers times inside the opening hours', function () {
    $w = commerceWorld();
    rulesSet($w->a, BranchOrderRules::PREORDER);
    foreach ([1, 2] as $day) { // Monday and Tuesday: one slot before opening, one inside the hours
        DeliverySlot::create(['branch_id' => $w->a->id, 'fulfillment_type' => 'delivery', 'day_of_week' => $day, 'starts_at' => '08:00', 'ends_at' => '09:30', 'capacity' => 5]);
        DeliverySlot::create(['branch_id' => $w->a->id, 'fulfillment_type' => 'delivery', 'day_of_week' => $day, 'starts_at' => '16:00', 'ends_at' => '18:00', 'capacity' => 5]);
    }
    rulesAt('23:00');
    rulesCart($w);

    $q = rulesQuote($w);
    expect(rulesIssue($q, 'slot_required'))->not->toBeNull()->and(rulesIssue($q, 'preorder_notice', 'warnings'))->toBeNull();

    $early = DeliverySlot::where('starts_at', '08:00:00')->where('day_of_week', 2)->value('id');
    $q = rulesQuote($w, ['delivery_slot_id' => $early, 'delivery_date' => '2026-11-24']);
    expect(rulesIssue($q, 'slot_unavailable'))->not->toBeNull(); // before the branch opens: not bookable

    $late = DeliverySlot::where('starts_at', '16:00:00')->where('day_of_week', 2)->value('id');
    $options = ['address_id' => $w->address->id, 'payment_method' => 'cod', 'delivery_slot_id' => $late, 'delivery_date' => '2026-11-24'];
    expect(rulesQuote($w, $options)['can_place_order'])->toBeTrue();
    quoteAndPlace($options)->assertCreated();
});

it('stops new orders at the daily limit of open orders and frees a place when one is finished', function () {
    $w = commerceWorld([50, 50]);
    rulesSet($w->a, BranchOrderRules::ALLOW, 2);
    rulesAt('12:00');
    opsOrder($w->a, at: qatar('2026-11-22 20:00')); // yesterday's open order does not count
    opsOrder($w->b, at: qatar('2026-11-23 09:00')); // nor another branch's

    foreach ([1, 2] as $n) {
        rulesCart($w);
        quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();
    }
    expect(app(BranchOrderRules::class)->openToday($w->a->id))->toBe(2);

    rulesCart($w);
    $q = rulesQuote($w);
    expect($q['can_place_order'])->toBeFalse()
        ->and(rulesIssue($q, 'branch_daily_limit')['message'])->toBe($w->a->localized('name').' has reached its order limit for today. Please try again a little later, or order tomorrow.');

    // One of today's orders is delivered: a place is free again.
    DB::table('order_fulfillments')->where('branch_id', $w->a->id)->where('created_at', '>=', qatar('2026-11-23 00:00')->utc())->limit(1)->update(['status' => 'delivered']);
    expect(rulesQuote($w)['can_place_order'])->toBeTrue();

    // A new day starts with every place free.
    DB::table('order_fulfillments')->where('branch_id', $w->a->id)->update(['status' => 'pending']);
    test()->travelTo(qatar('2026-11-24 10:30'));
    expect(rulesQuote($w)['can_place_order'])->toBeTrue();
});

it('counts again under the branch lock inside the checkout, so two customers cannot take the last place at once', function () {
    $w = commerceWorld();
    rulesSet($w->a, BranchOrderRules::ALLOW, 1);
    rulesAt('12:00');
    $rules = app(BranchOrderRules::class);

    DB::transaction(fn () => $rules->claimPlace($w->a->fresh())); // a free place: no error
    opsOrder($w->a, at: qatar('2026-11-23 11:59')); // the other customer's order, committed while this one waited for the lock

    try {
        DB::transaction(fn () => $rules->claimPlace($w->a->fresh()));
        $this->fail('the last place was taken twice');
    } catch (DomainException $e) {
        expect($e->errorCode)->toBe('branch_daily_limit')->and($e->status)->toBe(409)
            ->and($e->getMessage())->toBe($w->a->localized('name').' has reached its order limit for today. Please try again a little later, or order tomorrow.');
    }
});

it('never refuses an order made by staff or a repeat order, which still count towards the limit', function () {
    $w = commerceWorld();
    rulesSet($w->a, BranchOrderRules::BLOCK, 1);
    rulesAt('23:00');
    rulesCart($w);
    $cart = Cart::where('user_id', $w->customer->id)->where('status', 'active')->firstOrFail();
    $base = ['fulfillment_type' => 'delivery', 'address_id' => $w->address->id, 'payment_method' => 'cod'];

    $customer = app(QuoteService::class)->quote($w->customer, $cart, $base);
    $staff = app(QuoteService::class)->quote($w->customer, $cart->fresh(), $base + ['skip_branch_rules' => true]);
    expect(collect($customer->errors)->pluck('code')->all())->toContain('branch_closed_now')
        ->and(collect($staff->errors)->pluck('code')->all())->not->toContain('branch_closed_now')->not->toContain('branch_daily_limit');

    // The customer API never forwards the server-only option.
    $q = rulesQuote($w, ['skip_branch_rules' => true]);
    expect(rulesIssue($q, 'branch_closed_now'))->not->toBeNull();
});

it('holds the new-order alert of a pre-order placed at night and sends it when the branch opens', function () {
    lopFcm();
    $w = commerceWorld();
    $desk = staffWithRole('order_manager', $w->a);
    UserDevice::create(['user_id' => $desk->id, 'platform' => 'android', 'push_token' => 'tok-desk', 'locale' => 'en']);
    $pushed = fn () => collect(lopSent(all: true))->filter(fn (array $m) => ($m['data']['event'] ?? null) === 'staff.order_new')->count();

    rulesSet($w->a, BranchOrderRules::PREORDER);
    rulesAt('23:00');
    rulesCart($w);
    $order = quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id');
    $part = DB::table('order_fulfillments')->where('order_id', $order)->value('id');

    expect($pushed())->toBe(0)
        ->and(DB::table('ops_reminders')->where('fulfillment_id', $part)->pluck('level')->all())->toBe(['held']);

    rulesAt('09:59'); // still closed: nothing yet
    $this->artisan('orders:remind-unaccepted')->assertExitCode(0);
    expect($pushed())->toBe(0);

    rulesAt('10:01'); // open: announced once
    $this->artisan('orders:remind-unaccepted')->expectsOutputToContain('Announced held pre-orders to 1 person(s).')->assertExitCode(0);
    $this->artisan('orders:remind-unaccepted')->assertExitCode(0);
    expect($pushed())->toBe(1)
        ->and(DB::table('ops_reminders')->where('fulfillment_id', $part)->orderBy('level')->pluck('level')->all())->toBe(['held', 'new']);

    // With the branch taking orders as before, a night order alerts at once, as it always did.
    rulesSet($w->a, BranchOrderRules::ALLOW);
    rulesAt('23:10');
    rulesCart($w);
    quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();
    expect($pushed())->toBe(2);
});

it('lets the admin choose the rules in the branch hours tab, saves only what changed and audits it', function () {
    $w = commerceWorld();
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    rulesAt('12:00');
    opsOrder($w->a, at: qatar('2026-11-23 11:00'));

    Livewire::test(BranchEditor::class, ['branch' => $w->a])->set('tab', 'hours')
        ->assertSet('orderRules', ['mode' => 'allow', 'limit' => ''])
        ->assertSee('Taking customer orders')->assertSee('1 open order today.')
        ->set('orderRules.mode', 'sometimes')->call('saveOrderRules')->assertHasErrors(['orderRules.mode'])
        ->set('orderRules.mode', 'preorder')->set('orderRules.limit', '0')->call('saveOrderRules')->assertHasErrors(['orderRules.limit'])
        ->set('orderRules.limit', '25')->call('saveOrderRules')->assertHasNoErrors()
        ->assertSet('orderRules', ['mode' => 'preorder', 'limit' => '25'])->assertSee('Open orders today: 1 of 25.');

    $rules = app(BranchOrderRules::class);
    expect($rules->mode($w->a->fresh()))->toBe('preorder')->and($rules->dailyLimit($w->a->fresh()))->toBe(25)
        ->and(AuditLog::where('action', 'branch.setting_updated')->count())->toBe(2);

    // Clearing the limit is "no limit"; an unchanged mode is not written again.
    Livewire::test(BranchEditor::class, ['branch' => $w->a->fresh()])->set('tab', 'hours')
        ->assertSet('orderRules', ['mode' => 'preorder', 'limit' => '25'])
        ->set('orderRules.limit', '')->call('saveOrderRules')->assertHasNoErrors();
    expect($rules->dailyLimit($w->a->fresh()))->toBeNull()
        ->and(AuditLog::where('action', 'branch.setting_updated')->count())->toBe(3)
        ->and(BranchSetting::where('branch_id', $w->a->id)->count())->toBe(2);

    // Arabic labels.
    app()->setLocale('ar');
    Livewire::test(BranchEditor::class, ['branch' => $w->a->fresh()])->set('tab', 'hours')->assertSee('استقبال طلبات العملاء')->assertSee('استقبال الطلبات المسبقة');
});

it('keeps the rule out of the way of branches nobody configured', function () {
    $w = commerceWorld();
    $rules = app(BranchOrderRules::class);
    expect($rules->mode($w->a))->toBe('allow')->and($rules->dailyLimit($w->a))->toBeNull()->and($rules->modeOf($w->a->id))->toBe('allow')
        ->and($rules->holdsAlerts($w->a->id, false))->toBeFalse();
    BranchSetting::create(['branch_id' => $w->a->id, 'key' => BranchOrderRules::KEY_MODE, 'value' => ['v' => 'nonsense']]);
    expect($rules->mode($w->a->fresh()))->toBe('allow');
    expect(BusinessTime::zone())->toBe('Asia/Qatar');
});

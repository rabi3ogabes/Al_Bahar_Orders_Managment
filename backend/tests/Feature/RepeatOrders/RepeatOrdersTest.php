<?php

use App\Domain\Branches\Models\DeliverySlot;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Orders\Models\Cart;
use App\Domain\Orders\Models\Order;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Models\RepeatOrderRun;
use App\Domain\RepeatOrders\Services\RepeatOrderRunner;
use App\Domain\RepeatOrders\Services\RepeatOrderSettings;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Organization\SettingsIndex;
use App\Livewire\Admin\Sales\RepeatOrdersIndex;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** A customer with one past cash order (1 x p1, 2 x p2, delivered to their address) and repeat orders switched on. */
function repeatWorld(array $stockA = [20, 20], array $stockB = [20, 20]): object
{
    $w = commerceWorld($stockA, $stockB);
    app(Settings::class)->set('repeat_orders.enabled', true);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1])->assertSuccessful();
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => 2])->assertSuccessful();
    $w->order = quoteAndPlace(['fulfillment_type' => 'delivery', 'address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order');

    return $w;
}

/** Sets up a repeat order through the API, as the customer would. */
function createPlan(object $w, array $overrides = []): array
{
    $draft = test()->getJson('/api/v1/me/repeat-orders/draft?order_id='.$w->order['id'])->assertOk()->json('data');
    $body = array_merge([
        'items' => collect($draft['items'])->map(fn ($l) => ['variant_id' => $l['variant_id'], 'quantity' => $l['quantity']])->all(),
        'fulfillment_type' => $draft['fulfillment_type'], 'address_id' => $draft['address_id'], 'branch_id' => $draft['branch_id'],
        'payment_method' => $draft['payment_method'], 'frequency_weeks' => 2, 'start_date' => BusinessTime::now()->addDays(3)->toDateString(),
        'slot_window' => 'morning', 'source_order_id' => $w->order['id'],
    ], $overrides);

    return test()->postJson('/api/v1/me/repeat-orders', $body)->assertCreated()->json('data');
}

/** Moves the plan's next date to $date (as if the weeks went by). */
function planDue(string $id, string $date): void
{
    RepeatOrder::whereKey($id)->update(['next_date' => $date]);
}

it('hides everything while the feature is off (the default)', function () {
    $w = commerceWorld();
    expect(app(Settings::class)->get('repeat_orders.enabled', false))->toBeFalsy();
    $this->getJson('/api/v1/repeat-orders/config')->assertOk()->assertJsonPath('data.enabled', false);
    $this->getJson('/api/v1/me/repeat-orders')->assertNotFound()->assertJsonPath('code', 'repeat_orders_off');
    $this->getJson('/api/v1/me/repeat-orders/draft?source=cart')->assertNotFound();
    $this->postJson('/api/v1/me/repeat-orders', [])->assertNotFound();
    expect(app(RepeatOrderRunner::class)->tick())->toBe(['reminded' => 0, 'placed' => 0, 'failed' => 0, 'missed' => 0]);
});

it('fills the set-up sheet from a past order and creates a plan', function () {
    $w = repeatWorld();
    $draft = $this->getJson('/api/v1/me/repeat-orders/draft?order_id='.$w->order['id'])->assertOk()->json('data');
    expect($draft['items'])->toHaveCount(2)
        ->and(collect($draft['items'])->pluck('quantity', 'variant_id')->all())->toEqual([$w->v1->id => 1, $w->v2->id => 2])
        ->and($draft['fulfillment_type'])->toBe('delivery')->and($draft['address_id'])->toBe($w->address->id)
        ->and($draft['payment_method'])->toBe('cod')
        ->and($draft['discount_percent'])->toBe(5)
        ->and($draft['preview']['estimate']['repeat_saving']['amount'])->toBe('75.00'); // 5% of 1500.00

    $plan = createPlan($w);
    expect($plan['status'])->toBe('active')->and($plan['frequency_weeks'])->toBe(2)->and($plan['slot_window'])->toBe('morning')
        ->and($plan['items'])->toHaveCount(2)->and($plan['next_dates'])->toHaveCount(3);
    $this->getJson('/api/v1/me/repeat-orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $plan['id']);
});

it('edits items, quantity, rhythm and time window, skips the next date, pauses, resumes and cancels', function () {
    $w = repeatWorld();
    $plan = createPlan($w);
    $next = $plan['next_date'];

    $this->patchJson('/api/v1/me/repeat-orders/'.$plan['id'], ['items' => [['variant_id' => $w->v2->id, 'quantity' => 3]], 'frequency_weeks' => 4, 'slot_window' => 'evening'])
        ->assertOk()->assertJsonPath('data.frequency_weeks', 4)->assertJsonPath('data.slot_window', 'evening')
        ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.quantity', 3);

    $skipped = $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/skip')->assertOk()->json('data');
    expect($skipped['next_date'])->toBe(CarbonImmutable::parse($next)->addWeeks(4)->toDateString())
        ->and(RepeatOrderRun::where('repeat_order_id', $plan['id'])->where('run_date', $next)->value('status'))->toBe('skipped');

    $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/pause')->assertOk()->assertJsonPath('data.status', 'paused');
    $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/skip')->assertStatus(409);
    $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/resume')->assertOk()->assertJsonPath('data.status', 'active');
    $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->patchJson('/api/v1/me/repeat-orders/'.$plan['id'], ['frequency_weeks' => 1])->assertStatus(409);
    $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/resume')->assertStatus(409);
});

it('refuses a payment method the checkout does not offer, a bad date and a frequency outside the list', function () {
    $w = repeatWorld();
    $draft = $this->getJson('/api/v1/me/repeat-orders/draft?order_id='.$w->order['id'])->assertOk()->json('data');
    $base = ['items' => [['variant_id' => $w->v1->id, 'quantity' => 1]], 'fulfillment_type' => 'delivery', 'address_id' => $w->address->id,
        'payment_method' => 'cod', 'frequency_weeks' => 2, 'start_date' => BusinessTime::now()->addDays(2)->toDateString()];
    $this->postJson('/api/v1/me/repeat-orders', ['payment_method' => 'pay_at_pickup'] + $base)->assertUnprocessable()->assertJsonPath('code', 'payment_method_unavailable');
    $this->postJson('/api/v1/me/repeat-orders', ['frequency_weeks' => 3] + $base)->assertUnprocessable();
    $this->postJson('/api/v1/me/repeat-orders', ['start_date' => BusinessTime::now()->toDateString()] + $base)->assertUnprocessable()->assertJsonPath('code', 'repeat_order_date');
    expect(RepeatOrder::count())->toBe(0)->and($draft['frequencies'])->toBe([1, 2, 4, 6, 8]);
});

it('never lets another customer see or touch a plan', function () {
    $w = repeatWorld();
    $plan = createPlan($w);
    Sanctum::actingAs(User::factory()->create(), ['customer']);
    $this->getJson('/api/v1/me/repeat-orders')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/me/repeat-orders/'.$plan['id'])->assertNotFound();
    $this->patchJson('/api/v1/me/repeat-orders/'.$plan['id'], ['frequency_weeks' => 1])->assertNotFound();
    foreach (['skip', 'pause', 'resume', 'cancel'] as $action) {
        $this->postJson('/api/v1/me/repeat-orders/'.$plan['id'].'/'.$action)->assertNotFound();
    }
    $this->getJson('/api/v1/me/repeat-orders/draft?order_id='.$w->order['id'])->assertNotFound();
    expect(RepeatOrder::find($plan['id'])->status)->toBe('active');
});

it('places exactly one order per date, as the customer, with the repeat saving as its own line', function () {
    $w = repeatWorld();
    $plan = createPlan($w);
    $day = BusinessTime::now()->addDays(3);
    planDue($plan['id'], $day->toDateString());
    $this->travelTo($day->setTime(8, 30));

    $first = app(RepeatOrderRunner::class)->tick();
    $second = app(RepeatOrderRunner::class)->tick();
    planDue($plan['id'], $day->toDateString()); // even when the date is put back, the idempotency key keeps it to one order
    app(RepeatOrderRunner::class)->tick();

    $orders = Order::where('repeat_order_id', $plan['id'])->get();
    expect($first['placed'])->toBe(1)->and($second['placed'])->toBe(0)
        ->and($orders)->toHaveCount(1)
        ->and($orders[0]->user_id)->toBe($w->customer->id)
        ->and($orders[0]->payment_method)->toBe('cod')
        ->and($orders[0]->idempotency_key)->toBe('repeat:'.$plan['id'].':'.$day->toDateString())
        ->and(RepeatOrderRun::where('repeat_order_id', $plan['id'])->count())->toBe(1);
    $coupon = $orders[0]->coupons()->first();
    expect($coupon->label_en)->toBe('Repeat order saving 5%')->and($coupon->label_ar)->toContain('5%')->and($coupon->discount_amount)->toBe('75.00')
        ->and(Cart::where('status', Cart::REPEAT_DRAFT)->count())->toBe(0);
    $fresh = RepeatOrder::find($plan['id']);
    expect($fresh->next_date->toDateString())->toBe($day->addWeeks(2)->toDateString())->and($fresh->last_order_id)->toBe($orders[0]->id)
        ->and(Notification::where('user_id', $w->customer->id)->where('event', 'repeat_order.placed')->count())->toBe(1);
    // The order carries the badge in the customer's own API too.
    $this->getJson('/api/v1/orders/'.$orders[0]->id)->assertOk()->assertJsonPath('data.repeat_order_id', $plan['id']);
});

it('gives the repeat saving only to repeat orders', function () {
    $w = repeatWorld();
    $quote = $this->postJson('/api/v1/checkout/quote', ['fulfillment_type' => 'delivery', 'address_id' => $w->address->id, 'payment_method' => 'cod', 'repeat_discount_percent' => 30])
        ->assertOk()->json('data');
    expect(json_encode($quote))->not->toContain('Repeat order saving')
        ->and(Order::find($w->order['id'])->coupons()->count())->toBe(0);
});

it('places what is available, leaves out what is not and tells the customer', function () {
    $w = repeatWorld([20, 2], [20, 0]);
    $plan = createPlan($w);
    $day = BusinessTime::now()->addDays(3);
    planDue($plan['id'], $day->toDateString());
    // p2 sold out everywhere before the day.
    BranchInventory::where('product_variant_id', $w->v2->id)->update(['on_hand' => DB::raw('reserved')]);
    $this->travelTo($day->setTime(9, 0));

    app(RepeatOrderRunner::class)->tick();
    $run = RepeatOrderRun::where('repeat_order_id', $plan['id'])->first();
    $order = Order::where('repeat_order_id', $plan['id'])->with('items')->first();
    expect($run->status)->toBe('partial')->and($order)->not->toBeNull()
        ->and($order->items->pluck('product_variant_id')->all())->toBe([$w->v1->id])
        ->and($run->missing)->toHaveCount(1)->and($run->missing[0]['variant_id'])->toBe($w->v2->id)
        ->and(Notification::where('event', 'repeat_order.placed')->value('body'))->toContain($w->p2->trans('name', 'en'));
});

it('skips a date it cannot place, tells the customer, and pauses after two in a row', function () {
    $w = repeatWorld();
    $plan = createPlan($w, ['frequency_weeks' => 1]);
    Product::whereIn('id', [$w->p1->id, $w->p2->id])->update(['status' => 'inactive']);
    $day = BusinessTime::now()->addDays(3);
    planDue($plan['id'], $day->toDateString());

    $this->travelTo($day->setTime(8, 15));
    expect(app(RepeatOrderRunner::class)->tick()['failed'])->toBe(1);
    $p = RepeatOrder::find($plan['id']);
    expect($p->status)->toBe('active')->and($p->consecutive_failures)->toBe(1)->and($p->last_failure_reason)->toBe('nothing_available')
        ->and($p->next_date->toDateString())->toBe($day->addWeek()->toDateString())
        ->and(Notification::where('event', 'repeat_order.skipped')->count())->toBe(1);

    $this->travelTo($day->addWeek()->setTime(8, 15));
    app(RepeatOrderRunner::class)->tick();
    $p->refresh();
    expect($p->status)->toBe('paused')->and($p->paused_reason)->toBe('failures')
        ->and(Notification::where('event', 'repeat_order.paused')->count())->toBe(1)
        ->and(Order::where('repeat_order_id', $plan['id'])->count())->toBe(0);
    $this->getJson('/api/v1/me/repeat-orders/'.$plan['id'])->assertOk()->assertJsonPath('data.attention', __('repeat_orders.attention.paused_failures', ['reason' => __('repeat_orders.reason.nothing_available')]));
});

it('reminds the day before, once, from the reminder time', function () {
    $w = repeatWorld();
    $plan = createPlan($w);
    $day = BusinessTime::now()->addDays(3);
    planDue($plan['id'], $day->toDateString());

    $this->travelTo($day->subDay()->setTime(17, 30));
    expect(app(RepeatOrderRunner::class)->tick()['reminded'])->toBe(0);
    $this->travelTo($day->subDay()->setTime(18, 5));
    expect(app(RepeatOrderRunner::class)->tick()['reminded'])->toBe(1)->and(app(RepeatOrderRunner::class)->tick()['reminded'])->toBe(0);
    $n = Notification::where('event', 'repeat_order.reminder')->sole();
    expect($n->data['deep_link'])->toBe('albahar://repeat-orders/'.$plan['id'])->and($n->body)->toContain('3 items')
        ->and(Order::where('repeat_order_id', $plan['id'])->count())->toBe(0);
});

it('mentions a big price change in the reminder', function () {
    $w = repeatWorld();
    $plan = createPlan($w);
    $day = BusinessTime::now()->addDays(3);
    planDue($plan['id'], $day->toDateString());
    RepeatOrder::whereKey($plan['id'])->update(['last_estimated_total' => '900.00']); // the customer last saw a much lower total
    $this->travelTo($day->subDay()->setTime(18, 30));
    app(RepeatOrderRunner::class)->tick();
    expect(Notification::where('event', 'repeat_order.reminder')->value('body'))->toContain('Prices have changed');
});

it('records a date the scheduler missed as skipped and moves on without placing it late', function () {
    $w = repeatWorld();
    $plan = createPlan($w, ['frequency_weeks' => 1]);
    $past = BusinessTime::now()->subDays(2)->toDateString();
    planDue($plan['id'], $past);
    expect(app(RepeatOrderRunner::class)->tick()['missed'])->toBe(1);
    $p = RepeatOrder::find($plan['id']);
    expect($p->next_date->toDateString())->toBeGreaterThanOrEqual(BusinessTime::now()->toDateString())
        ->and(RepeatOrderRun::where('run_date', $past)->value('reason'))->toBe('missed')
        ->and(Order::where('repeat_order_id', $plan['id'])->count())->toBe(0);
});

it('keeps each customer to the plan limit', function () {
    $w = repeatWorld();
    app(Settings::class)->set('repeat_orders.max_per_customer', 1);
    createPlan($w);
    $draft = $this->getJson('/api/v1/me/repeat-orders/draft?order_id='.$w->order['id'])->assertOk()->json('data');
    $this->postJson('/api/v1/me/repeat-orders', ['items' => [['variant_id' => $w->v1->id, 'quantity' => 1]], 'fulfillment_type' => 'delivery', 'address_id' => $w->address->id,
        'payment_method' => $draft['payment_method'], 'frequency_weeks' => 4, 'start_date' => BusinessTime::now()->addDays(5)->toDateString()])
        ->assertUnprocessable()->assertJsonPath('code', 'repeat_order_limit');
});

it('books a delivery time in the customer\'s window when the branch works with times', function () {
    $w = repeatWorld();
    $plan = createPlan($w, ['slot_window' => 'evening']);
    $day = BusinessTime::now()->addDays(3);
    $morning = DeliverySlot::create(['branch_id' => $w->a->id, 'fulfillment_type' => 'delivery', 'day_of_week' => $day->dayOfWeek, 'starts_at' => '10:00', 'ends_at' => '12:00', 'capacity' => 5]);
    $evening = DeliverySlot::create(['branch_id' => $w->a->id, 'fulfillment_type' => 'delivery', 'day_of_week' => $day->dayOfWeek, 'starts_at' => '18:00', 'ends_at' => '20:00', 'capacity' => 5]);
    planDue($plan['id'], $day->toDateString());
    $this->travelTo($day->setTime(8, 10));

    app(RepeatOrderRunner::class)->tick();
    $order = Order::where('repeat_order_id', $plan['id'])->with('fulfillments')->sole();
    expect($order->fulfillments->first()->delivery_slot_id)->toBe($evening->id)->and($morning->id)->not->toBe($evening->id)
        ->and(substr((string) $order->fulfillments->first()->getRawOriginal('slot_date'), 0, 10))->toBe($day->toDateString());
});

it('fills the sheet from the cart too', function () {
    $w = commerceWorld();
    app(Settings::class)->set('repeat_orders.enabled', true);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => 4])->assertSuccessful();
    $draft = $this->getJson('/api/v1/me/repeat-orders/draft?source=cart')->assertOk()->json('data');
    expect($draft['source'])->toBe('cart')->and($draft['items'])->toHaveCount(1)->and($draft['items'][0]['quantity'])->toBe(4)
        ->and($draft['address_id'])->toBe($w->address->id)->and($draft['payment_method'])->not->toBeNull();
});

it('shows the plans, the next 7 days per branch and the Repeat badge in the dashboard, scoped to the staff member\'s branches', function () {
    $w = repeatWorld();
    $plan = createPlan($w);
    expect(RepeatOrder::find($plan['id'])->branch_id)->toBe($w->a->id); // the branch that would serve it, known from the start

    $this->actingAs(staffWithRole('super_admin'))->get(route('admin.sales.repeat-orders'))->assertOk()
        ->assertSee($w->customer->name)->assertSee(__('repeat_orders.admin.title'));
    Livewire::actingAs(staffWithRole('super_admin'))->test(RepeatOrdersIndex::class)
        ->set('tab', 'next')->assertSee($w->a->code)->assertSee($w->p2->variants()->first()->sku)
        ->call('act', $plan['id'], 'pause')->assertDispatched('toast');
    expect(RepeatOrder::find($plan['id'])->status)->toBe('paused');

    $other = staffWithRole('branch_manager', $w->b);
    Livewire::actingAs($other)->test(RepeatOrdersIndex::class)->assertDontSee($w->customer->name)
        ->call('act', $plan['id'], 'resume');
    expect(RepeatOrder::find($plan['id'])->status)->toBe('paused');

    // The order the plan places carries the badge in the orders list.
    RepeatOrder::whereKey($plan['id'])->update(['status' => 'active']);
    $day = BusinessTime::now()->addDays(3);
    planDue($plan['id'], $day->toDateString());
    $this->travelTo($day->setTime(8, 5));
    app(RepeatOrderRunner::class)->tick();
    $this->actingAs(staffWithRole('super_admin'))->get(route('admin.orders.index'))->assertOk()->assertSee(__('repeat_orders.badge'));
    // …and in the staff app's queue, for the branch that serves it.
    actingAsStaff(staffWithRole('branch_manager', $w->a));
    $row = collect($this->getJson('/api/v1/admin/dispatch/queue?stage=all&branch_id='.$w->a->id)->assertOk()->json('data'))
        ->firstWhere('order_id', Order::where('repeat_order_id', $plan['id'])->value('id'));
    expect($row['repeat_order_id'] ?? null)->toBe($plan['id']);
});

it('lets the owner switch both features on and tune them in Settings, in both languages', function () {
    $admin = staffWithRole('super_admin');
    foreach (['en', 'ar'] as $locale) {
        app()->setLocale($locale);
        $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'repeat_orders']))->assertOk()->assertSee(__('repeat_orders.admin.setting.discount_percent'))->assertDontSee('repeat_orders.admin.setting');
        $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'running_low']))->assertOk()->assertSee(__('reminders.admin.setting.quiet_start'))->assertDontSee('reminders.admin.setting');
    }
    app()->setLocale('en');
    Livewire::actingAs($admin)->test(SettingsIndex::class)->set('tab', 'repeat_orders')
        ->set('values.repeat_orders.repeat_orders__place_time', '25:00')->call('save')->assertHasErrors(['values.repeat_orders.repeat_orders__place_time'])
        ->set('values.repeat_orders.repeat_orders__place_time', '07:30')->set('values.repeat_orders.repeat_orders__enabled', true)
        ->set('values.repeat_orders.repeat_orders__discount_percent', '0')->call('save')->assertHasNoErrors();
    $s = app(RepeatOrderSettings::class);
    expect($s->enabled())->toBeTrue()->and($s->placeTime())->toBe('07:30')->and($s->discountPercent())->toBe(0);
    $this->getJson('/api/v1/repeat-orders/config')->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.discount_percent', 0);
});

it('fills the sheet from a few chosen items ("Running low?" → "Make it a repeat order")', function () {
    $w = commerceWorld();
    app(Settings::class)->set('repeat_orders.enabled', true);
    $draft = $this->getJson('/api/v1/me/repeat-orders/draft?'.http_build_query(['source' => 'items', 'items' => [['variant_id' => $w->v2->id, 'quantity' => 2]]]))->assertOk()->json('data');
    expect($draft['source'])->toBe('items')->and($draft['items'][0]['variant_id'])->toBe($w->v2->id)->and($draft['items'][0]['quantity'])->toBe(2)
        ->and($draft['address_id'])->toBe($w->address->id);
    $this->getJson('/api/v1/me/repeat-orders/draft?source=items')->assertUnprocessable();
    $this->getJson('/api/v1/me/repeat-orders/draft?'.http_build_query(['source' => 'items', 'items' => [['variant_id' => (string) Str::uuid(), 'quantity' => 1]]]))
        ->assertUnprocessable()->assertJsonPath('code', 'repeat_order_item_unknown');
});

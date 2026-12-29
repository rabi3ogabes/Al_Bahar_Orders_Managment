<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationRules;
use App\Domain\Orders\Models\Order;
use App\Domain\RepeatOrders\Services\RepeatOrderSettings;
use App\Domain\RunningLow\Models\RunningLowReminder;
use App\Domain\RunningLow\Services\RunningLowPredictor;
use App\Domain\RunningLow\Services\RunningLowService;
use App\Domain\RunningLow\Services\RunningLowSettings;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Catalog\ProductReorderInterval;
use App\Livewire\Admin\Marketing\RunningLowPage;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** A customer who agreed to offers, with the feature on and plenty of stock. */
function lowWorld(): object
{
    $w = commerceWorld([50, 50], [50, 50]);
    app(Settings::class)->set('running_low.enabled', true);
    $w->customer->forceFill(['marketing_consent_at' => now()])->save();
    $w->today = BusinessTime::now()->startOfDay();

    return $w;
}

/** Places a real cash order on $date (10:00 Qatar time) through the checkout, as the customer. */
function buyOn(object $w, CarbonImmutable $date, array $lines): void
{
    test()->travelTo($date->setTime(10, 0));
    Sanctum::actingAs($w->customer, ['customer']);
    foreach ($lines as $variantId => $qty) {
        test()->postJson('/api/v1/cart/items', ['variant_id' => $variantId, 'quantity' => $qty])->assertSuccessful();
    }
    quoteAndPlace(['fulfillment_type' => 'delivery', 'address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();
}

function tickAt(CarbonImmutable $at): array
{
    test()->travelTo($at);

    return app(RunningLowService::class)->tick(BusinessTime::now());
}

it('learns how often a customer buys a product from the median gap of two or more purchases', function () {
    expect(RunningLowPredictor::median([10, 30, 12]))->toBe(12.0)->and(RunningLowPredictor::median([10, 20]))->toBe(15.0)
        ->and(RunningLowPredictor::gaps(['2026-01-01', '2026-01-15', '2026-01-25']))->toBe([14, 10]);

    $w = lowWorld();
    buyOn($w, $w->today->subDays(40), [$w->v2->id => 2]);
    buyOn($w, $w->today->subDays(26), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(12), [$w->v2->id => 3]);
    buyOn($w, $w->today->subDays(12), [$w->v2->id => 1]); // a second order the same day counts as one purchase day

    $p = app(RunningLowPredictor::class)->forUser($w->customer, $w->today)->get($w->p2->id);
    expect($p['basis'])->toBe('learned')->and($p['interval_days'])->toBe(14)->and($p['purchases'])->toBe(3)
        ->and($p['last_quantity'])->toBe(4)->and($p['due_on'])->toBe($w->today->addDays(2)->toDateString());
});

it('uses the product value, else the category (or a parent) default, for a product bought once', function () {
    $w = lowWorld();
    $parent = Category::factory()->create(['reorder_after_days' => 21]);
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    Product::whereKey($w->p1->id)->update(['category_id' => $child->id]);
    buyOn($w, $w->today->subDays(20), [$w->v1->id => 1]);

    $p = app(RunningLowPredictor::class)->forUser($w->customer, $w->today)->get($w->p1->id);
    expect($p['basis'])->toBe('category')->and($p['interval_days'])->toBe(21);

    Product::whereKey($w->p1->id)->update(['reorder_after_days' => 60]);
    $p = app(RunningLowPredictor::class)->forUser($w->customer, $w->today)->get($w->p1->id);
    expect($p['basis'])->toBe('product')->and($p['interval_days'])->toBe(60)
        ->and(app(RunningLowService::class)->due($w->customer, $w->today))->toHaveCount(0); // not due for another 40 days

    // Without any value a product bought once is never guessed at.
    Product::whereKey($w->p1->id)->update(['reorder_after_days' => null]);
    Category::whereKey($parent->id)->update(['reorder_after_days' => null]);
    expect(app(RunningLowPredictor::class)->forUser($w->customer, $w->today)->has($w->p1->id))->toBeFalse();
});

it('sends one grouped reminder, never more than one a week, and does not name the same product twice', function () {
    $w = lowWorld();
    buyOn($w, $w->today->subDays(28), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(14), [$w->v2->id => 1]);  // p2: every 14 days, due today
    Product::whereKey($w->p1->id)->update(['reorder_after_days' => 30]);
    buyOn($w, $w->today->subDays(22), [$w->v1->id => 1]);  // p1: due in 8 days

    expect(tickAt($w->today->setTime(10, 30))['sent'])->toBe(1);
    $r = RunningLowReminder::with('items')->sole();
    expect($r->items->pluck('product_id')->all())->toBe([$w->p2->id])
        ->and(Notification::where('event', 'running_low.reminder')->count())->toBe(1);
    $n = Notification::where('event', 'running_low.reminder')->sole();
    expect($n->body)->toContain($w->p2->trans('name', 'en'))->and($n->data['deep_link'])->toBe('albahar://running-low?r='.$r->id);

    expect(tickAt($w->today->setTime(11, 30))['sent'])->toBe(0);              // same day
    expect(tickAt($w->today->addDays(6)->setTime(10, 30))['sent'])->toBe(0);  // p1 is due now, but within the week
    expect(tickAt($w->today->addDays(8)->setTime(10, 30))['sent'])->toBe(1);  // a week later: p1 only, p2 was already named
    expect(RunningLowReminder::latest('sent_at')->first()->items()->pluck('product_id')->all())->toBe([$w->p1->id]);
});

it('never sends in quiet hours', function () {
    $w = lowWorld();
    buyOn($w, $w->today->subDays(28), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(14), [$w->v2->id => 1]);

    expect(tickAt($w->today->setTime(22, 30))['sent'])->toBe(0)
        ->and(tickAt($w->today->addDay()->setTime(8, 59))['sent'])->toBe(0)
        ->and(RunningLowReminder::count())->toBe(0);
    app(Settings::class)->set('running_low.quiet_start', '08:00');
    app(Settings::class)->set('running_low.quiet_end', '12:00');
    expect(tickAt($w->today->addDay()->setTime(9, 30))['sent'])->toBe(0)
        ->and(tickAt($w->today->addDay()->setTime(12, 15))['sent'])->toBe(1);
});

it('respects a muted product, "mute all", marketing consent and the notification switch', function () {
    $w = lowWorld();
    buyOn($w, $w->today->subDays(28), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(14), [$w->v2->id => 1]);
    $this->travelTo($w->today->setTime(10, 0));
    Sanctum::actingAs($w->customer, ['customer']);

    $this->postJson('/api/v1/me/running-low/mutes', ['product_id' => $w->p2->id])->assertOk()->assertJsonPath('data.muted_products.0.product_id', $w->p2->id);
    expect(app(RunningLowService::class)->remind($w->customer))->toBeFalse();
    $this->deleteJson('/api/v1/me/running-low/mutes/'.$w->p2->id)->assertOk()->assertJsonCount(0, 'data.muted_products');

    $this->putJson('/api/v1/me/running-low/preferences', ['all_muted' => true])->assertOk()->assertJsonPath('data.all_muted', true);
    expect(tickAt($w->today->setTime(10, 30))['sent'])->toBe(0);
    $this->putJson('/api/v1/me/running-low/preferences', ['all_muted' => false])->assertOk()->assertJsonPath('data.all_muted', false);

    $w->customer->forceFill(['marketing_consent_at' => null])->save();
    expect(tickAt($w->today->setTime(11, 30))['sent'])->toBe(0);
    $w->customer->forceFill(['marketing_consent_at' => now()])->save();

    app(NotificationRules::class)->set('running_low.reminder', false);
    expect(tickAt($w->today->addDay()->setTime(10, 30))['sent'])->toBe(0)->and(RunningLowReminder::count())->toBe(0);
});

it('leaves out products already in an active repeat order', function () {
    $w = lowWorld();
    app(Settings::class)->set('repeat_orders.enabled', true);
    buyOn($w, $w->today->subDays(28), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(14), [$w->v2->id => 1]);
    $this->travelTo($w->today->setTime(10, 0));
    expect(app(RunningLowService::class)->due($w->customer))->toHaveCount(1);
    $this->postJson('/api/v1/me/repeat-orders', ['items' => [['variant_id' => $w->v2->id, 'quantity' => 1]], 'fulfillment_type' => 'delivery',
        'address_id' => $w->address->id, 'payment_method' => 'cod', 'frequency_weeks' => 2, 'start_date' => $w->today->addDays(4)->toDateString()])->assertCreated();
    expect(app(RunningLowService::class)->due($w->customer))->toHaveCount(0);
});

it('gives the reorder screen what it shows and puts the items in the cart, skipping what cannot be bought', function () {
    $w = lowWorld();
    buyOn($w, $w->today->subDays(28), [$w->v1->id => 1, $w->v2->id => 2]);
    buyOn($w, $w->today->subDays(14), [$w->v1->id => 1, $w->v2->id => 2]);
    tickAt($w->today->setTime(10, 30));
    $r = RunningLowReminder::sole();

    $screen = $this->getJson('/api/v1/me/running-low?reminder_id='.$r->id)->assertOk()->json('data');
    expect($screen['items'])->toHaveCount(2)->and($screen['all_muted'])->toBeFalse()->and($screen['can_repeat'])->toBeFalse();
    $row = collect($screen['items'])->firstWhere('variant_id', $w->v2->id);
    expect($row['quantity'])->toBe(2)->and($row['available'])->toBeTrue()->and($row['basis'])->toBe('learned')->and($row['interval_days'])->toBe(14)
        ->and($row['last_ordered_on'])->toBe($w->today->subDays(14)->toDateString())->and($row['product']['id'])->toBe($w->p2->id)
        ->and($r->fresh()->opened_at)->not->toBeNull();

    // p1 sells out everywhere: the screen says so and "Reorder these" skips it with a note.
    BranchInventory::where('product_variant_id', $w->v1->id)->update(['on_hand' => DB::raw('reserved')]);
    $screen = $this->getJson('/api/v1/me/running-low')->assertOk()->json('data');
    expect(collect($screen['items'])->firstWhere('variant_id', $w->v1->id)['available'])->toBeFalse();

    $res = $this->postJson('/api/v1/me/running-low/reorder', ['reminder_id' => $r->id, 'items' => [['variant_id' => $w->v1->id, 'quantity' => 1], ['variant_id' => $w->v2->id, 'quantity' => 2]]])
        ->assertOk()->json('data');
    expect($res['added'])->toBe(1)->and($res['skipped'])->toHaveCount(1)->and($res['skipped'][0]['variant_id'])->toBe($w->v1->id)
        ->and($res['skipped'][0]['reason'])->not->toContain('SQL')
        ->and(collect($res['cart']['items'])->pluck('quantity', 'variant_id')->all())->toBe([$w->v2->id => 2])
        ->and($r->fresh()->reordered_at)->not->toBeNull();
});

it('hides everything while the feature is off (the default) and keeps each customer to their own reminders', function () {
    $w = lowWorld();
    buyOn($w, $w->today->subDays(28), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(14), [$w->v2->id => 1]);
    tickAt($w->today->setTime(10, 30));
    $r = RunningLowReminder::sole();

    // Someone else's reminder id opens nothing of theirs.
    actingAsCustomer();
    $this->getJson('/api/v1/me/running-low?reminder_id='.$r->id)->assertOk()->assertJsonCount(0, 'data.items');
    $this->postJson('/api/v1/me/running-low/opened', ['reminder_id' => $r->id])->assertOk();
    expect($r->fresh()->opened_at)->toBeNull();

    app(Settings::class)->set('running_low.enabled', false);
    expect(app(RunningLowSettings::class)->forApi()['enabled'])->toBeFalse();
    $this->getJson('/api/v1/running-low/config')->assertOk()->assertJsonPath('data.enabled', false);
    $this->getJson('/api/v1/me/running-low')->assertNotFound()->assertJsonPath('code', 'running_low_off');
    $this->postJson('/api/v1/me/running-low/mutes', ['product_id' => $w->p1->id])->assertNotFound();
    $this->postJson('/api/v1/me/running-low/reorder', ['items' => [['variant_id' => $w->v1->id, 'quantity' => 1]]])->assertNotFound();
    expect(tickAt($w->today->addDays(9)->setTime(10, 30)))->toBe(['checked' => 0, 'sent' => 0]);
});

it('is off until the owner switches it on', function () {
    expect(app(RunningLowSettings::class)->enabled())->toBeFalse()
        ->and(app(RepeatOrderSettings::class)->enabled())->toBeFalse();
});

it('shows sent, opened and reordered-within-7-days in the dashboard and edits the catalogue days', function () {
    $w = lowWorld();
    buyOn($w, $w->today->subDays(28), [$w->v2->id => 1]);
    buyOn($w, $w->today->subDays(14), [$w->v2->id => 1]);
    tickAt($w->today->setTime(10, 30));
    RunningLowReminder::query()->update(['opened_at' => now()]);
    buyOn($w, $w->today->addDays(2), [$w->v2->id => 1]); // bought again within the week

    $stats = app(RunningLowService::class)->stats(30);
    expect($stats['sent'])->toBe(1)->and($stats['opened'])->toBe(1)->and($stats['reordered'])->toBe(1)->and($stats['reorder_rate'])->toBe(100.0)
        ->and($stats['top'][0]['product_id'])->toBe($w->p2->id);

    $admin = staffWithRole('super_admin');
    $this->actingAs($admin)->get(route('admin.running-low.index'))->assertOk()->assertSee(__('reminders.admin.title'))->assertSee($w->p2->trans('name'));
    $category = Category::factory()->create();
    Livewire::actingAs($admin)->test(RunningLowPage::class)
        ->set('categoryDays.'.$category->id, '30')->call('saveCategory', $category->id)->assertDispatched('toast')
        ->set('categoryDays.'.$category->id, '900')->call('saveCategory', $category->id);
    expect($category->fresh()->reorder_after_days)->toBe(30);
    Livewire::actingAs($admin)->test(ProductReorderInterval::class, ['product' => $w->p1])
        ->set('days', '45')->call('save');
    expect($w->p1->fresh()->reorder_after_days)->toBe(45);

    // Marketing staff without catalogue rights see the page but cannot change the days.
    $viewer = staffWithRole('marketing_manager');
    Livewire::actingAs($viewer)->test(RunningLowPage::class)
        ->set('categoryDays.'.$category->id, '7')->call('saveCategory', $category->id)->assertForbidden();
    expect($category->fresh()->reorder_after_days)->toBe(30);
});

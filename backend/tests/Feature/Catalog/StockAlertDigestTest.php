<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\StockAlert;
use App\Domain\Catalog\Services\StockAlertNotifier;
use App\Domain\Deals\Services\DealService;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Services\InventoryLedger;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Pricing\Services\PricingService;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Organization\SettingsIndex;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
| Alerts, second step: one message a day (grouped), the store watching wishlist prices, a deal starting, and stopping alerts. Thursday noon in Qatar.
*/

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 12:00:00', 'Asia/Qatar'));
    Cache::flush();
    Queue::fake(); // stock and price changes queue their own pass; here the test runs the pass itself
    $this->branch = Branch::factory()->create(['code' => 'DGA']);
    $this->customer = User::factory()->create(['marketing_consent_at' => now(), 'locale' => 'en']);
    actingAsCustomer($this->customer);
});

function digestProduct(string $price = '200.00'): Product
{
    return Product::factory()->create(['price' => $price]);
}

function digestStock(Product $p, Branch $b, int $units = 5): void
{
    app(InventoryLedger::class)->apply($b->id, $p->variants()->first()->id, MovementType::OpeningBalance, $units);
}

function digestAsk(Product $p, string $type): void
{
    test()->postJson('/api/v1/me/stock-alerts', ['variant_id' => $p->variants()->first()->id, 'type' => $type])->assertCreated();
}

function stockInbox(User $u): Collection
{
    return Notification::where('user_id', $u->id)->whereIn('event', ['stock.back_in_stock', 'stock.price_drop', 'stock.digest'])->orderBy('created_at')->get();
}

it('sends one grouped message a day, and keeps the rest for the next day', function () {
    [$a, $b, $c, $later] = [digestProduct(), digestProduct(), digestProduct('300.00'), digestProduct()];
    digestAsk($a, 'back_in_stock');
    digestAsk($b, 'back_in_stock');
    digestAsk($later, 'back_in_stock');
    digestStock($c, $this->branch);
    digestAsk($c, 'price_drop');

    digestStock($a, $this->branch);
    digestStock($b, $this->branch);
    app(PricingService::class)->setProductPrice($c, '300.00', '240.00'); // 20 % off
    expect(app(StockAlertNotifier::class)->run())->toBe(['back_in_stock' => 2, 'price_drop' => 1]);

    $inbox = stockInbox($this->customer);
    expect($inbox)->toHaveCount(1)->and($inbox[0]->event)->toBe('stock.digest')
        ->and($inbox[0]->title)->toBe('Good news on 3 items you are watching')
        ->and($inbox[0]->body)->toContain($a->trans('name'))->toContain(': back in stock or at a better price.')
        ->and($inbox[0]->data['deep_link'])->toBe('albahar://alerts');
    expect(StockAlert::where('type', 'back_in_stock')->whereNotNull('notified_at')->count())->toBe(2)->and(StockAlert::where('type', 'price_drop')->value('reference_price'))->toBe('240.00');

    // Another one comes back the same day: it waits (untouched) ...
    digestStock($later, $this->branch);
    expect(app(StockAlertNotifier::class)->run())->toBe(['back_in_stock' => 0, 'price_drop' => 0])
        ->and(StockAlert::where('product_id', $later->id)->value('notified_at'))->toBeNull();

    // ... and goes the next morning, on its own, as the usual message.
    $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00', 'Asia/Qatar'));
    expect(app(StockAlertNotifier::class)->run()['back_in_stock'])->toBe(1);
    expect(stockInbox($this->customer)->last())->event->toBe('stock.back_in_stock')->body->toBe($later->trans('name').' is available again.');
});

it('watches the price of a wishlist product quietly, and stops when it leaves the wishlist', function () {
    $p = digestProduct();
    digestStock($p, $this->branch, 10);
    $this->postJson('/api/v1/me/wishlist', ['product_id' => $p->id])->assertCreated();
    $alert = StockAlert::sole();
    expect($alert->type)->toBe('price_drop')->and($alert->source)->toBe('wishlist')->and($alert->reference_price)->toBe('200.00')
        ->and(stockInbox($this->customer))->toHaveCount(0);
    $this->getJson('/api/v1/me/stock-alerts')->assertJsonPath('data.0.source', 'wishlist')->assertJsonPath('meta.wishlist_watch', true);

    app(PricingService::class)->setProductPrice($p, '200.00', '170.00');
    app(StockAlertNotifier::class)->run();
    expect(stockInbox($this->customer)->sole()->body)->toBe($p->trans('name').' is now QAR 170.00 (was QAR 200.00).');

    $this->deleteJson("/api/v1/me/wishlist/{$p->id}")->assertOk();
    expect(StockAlert::count())->toBe(0);

    // A price alert the customer asked for by hand survives the wishlist.
    digestAsk($p, 'price_drop');
    $this->postJson('/api/v1/me/wishlist', ['product_id' => $p->id])->assertCreated();
    $this->deleteJson("/api/v1/me/wishlist/{$p->id}")->assertOk();
    expect(StockAlert::sole()->source)->toBe('customer');

    // The owner can switch the watching off.
    StockAlert::query()->delete();
    app(Settings::class)->set('alerts.wishlist_watch', false);
    $this->postJson('/api/v1/me/wishlist', ['product_id' => digestProduct()->id])->assertCreated();
    expect(StockAlert::count())->toBe(0);
});

it('tells a watcher when a deal starts, even below the smallest drop', function () {
    $p = digestProduct();
    digestStock($p, $this->branch, 10);
    digestAsk($p, 'price_drop');
    app(DealService::class)->save(staffWithRole('marketing_manager'), null, ['name_en' => 'Week', 'name_ar' => 'الأسبوع', 'is_active' => true, 'starts_at' => null,
        'ends_at' => now()->addDay(), 'discount_type' => 'percent', 'discount_value' => '3', 'limit_per_order' => 2, 'show_on_home' => false,
        'products' => [['product_id' => $p->id, 'quantity_total' => 5]]]); // 3 %: below the 5 % and the QAR 5.00 minimum

    app(Settings::class)->set('alerts.deal_start', false);
    app(StockAlertNotifier::class)->run();
    expect(stockInbox($this->customer))->toHaveCount(0);

    app(Settings::class)->set('alerts.deal_start', true);
    app(StockAlertNotifier::class)->run();
    expect(stockInbox($this->customer)->sole()->body)->toContain('QAR 194.00');
    app(StockAlertNotifier::class)->run();
    expect(stockInbox($this->customer))->toHaveCount(1); // once
});

it('stops the alerts of one product, or all of them until the customer asks again', function () {
    [$p, $q] = [digestProduct(), digestProduct()];
    digestAsk($p, 'back_in_stock');
    digestAsk($p, 'price_drop');
    digestAsk($q, 'back_in_stock');
    $other = User::factory()->create();
    StockAlert::create(['user_id' => $other->id, 'product_id' => $p->id, 'product_variant_id' => $p->variants()->first()->id, 'type' => 'back_in_stock', 'expires_at' => now()->addDays(30)]);

    $this->deleteJson("/api/v1/me/stock-alerts/products/{$p->id}")->assertOk()->assertJsonPath('data.removed', 2);
    expect(StockAlert::where('user_id', $this->customer->id)->pluck('product_id')->all())->toBe([$q->id])
        ->and(StockAlert::where('user_id', $other->id)->count())->toBe(1);

    $this->postJson('/api/v1/me/stock-alerts/stop-all')->assertOk()->assertJsonPath('data.removed', 1);
    $this->getJson('/api/v1/me/stock-alerts')->assertJsonPath('meta.count', 0)->assertJsonPath('meta.stopped', true);
    $this->postJson('/api/v1/me/wishlist', ['product_id' => $q->id])->assertCreated();
    expect(StockAlert::where('user_id', $this->customer->id)->count())->toBe(0); // no quiet watching after "stop all"

    digestAsk($q, 'back_in_stock'); // asking by hand turns alerts back on
    $this->getJson('/api/v1/me/stock-alerts')->assertJsonPath('meta.stopped', false)->assertJsonPath('meta.count', 1);
});

it('lets the owner change the new switches in Settings', function () {
    $this->actingAs(staffWithRole('admin'));
    Livewire::test(SettingsIndex::class, ['tab' => 'notifications'])
        ->assertSee('Alerts: one message a day at most')->assertSee('Alerts: watch the prices of wishlist products')
        ->set('values.notifications.alerts__daily_digest', false)->set('values.notifications.alerts__deal_start', false)->call('save')->assertHasNoErrors();
    expect(app(Settings::class)->get('alerts.daily_digest'))->toBeFalse()->and(app(Settings::class)->get('alerts.deal_start'))->toBeFalse()
        ->and(app(Settings::class)->get('alerts.wishlist_watch', true))->toBeTrue();
});

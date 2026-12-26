<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Fulfillment\Events\DriverJobUpdated;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Payments\Models\CashCollection;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Operations\LiveBoardPage;
use App\Livewire\Admin\Organization\DriverLedSettings;
use App\Livewire\Admin\Organization\SettingsIndex;
use App\Livewire\Admin\Sales\ChangeDriver;
use App\Livewire\Admin\Sales\OrderShow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| "Drivers run delivery orders" (dispatch.driver_led): a delivery order goes to a driver who receives orders directly the moment it is confirmed, the driver's
| own steps move the order, the branch only follows it up, and an administrator may change the driver at any time.
*/
beforeEach(fn () => Storage::fake('local'));

function ledOn(int $max = 0): void
{
    app(Settings::class)->set('dispatch.driver_led', true);
    app(Settings::class)->set('dispatch.driver_led_max_active', $max);
}

/** A driver of branch A who receives orders directly. */
function poolDriver(object $w, bool $onDuty = true, bool $pool = true)
{
    $driver = driverFor($w->a, $onDuty);
    BranchEmployee::where('user_id', $driver->id)->update(['direct_orders' => $pool]);

    return $driver;
}

/** The customer places a cash-on-delivery order of one piece; returns its part. */
function ledOrder(object $w, string $method = 'cod'): OrderFulfillment
{
    actingAsCustomer($w->customer);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1])->assertSuccessful();
    $id = quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => $method])->assertSuccessful()->json('data.order.id');

    return Order::with('fulfillments')->findOrFail($id)->fulfillments->first();
}

function jobOf(OrderFulfillment $f): ?Delivery
{
    return Delivery::where('order_fulfillment_id', $f->id)->first();
}

function ledStep(Delivery $d, string $step, array $body = [])
{
    return test()->postJson("/api/v1/admin/deliveries/{$d->id}/{$step}", $body);
}

it('gives a confirmed order to the on-duty pool driver with the fewest active deliveries, never to an off-duty or outside one', function () {
    $w = commerceWorld();
    $first = poolDriver($w);
    $second = poolDriver($w);
    $off = poolDriver($w, onDuty: false);
    $outside = poolDriver($w, pool: false);
    ledOn();

    $one = jobOf(ledOrder($w));
    $two = jobOf(ledOrder($w));
    $three = jobOf(ledOrder($w));

    expect($one->driver_led)->toBeTrue()->and($one->status->value)->toBe('assigned')
        ->and([$one->driver_id, $two->driver_id])->toContain($first->id, $second->id)
        ->and($three->driver_id)->toBeIn([$first->id, $second->id])
        ->and(Delivery::whereIn('driver_id', [$off->id, $outside->id])->count())->toBe(0);
    // The one with the fewest goes next: after three orders nobody has more than two.
    expect(Delivery::where('driver_id', $first->id)->count())->toBeLessThanOrEqual(2)
        ->and(OrderFulfillment::find($one->order_fulfillment_id)->status->value)->toBe('pending');
});

it('skips a driver at the limit and hands the waiting order over when one is free', function () {
    $w = commerceWorld();
    $driver = poolDriver($w);
    ledOn(max: 1);

    $one = jobOf(ledOrder($w));
    $two = jobOf(ledOrder($w));
    expect($one->driver_id)->toBe($driver->id)->and($two->status->value)->toBe('pending')->and($two->driver_id)->toBeNull();

    $other = poolDriver($w, onDuty: false);
    actingAsStaff($other);
    $this->putJson('/api/v1/admin/dispatch/driver/duty', ['on_duty' => true])->assertOk();
    expect($two->fresh()->driver_id)->toBe($other->id);
});

it('keeps the order waiting and tells the managers when no pool driver is on duty, then assigns it when one starts duty', function () {
    $w = commerceWorld();
    $mgr = staffWithRole('order_manager', $w->a);
    $admin = staffWithRole('super_admin');
    $driver = poolDriver($w, onDuty: false);
    $outside = driverFor($w->a);
    ledOn();

    $job = jobOf(ledOrder($w));
    expect($job->status->value)->toBe('pending')->and($job->driver_id)->toBeNull();
    expect(Notification::whereIn('user_id', [$mgr->id, $admin->id])->where('event', 'staff.order_reminder')->distinct('user_id')->count('user_id'))->toBeGreaterThanOrEqual(1);

    actingAsStaff($outside);
    $this->putJson('/api/v1/admin/dispatch/driver/duty', ['on_duty' => true])->assertOk();
    expect($job->fresh()->driver_id)->toBeNull();

    actingAsStaff($driver);
    $this->putJson('/api/v1/admin/dispatch/driver/duty', ['on_duty' => true])->assertOk();
    expect($job->fresh()->driver_id)->toBe($driver->id);
});

it('lets the driver move the order to delivered with cash collected, and the tracker follows', function () {
    $w = commerceWorld();
    $driver = poolDriver($w);
    ledOn();
    $f = ledOrder($w);
    $job = jobOf($f);
    actingAsStaff($driver);

    expect($this->getJson('/api/v1/admin/dispatch/driver/jobs')->assertOk()->json('data.0.driver_led'))->toBeTrue();
    ledStep($job, 'accept')->assertOk();
    expect($f->fresh()->status->value)->toBe('accepted')->and($f->fresh()->order->status->value)->toBe('processing');
    actingAsCustomer($w->customer);
    $this->getJson('/api/v1/orders/'.$f->order_id)->assertOk()->assertSee('driver_accepted');
    actingAsStaff($driver);
    ledStep($job, 'pickup')->assertOk();
    expect($f->fresh()->status->value)->toBe('dispatched')->and($f->fresh()->ready_at)->not->toBeNull()->and($f->fresh()->order->status->value)->toBe('out_for_delivery');
    ledStep($job, 'out-for-delivery')->assertOk();
    expect($f->fresh()->status->value)->toBe('out_for_delivery');
    $amount = (string) $job->fresh()->cod_amount;
    ledStep($job, 'deliver', ['recipient_name' => 'Noor', 'proof' => UploadedFile::fake()->image('door.jpg', 24, 24), 'cod' => ['tender' => 'cash', 'amount' => $amount]])
        ->assertOk()->assertJsonPath('data.status', 'delivered');

    $order = $f->fresh()->order;
    expect($f->fresh()->status->value)->toBe('delivered')->and($order->status->value)->toBe('completed')
        ->and(CashCollection::count())->toBe(1);
    $history = DB::table('order_status_history')->where('order_fulfillment_id', $f->id)->where('kind', 'fulfillment')->pluck('to_status')->all();
    expect($history)->toContain('accepted', 'preparing', 'ready', 'dispatched', 'out_for_delivery', 'delivered');
    expect(DB::table('order_status_history')->where('order_fulfillment_id', $f->id)->where('to_status', 'ready')->value('actor_id'))->toBe($driver->id);
});

it('moves the part when the driver picks up without accepting first, and marks it failed when the delivery fails', function () {
    $w = commerceWorld();
    $driver = poolDriver($w);
    ledOn();
    $f = ledOrder($w);
    $job = jobOf($f);
    actingAsStaff($driver);

    ledStep($job, 'pickup')->assertOk();
    expect($f->fresh()->status->value)->toBe('dispatched');
    ledStep($job, 'out-for-delivery')->assertOk();
    ledStep($job, 'fail', ['reason_code' => 'customer_absent'])->assertOk();
    expect($f->fresh()->status->value)->toBe('failed');
});

it('refuses the branch its steps on a driver-led part, but not the administrator', function () {
    $w = commerceWorld();
    $driver = poolDriver($w);
    ledOn();
    $f = ledOrder($w);
    $job = jobOf($f);

    actingAsStaff(staffWithRole('order_manager', $w->a));
    $this->postJson("/api/v1/admin/fulfillments/{$f->id}/transition", ['status' => 'accepted'])->assertStatus(409)->assertJsonPath('code', 'driver_led_branch');
    $this->postJson("/api/v1/admin/dispatch/fulfillments/{$f->id}/assign", ['driver_id' => $driver->id])->assertStatus(409)->assertJsonPath('code', 'driver_led_branch');
    ledStep($job, 'pickup')->assertStatus(409)->assertJsonPath('code', 'driver_led_branch');
    $row = $this->getJson('/api/v1/admin/dispatch/queue?driver_led=1&branch_id='.$w->a->id)->assertOk()->json('data.0');
    expect($row['driver_led'])->toBeTrue()->and($row['delivery']['driver']['name'])->toBe($driver->name)->and($row['delivery']['driver'])->toHaveKey('phone')
        ->and($row['confirmed_at'])->not->toBeNull();
    $this->getJson('/api/v1/admin/dispatch/overview?branch_id='.$w->a->id)->assertOk()->assertJsonPath('data.driver_led', true)->assertJsonPath('data.driver_led_counts.new', 1);
    app()->setLocale('ar');
    expect(__('errors.driver_led_branch'))->not->toBe('errors.driver_led_branch');
    app()->setLocale('en');

    actingAsStaff(staffWithRole('super_admin'));
    $this->postJson("/api/v1/admin/fulfillments/{$f->id}/transition", ['status' => 'accepted'])->assertOk();
});

it('lets the administrator change the driver before and after pickup, with audit, history and both drivers told', function () {
    $w = commerceWorld();
    $a = poolDriver($w);
    ledOn();
    $f = ledOrder($w);
    $job = jobOf($f);
    $b = poolDriver($w);
    $c = driverFor($w->a);
    $admin = staffWithRole('super_admin');

    // Before pickup: the new driver receives it as a new job.
    $this->actingAs($admin);
    Livewire::test(ChangeDriver::class, ['deliveryId' => $job->id])->call('open')->assertSee($b->name)->set('driverId', $b->id)->call('confirm')->assertHasNoErrors();
    expect($job->fresh()->driver_id)->toBe($b->id)->and($job->fresh()->status->value)->toBe('assigned');

    actingAsStaff($b);
    ledStep($job, 'pickup')->assertOk();
    Event::fake([DriverJobUpdated::class]);

    // After pickup: the job keeps its stage and changes hands.
    $this->actingAs($admin);
    Livewire::test(ChangeDriver::class, ['deliveryId' => $job->id])->call('open')->assertSee(__('driver_led.handover_warning', ['name' => $b->name]))
        ->set('driverId', $c->id)->call('confirm')->assertHasNoErrors();
    $fresh = $job->fresh();
    expect($fresh->driver_id)->toBe($c->id)->and($fresh->status->value)->toBe('picked_up')->and($f->fresh()->status->value)->toBe('dispatched');
    app(DeferredCallbackCollection::class)->invoke();
    Event::assertDispatched(DriverJobUpdated::class, fn ($e) => $e->driverId === $c->id);
    Event::assertDispatched(DriverJobUpdated::class, fn ($e) => $e->driverId === $b->id);
    expect(AuditLog::where('action', 'delivery.driver_changed')->where('auditable_id', $job->id)->count())->toBe(1);
    $changes = DB::table('order_status_history')->where('order_id', $f->order_id)->where('to_status', 'driver_changed')->orderBy('id')->get();
    expect($changes)->toHaveCount(2)->and(json_decode($changes[1]->metadata, true))->toMatchArray(['from' => $b->name, 'to' => $c->name])
        ->and((bool) $changes[1]->is_customer_visible)->toBeFalse();
    Livewire::test(OrderShow::class, ['order' => Order::find($f->order_id)])->assertSee(__('driver_led.history', ['from' => $b->name, 'to' => $c->name]))->assertSee(__('driver_led.badge'));
});

it('does not let a branch manager change the driver of a driver-led order', function () {
    $w = commerceWorld();
    poolDriver($w);
    ledOn();
    $f = ledOrder($w);
    $job = jobOf($f);
    $mgr = staffWithRole('branch_manager', $w->a);
    $other = poolDriver($w);
    $this->actingAs($mgr);

    Livewire::test(ChangeDriver::class, ['deliveryId' => $job->id])->call('open')->assertForbidden();
    expect($job->fresh()->driver_id)->not->toBe($other->id);
});

it('keeps behaving as before with the switch off, and an order already on its way stays driver-led after it is turned off', function () {
    $w = commerceWorld();
    $driver = poolDriver($w);
    $off = ledOrder($w);
    expect(jobOf($off))->toBeNull();
    // With the switch off the staff overview keeps its old shape: no driver-led keys.
    actingAsStaff(staffWithRole('order_manager', $w->a));
    expect($this->getJson('/api/v1/admin/dispatch/overview?branch_id='.$w->a->id)->assertOk()->json('data'))->not->toHaveKey('driver_led')->not->toHaveKey('driver_led_counts');

    ledOn();
    $f = ledOrder($w);
    $job = jobOf($f);
    app(Settings::class)->set('dispatch.driver_led', false);
    expect($job->fresh()->driver_led)->toBeTrue();
    actingAsStaff(staffWithRole('order_manager', $w->a));
    $this->postJson("/api/v1/admin/fulfillments/{$off->id}/transition", ['status' => 'accepted'])->assertOk();
    $this->postJson("/api/v1/admin/fulfillments/{$f->id}/transition", ['status' => 'accepted'])->assertStatus(409);
    actingAsStaff($driver);
    ledStep($job, 'accept')->assertOk();
    ledStep($job, 'pickup')->assertOk();
});

it('leaves pickup orders and unpaid online orders alone, and picks up an online order when it is paid', function () {
    $w = commerceWorld();
    $driver = poolDriver($w);
    ledOn();

    actingAsCustomer($w->customer);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1])->assertSuccessful();
    $pickupId = quoteAndPlace(['branch_id' => $w->a->id, 'fulfillment_type' => 'pickup', 'payment_method' => 'pay_at_pickup'])->assertSuccessful()->json('data.order.id');
    expect(Delivery::count())->toBe(0);

    $f = ledOrder($w);
    Delivery::query()->delete();
    Order::whereKey($f->order_id)->update(['status' => 'pending_payment', 'payment_method' => 'sadad']);
    app(DispatchService::class)->onOrderConfirmed(Order::find($f->order_id));
    expect(Delivery::count())->toBe(0);

    Order::whereKey($f->order_id)->update(['status' => 'confirmed', 'payment_status' => 'paid']);
    event(new OrderStatusChanged($f->order_id, 'pending_payment', 'confirmed'));
    event(new OrderStatusChanged($f->order_id, 'pending_payment', 'confirmed'));
    expect(Delivery::count())->toBe(1)->and(Delivery::first()->driver_id)->toBe($driver->id)->and(Order::find($pickupId))->not->toBeNull();
});

it('switches the mode and the pool from Settings > Dispatch, audited and permission guarded', function () {
    $w = commerceWorld();
    $driver = poolDriver($w, pool: false);
    $employee = BranchEmployee::where('user_id', $driver->id)->firstOrFail();
    $this->actingAs(staffWithRole('super_admin'));

    Livewire::test(SettingsIndex::class)->set('tab', 'dispatch')->assertSee(__('driver_led.max_label'));
    Livewire::test(DriverLedSettings::class)->assertSee($driver->name)->assertSee(__('driver_led.switch_title'))
        ->call('toggleDriverLed')->call('togglePool', $employee->id);
    expect((bool) app(Settings::class)->get('dispatch.driver_led'))->toBeTrue()->and($employee->fresh()->direct_orders)->toBeTrue()
        ->and(AuditLog::where('action', 'dispatch.direct_orders')->count())->toBe(1)->and(AuditLog::where('action', 'settings.updated')->count())->toBeGreaterThan(0);
    app()->setLocale('ar');
    Livewire::test(DriverLedSettings::class)->assertSee('السائقون يديرون طلبات التوصيل');
    app()->setLocale('en');

    $this->actingAs(staffWithRole('order_manager', $w->a));
    Livewire::test(DriverLedSettings::class)->assertForbidden();
});

it('offers "Change driver" on the live board for a driver-led order', function () {
    $w = commerceWorld();
    poolDriver($w);
    ledOn();
    $job = jobOf(ledOrder($w));
    $this->actingAs(staffWithRole('super_admin'));

    Livewire::test(LiveBoardPage::class)->assertSee(__('driver_led.badge'))->assertSee(__('driver_led.change'))
        ->call('changeDriver', $job->id)->assertSee(__('driver_led.current'));
});

it('gives a driver-led order to the next pool driver when the one who accepted it gives it up', function () {
    $w = commerceWorld();
    $drivers = collect([poolDriver($w), poolDriver($w)]);
    ledOn();
    $f = ledOrder($w);
    $first = jobOf($f);
    $giver = $drivers->firstWhere('id', $first->driver_id);
    app(DeliveryService::class)->accept($first, $giver);
    app(DeliveryService::class)->cancel($first->fresh(), $giver, 'car broke down');

    $next = $f->fresh()->activeDelivery();
    expect($next->id)->not->toBe($first->id)->and($next->driver_led)->toBeTrue()->and($next->status->value)->toBe('assigned')
        ->and($next->driver_id)->not->toBe($giver->id);
});

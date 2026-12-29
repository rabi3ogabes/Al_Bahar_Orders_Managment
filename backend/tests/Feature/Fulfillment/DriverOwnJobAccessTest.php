<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Branches\Services\BranchEmployeeService;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Models\DriverProfile;
use App\Domain\Fulfillment\Services\DriverJobAccess;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\CashCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A driver set up with only the branch's "delivery driver" tick-box (no "Delivery Employee" role, no "Create and update deliveries" feature):
 * he gets the branch's jobs in the driver app, so he may take the driver's steps on a job assigned to him. Nothing else opens up: another
 * driver's job, a job nobody holds, another branch's job and the dispatcher's steps stay closed, and cash on delivery still needs the payment
 * permission (the payment rules are untouched).
 */
beforeEach(fn () => Storage::fake('local'));

/** A branch employee made like "QA Test Driver": a feature checklist without the delivery features, plus the driver tick-box. On duty. */
function tickBoxDriver(Branch $branch): User
{
    $admin = User::factory()->superAdmin()->create();
    $driver = app(BranchEmployeeService::class)->create($admin, $branch, [
        'name' => 'QA Test Driver '.random_int(100, 999), 'email' => 'qa.driver'.random_int(10000, 99999).'@albahar.qa', 'phone' => null, 'locale' => 'ar',
        'job_title' => null, 'password' => 'Str0ngPassword!',
    ], ['orders_view']);
    $driver->forceFill(['must_change_password' => false])->save();
    BranchEmployee::where('user_id', $driver->id)->where('branch_id', $branch->id)->update(['is_delivery_driver' => true]);
    DriverProfile::create(['user_id' => $driver->id, 'on_duty' => true]);
    app(AccessControl::class)->forget($driver);

    return $driver->fresh();
}

/** A ready COD order of branch A assigned (by the dispatcher) to a tick-box-only driver; the session is left as that driver. */
function tickBoxJob(bool $prepaid = true): object
{
    $w = commerceWorld();
    $driver = tickBoxDriver($w->a);
    [$f, $mgr] = readyOrder($w);
    actingAsStaff(staffWithRole('branch_manager', $w->a));
    test()->postJson("/api/v1/admin/dispatch/fulfillments/{$f->id}/assign", ['driver_id' => $driver->id])->assertOk();
    if ($prepaid) {
        Order::whereKey($f->order_id)->update(['payment_status' => 'paid']);
    }
    $delivery = Delivery::where('order_fulfillment_id', $f->id)->firstOrFail();
    actingAsStaff($driver);

    return (object) ['w' => $w, 'driver' => $driver, 'delivery' => $delivery, 'url' => "/api/v1/admin/deliveries/{$delivery->id}", 'orderId' => $f->order_id];
}

it('starts from the reported set-up: the tick-box alone, no delivery permission anywhere', function () {
    $x = tickBoxJob();
    $acl = app(AccessControl::class);

    expect($acl->allows($x->driver, 'deliveries.edit'))->toBeFalse()
        ->and($acl->allows($x->driver, 'payments.create'))->toBeFalse()
        ->and(app(DriverJobAccess::class)->isBranchDriver($x->driver, $x->w->a->id))->toBeTrue()
        ->and(Gate::forUser($x->driver)->allows(DriverJobAccess::GATE, [$x->delivery, 'accept']))->toBeTrue()
        ->and(Gate::forUser($x->driver)->allows(DriverJobAccess::GATE, [$x->delivery, 'cancel']))->toBeFalse();
});

it('lets him take every driver step of his own prepaid job, start to finish', function () {
    $x = tickBoxJob();

    $this->postJson($x->url.'/accept')->assertOk()->assertJsonPath('data.status', 'accepted');
    $this->postJson($x->url.'/pickup')->assertOk()->assertJsonPath('data.status', 'picked_up');
    $this->postJson($x->url.'/out-for-delivery')->assertOk()->assertJsonPath('data.status', 'out_for_delivery');
    $this->postJson($x->url.'/arrived', ['latitude' => 25.30, 'longitude' => 51.50])->assertOk();
    $this->postJson($x->url.'/deliver', ['recipient_name' => 'Noor', 'proof' => UploadedFile::fake()->image('door.jpg')])
        ->assertOk()->assertJsonPath('data.status', 'delivered');

    expect($x->delivery->fresh()->status->value)->toBe('delivered');
});

it('keeps the step rules for him: order of steps and a repeated step with the same Idempotency-Key', function () {
    $x = tickBoxJob();

    $this->postJson($x->url.'/out-for-delivery')->assertStatus(409)->assertJsonPath('code', 'invalid_state_transition');
    $key = (string) Str::uuid();
    $first = $this->postJson($x->url.'/accept', [], ['Idempotency-Key' => $key])->assertOk()->json('data');
    $this->postJson($x->url.'/accept', [], ['Idempotency-Key' => $key])->assertOk()->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $first['id']);
});

it('lets him record a failed attempt and bring it back to the branch', function () {
    $x = tickBoxJob();
    foreach (['accept', 'pickup', 'out-for-delivery'] as $step) {
        $this->postJson($x->url.'/'.$step)->assertOk();
    }
    $this->postJson($x->url.'/fail', ['reason_code' => 'customer_absent'])->assertOk()->assertJsonPath('data.status', 'failed');
    $this->postJson($x->url.'/return')->assertOk()->assertJsonPath('data.status', 'returned');
});

it('lets him hand his job back', function () {
    $x = tickBoxJob();

    $this->postJson('/api/v1/admin/dispatch/jobs/'.$x->delivery->id.'/decline', ['reason' => 'too_far'])->assertOk()->assertJsonPath('data.declined', true);
    expect($x->delivery->fresh()->driver_id)->toBeNull();
});

it('refuses him another driver\'s job, on every driver step, and changes nothing', function (string $step, array $body) {
    $x = tickBoxJob();
    $other = tickBoxDriver($x->w->a);
    actingAsStaff($other);

    $this->postJson($x->url.'/'.$step, $body)->assertForbidden()->assertJsonPath('code', 'delivery_not_yours');
    expect($x->delivery->fresh()->status->value)->toBe('assigned')->and($x->delivery->fresh()->driver_id)->toBe($x->driver->id);
})->with([
    'accept' => ['accept', []],
    'pickup' => ['pickup', []],
    'arrived' => ['arrived', []],
    'fail' => ['fail', ['reason_code' => 'customer_absent']],
    'deliver' => ['deliver', ['recipient_name' => 'Noor']],
    'return' => ['return', []],
]);

it('refuses him a job nobody holds', function () {
    $x = tickBoxJob();
    Delivery::whereKey($x->delivery->id)->update(['driver_id' => null, 'status' => 'pending']);

    $this->postJson($x->url.'/accept')->assertForbidden()->assertJsonPath('code', 'delivery_not_yours');
    $this->postJson($x->url.'/pickup')->assertForbidden();
    expect($x->delivery->fresh()->driver_id)->toBeNull();
});

it('refuses him the dispatcher\'s steps on his own job', function (string $step, array $body) {
    $x = tickBoxJob();

    $this->postJson($x->url.'/'.$step, $body)->assertForbidden()->assertJsonPath('code', 'forbidden');
    expect($x->delivery->fresh()->status->value)->toBe('assigned');
})->with([
    'cancel' => ['cancel', ['reason' => 'test']],
    'reschedule' => ['reschedule', []],
    'assign' => ['assign', []],
    'retry-booking' => ['retry-booking', []],
]);

it('needs the tick-box at the job\'s own branch: a driver of another branch, or one whose tick-box was removed, is refused', function () {
    $x = tickBoxJob();
    $elsewhere = tickBoxDriver($x->w->b);
    Delivery::whereKey($x->delivery->id)->update(['driver_id' => $elsewhere->id]);
    actingAsStaff($elsewhere);
    $this->postJson($x->url.'/accept')->assertForbidden()->assertJsonPath('code', 'forbidden');

    Delivery::whereKey($x->delivery->id)->update(['driver_id' => $x->driver->id]);
    BranchEmployee::where('user_id', $x->driver->id)->update(['is_delivery_driver' => false]);
    actingAsStaff($x->driver);
    $this->postJson($x->url.'/accept')->assertForbidden()->assertJsonPath('code', 'forbidden');
    expect($x->delivery->fresh()->status->value)->toBe('assigned');
});

it('does not change how cash on delivery is recorded: without the payment permission the cash step is still refused and nothing is collected', function () {
    $x = tickBoxJob(prepaid: false);
    foreach (['accept', 'pickup', 'out-for-delivery'] as $step) {
        $this->postJson($x->url.'/'.$step)->assertOk();
    }
    $due = Delivery::find($x->delivery->id)->cod_amount;

    $this->postJson($x->url.'/deliver', ['recipient_name' => 'Noor', 'proof' => UploadedFile::fake()->image('door.jpg'), 'cod' => ['tender' => 'cash', 'amount' => (string) $due]])
        ->assertForbidden()->assertJsonPath('code', 'branch_forbidden');

    expect($x->delivery->fresh()->status->value)->toBe('out_for_delivery')
        ->and(CashCollection::where('order_fulfillment_id', $x->delivery->order_fulfillment_id)->exists())->toBeFalse()
        ->and(Order::find($x->orderId)->payment_status->isSettled())->toBeFalse();
});

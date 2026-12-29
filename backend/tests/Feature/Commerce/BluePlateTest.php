<?php

use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderInvoice;
use App\Domain\Orders\Models\UserAddress;
use App\Domain\Orders\Services\InvoiceService;
use App\Support\BluePlate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../Commerce/LiveOrderHelpers.php';

/*
 * Qatar's blue plate (docs/api/BLUE_PLATE.md): zone 1–99, street 1–999, building 1–9999 and an optional unit. Arabic digits are accepted and
 * stored as 0-9; the plate shows on the order, the invoice and the driver's and staff's screens as "Zone 45 · Street 820 · Building 12".
 * An address without a plate (a map pin) works exactly as before.
 */

function bpAddress(array $fields): TestResponse
{
    return test()->postJson('/api/v1/me/addresses', $fields + ['recipient_name' => 'Noor', 'recipient_phone' => '+97455123456']);
}

it('accepts Arabic digits and leading zeros and stores plain numbers, with the plate in the answer', function () {
    actingAsCustomer();

    $r = bpAddress(['zone_number' => '٤٥', 'street_number' => '۸۲۰', 'building_number' => ' 0012 ', 'unit_number' => 'شقة ٣'])->assertCreated();
    $a = UserAddress::findOrFail($r->json('data.id'));
    expect([$a->zone_number, $a->street_number, $a->building_number, $a->unit_number])->toBe(['45', '820', '12', 'شقة 3']);
    $r->assertJsonPath('data.blue_plate.zone', '45')->assertJsonPath('data.blue_plate.street', '820')->assertJsonPath('data.blue_plate.building', '12')
        ->assertJsonPath('data.blue_plate.unit', 'شقة 3')->assertJsonPath('data.blue_plate.text', 'Zone 45 · Street 820 · Building 12 · Unit شقة 3');
});

it('says in the customer\'s words which number is out of range', function (array $fields, string $field, string $max) {
    actingAsCustomer();
    $r = bpAddress($fields)->assertStatus(422);
    expect($r->json('errors.'.$field.'.0'))->toContain($max);

    app()->setLocale('ar');
    $r = test()->withHeaders(['Accept-Language' => 'ar'])->postJson('/api/v1/me/addresses', $fields + ['recipient_name' => 'Noor', 'recipient_phone' => '+97455123456'])->assertStatus(422);
    expect($r->json('errors.'.$field.'.0'))->toContain('من 1 إلى');
})->with([
    'zone 100' => [['zone_number' => '100', 'street_number' => '1', 'building_number' => '1'], 'zone_number', '99'],
    'zone 0' => [['zone_number' => '0', 'street_number' => '1', 'building_number' => '1'], 'zone_number', '99'],
    'street 1000' => [['zone_number' => '45', 'street_number' => '1000', 'building_number' => '1'], 'street_number', '999'],
    'building 10000' => [['zone_number' => '45', 'street_number' => '820', 'building_number' => '10000'], 'building_number', '9999'],
    'letters' => [['zone_number' => '4a', 'street_number' => '820', 'building_number' => '12'], 'zone_number', '99'],
]);

it('keeps the plate optional: a map pin alone is a full address, with no plate', function () {
    actingAsCustomer();
    $r = bpAddress(['latitude' => 25.29, 'longitude' => 51.53, 'area' => 'Al Sadd', 'landmark' => 'Near the park'])->assertCreated();
    $r->assertJsonPath('data.blue_plate', null)->assertJsonPath('data.zone_number', null);
    // …and the plate still needs its street and building once a zone is given.
    bpAddress(['zone_number' => '45'])->assertStatus(422)->assertJsonValidationErrors(['street_number', 'building_number']);
});

it('normalises a plate when the address is edited, and only what was sent', function () {
    $c = actingAsCustomer();
    $id = bpAddress(['zone_number' => '45', 'street_number' => '820', 'building_number' => '12'])->assertCreated()->json('data.id');
    $this->patchJson('/api/v1/me/addresses/'.$id, ['building_number' => '٠٧'])->assertOk()->assertJsonPath('data.blue_plate.building', '7')
        ->assertJsonPath('data.blue_plate.zone', '45');
    expect(UserAddress::where('user_id', $c->id)->value('building_number'))->toBe('7');
});

it('puts the plate on the order for the customer and the staff, and on the driver\'s job', function () {
    $x = deliveryAt('assigned');
    $plate = ['zone' => '66', 'street' => '850', 'building' => '12', 'unit' => null, 'text' => 'Zone 66 · Street 850 · Building 12'];

    $this->getJson('/api/v1/admin/dispatch/driver/jobs')->assertOk()->assertJsonPath('data.0.address.blue_plate', $plate);
    $this->getJson('/api/v1/admin/me/deliveries')->assertOk()->assertJsonPath('data.0.fulfillment.order.address_snapshot.blue_plate', $plate);

    actingAsStaff($x->mgr);
    $this->getJson('/api/v1/admin/orders/'.$x->orderId)->assertOk()->assertJsonPath('data.address.blue_plate', $plate);

    actingAsCustomer($x->customer);
    $this->getJson('/api/v1/orders/'.$x->orderId)->assertOk()->assertJsonPath('data.address.blue_plate.text', 'Zone 66 · Street 850 · Building 12');
    // The saved order itself is never rewritten: the plate is worked out when it is read.
    expect(Order::findOrFail($x->orderId)->address_snapshot)->not->toHaveKey('blue_plate');
});

it('works for an order whose address has no plate', function () {
    $w = commerceWorld();
    $order = lopPlace($w);
    // A pin-only address (or an order from before the plate): the snapshot has no zone, street or building.
    $snapshot = array_merge((array) $order->address_snapshot, ['zone_number' => null, 'street_number' => null, 'building_number' => null, 'latitude' => 25.29, 'longitude' => 51.53]);
    Order::whereKey($order->id)->update(['address_snapshot' => json_encode($snapshot)]);

    $this->getJson('/api/v1/orders/'.$order->id)->assertOk()->assertJsonPath('data.address.blue_plate', null);
    $invoice = app(InvoiceService::class)->issue(Order::findOrFail($order->id));
    expect($invoice->snapshot)->toHaveKey('blue_plate')->and($invoice->snapshot['blue_plate'])->toBeNull();
    $html = view('documents.invoice', ['invoice' => $invoice, 's' => $invoice->snapshot, 'locale' => 'en'])->render();
    expect($html)->not->toContain('class="plate"');
});

it('prints the plate on new invoices and never rewrites an invoice already issued', function () {
    $w = commerceWorld();
    $order = lopPlace($w);
    $invoice = app(InvoiceService::class)->issue($order);
    expect($invoice->snapshot['blue_plate'])->toMatchArray(['zone' => '66', 'street' => '850', 'building' => '12']);

    $html = view('documents.invoice', ['invoice' => $invoice, 's' => $invoice->snapshot, 'locale' => 'ar'])->render();
    expect($html)->toContain('class="plate"')->toContain('Blue plate')->toContain('<span class="plate-n">Zone 66</span>')->toContain('Street 850')->toContain('Building 12');

    // An invoice issued before the plate existed keeps exactly its old snapshot, and still renders.
    $old = $invoice->snapshot;
    unset($old['blue_plate']);
    DB::table('order_invoices')->where('id', $invoice->id)->update(['snapshot' => json_encode($old)]);
    $before = OrderInvoice::findOrFail($invoice->id);
    $html = view('documents.invoice', ['invoice' => $before, 's' => $before->snapshot, 'locale' => 'en'])->render();
    expect($html)->not->toContain('class="plate"')->and(OrderInvoice::findOrFail($invoice->id)->snapshot)->not->toHaveKey('blue_plate');
});

it('reads a plate from an address or a snapshot in both languages', function () {
    expect(BluePlate::of(['zone_number' => '45', 'street_number' => '820', 'building_number' => '12'], 'ar')['text'])->toBe('منطقة 45 · شارع 820 · مبنى 12')
        ->and(BluePlate::of(['zone_number' => null, 'street_number' => null, 'building_number' => null]))->toBeNull()
        ->and(BluePlate::of(null))->toBeNull()
        ->and(BluePlate::number('٠٤٥'))->toBe('45')->and(BluePlate::number('0'))->toBe('0')->and(BluePlate::number('  '))->toBeNull()
        ->and(BluePlate::withPlate([]))->toBe([]);
});

it('cleans plates saved before, without touching orders', function () {
    $c = actingAsCustomer();
    $id = (string) Str::uuid();
    DB::table('user_addresses')->insert(['id' => $id, 'user_id' => $c->id, 'recipient_name' => 'Noor', 'recipient_phone' => '+97455123456',
        'zone_number' => '٤٥', 'street_number' => '0820', 'building_number' => '12', 'unit_number' => ' ٣ ', 'created_at' => now(), 'updated_at' => now()]);
    $migration = require database_path('migrations/2026_12_30_500100_normalise_blue_plate_numbers.php');
    $migration->up();

    $row = DB::table('user_addresses')->where('id', $id)->first();
    expect([$row->zone_number, $row->street_number, $row->building_number, $row->unit_number])->toBe(['45', '820', '12', '3']);
});

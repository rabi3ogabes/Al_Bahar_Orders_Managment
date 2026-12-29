<?php

use App\Domain\Fulfillment\Services\PickupService;
use App\Domain\Orders\Models\Order;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** What the customer reads on the order page (web store and app): the steps of "Order progress". */
function viewTimeline(string $orderId, string $lang = 'en'): array
{
    return test()->getJson("/api/v1/orders/{$orderId}/timeline", ['Accept-Language' => $lang])->assertOk()->json('data');
}

/** Labels that follow each other with the same words (what the customer saw as a duplicate step). */
function repeatedSteps(array $steps): array
{
    $labels = array_column($steps, 'label');

    return array_values(array_filter($labels, fn ($label, $i) => $i > 0 && $labels[$i - 1] === $label, ARRAY_FILTER_USE_BOTH));
}

// ── Order progress ─────────────────────────────────────────────────────────────────────────────────────────────────────

it('shows "Out for delivery" once and the driver\'s arrival as its own step, without changing the stored history', function () {
    $x = deliveryAt('out_for_delivery');
    $this->travelTo(now()->addMinutes(9));
    $this->postJson("/api/v1/admin/deliveries/{$x->delivery->id}/arrived")->assertOk();
    $this->travelTo(now()->addMinutes(4));
    $order = Order::find($x->orderId);
    $this->post("/api/v1/admin/deliveries/{$x->delivery->id}/deliver", ['proof' => UploadedFile::fake()->image('door.jpg'), 'recipient_name' => 'Noor',
        'cod' => ['tender' => 'cash', 'amount' => (string) $order->grand_total]], ['Accept' => 'application/json'])->assertOk();
    $stored = DB::table('order_status_history')->where('order_id', $x->orderId)->orderBy('id')->get();
    // The order and its branch part both wrote "out for delivery" (parcel dispatched, then the driver's "On the way"): that is the duplicate seen.
    expect($stored->where('to_status', 'out_for_delivery')->where('is_customer_visible', true)->count())->toBeGreaterThanOrEqual(2);

    actingAsCustomer($x->customer);
    $steps = viewTimeline($x->orderId);
    $labels = array_column($steps, 'label');

    expect(repeatedSteps($steps))->toBe([])
        ->and(array_count_values($labels)['Out for delivery'])->toBe(1)
        ->and(array_count_values($labels)['Driver arrived'])->toBe(1);
    $out = array_search('Out for delivery', $labels, true);
    $arrived = array_search('Driver arrived', $labels, true);
    $delivered = array_search('Delivered', $labels, true);
    expect($out)->toBeLessThan($arrived)->and($arrived)->toBeLessThan($delivered)
        ->and($steps[$arrived])->toMatchArray(['kind' => 'delivery', 'status' => 'driver_arrived', 'fulfillment_id' => $x->delivery->order_fulfillment_id]);
    // The step keeps the time it first happened, and the arrival the moment the driver tapped it.
    $firstOut = $stored->firstWhere('to_status', 'out_for_delivery');
    expect($steps[$out]['at'])->toBe(BusinessTime::iso(CarbonImmutable::parse($firstOut->created_at)))
        ->and($steps[$arrived]['at'])->toBe(BusinessTime::iso($x->delivery->fresh()->arrived_at));
    // Every step is still a real status the apps know (the timeline is built from the history, nothing is invented but the arrival).
    expect(array_column($steps, 'status'))->toContain('out_for_delivery', 'driver_arrived', 'delivered', 'completed');

    // In Arabic too.
    $ar = array_column(viewTimeline($x->orderId, 'ar'), 'label');
    expect(array_count_values($ar)['خرج للتوصيل'])->toBe(1)->and($ar)->toContain('وصل السائق');

    // Nothing stored was touched: the same rows, in the same order.
    expect(DB::table('order_status_history')->where('order_id', $x->orderId)->orderBy('id')->get())->toEqual($stored);
});

it('shows no arrival before the driver taps it, and an order with nothing repeated is shown as stored', function () {
    $x = deliveryAt('picked_up');

    actingAsCustomer($x->customer);
    $steps = viewTimeline($x->orderId);
    $visible = DB::table('order_status_history')->where('order_id', $x->orderId)->where('is_customer_visible', true)->count();

    expect(array_column($steps, 'status'))->not->toContain('driver_arrived')
        ->and(repeatedSteps($steps))->toBe([])
        ->and(count($steps))->toBeLessThanOrEqual($visible);
});

it('shows "Ready for pickup" once for a pickup order', function () {
    $w = commerceWorld();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);
    $order = Order::with('fulfillments')->find(quoteAndPlace(['fulfillment_type' => 'pickup', 'branch_id' => $w->a->id, 'payment_method' => 'pay_at_pickup'])->json('data.order.id'));
    app(PickupService::class)->markReady($order->fulfillments->first(), staffWithRole('pickup_employee', $w->a));
    // The branch part ("pickup_ready") and the order ("ready_for_pickup") both say "Ready for pickup".
    expect(DB::table('order_status_history')->where('order_id', $order->id)->whereIn('to_status', ['pickup_ready', 'ready_for_pickup'])->count())->toBe(2);

    actingAsCustomer($w->customer);
    $steps = viewTimeline($order->id);

    expect(repeatedSteps($steps))->toBe([])
        ->and(array_count_values(array_column($steps, 'label'))['Ready for pickup'])->toBe(1)
        ->and(array_count_values(array_column(viewTimeline($order->id, 'ar'), 'label'))['جاهز للاستلام'])->toBe(1);
});

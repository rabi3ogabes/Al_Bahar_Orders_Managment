<?php

use App\Domain\Kits\Models\Kit;
use App\Domain\Kits\Models\KitItem;
use App\Domain\Kits\Models\KitSale;
use App\Domain\Kits\Services\KitCatalog;
use App\Domain\Kits\Support\KitPricing;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Services\InvoiceService;
use App\Support\Money;

/** A kit of one v1 (1000.00) and two v2 (250.00): 1500.00 of products. */
function kitOf(object $w, array $attrs = []): Kit
{
    $kit = Kit::create($attrs + ['slug' => 'kitchen-starter-'.random_int(1000, 9999), 'name_en' => 'Kitchen starter', 'name_ar' => 'باقة المطبخ',
        'pricing_type' => Kit::PERCENT, 'percent_off' => '10', 'is_active' => true]);
    KitItem::create(['kit_id' => $kit->id, 'product_id' => $w->p1->id, 'product_variant_id' => $w->v1->id, 'quantity' => 1, 'sort_order' => 0]);
    KitItem::create(['kit_id' => $kit->id, 'product_id' => $w->p2->id, 'product_variant_id' => $w->v2->id, 'quantity' => 2, 'sort_order' => 1]);

    return $kit->fresh('items');
}

function placeKitOrder(object $w, Kit $kit, int $kits = 1): string
{
    test()->postJson('/api/v1/cart/kits', ['kit_id' => $kit->id, 'quantity' => $kits])->assertCreated();

    return quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id');
}

it('is available only at a branch that holds every product of the kit', function () {
    $w = commerceWorld([5, 5], [5, 1]); // branch B has one v2, the kit needs two
    $kit = kitOf($w);
    $catalog = app(KitCatalog::class);

    $atA = $catalog->list($w->a, null);
    $atB = $catalog->list($w->b, null);
    expect($atA)->toHaveCount(1)->and($atA[0]['available'])->toBeTrue()->and($atA[0]['available_quantity'])->toBe(2) // two kits: limited by v2 (5 / 2)
        ->and($atA[0]['price']['amount'])->toBe('1350.00')->and($atA[0]['saving']['amount'])->toBe('150.00')->and($atA[0]['components_total']['amount'])->toBe('1500.00')
        ->and($atB[0]['available'])->toBeFalse();

    // A product of the kit switched off takes the whole kit off the shelf; a kit that is off is never listed.
    $kit->update(['is_active' => false]);
    expect($catalog->list($w->a, null))->toBe([]);
    $this->getJson('/api/v1/kits/'.$kit->slug)->assertNotFound()->assertJsonPath('code', 'kit_not_found');
});

it('shares the kit saving over its lines to the last cent', function () {
    $shares = KitPricing::allocate(Money::of('0.10'), ['a' => Money::of('1.00'), 'b' => Money::of('1.00'), 'c' => Money::of('1.00')]);
    expect(array_map(fn (Money $m) => $m->toDecimal(), $shares))->toBe(['a' => '0.04', 'b' => '0.03', 'c' => '0.03']);

    // A fixed price that does not divide evenly: 1500.00 of products sold for 1333.33.
    $w = commerceWorld();
    $kit = kitOf($w, ['pricing_type' => Kit::FIXED, 'price' => '1333.33', 'percent_off' => null]);
    $orderId = placeKitOrder($w, $kit);
    $lines = OrderItem::where('order_id', $orderId)->orderBy('unit_final_price', 'desc')->get();
    expect($lines->pluck('discount_amount')->all())->toBe(['111.11', '55.56'])
        ->and(Money::of($lines[0]->discount_amount)->plus(Money::of($lines[1]->discount_amount))->toDecimal())->toBe('166.67')
        ->and(KitSale::where('order_id', $orderId)->value('savings'))->toBe('166.67');
});

it('puts one kit line in the cart and expands it into its products on the order, grouped under the kit', function () {
    $w = commerceWorld();
    $kit = kitOf($w);
    $cart = $this->postJson('/api/v1/cart/kits', ['kit_id' => $kit->id, 'quantity' => 2])->assertCreated()->json('data');
    expect($cart['kits'])->toHaveCount(1)->and($cart['kits'][0]['quantity'])->toBe(2)->and($cart['kits'][0]['line_total']['amount'])->toBe('2700.00')
        ->and($cart['items_count'])->toBe(2)->and($cart['kit_savings']['amount'])->toBe('300.00');

    $quote = $this->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertOk()->json('data');
    expect($quote['totals']['kit_savings']['amount'])->toBe('300.00');

    $orderId = quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id');
    $items = OrderItem::where('order_id', $orderId)->get();
    expect($items)->toHaveCount(2)
        ->and($items->pluck('bundle_id')->unique())->toHaveCount(1)
        ->and($items->pluck('kit_id')->unique()->all())->toBe([$kit->id])
        ->and($items->firstWhere('product_variant_id', $w->v1->id)->quantity)->toBe(2)
        ->and($items->firstWhere('product_variant_id', $w->v2->id)->quantity)->toBe(4)
        ->and($items->sum(fn ($i) => (float) $i->discount_amount))->toBe(300.0);

    $order = $this->getJson('/api/v1/orders/'.$orderId)->assertOk()->json('data');
    expect($order['kits'])->toHaveCount(1)->and($order['kits'][0]['name'])->toBe('Kitchen starter')->and($order['kits'][0]['kits'])->toBe(2)
        ->and($order['kits'][0]['saving']['amount'])->toBe('300.00')->and(collect($order['items'])->pluck('kit.bundle_id')->unique()->count())->toBe(1);
    // The cart is empty again: the kit line went into the order.
    expect($this->getJson('/api/v1/cart')->json('data.kits'))->toBe([]);
});

it('reserves the stock of every product of the kit at the branch that prepares it', function () {
    $w = commerceWorld();
    placeKitOrder($w, kitOf($w), 2);
    expect(stockOf($w->a, $w->v1))->toMatchArray(['on_hand' => 5, 'reserved' => 2])
        ->and(stockOf($w->a, $w->v2))->toMatchArray(['on_hand' => 5, 'reserved' => 4])
        ->and(stockOf($w->b, $w->v2)['reserved'])->toBe(0);
});

it('gives back exactly a removed component\'s own price, with its share of the kit saving', function () {
    $w = commerceWorld();
    $orderId = placeKitOrder($w, kitOf($w));
    $order = Order::with('fulfillments')->find($orderId);
    $before = Money::of($order->grand_total);
    $line = OrderItem::where('order_id', $orderId)->where('product_variant_id', $w->v2->id)->firstOrFail();
    $f = $order->fulfillments->first();
    actingAsStaff(staffWithRole('order_manager', $w->a));
    foreach (['accepted', 'preparing'] as $s) {
        $this->postJson("/api/v1/admin/fulfillments/{$f->id}/transition", ['status' => $s])->assertOk();
    }
    $this->postJson("/api/v1/admin/fulfillments/{$f->id}/adjustments", ['changes' => [['order_item_id' => $line->id, 'action' => 'remove']], 'reason_code' => 'out_of_stock'])->assertOk();

    expect($before->minus(Money::of($order->fresh()->grand_total))->toDecimal())->toBe(Money::of($line->line_total)->toDecimal())
        ->and($line->line_total)->toBe('450.00'); // 2 × 250.00 less its 50.00 share of the saving
});

it('keeps to the limit per customer, counting only orders that were not cancelled', function () {
    $w = commerceWorld();
    $kit = kitOf($w, ['per_customer_limit' => 1]);
    $this->postJson('/api/v1/cart/kits', ['kit_id' => $kit->id, 'quantity' => 2])->assertStatus(422)->assertJsonPath('code', 'kit_limit');

    $orderId = placeKitOrder($w, $kit);
    $this->postJson('/api/v1/cart/kits', ['kit_id' => $kit->id])->assertStatus(422)->assertJsonPath('code', 'kit_limit');
    expect(app(KitCatalog::class)->list($w->a, $w->customer)[0]['limit'])->toBe(['per_customer' => 1, 'left' => 0]);

    Order::whereKey($orderId)->update(['status' => 'cancelled']);
    $this->postJson('/api/v1/cart/kits', ['kit_id' => $kit->id])->assertCreated();
});

it('groups the products of a kit under the kit name on the invoice and in the staff app', function () {
    $w = commerceWorld();
    $orderId = placeKitOrder($w, kitOf($w));
    $order = Order::find($orderId);
    $invoice = app(InvoiceService::class)->issue($order);
    $html = view('documents.invoice', ['invoice' => $invoice, 's' => $invoice->snapshot, 'locale' => 'en'])->render();
    expect($html)->toContain('Kit: Kitchen starter × 1');

    $f = $order->fulfillments()->first();
    actingAsStaff(staffWithRole('order_manager', $w->a));
    $rows = collect($this->getJson('/api/v1/admin/orders/'.$orderId)->assertOk()->json('data.items'));
    expect($rows->pluck('kit.name')->unique()->all())->toBe(['Kitchen starter'])->and($f)->not->toBeNull();
});

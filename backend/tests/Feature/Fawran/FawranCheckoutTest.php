<?php

use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settings\Services\Settings;

require_once __DIR__.'/FawranSupport.php';

/*
 * Checkout with a Fawran bank transfer (docs/api/FAWRAN.md): offered only when the owner switched it on and said where the money goes, inside the
 * limits; the order waits in pending_payment with its stock held until the time to report the transfer runs out.
 */

it('offers Fawran only when it is switched on and has an account name and a mobile or IBAN', function () {
    $w = commerceWorld();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);
    $methods = fn () => collect($this->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id])->assertOk()->json('data.payment_methods'));

    expect($methods()->pluck('code'))->not->toContain('fawran');
    $s = app(Settings::class);
    $s->set('payments.fawran.enabled', true);
    expect($methods()->pluck('code'))->not->toContain('fawran'); // switched on, but nowhere to send the money
    $s->set('payments.fawran.account_name', 'Al Bahar Home & Living');
    expect($methods()->pluck('code'))->not->toContain('fawran');
    $s->set('payments.fawran.iban', 'QA58 DOHB 0000 1234 5678 90AB CDEF G');
    expect($methods()->firstWhere('code', 'fawran'))->toBe(['code' => 'fawran', 'available' => true, 'reason' => null]);

    $s->set('payments.fawran.iban', 'QA00DOHB00001234567890ABCDEFG'); // a wrong check number is not an IBAN
    expect($methods()->pluck('code'))->not->toContain('fawran');
    $s->set('payments.fawran.alias_mobile', '+974 5555 1234');
    expect($methods()->pluck('code'))->toContain('fawran');

    $s->set('payments.fawran.enabled', false);
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id, 'payment_method' => 'fawran'])->assertOk()->json('data');
    expect(collect($q['errors'])->pluck('code'))->toContain('payment_method_unavailable');
});

it('keeps Fawran inside its order limits', function () {
    $w = commerceWorld();
    fawranOn(['min_order' => '2000.00']);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id, 'payment_method' => 'fawran'])->assertOk()->json('data');
    $fawran = collect($q['payment_methods'])->firstWhere('code', 'fawran');
    expect($fawran['available'])->toBeFalse()->and($fawran['reason'])->toBe('outside_limits')->and($fawran['limits']['min']['amount'])->toBe('2000.00')
        ->and(collect($q['errors'])->pluck('code'))->toContain('payment_method_unavailable');

    app(Settings::class)->set('payments.fawran.min_order', null);
    app(Settings::class)->set('payments.fawran.max_order', '500.00');
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id])->assertOk()->json('data');
    expect(collect($q['payment_methods'])->firstWhere('code', 'fawran')['reason'])->toBe('outside_limits');
});

it('places the order waiting for the transfer, with its stock held until the time to report runs out', function () {
    $w = commerceWorld();
    fawranOn(['report_window_minutes' => 45]);
    [$order, $res] = fawranPlace($w, 2);

    $res->assertJsonPath('data.order.status', 'pending_payment')->assertJsonPath('data.payment.method', 'fawran')
        ->assertJsonPath('data.payment.action', 'fawran_transfer')->assertJsonPath('data.payment.redirect_url', null)
        ->assertJsonPath('data.payment.fawran.state', 'awaiting_transfer')->assertJsonPath('data.payment.fawran.reference', $order->number)
        ->assertJsonPath('data.payment.fawran.can_report', true)->assertJsonPath('data.payment.fawran.require_receipt', true)
        ->assertJsonPath('data.payment.fawran.pay_to.alias_mobile', '+974 5555 1234')
        ->assertJsonPath('data.payment.fawran.pay_to.iban', 'QA58 DOHB 0000 1234 5678 90AB CDEF G')
        ->assertJsonPath('data.payment.fawran.pay_to.account_name', 'Al Bahar Home & Living')
        ->assertJsonPath('data.payment.fawran.amount.amount', (string) $order->grand_total)
        ->assertJsonPath('data.payment.fawran.last_report', null);

    expect($order->payment_method)->toBe('fawran')->and($order->payment_status)->toBe(PS::Pending)
        ->and((int) round(now()->diffInMinutes($order->payment_due_at)))->toBe(45);
    $payment = Payment::where('order_id', $order->id)->sole();
    expect($payment->provider)->toBe('fawran')->and($payment->status)->toBe(PS::Pending)->and($payment->provider_reference)->toBeNull();

    expect(stockOf($w->a, $w->v1)['reserved'])->toBe(2);
    $reservation = StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $order->items()->pluck('id'))->sole();
    expect($reservation->expires_at->equalTo($order->payment_due_at))->toBeTrue();

    // The order page shows the same block; the branch is not told yet (nothing to prepare until the money is checked).
    $this->getJson('/api/v1/orders/'.$order->id)->assertOk()->assertJsonPath('data.fawran.state', 'awaiting_transfer')
        ->assertJsonPath('data.fawran.can_switch_to', ['cod'])->assertJsonPath('data.can_pay', false);
    expect($order->fulfillments()->pluck('status')->map(fn ($s) => $s->value)->unique()->all())->not->toContain('preparing');
});

it('has no fawran block on orders paid another way', function () {
    $w = commerceWorld();
    fawranOn();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);
    $id = quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id');
    $this->getJson('/api/v1/orders/'.$id)->assertOk()->assertJsonPath('data.fawran', null);
});

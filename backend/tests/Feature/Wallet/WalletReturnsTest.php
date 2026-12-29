<?php

require_once __DIR__.'/WalletFixtures.php';
require_once __DIR__.'/../Orders/AdjustmentFixtures.php';

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Payments\Services\RefundService;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Models\WalletEntry;
use App\Support\DomainException;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;

/** Money going back (docs/api/WALLET.md, "Money going back"): the wallet part first and at once; staff may refund to the wallet. */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->w = commerceWorld();
    walletOn();
});

/** A confirmed order of v1 (+ lamps), paid $wallet from the wallet and the rest on $method. */
function walletOrder(object $w, string $wallet, string $method = 'cod', int $sofas = 1, int $lamps = 0): Order
{
    walletFund($w->customer, $wallet);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => $sofas])->assertCreated();
    if ($lamps > 0) {
        test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => $lamps])->assertCreated();
    }

    return Order::find(quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => $method, 'use_wallet' => true])->assertCreated()->json('data.order.id'));
}

it('gives the wallet part back at once when the customer cancels, and cancels the cash still to collect', function () {
    $order = walletOrder($this->w, '300.00');
    expect(walletBalance($this->w->customer))->toBe('0.00');
    $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason_code' => 'changed_mind'])->assertOk()->assertJsonPath('data.status', 'approved');

    $refund = Refund::where('order_id', $order->id)->sole();
    expect(walletBalance($this->w->customer))->toBe('300.00')->and($refund->method)->toBe('wallet')->and($refund->status)->toBe('processed')
        ->and(WalletEntry::where('source', 'order_payment_reversal')->where('refund_id', $refund->id)->value('amount'))->toBe('300.00')
        ->and(Payment::where('order_id', $order->id)->where('method', 'cod')->value('status')->value)->toBe('cancelled')
        ->and(Payment::where('order_id', $order->id)->where('method', 'wallet')->value('status')->value)->toBe('refunded');
});

it('refunds a fully wallet-paid order to the wallet and marks it refunded', function () {
    $order = walletOrder($this->w, '5000.00');
    expect($order->payment_method)->toBe('wallet');
    $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason_code' => 'changed_mind'])->assertOk();
    expect(walletBalance($this->w->customer))->toBe('5000.00')->and($order->fresh()->payment_status->value)->toBe('refunded')
        ->and($order->fresh()->refunded_total)->toBe($order->grand_total);
});

it('gives the wallet part back first when the branch removes items', function () {
    $order = walletOrder($this->w, '500.00', 'cod', 2, 1);
    $grand = Money::of($order->grand_total);
    actingAsStaff(staffWithRole('order_manager', $this->w->a));
    $f = $order->fulfillments()->first();
    foreach (['accepted', 'preparing'] as $s) {
        $this->postJson("/api/v1/admin/fulfillments/{$f->id}/transition", ['status' => $s])->assertOk();
    }
    $a = (object) ['f' => $f];
    postAdjust($a, [['order_item_id' => lineOf($order, $this->w->v1)->id, 'action' => 'reduce', 'new_quantity' => 1]])->assertOk();

    $after = Money::of($order->fresh()->grand_total);
    expect($grand->minus($after)->toDecimal())->toBe('1000.00')
        // The 500 the wallet paid goes back; the cash to collect is the whole new total.
        ->and(walletBalance($this->w->customer))->toBe('500.00')
        ->and(Payment::where('order_id', $order->id)->where('method', 'cod')->value('amount'))->toBe($after->toDecimal())
        ->and(Refund::where('order_id', $order->id)->where('method', 'wallet')->value('status'))->toBe('processed');
});

it('lets staff refund a paid order to the wallet: credited once a second person approves', function () {
    test()->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v2->id, 'quantity' => 1]);
    $order = Order::find(quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'cod'])->json('data.order.id'));
    $payment = Payment::where('order_id', $order->id)->firstOrFail();
    app(PaymentService::class)->markPaid($payment);
    $requester = staffWithRole('accountant');
    $approver = staffWithRole('accountant');

    $refund = app(RefundService::class)->request($payment->fresh(), Money::of('50.00'), 'damaged', 'Scratched lid', $requester, 'wr-1', 'wallet');
    expect($refund->method)->toBe('wallet')->and($refund->status)->toBe('requested')->and(walletBalance($this->w->customer))->toBe('0.00');
    app(RefundService::class)->approve($refund, $approver);
    expect($refund->fresh()->status)->toBe('processed')->and(walletBalance($this->w->customer))->toBe('50.00')
        ->and(WalletEntry::where('refund_id', $refund->id)->value('source'))->toBe('refund')
        ->and($order->fresh()->payment_status->value)->toBe('partially_refunded');

    // Never to the wallet while it is switched off.
    app(Settings::class)->set('wallet.enabled', false);
    expect(fn () => app(RefundService::class)->request($payment->fresh(), Money::of('5.00'), 'damaged', null, $requester, 'wr-2', 'wallet'))
        ->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('wallet_unavailable'));
});

it('sends automatic refunds to the wallet at once when that is the chosen destination', function () {
    walletOn(['refund_destination' => 'wallet']);
    config(['platform.payments.sadad' => array_merge(config('platform.payments.sadad'), [
        'enabled' => true, 'merchant_id' => '1234567', 'secret_key' => 'test-secret', 'website' => 'albahar.qa', 'checkout_url' => 'https://sandbox.sadad.example/webpurchase',
        'status_url' => null, 'capabilities' => ['hosted_checkout' => true, 'status_api' => false, 'refund_api' => false, 'void' => false, 'authorize_capture' => false],
    ])]);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v2->id, 'quantity' => 1]);
    $order = Order::find(quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'sadad'])->json('data.order.id'));
    app(PaymentService::class)->markPaid(Payment::where('order_id', $order->id)->firstOrFail());
    $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason_code' => 'changed_mind'])->assertOk();

    expect(walletBalance($this->w->customer))->toBe($order->grand_total)->and(Refund::where('order_id', $order->id)->value('status'))->toBe('processed')
        ->and($order->fresh()->payment_status->value)->toBe('refunded');
});

it('keeps the original destination by default: an automatic card refund waits for finance', function () {
    config(['platform.payments.sadad' => array_merge(config('platform.payments.sadad'), [
        'enabled' => true, 'merchant_id' => '1234567', 'secret_key' => 'test-secret', 'website' => 'albahar.qa', 'checkout_url' => 'https://sandbox.sadad.example/webpurchase',
        'status_url' => null, 'capabilities' => ['hosted_checkout' => true, 'status_api' => false, 'refund_api' => false, 'void' => false, 'authorize_capture' => false],
    ])]);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v2->id, 'quantity' => 1]);
    $order = Order::find(quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'sadad'])->json('data.order.id'));
    app(PaymentService::class)->markPaid(Payment::where('order_id', $order->id)->firstOrFail());
    $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason_code' => 'changed_mind'])->assertOk();

    expect(walletBalance($this->w->customer))->toBe('0.00')->and(Refund::where('order_id', $order->id)->value('method'))->toBe('manual_bank_transfer')
        ->and(Refund::where('order_id', $order->id)->value('status'))->toBe('requested')->and($order->fresh()->payment_status->value)->toBe('paid');
});

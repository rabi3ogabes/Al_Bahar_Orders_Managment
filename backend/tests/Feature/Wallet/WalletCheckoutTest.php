<?php

require_once __DIR__.'/WalletFixtures.php';

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Wallet\Models\WalletEntry;
use App\Support\Money;

/** Paying with the wallet at checkout (docs/api/WALLET.md, "Checkout"): it pays first, the chosen method pays the rest. */
beforeEach(function () {
    $this->w = commerceWorld();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v1->id, 'quantity' => 1])->assertCreated();
});

function sadadOn(): void
{
    config(['platform.payments.sadad' => array_merge(config('platform.payments.sadad'), [
        'enabled' => true, 'merchant_id' => '1234567', 'secret_key' => 'test-secret', 'website' => 'albahar.qa', 'checkout_url' => 'https://sandbox.sadad.example/webpurchase',
        'status_url' => null, 'capabilities' => ['hosted_checkout' => true, 'status_api' => false, 'refund_api' => false, 'void' => false, 'authorize_capture' => false],
    ])]);
}

it('shows the wallet in the quote and covers part of a cash-on-delivery order', function () {
    walletOn();
    walletFund($this->w->customer, '300.00');
    $opts = ['address_id' => $this->w->address->id, 'payment_method' => 'cod', 'use_wallet' => true];
    $q = $this->postJson('/api/v1/checkout/quote', $opts)->assertOk()->json('data');
    $grand = Money::of($q['totals']['grand_total']['amount']);
    expect($q['totals']['wallet_applied']['amount'])->toBe('300.00')->and($q['totals']['amount_due']['amount'])->toBe($grand->minus(Money::of('300.00'))->toDecimal())
        ->and($q['wallet'])->toMatchArray(['enabled' => true, 'use' => true, 'covers_total' => false])->and($q['can_place_order'])->toBeTrue();

    $res = quoteAndPlace($opts)->assertCreated();
    $order = Order::find($res->json('data.order.id'));
    $wallet = Payment::where('order_id', $order->id)->where('method', 'wallet')->firstOrFail();
    $cod = Payment::where('order_id', $order->id)->where('method', 'cod')->firstOrFail();
    expect($order->payment_method)->toBe('cod')->and($order->status->value)->toBe('confirmed')->and($order->paid_total)->toBe('300.00')
        ->and($wallet->status->value)->toBe('paid')->and($wallet->amount)->toBe('300.00')->and($wallet->attempt)->toBe(0)
        ->and($cod->amount)->toBe($grand->minus(Money::of('300.00'))->toDecimal())->and($cod->status->value)->toBe('pending')
        ->and(walletBalance($this->w->customer))->toBe('0.00')
        ->and(WalletEntry::where('source', 'order_payment')->where('order_id', $order->id)->value('amount'))->toBe('300.00')
        ->and($res->json('data.order.totals.wallet_paid.amount'))->toBe('300.00');
    // Placing again with the same key does not take the money twice.
    expect(WalletEntry::where('source', 'order_payment')->count())->toBe(1);
});

it('asks the card only for what the wallet does not cover', function () {
    sadadOn();
    walletOn();
    walletFund($this->w->customer, '115.00');
    $res = quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'sadad', 'use_wallet' => true])->assertCreated();
    $order = Order::find($res->json('data.order.id'));
    $card = Payment::where('order_id', $order->id)->where('method', 'sadad')->firstOrFail();
    expect($order->status->value)->toBe('pending_payment')->and($res->json('data.payment.action'))->toBe('redirect')
        ->and($card->amount)->toBe(Money::of($order->grand_total)->minus(Money::of('115.00'))->toDecimal());

    app(PaymentService::class)->markPaid($card);
    expect($order->fresh()->payment_status->value)->toBe('paid')->and($order->fresh()->paid_total)->toBe($order->grand_total)->and($order->fresh()->status->value)->toBe('confirmed');
});

it('lets the wallet pay part of a pickup order paid at the counter', function () {
    walletOn();
    walletFund($this->w->customer, '100.00');
    $res = quoteAndPlace(['fulfillment_type' => 'pickup', 'branch_id' => $this->w->b->id, 'payment_method' => 'pay_at_pickup', 'use_wallet' => true])->assertCreated();
    $order = Order::find($res->json('data.order.id'));
    expect($order->payment_method)->toBe('pay_at_pickup')->and($order->paid_total)->toBe('100.00')
        ->and(Payment::where('order_id', $order->id)->where('method', 'pay_at_pickup')->value('amount'))->toBe(Money::of($order->grand_total)->minus(Money::of('100.00'))->toDecimal());
});

it('pays and confirms the order at once when the wallet covers everything, whatever method was picked', function (string $method) {
    sadadOn();
    walletOn();
    walletFund($this->w->customer, '5000.00');
    $res = quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => $method, 'use_wallet' => true])->assertCreated();
    $order = Order::find($res->json('data.order.id'));
    expect($order->payment_method)->toBe('wallet')->and($order->status->value)->toBe('confirmed')->and($order->payment_status->value)->toBe('paid')
        ->and($order->paid_total)->toBe($order->grand_total)->and(Payment::where('order_id', $order->id)->count())->toBe(1)
        ->and($res->json('data.payment.action'))->toBe('none')
        ->and(walletBalance($this->w->customer))->toBe(Money::of('5000.00')->minus(Money::of($order->grand_total))->toDecimal());
})->with(['cod', 'sadad']);

it('refuses the wallet as the only method when the balance is short, with the balance in the message', function () {
    walletOn();
    walletFund($this->w->customer, '10.00');
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'wallet'])->assertOk()->json('data');
    expect(collect($q['errors'])->pluck('code'))->toContain('wallet_insufficient')->and($q['can_place_order'])->toBeFalse();
});

it('keeps the balance untouched when the customer does not ask to use it', function () {
    walletOn();
    walletFund($this->w->customer, '300.00');
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'cod'])->json('data');
    expect($q['totals']['wallet_applied']['amount'])->toBe('0.00')->and($q['wallet']['balance']['amount'])->toBe('300.00')->and($q['wallet']['use'])->toBeFalse();
});

it('hides everything while the wallet is off, but keeps the money', function () {
    walletFund($this->w->customer, '300.00'); // money owed to the customer is kept while the wallet is off
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'cod', 'use_wallet' => true])->json('data');
    expect($q['wallet'])->toBeNull()->and($q['totals']['wallet_applied']['amount'])->toBe('0.00');
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'wallet'])->json('data');
    expect(collect($q['errors'])->pluck('code'))->toContain('wallet_unavailable');
    $this->getJson('/api/v1/me/wallet')->assertOk()->assertExactJson(['data' => ['enabled' => false]]);
    $this->getJson('/api/v1/app-config')->assertJsonPath('data.wallet_enabled', false);
    expect(walletBalance($this->w->customer))->toBe('300.00');

    walletOn();
    $this->getJson('/api/v1/me/wallet')->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.balance.amount', '300.00')
        ->assertJsonPath('data.entries.0.source', 'goodwill');
    $this->getJson('/api/v1/app-config')->assertJsonPath('data.wallet_enabled', true);
});

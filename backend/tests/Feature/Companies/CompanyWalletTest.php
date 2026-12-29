<?php

use App\Domain\Payments\Models\Payment;

require_once __DIR__.'/CompanySupport.php';
require_once __DIR__.'/../Wallet/WalletFixtures.php';

// A company order is paid by the company (on account, card, Fawran or cash), never from the buyer's personal wallet.
beforeEach(function () {
    $this->w = commerceWorld();
    companiesOn(onAccount: true);
    $this->company = creditCompany($this->w->customer, '5000.00');
    walletOn();
    walletFund($this->w->customer, '300.00');
    companyCart($this->w);
});

it('keeps the personal wallet out of a company quote even when the buyer asks to use it', function () {
    $q = companyQuote($this->w, ['use_wallet' => true]);

    expect($q['wallet'])->toBeNull()
        ->and($q['totals']['wallet_applied']['amount'])->toBe('0.00')
        ->and($q['totals']['amount_due']['amount'])->toBe($q['totals']['grand_total']['amount']);
});

it('refuses the wallet as the way to pay a company order', function () {
    $q = companyQuote($this->w, ['payment_method' => 'wallet']);

    expect(collect($q['errors'])->pluck('code'))->toContain('wallet_unavailable')
        ->and($q['can_place_order'])->toBeFalse();
});

it('places a company order with use_wallet without touching the wallet balance', function () {
    $order = companyOrder(companyPlace($this->w, ['use_wallet' => true])->assertCreated());

    expect(walletBalance($this->w->customer))->toBe('300.00')
        ->and($order->company_id)->toBe($this->company->id)
        ->and((string) ($order->paid_total ?? '0.00'))->toBe('0.00')
        ->and(Payment::where('order_id', $order->id)->where('method', 'wallet')->exists())->toBeFalse();
});

it('still lets the same buyer use the wallet on a personal order', function () {
    $q = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'cod', 'use_wallet' => true])->assertOk()->json('data');

    expect($q['totals']['wallet_applied']['amount'])->toBe('300.00')->and($q['wallet']['enabled'])->toBeTrue();
});

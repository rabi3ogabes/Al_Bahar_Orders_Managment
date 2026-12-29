<?php

require_once __DIR__.'/WalletFixtures.php';

use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Wallet\Models\WalletAccount;
use App\Domain\Wallet\Models\WalletEntry;
use App\Domain\Wallet\Services\WalletService;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** The Al Bahar wallet's ledger (docs/api/WALLET.md): append-only, never negative, always equal to the cached balance. */
beforeEach(function () {
    $this->svc = app(WalletService::class);
    $this->user = User::factory()->create();
});

it('keeps the balance equal to the sum of an append-only ledger', function () {
    $this->svc->credit($this->user, Money::of('100.00'), 'goodwill', 'Sorry for the delay', 'k1', notify: false);
    $this->svc->credit($this->user, Money::of('100.00'), 'goodwill', 'Sorry for the delay', 'k1', notify: false); // same key: once
    $this->svc->debit($this->user, Money::of('30.50'), 'correction', 'Typo fixed', 'k2', notify: false);
    $acc = $this->svc->account($this->user)->fresh();

    expect($acc->balance)->toBe('69.50')->and($acc->lifetime_credited)->toBe('100.00')->and($acc->lifetime_debited)->toBe('30.50')
        ->and(WalletEntry::count())->toBe(2)->and(WalletEntry::orderByDesc('id')->value('balance_after'))->toBe('69.50')
        ->and($this->svc->consistent($acc))->toBeTrue()->and($this->svc->drifted())->toBe([]);

    // The ledger cannot be edited or deleted, even by hand.
    expect(fn () => DB::transaction(fn () => DB::table('wallet_entries')->update(['amount' => '1.00'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('wallet_entries')->delete()))->toThrow(QueryException::class);
    expect(WalletEntry::count())->toBe(2);
});

it('never lets a balance go below zero', function () {
    $this->svc->credit($this->user, Money::of('50.00'), 'goodwill', 'Gift', notify: false);
    expect(fn () => $this->svc->debit($this->user, Money::of('50.01'), 'correction', 'Too much', notify: false))
        ->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('wallet_insufficient'));
    // Two debits that each fit but not together: the second is refused.
    $this->svc->debit($this->user, Money::of('40.00'), 'correction', 'First', notify: false);
    expect(fn () => $this->svc->debit($this->user, Money::of('40.00'), 'correction', 'Second', notify: false))->toThrow(DomainException::class);
    // The database refuses a negative balance too.
    expect(fn () => DB::transaction(fn () => WalletAccount::where('user_id', $this->user->id)->update(['balance' => '-1.00'])))->toThrow(QueryException::class);
    expect(walletBalance($this->user))->toBe('10.00');
});

it('refuses zero amounts and unknown sources', function () {
    expect(fn () => $this->svc->credit($this->user, Money::zero(), 'goodwill', 'Nothing'))->toThrow(DomainException::class)
        ->and(fn () => $this->svc->credit($this->user, Money::of('5.00'), 'order_payment', 'Wrong way'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->svc->debit($this->user, Money::of('5.00'), 'goodwill', 'Wrong way'))->toThrow(InvalidArgumentException::class);
});

it('detects a wallet whose balance drifted from its ledger and fails the nightly check', function () {
    $this->svc->credit($this->user, Money::of('20.00'), 'goodwill', 'Gift', notify: false);
    expect(Artisan::call('wallet:verify'))->toBe(0);
    WalletAccount::where('user_id', $this->user->id)->update(['balance' => '25.00']); // a hand edit
    expect($this->svc->drifted())->toHaveCount(1)->and(Artisan::call('wallet:verify'))->toBe(1);
});

it('tells the customer about money added, through the notification rules', function () {
    $this->svc->credit($this->user, Money::of('15.00'), 'goodwill', 'Sorry for the wait');
    expect(Notification::where('user_id', $this->user->id)->where('event', 'wallet.credited')->count())->toBe(1);
});

it('expires credit past its end date only when an expiry is set, never more than is left', function () {
    $this->svc->credit($this->user, Money::of('30.00'), 'goodwill', 'Old gift', notify: false);
    expect($this->svc->expireDue())->toBe(0); // expiry off: never
    walletOn(['expiry_days' => 10]);
    $this->svc->credit($this->user, Money::of('40.00'), 'goodwill', 'New gift', notify: false);
    $this->svc->debit($this->user, Money::of('25.00'), 'correction', 'Spent', notify: false);
    $this->travel(11)->days();
    // 40 expired, 25 already spent from the soonest-ending credit: 15 of it is left and expires; the 30 without an end date stays.
    expect($this->svc->expireDue())->toBe(1)->and(walletBalance($this->user))->toBe('30.00')
        ->and(WalletEntry::where('source', 'expiry')->value('amount'))->toBe('15.00')
        ->and($this->svc->expireDue())->toBe(0);
});

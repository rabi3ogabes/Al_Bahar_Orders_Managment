<?php

use App\Domain\Identity\Models\User;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Services\WalletService;
use App\Support\Money;

/** Turns the Al Bahar wallet on (it is off by default) and optionally sets other wallet settings. */
function walletOn(array $settings = []): void
{
    app(Settings::class)->set('wallet.enabled', true);
    foreach ($settings as $k => $v) {
        app(Settings::class)->set('wallet.'.$k, $v);
    }
}

/** Gives the customer wallet money (a goodwill credit, no notification). */
function walletFund(User $user, string $amount): void
{
    app(WalletService::class)->credit($user, Money::of($amount), 'goodwill', 'Test funds', 'fund:'.$user->id.':'.$amount.':'.microtime(true), notify: false);
}

function walletBalance(User $user): string
{
    return app(WalletService::class)->balance($user)->toDecimal();
}

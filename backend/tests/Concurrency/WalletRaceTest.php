<?php

/*
 * Real concurrency on the Al Bahar wallet (docs/api/WALLET.md): forked processes, each with its own PostgreSQL connection, spend and credit
 * the same wallet at once. The balance never goes below zero, nothing is counted twice, and the balance always equals its ledger.
 */

use App\Domain\Identity\Models\User;
use App\Domain\Wallet\Models\WalletEntry;
use App\Domain\Wallet\Services\WalletService;
use App\Support\Money;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, DatabaseTruncation::class);

/** Fork $n children running $work($i); returns their exit codes (0 = success). */
function walletRace(int $n, Closure $work): array
{
    DB::disconnect();
    $pids = [];
    for ($i = 0; $i < $n; $i++) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            DB::purge();
            try {
                $code = $work($i) ? 0 : 1;
            } catch (Throwable) {
                $code = 1;
            }
            exit($code);
        }
        $pids[] = $pid;
    }
    $codes = [];
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
        $codes[] = pcntl_wexitstatus($status);
    }
    DB::purge();

    return $codes;
}

it('never spends more than the balance when many debits race', function () {
    $user = User::factory()->create();
    app(WalletService::class)->credit($user, Money::of('100.00'), 'goodwill', 'Start', 'start', notify: false);

    $codes = walletRace(8, fn (int $i) => (bool) app(WalletService::class)->debit(User::findOrFail($user->id), Money::of('30.00'), 'correction', 'Race '.$i, 'race-'.$i, notify: false));

    $svc = app(WalletService::class);
    expect(count(array_filter($codes, fn ($c) => $c === 0)))->toBe(3)
        ->and($svc->balance($user)->toDecimal())->toBe('10.00')
        ->and(WalletEntry::where('direction', 'debit')->count())->toBe(3)
        ->and($svc->consistent($svc->account($user)))->toBeTrue();
})->skip(! function_exists('pcntl_fork'), 'pcntl not available');

it('credits a refund exactly once when several workers post it at the same moment', function () {
    $user = User::factory()->create();

    walletRace(6, fn () => (bool) app(WalletService::class)->credit(User::findOrFail($user->id), Money::of('45.00'), 'refund', 'Refund R-1', 'refund:same', notify: false));

    $svc = app(WalletService::class);
    expect($svc->balance($user)->toDecimal())->toBe('45.00')->and(WalletEntry::count())->toBe(1)->and($svc->drifted())->toBe([]);
})->skip(! function_exists('pcntl_fork'), 'pcntl not available');

it('keeps the balance equal to the ledger under mixed credits and debits', function () {
    $user = User::factory()->create();
    app(WalletService::class)->credit($user, Money::of('50.00'), 'goodwill', 'Start', 'start', notify: false);

    walletRace(10, fn (int $i) => (bool) ($i % 2 === 0
        ? app(WalletService::class)->credit(User::findOrFail($user->id), Money::of('10.00'), 'goodwill', 'Mix '.$i, 'mix-'.$i, notify: false)
        : app(WalletService::class)->debit(User::findOrFail($user->id), Money::of('20.00'), 'correction', 'Mix '.$i, 'mix-'.$i, notify: false)));

    $svc = app(WalletService::class);
    $credits = WalletEntry::where('direction', 'credit')->sum('amount');
    $debits = WalletEntry::where('direction', 'debit')->sum('amount');
    expect($svc->balance($user)->toDecimal())->toBe(Money::of((string) $credits)->minus(Money::of((string) $debits))->toDecimal())
        ->and($svc->balance($user)->isNegative())->toBeFalse()->and($svc->drifted())->toBe([]);
})->skip(! function_exists('pcntl_fork'), 'pcntl not available');

<?php

require_once __DIR__.'/WalletFixtures.php';

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Models\WalletAdjustment;
use App\Domain\Wallet\Services\WalletAdjustments;
use App\Livewire\Admin\Organization\SettingsIndex;
use App\Livewire\Admin\Sales\CustomerShow;
use App\Livewire\Admin\Wallet\CustomerWallet;
use App\Livewire\Admin\Wallet\WalletIndex;
use App\Support\AdminNavigation;
use App\Support\DomainException;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

/** The dashboard side of the wallet (docs/api/WALLET.md): manual adjustments with dual control, the customer tab, the liability page, settings. */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    walletOn();
    $this->customer = User::factory()->create();
    $this->svc = app(WalletAdjustments::class);
});

it('applies a manual credit below the approval amount at once, audited, and only for wallet.adjust', function () {
    $admin = staffWithRole('admin');
    $adj = $this->svc->request($this->customer, 'credit', Money::of('100.00'), 'Late delivery, our apology', $admin, 'goodwill', 'form-1');
    expect($adj->status)->toBe('applied')->and(walletBalance($this->customer))->toBe('100.00')
        ->and(AuditLog::where('action', 'wallet.adjustment_requested')->where('actor_id', $admin->id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'wallet.credited')->exists())->toBeTrue();
    // The same form posted twice: once.
    expect($this->svc->request($this->customer, 'credit', Money::of('100.00'), 'Late delivery, our apology', $admin, 'goodwill', 'form-1')->id)->toBe($adj->id)
        ->and(walletBalance($this->customer))->toBe('100.00');

    $support = staffWithRole('customer_support'); // can see wallets, cannot move money
    expect(fn () => $this->svc->request($this->customer, 'credit', Money::of('5.00'), 'Trying', $support))
        ->toThrow(fn (DomainException $e) => expect($e->status)->toBe(403));
    expect(fn () => $this->svc->request($this->customer, 'debit', Money::of('500.00'), 'More than the balance', $admin))
        ->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('wallet_insufficient'));
});

it('holds an adjustment above the approval amount for a second admin, never the requester', function () {
    $first = staffWithRole('admin');
    $second = staffWithRole('super_admin');
    $adj = $this->svc->request($this->customer, 'credit', Money::of('800.00'), 'Compensation for a damaged order', $first);
    expect($adj->status)->toBe('pending')->and(walletBalance($this->customer))->toBe('0.00');

    expect(fn () => $this->svc->approve($adj, $first))->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('wallet_self_approval'));
    $this->svc->approve($adj, $second, 'Checked the photos');
    expect($adj->fresh()->status)->toBe('applied')->and($adj->fresh()->decided_by)->toBe($second->id)->and(walletBalance($this->customer))->toBe('800.00')
        ->and(AuditLog::where('action', 'wallet.adjustment_approved')->exists())->toBeTrue();
    expect(fn () => $this->svc->approve($adj->fresh(), $second))->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('wallet_adjustment_decided'));

    // 0 = every manual adjustment needs a second admin; a rejected one changes nothing.
    walletOn(['approval_above' => '0.00']);
    $small = $this->svc->request($this->customer, 'debit', Money::of('1.00'), 'Rounding correction', $first);
    expect($small->status)->toBe('pending');
    $this->svc->reject($small, $second, 'Not needed');
    expect($small->fresh()->status)->toBe('rejected')->and(walletBalance($this->customer))->toBe('800.00');
});

it('shows the wallet tab and lets an admin post an adjustment from the customer page', function () {
    $admin = actingAsStaff(staffWithRole('admin'));
    Livewire::test(CustomerShow::class, ['customer' => $this->customer])->set('tab', 'wallet')->assertOk()->assertSee(__('wallet.admin.balance'));
    Livewire::test(CustomerWallet::class, ['customer' => $this->customer])
        ->set('form.direction', 'credit')->set('form.amount', '25')->set('form.reason', 'x')->call('submit')->assertHasErrors(['form.reason'])
        ->set('form.reason', 'Birthday gift')->call('submit')->assertHasNoErrors();
    expect(walletBalance($this->customer))->toBe('25.00')->and(WalletAdjustment::where('requested_by', $admin->id)->count())->toBe(1);

    actingAsStaff(staffWithRole('customer_support'));
    Livewire::test(CustomerWallet::class, ['customer' => $this->customer])->assertOk()->assertDontSee(__('wallet.admin.submit'))->call('submit')->assertForbidden();
});

it('shows what is owed to customers, and lets a second admin decide from the wallet page', function () {
    walletFund($this->customer, '120.00');
    $first = staffWithRole('admin');
    $adj = $this->svc->request($this->customer, 'credit', Money::of('900.00'), 'Large goodwill', $first);
    actingAsStaff(staffWithRole('accountant'));
    Livewire::test(WalletIndex::class)->assertOk()->assertSee('120.00')->assertSee('Large goodwill')->assertSee(__('wallet.admin.consistent'))
        ->call('approve', $adj->id)->assertForbidden();

    actingAsStaff(staffWithRole('super_admin'));
    Livewire::test(WalletIndex::class)->call('approve', $adj->id);
    expect(walletBalance($this->customer))->toBe('1020.00');

    $marketing = actingAsStaff(staffWithRole('marketing_manager'));
    Livewire::test(WalletIndex::class)->assertForbidden();
    expect(collect(AdminNavigation::for($marketing))->flatMap(fn ($g) => $g['items'])->pluck('route'))->not->toContain('admin.wallet.index');
});

it('keeps every wallet setting editable in Settings > Wallet', function () {
    actingAsStaff(staffWithRole('super_admin'));
    Livewire::test(SettingsIndex::class)->set('tab', 'wallet')->assertOk()->assertSee(__('wallet.settings.approval_above'))
        ->set('values.wallet.wallet__refund_destination', 'wallet')->set('values.wallet.wallet__approval_above', '250.00')->set('values.wallet.wallet__expiry_days', '365')
        ->call('save')->assertHasNoErrors();
    expect(app(Settings::class)->get('wallet.refund_destination'))->toBe('wallet')
        ->and((string) app(Settings::class)->get('wallet.approval_above'))->toBe('250.00')
        ->and((int) app(Settings::class)->get('wallet.expiry_days'))->toBe(365);
    Livewire::test(SettingsIndex::class)->set('tab', 'wallet')->set('values.wallet.wallet__refund_destination', 'cash')->call('save')->assertHasErrors();
});

<?php

use App\Domain\Payments\Services\FawranSettings;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Finance\FawranTransferIndex;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;

require_once __DIR__.'/FawranSupport.php';

// Where the customer sends a Fawran transfer (docs/api/FAWRAN.md, "Where the money goes"): an individual account is reached by its mobile number,
// its alias or its IBAN (one field in the bank app), a corporate account by its CR, ER or CL number or its IBAN (four tabs); the apps show the
// list with the steps in the bank app.

function fawranWays(): array
{
    return app(FawranSettings::class)->payTo()['methods'];
}

it('lists an individual account\'s ways in the bank app\'s order, each with what to copy and where to paste it', function () {
    fawranOn(['alias' => ' albahar.home ']);
    $to = app(FawranSettings::class)->payTo();

    expect($to['account_type'])->toBe('individual')
        ->and(array_column($to['methods'], 'type'))->toBe(['mobile', 'alias', 'iban'])
        ->and($to['methods'][0])->toBe([
            'type' => 'mobile', 'label' => 'Fawran mobile number', 'value' => '+974 5555 1234', 'copy' => '55551234',
            'steps' => ['Fawran', 'New beneficiary', 'Individual', 'Mobile number/IBAN/Alias'],
        ])
        ->and($to['methods'][1]['value'])->toBe('albahar.home')
        ->and($to['methods'][2])->toMatchArray(['value' => 'QA58 DOHB 0000 1234 5678 90AB CDEF G', 'copy' => 'QA58DOHB00001234567890ABCDEFG'])
        // Apps older than the list still find the mobile number and the IBAN where they always were.
        ->and($to['alias_mobile'])->toBe('+974 5555 1234')->and($to['iban'])->toBe('QA58 DOHB 0000 1234 5678 90AB CDEF G');
});

it('reaches a corporate account by CR, ER, IBAN and CL only, in Arabic too', function () {
    fawranOn(['account_type' => 'corporate', 'cr_number' => 'cr-١٢٣٤٥', 'er_number' => '77-1234', 'cl_number' => ' 556677 ', 'alias' => 'kept.for.later']);
    $to = app(FawranSettings::class)->payTo();

    expect(array_column($to['methods'], 'type'))->toBe(['cr', 'er', 'iban', 'cl'])
        ->and($to['methods'][0])->toMatchArray(['value' => '12345', 'copy' => '12345', 'steps' => ['Fawran', 'New beneficiary', 'Corporate', 'CR']])
        ->and($to['methods'][3]['value'])->toBe('556677')
        // The mobile number kept from before is not a way to reach a corporate account.
        ->and($to['alias_mobile'])->toBeNull();

    App::setLocale('ar');
    expect(fawranWays()[0])->toMatchArray(['label' => 'رقم السجل التجاري (CR)', 'steps' => ['فوران', 'مستفيد جديد', 'شركة', 'CR']]);
});

it('offers Fawran only when the account can be reached by a way of its own type', function () {
    fawranOn(['account_type' => 'corporate', 'iban' => null]); // only the mobile number, which a corporate account does not take
    expect(app(FawranSettings::class)->available())->toBeFalse();

    app(Settings::class)->set('payments.fawran.cr_number', '12345');
    expect(app(FawranSettings::class)->available())->toBeTrue()->and(array_column(fawranWays(), 'type'))->toBe(['cr']);

    // A value that is not valid is never shown.
    app(Settings::class)->set('payments.fawran.cr_number', 'not a number!');
    expect(app(FawranSettings::class)->available())->toBeFalse();
});

it('sends the list with the order payment, for the customer app and the web store', function () {
    $w = commerceWorld();
    fawranOn(['account_type' => 'corporate', 'cr_number' => '12345', 'iban' => null]);
    [, $res] = fawranPlace($w);

    $res->assertJsonPath('data.payment.fawran.pay_to.account_type', 'corporate')
        ->assertJsonPath('data.payment.fawran.pay_to.methods.0.type', 'cr')
        ->assertJsonPath('data.payment.fawran.pay_to.methods.0.copy', '12345')
        ->assertJsonPath('data.payment.fawran.pay_to.methods.0.steps.2', 'Corporate')
        ->assertJsonPath('data.payment.fawran.pay_to.alias_mobile', null);
});

it('lets the owner choose the account type and its ways in the dashboard', function () {
    $this->actingAs(staffWithRole('admin'));
    fawranOn(['iban' => null]);

    $page = Livewire::test(FawranTransferIndex::class)->set('tab', 'settings')
        ->assertSee(__('fawran.type_individual'))->assertSee(__('fawran.alias'))->assertDontSee(__('fawran.cr_number'));
    $page->set('s.alias', 'two words')->call('saveSettings')->assertHasErrors('s.alias');
    $page->set('s.alias', 'albahar')->call('saveSettings')->assertHasNoErrors();
    expect(app(FawranSettings::class)->alias())->toBe('albahar');

    // Corporate: the mobile number and the alias do not count, so Fawran cannot stay on until a CR, ER, CL or IBAN is given.
    $page->set('s.account_type', 'corporate')->assertSee(__('fawran.cr_number'))->assertDontSee(__('fawran.alias_hint'))
        ->call('saveSettings')->assertHasErrors('s.enabled');
    $page->set('s.cr_number', 'CR 12/34/56!')->call('saveSettings')->assertHasErrors('s.cr_number');
    $page->set('s.cr_number', 'CR-123456')->assertSee('123456')->call('saveSettings')->assertHasNoErrors();

    $s = app(FawranSettings::class);
    expect($s->accountType())->toBe('corporate')->and($s->crNumber())->toBe('123456')->and($s->available())->toBeTrue()
        ->and(array_column(fawranWays(), 'type'))->toBe(['cr'])
        // The individual details stay saved for a switch back.
        ->and($s->aliasMobile())->toBe('55551234')->and($s->alias())->toBe('albahar');
});

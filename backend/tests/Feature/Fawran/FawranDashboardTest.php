<?php

use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\CashCollection;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Payments\Services\FawranSettings;
use App\Domain\Reports\Services\DailyCloseNumbers;
use App\Domain\Reports\Services\ReportService;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Finance\FawranTransferIndex;
use App\Livewire\Admin\Sales\OrderShow;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/FawranSupport.php';

/*
 * The dashboard side of Fawran (docs/api/FAWRAN.md): the transfers page with its two dialogs, the settings, the order page panel, the reports and the
 * daily close, and every word in English and Arabic.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld();
    fawranOn();
    [$this->order] = fawranPlace($this->w);
    fawranReport($this->order, ['bank_reference' => 'FT777001'])->assertOk();
    $this->t = fawranLatest($this->order);
    $this->mgrA = staffWithRole('branch_manager', $this->w->a);
});

it('shows the waiting transfer to the branch and confirms it from the dialog', function () {
    $this->actingAs($this->mgrA);
    $this->get(route('admin.fawran.index'))->assertOk()->assertSee($this->order->number)->assertSee('FT777001');

    Livewire::test(FawranTransferIndex::class)->assertSee($this->order->number)
        ->call('askVerify', $this->t->id)->assertSet('showVerify', true)->assertSet('received', (string) $this->order->grand_total)
        ->call('verify')->assertHasErrors('confirmChecked')
        ->set('confirmChecked', true)->call('verify')->assertHasNoErrors()->assertSet('showVerify', false);
    expect($this->t->fresh()->status)->toBe('verified')->and($this->order->fresh()->payment_status)->toBe(PS::Paid);

    Livewire::test(FawranTransferIndex::class)->set('tab', 'verified')->assertSee($this->order->number);
});

it('turns a transfer down from the dialog, with a note for "other"', function () {
    $this->actingAs($this->mgrA);
    Livewire::test(FawranTransferIndex::class)->call('askReject', $this->t->id)->assertSet('showReject', true)
        ->set('reason', 'other')->call('reject')->assertHasErrors('note')
        ->set('note', 'The name on the transfer is not the customer')->call('reject')->assertHasNoErrors()->assertSet('showReject', false);
    expect($this->t->fresh()->status)->toBe('rejected')->and($this->t->fresh()->reject_reason)->toBe('other');
});

it('opens the dialog straight from the order page link', function () {
    $this->actingAs($this->mgrA);
    Livewire::withQueryParams(['transfer' => $this->t->id, 'act' => 'verify'])->test(FawranTransferIndex::class)
        ->assertSet('showVerify', true)->assertSet('target', $this->t->id);
});

it('hides another branch\'s transfers and refuses to decide them', function () {
    $this->actingAs(staffWithRole('branch_manager', $this->w->b));
    Livewire::test(FawranTransferIndex::class)->assertDontSee($this->order->number)->call('askVerify', $this->t->id)->assertNotFound();
    expect($this->t->fresh()->status)->toBe('submitted');

    $this->actingAs(staffWithRole('marketing_manager'));
    $this->get(route('admin.fawran.index'))->assertForbidden();
});

it('shows the transfer on the order page with links to decide', function () {
    $this->actingAs($this->mgrA);
    Livewire::test(OrderShow::class, ['order' => $this->order])->assertOk()->assertSee('FT777001')
        ->assertSee(route('admin.fawran.index', ['transfer' => $this->t->id, 'act' => 'verify']));
});

it('counts the waiting transfers for the menu badge', function () {
    expect(app(FawranService::class)->waitingCount($this->mgrA))->toBe(1)
        ->and(app(FawranService::class)->waitingCount(staffWithRole('branch_manager', $this->w->b)))->toBe(0)
        ->and(app(FawranService::class)->waitingCount(staffWithRole('admin')))->toBe(1);
});

it('saves the settings only when they make sense', function () {
    $admin = staffWithRole('admin');
    $this->actingAs($admin);
    app(Settings::class)->set('payments.fawran.enabled', false);
    app(Settings::class)->set('payments.fawran.alias_mobile', null);
    app(Settings::class)->set('payments.fawran.iban', null);

    $page = Livewire::test(FawranTransferIndex::class)->set('tab', 'settings')->assertSee(__('fawran.settings_title'));
    $page->set('s.enabled', true)->call('saveSettings')->assertHasErrors('s.enabled'); // nowhere to send the money
    $page->set('s.alias_mobile', '1234')->call('saveSettings')->assertHasErrors('s.alias_mobile');
    $page->set('s.alias_mobile', '')->set('s.iban', 'QA00DOHB00001234567890ABCDEFG')->call('saveSettings')->assertHasErrors('s.iban');
    $page->set('s.iban', 'qa58 dohb 0000 1234 5678 90ab cdef g')->set('s.staff_alert_minutes', 60)->set('s.admin_alert_minutes', 30)
        ->call('saveSettings')->assertHasErrors('s.admin_alert_minutes');
    $page->set('s.admin_alert_minutes', 180)->set('s.min_order', '500')->set('s.max_order', '100')->call('saveSettings')->assertHasErrors('s.max_order');
    $page->set('s.max_order', '')->set('s.alias_mobile', '+974 6666 1234')->call('saveSettings')->assertHasNoErrors();

    $s = app(FawranSettings::class);
    expect($s->available())->toBeTrue()->and($s->iban())->toBe('QA58DOHB00001234567890ABCDEFG')->and($s->aliasMobile())->toBe('66661234')
        ->and($s->staffAlertMinutes())->toBe(60)->and($s->adminAlertMinutes())->toBe(180)->and($s->minOrder()?->toDecimal())->toBe('500.00');

    // A branch manager may verify but not change the settings.
    $this->actingAs($this->mgrA);
    Livewire::test(FawranTransferIndex::class)->call('saveSettings')->assertForbidden();
});

it('counts Fawran as bank money in the reports and the daily close', function () {
    app(FawranService::class)->verify($this->t, $this->mgrA, (string) $this->order->grand_total);
    $admin = staffWithRole('admin');
    $today = now('Asia/Qatar')->toDateString();

    $rec = app(ReportService::class)->run($admin, 'fawran_reconciliation', $today, $today);
    expect($rec['rows'])->toHaveCount(1)->and($rec['rows'][0]['number'])->toBe($this->order->number)->and($rec['rows'][0]['check'])->toBe('ok')
        ->and($rec['summary']['verified'])->toBe(1)->and($rec['summary']['received'])->toBe((string) $this->order->grand_total);
    $byMethod = collect(app(ReportService::class)->run($admin, 'sales_by_payment_method', $today, $today)['rows'])->keyBy('payment_method');
    expect($byMethod->has('fawran'))->toBeTrue();

    $mix = app(DailyCloseNumbers::class)->for($this->w->a->id, $today)['payment_mix'];
    expect($mix['fawran']['orders'])->toBe(1)->and($mix['cod']['orders'])->toBe(0);
    // Not cash: nothing for anyone to hand in.
    expect(CashCollection::count())->toBe(0);
});

it('has every Fawran word in English and Arabic', function () {
    $en = Arr::dot(require lang_path('en/fawran.php'));
    $ar = Arr::dot(require lang_path('ar/fawran.php'));
    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
    foreach ($ar as $key => $text) {
        expect(trim((string) $text))->not->toBe('', "ar fawran.$key is empty");
    }

    // Every literal fawran.* key the code and the views use exists in both languages.
    $used = collect(File::allFiles([app_path(), resource_path('views')]))->flatMap(function ($f) {
        preg_match_all("/__\\(\\s*'(fawran\\.[a-z0-9_.]+)'/", $f->getContents(), $m);

        return $m[1];
    })->reject(fn ($k) => str_ends_with($k, '.') || str_ends_with($k, '_'))->unique(); // keys finished at run time are checked below
    expect($used)->not->toBeEmpty();
    foreach ($used as $key) {
        foreach (['en', 'ar'] as $locale) {
            expect(Lang::has($key, $locale, false))->toBeTrue("$locale: $key");
        }
    }
    // The keys built at run time.
    $built = collect(FawranTransfer::REJECT_REASONS)->map(fn ($r) => "fawran.reason.$r")
        ->merge(collect(FawranTransfer::STATUSES)->map(fn ($s) => "fawran.status.$s"))
        ->merge(collect(['awaiting_transfer', 'awaiting_verification', 'verified', 'rejected', 'expired'])->map(fn ($s) => "fawran.state.$s"))
        ->merge(collect(array_keys(FawranSettings::KEYS))->map(fn ($k) => "fawran.$k"))
        ->merge(['fawran.alert.resolved_verified', 'fawran.alert.resolved_rejected', 'fawran.field.received_amount', 'fawran.field.reported_amount',
            'errors.fawran_report_not_allowed', 'errors.fawran_report_window_passed', 'errors.fawran_amount_short', 'errors.fawran_already_decided',
            'errors.fawran_order_closed', 'status.fawran', 'status.fawran_reported', 'status.fawran_rejected', 'notifications.order.fawran_verified.title',
            'notifications.order.fawran_rejected.body', 'ops_live.cat.fawran_transfer_waiting.label', 'ops_live.action.verify_transfer', 'daily_close.l_mix_fawran',
            'ops_board.pay.fawran', 'checkout.offline_switch.reason.transfer_awaiting_verification', 'content_admin.r_fawran_reconciliation']);
    foreach ($built as $key) {
        foreach (['en', 'ar'] as $locale) {
            expect(Lang::has($key, $locale, false))->toBeTrue("$locale: $key");
        }
    }
    // The customer hears from the brand by its name, «البحار» in Arabic.
    expect(__('notifications.order.fawran_verified.body', [], 'ar'))->toContain('البحار')
        ->and(__('notifications.order.fawran_verified.body', [], 'en'))->toContain('Al Bahar');
});

<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\BankStatement;
use App\Domain\Payments\Models\BankStatementLine;
use App\Domain\Payments\Models\FawranTransfer;
use App\Livewire\Admin\Finance\BankStatementIndex;
use App\Livewire\Admin\Finance\BankStatementShow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/FawranSupport.php';
require_once __DIR__.'/BankStatementSupport.php';

/*
 * The dashboard pages of bank statement matching (docs/api/FAWRAN.md, "Bank statement matching"): who may open them, the upload, the columns step
 * with its preview, the suggestions with High ticked, the confirmation, linking by hand, the result CSV, and every word in English and Arabic.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld([50, 50], [50, 50]);
    fawranOn();
    [$this->o1] = fawranPlace($this->w);
    [$this->o2] = fawranPlace($this->w, 2);
    $this->actingAs($this->w->customer);
    fawranReport($this->o1, ['bank_reference' => 'FT555001'])->assertOk();
    $this->t1 = fawranLatest($this->o1);
    $this->e1 = (string) $this->o1->fresh()->grand_total;
    $this->e2 = (string) $this->o2->fresh()->grand_total;
    $this->finance = staffWithRole('accountant');
    $this->csv = statementEnglish([
        ['description' => 'FAWRAN TRF FROM NOOR KUWARI', 'reference' => 'FT555001', 'credit' => $this->e1],
        ['description' => 'CASH DEPOSIT', 'reference' => 'C77', 'credit' => '77.00'],
        ['description' => 'POS PURCHASE', 'reference' => 'P1', 'debit' => '120.00'],
    ]);
});

it('opens for the people who verify transfers, and for nobody else', function () {
    $this->actingAs(staffWithRole('marketing_manager'));
    $this->get(route('admin.fawran.statements'))->assertForbidden();

    $this->actingAs(staffWithRole('branch_manager', $this->w->a));
    $this->get(route('admin.fawran.statements'))->assertOk()->assertSee(__('bank_statement.upload_title'));

    $this->actingAs($this->finance);
    $this->get(route('admin.fawran.index'))->assertOk()->assertSee(route('admin.fawran.statements'));
    $this->get(route('admin.fawran.statements'))->assertOk()->assertSee(__('bank_statement.no_history'));
});

it('uploads a statement, checks the columns with a preview, finds the matches and confirms the High ones', function () {
    $this->actingAs($this->finance);
    Livewire::test(BankStatementIndex::class)->assertSet('bank', 'Doha Bank')
        ->set('file', UploadedFile::fake()->createWithContent('December.csv', $this->csv))->call('upload')
        ->assertHasNoErrors()->assertRedirect(route('admin.fawran.statements.show', BankStatement::sole()->id));
    $s = BankStatement::sole();
    expect($s->status)->toBe('mapping')->and($s->uploaded_by)->toBe($this->finance->id);

    $page = Livewire::test(BankStatementShow::class, ['statement' => $s->id])
        ->assertSet('headerRow', 5)->assertSet('map.date', '0')->assertSet('map.credit', '5')->assertSet('map.debit', '4')
        ->assertSee('FAWRAN TRF FROM NOOR KUWARI')->assertSee(__('bank_statement.find_matches'));
    // Picking a column already used for another field takes it away from that field.
    $page->set('map.amount', '5')->assertSet('map.credit', '')->assertSet('map.amount', '5')->set('map.credit', '5')->set('map.amount', '');

    $page->call('findMatches')->assertHasNoErrors()->assertSet('tab', 'suggested')
        ->assertSee($this->o1->number)->assertSee(__('bank_statement.reasons.reference_matches'))->assertSee(__('bank_statement.confidence.high'));
    $high = BankStatementLine::where('confidence', 'high')->sole();
    $page->assertSet('selected', [$high->id]);

    // Confirming needs the box ticked.
    $page->call('askConfirm')->assertSet('showConfirm', true)->call('confirmSelected')->assertHasErrors('confirmChecked');
    $page->set('confirmChecked', true)->call('confirmSelected')->assertHasNoErrors()->assertSet('showConfirm', false)
        ->assertSet('run.confirmed', [6])->assertSet('selected', []);
    expect($this->t1->fresh()->status)->toBe('verified')->and($this->o1->fresh()->payment_status)->toBe(PS::Paid)
        ->and($s->fresh()->confirmed_count)->toBe(1);

    $page->set('tab', 'confirmed')->assertSee($this->o1->number)->assertSee($this->finance->name);
    // The columns can no longer change.
    $page->call('editColumns')->assertSet('editing', false);
    expect($s->fresh()->status)->toBe('matched');
});

it('links an unmatched credit to an order found by its number, and sets another aside', function () {
    $this->actingAs($this->finance);
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'CASH DEPOSIT', 'reference' => 'C77', 'credit' => '77.00'],
        ['description' => 'SUPPLIER REFUND', 'reference' => 'R1', 'credit' => '12.00'],
    ]));
    $a = BankStatementLine::where('line_no', 6)->sole();
    $b = BankStatementLine::where('line_no', 7)->sole();
    $page = Livewire::test(BankStatementShow::class, ['statement' => $s->id])->set('tab', 'unmatched')->assertSee('CASH DEPOSIT');

    $page->call('askLink', $a->id)->assertSet('showLink', true)->set('orderTerm', substr($this->o2->number, -5))
        ->assertSee($this->o2->number)->assertSee(__('bank_statement.order_state.waiting'))
        ->call('link', $this->o2->number)->assertSet('showLink', false);
    expect($a->fresh()->order_id)->toBe($this->o2->id)->and($a->fresh()->match_kind)->toBe('order')->and($a->fresh()->reasons)->toContain('amount_short');

    $page->call('askAside', $b->id)->assertSet('showAside', true)->set('asideNote', 'Supplier refund')->call('setAside')->assertSet('showAside', false);
    expect($b->fresh()->status)->toBe('not_customer');
    $page->set('tab', 'excluded')->assertSee('Supplier refund')->call('reopen', $b->id);
    expect($b->fresh()->status)->toBe('open');
});

it('keeps a branch manager to their own statements', function () {
    $s = statementMatched($this->finance, $this->csv);
    $this->actingAs(staffWithRole('branch_manager', $this->w->a));
    $this->get(route('admin.fawran.statements.show', $s->id))->assertNotFound();
    $this->get(route('admin.fawran.statements'))->assertOk()->assertDontSee($s->original_name);
});

it('downloads the result CSV with the UTF-8 mark and logs it', function () {
    $s = statementMatched($this->finance, $this->csv, 'Dec.csv');
    $this->actingAs($this->finance);
    Livewire::test(BankStatementShow::class, ['statement' => $s->id])->call('download')->assertFileDownloaded();
    Livewire::test(BankStatementIndex::class)->assertSee('Dec.csv')->call('download', $s->id)->assertFileDownloaded();
    expect(AuditLog::where('action', 'bank_statement.exported')->count())->toBe(2);
});

it('says everything in English and Arabic, with the same keys in both', function () {
    $en = Arr::dot(Lang::get('bank_statement', [], 'en'));
    $ar = Arr::dot(Lang::get('bank_statement', [], 'ar'));
    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
    foreach ($en as $key => $text) {
        preg_match_all('/:[a-z_]+/', (string) $text, $m);
        preg_match_all('/:[a-z_]+/', (string) $ar[$key], $n);
        expect($n[0])->toEqualCanonicalizing($m[0], "placeholders of bank_statement.$key");
    }

    $s = statementMatched($this->finance, $this->csv);
    $this->actingAs($this->finance);
    foreach (['en', 'ar'] as $locale) {
        app()->setLocale($locale);
        foreach (['suggested', 'unmatched', 'confirmed', 'excluded'] as $tab) {
            $html = Livewire::test(BankStatementShow::class, ['statement' => $s->id])->set('tab', $tab)->html();
            expect($html)->not->toContain('bank_statement.')->not->toContain('errors.');
        }
        $html = Livewire::test(BankStatementIndex::class)->html();
        expect($html)->not->toContain('bank_statement.');
    }
    expect(FawranTransfer::count())->toBe(1);
});

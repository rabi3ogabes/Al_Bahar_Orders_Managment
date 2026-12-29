<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Models\CompanyLedgerEntry;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Companies\Models\CompanyPriceRule;
use App\Domain\Companies\Models\CompanyProductPrice;
use App\Domain\Companies\Services\CompanyLedger;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Livewire\Admin\Organization\SettingsIndex;
use App\Livewire\Admin\Sales\CompanyApplicationShow;
use App\Livewire\Admin\Sales\CompanyIndex;
use App\Livewire\Admin\Sales\CompanyShow;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

require_once __DIR__.'/CompanySupport.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->w = commerceWorld();
});

function pendingApplication(object $w, bool $document = false): CompanyApplication
{
    companiesOn();
    Storage::fake('local');
    $fields = ['name_en' => 'Gulf Hospitality Supplies', 'name_ar' => 'الخليج لمستلزمات الضيافة', 'cr_number' => '778899', 'contact_name' => 'Hamad',
        'contact_phone' => '55123499', 'contact_email' => 'ops@gulf.qa', 'address_id' => $w->address->id, 'monthly_spend' => '20k_50k'];
    test()->withHeaders(['Accept' => 'application/json'])->post('/api/v1/me/company/application', $fields + ($document ? ['document' => companyPdf()] : []))->assertCreated();

    return CompanyApplication::firstOrFail();
}

it('gives admins every company right and accountants view and credit only', function () {
    $perms = fn (string $role) => Role::where('key', $role)->firstOrFail()->permissions()->pluck('key')->filter(fn ($k) => str_starts_with($k, 'companies.'))->sort()->values()->all();
    expect(Permission::where('key', 'like', 'companies.%')->pluck('key')->sort()->values()->all())->toBe(['companies.credit', 'companies.manage', 'companies.view'])
        ->and($perms('admin'))->toBe(['companies.credit', 'companies.manage', 'companies.view'])
        ->and($perms('accountant'))->toBe(['companies.credit', 'companies.view'])
        ->and($perms('marketing_manager'))->toBe([]);
});

it('shows the company pages to those who may see them and forbids the others', function () {
    $a = pendingApplication($this->w);
    $company = companyFor(User::factory()->create(), ['name_en' => 'Pearl Facilities WLL']);
    foreach ([staffWithRole('admin'), staffWithRole('accountant')] as $u) {
        $this->actingAs($u)->get(route('admin.companies.index'))->assertOk()->assertSee('Gulf Hospitality Supplies');
        $this->actingAs($u)->get(route('admin.companies.index', ['tab' => 'companies']))->assertOk()->assertSee('Pearl Facilities WLL');
        $this->actingAs($u)->get(route('admin.companies.application', $a))->assertOk()->assertSee('778899');
        foreach (['overview', 'prices', 'members', 'account'] as $tab) {
            $this->actingAs($u)->get(route('admin.companies.show', ['company' => $company, 'tab' => $tab]))->assertOk();
        }
    }
    $other = staffWithRole('marketing_manager');
    foreach ([route('admin.companies.index'), route('admin.companies.application', $a), route('admin.companies.show', $company), route('admin.companies.statement', $company)] as $url) {
        $this->actingAs($other)->get($url)->assertForbidden();
    }
});

it('lets a manager approve with terms from the dashboard, and an accountant only look', function () {
    $a = pendingApplication($this->w);
    Livewire::actingAs(staffWithRole('accountant'))->test(CompanyApplicationShow::class, ['application' => $a])->call('open', 'approve')->assertForbidden();

    Livewire::actingAs(staffWithRole('admin'))->test(CompanyApplicationShow::class, ['application' => $a])
        ->call('open', 'approve')->set('discountPercent', '60')->call('confirm')->assertHasErrors(['discountPercent'])
        ->set('discountPercent', '7.5')->set('creditLimit', '15000')->set('termsDays', '15')->set('onAccount', true)->call('confirm')
        ->assertHasNoErrors()->assertRedirect();
    $c = Company::firstOrFail();
    expect((string) $c->discount_percent)->toBe('7.50')->and((string) $c->credit_limit)->toBe('15000.00')->and($c->payment_terms_days)->toBe(15)
        ->and($c->on_account_enabled)->toBeTrue()->and($c->owner_id)->toBe($this->w->customer->id);
});

it('asks for changes and declines only with a reason', function () {
    $a = pendingApplication($this->w);
    Livewire::actingAs(staffWithRole('admin'))->test(CompanyApplicationShow::class, ['application' => $a])
        ->call('open', 'decline')->set('reason', '')->call('confirm')->assertHasErrors(['reason'])
        ->set('reason', 'The CR copy is not readable.')->call('confirm')->assertHasNoErrors();
    expect($a->fresh()->status)->toBe('declined')->and($a->fresh()->review_note)->toBe('The CR copy is not readable.');
});

it('serves the CR document only through a signed link, to staff who may see companies', function () {
    $a = pendingApplication($this->w, document: true);
    $url = URL::temporarySignedRoute('admin.companies.document', now()->addMinutes(10), ['application' => $a->id]);
    $res = $this->actingAs(staffWithRole('accountant'))->get($url)->assertOk();
    expect($res->headers->get('content-type'))->toContain('application/pdf')->and($res->headers->get('cache-control'))->toContain('no-store');
    $this->actingAs(staffWithRole('admin'))->get(route('admin.companies.document', ['application' => $a->id]))->assertForbidden(); // unsigned
    $this->actingAs(staffWithRole('marketing_manager'))->get($url)->assertForbidden();
});

it('edits terms and prices with audit, and keeps prices within the limits', function () {
    $company = companyFor($this->w->customer);
    $admin = staffWithRole('admin');
    $cat = Category::factory()->create();
    $lw = Livewire::actingAs($admin)->test(CompanyShow::class, ['company' => $company]);
    $lw->call('open', 'terms')->set('discountPercent', '12')->set('creditLimit', '8000')->set('termsDays', '7')->set('onAccount', true)->call('confirm')->assertHasNoErrors();
    expect((string) $company->fresh()->discount_percent)->toBe('12.00')->and($company->fresh()->payment_terms_days)->toBe(7)
        ->and(AuditLog::where('action', 'company.terms_updated')->exists())->toBeTrue();

    $lw->set('tab', 'prices')->call('open', 'rule')->set('ruleCategory', $cat->id)->set('rulePercent', '51')->call('confirm')->assertHasErrors(['rulePercent'])
        ->set('rulePercent', '20')->call('confirm')->assertHasNoErrors();
    expect((string) CompanyPriceRule::where('company_id', $company->id)->value('percent'))->toBe('20.00');

    $lw->call('open', 'fixed')->set('productSearch', $this->w->p1->sku)->call('pickProduct', $this->w->p1->id)->set('fixedPrice', '0')->call('confirm')->assertHasErrors(['fixedPrice'])
        ->set('fixedPrice', '880')->call('confirm')->assertHasNoErrors();
    $fixed = CompanyProductPrice::where('company_id', $company->id)->firstOrFail();
    expect((string) $fixed->price)->toBe('880.00')->and($fixed->product_variant_id)->toBeNull();
    $lw->call('removeFixed', $fixed->id)->call('removeRule', $cat->id);
    expect(CompanyProductPrice::count())->toBe(0)->and(CompanyPriceRule::count())->toBe(0)
        ->and(AuditLog::whereIn('action', ['company.price_rule_changed', 'company.fixed_price_changed'])->count())->toBe(4);

    // An accountant cannot change terms or prices.
    Livewire::actingAs(staffWithRole('accountant'))->test(CompanyShow::class, ['company' => $company])->call('open', 'terms')->assertForbidden();
});

it('lets finance record payments and adjustments, and nobody else', function () {
    $company = creditCompany($this->w->customer, '5000.00');
    CompanyLedgerEntry::create(['company_id' => $company->id, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => '700.00', 'entry_date' => now()->toDateString(), 'note' => 'Opening balance']);
    $lw = Livewire::actingAs(staffWithRole('accountant'))->test(CompanyShow::class, ['company' => $company]);
    $lw->call('open', 'payment')->set('amount', '300')->set('method', 'fawran')->set('reference', 'FWR-1001')->call('confirm')->assertHasNoErrors();
    $lw->call('open', 'payment')->set('amount', '50')->set('method', 'cash')->set('reference', 'fwr-1001')->call('confirm')->assertDispatched('toast', type: 'error');
    $lw->call('open', 'adjustment')->set('amount', '100')->set('direction', 'credit')->set('note', '')->call('confirm')->assertHasErrors(['note'])
        ->set('note', 'Damaged box, agreed credit')->call('confirm')->assertHasNoErrors();
    expect(app(CompanyLedger::class)->balance($company)->toDecimal())->toBe('300.00')
        ->and(AuditLog::where('action', 'company.payment_recorded')->count())->toBe(1)->and(AuditLog::where('action', 'company.adjustment_recorded')->count())->toBe(1);

    $lw->set('tab', 'account')->assertSee('FWR-1001')->assertSee('Damaged box');
    $pdf = $this->actingAs(staffWithRole('accountant'))->get(route('admin.companies.statement', ['company' => $company, 'month' => now()->format('Y-m'), 'lang' => 'en']))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');

    Livewire::actingAs(staffWithRole('admin'))->test(CompanyShow::class, ['company' => $company])->call('open', 'payment')->assertOk();
    Livewire::actingAs(staffWithRole('marketing_manager'))->test(CompanyShow::class, ['company' => $company])->assertForbidden();
});

it('filters companies with a payment past due', function () {
    $late = companyFor($this->w->customer, ['name_en' => 'Late Co']);
    companyFor(User::factory()->create(), ['name_en' => 'Paid Up Co']);
    CompanyLedgerEntry::create(['company_id' => $late->id, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => '50.00', 'entry_date' => now()->subDays(40)->toDateString(), 'note' => 'x']);
    Livewire::actingAs(staffWithRole('admin'))->test(CompanyIndex::class)->set('tab', 'companies')->set('filterStatus', 'overdue')
        ->assertSee('Late Co')->assertDontSee('Paid Up Co');
});

it('removes a member from the dashboard but never the owner', function () {
    $company = companyFor($this->w->customer);
    $other = User::factory()->create();
    $m = CompanyMember::create(['company_id' => $company->id, 'user_id' => $other->id, 'role' => 'buyer']);
    $owner = CompanyMember::where('user_id', $this->w->customer->id)->firstOrFail();
    Livewire::actingAs(staffWithRole('admin'))->test(CompanyShow::class, ['company' => $company])->set('tab', 'members')
        ->call('removeMember', $owner->id)->assertDispatched('toast', type: 'error')
        ->call('removeMember', $m->id)->assertDispatched('toast', type: 'success');
    expect($m->fresh()->removed_at)->not->toBeNull()->and($owner->fresh()->removed_at)->toBeNull();
});

it('keeps the company settings in their own settings tab with defaults off', function () {
    $schema = SettingsIndex::schema();
    expect(array_keys($schema['b2b']))->toBe(['b2b.enabled', 'b2b.pay_on_account.enabled', 'b2b.default_terms_days', 'b2b.max_members'])
        ->and(config('platform.b2b.enabled'))->toBeFalse()->and(config('platform.b2b.pay_on_account.enabled'))->toBeFalse()
        ->and(config('platform.b2b.default_terms_days'))->toBe(30)->and(config('platform.b2b.max_members'))->toBe(20);
    foreach (['en', 'ar'] as $l) {
        foreach (['b2b__enabled', 'b2b__pay_on_account__enabled', 'b2b__default_terms_days', 'b2b__max_members'] as $k) {
            expect(Lang::has('org_admin.setting.'.$k, $l))->toBeTrue()->and(Lang::has('org_admin.setting_hint.'.$k, $l))->toBeTrue();
        }
        expect(Lang::has('org_admin.settings_tab.b2b', $l))->toBeTrue();
    }
    $this->actingAs(staffWithRole('admin'))->get(route('admin.settings.index', ['tab' => 'b2b']))->assertOk()->assertSee(__('org_admin.setting.b2b__pay_on_account__enabled'));
});

it('has the same dashboard words in English and Arabic', function () {
    $flat = fn (string $l) => array_keys(Arr::dot(require lang_path($l.'/company_admin.php')));
    expect($flat('ar'))->toEqualCanonicalizing($flat('en'));
    $flat2 = fn (string $l) => array_keys(Arr::dot(require lang_path($l.'/companies.php')));
    expect($flat2('ar'))->toEqualCanonicalizing($flat2('en'));
});

<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Companies\Services\CompanyApplicationService;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationRules;
use App\Support\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/CompanySupport.php';

beforeEach(function () {
    $this->w = commerceWorld();
});

function applyFields(object $w, array $over = []): array
{
    return $over + ['name_en' => 'Pearl Facilities WLL', 'name_ar' => 'اللؤلؤة للمرافق', 'cr_number' => '123456', 'contact_name' => 'Noor Al-Kuwari',
        'contact_phone' => '55123456', 'contact_email' => 'Buyer@Pearl.qa', 'address_id' => $w->address->id, 'monthly_spend' => '5k_20k'];
}

it('answers feature_disabled everywhere while company accounts are switched off', function () {
    $this->getJson('/api/v1/me/company')->assertStatus(403)->assertJsonPath('code', 'feature_disabled');
    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertStatus(403)->assertJsonPath('code', 'feature_disabled');
    $this->getJson('/api/v1/me/company/members')->assertStatus(403)->assertJsonPath('code', 'feature_disabled');
    $this->getJson('/api/v1/me/company/account')->assertStatus(403)->assertJsonPath('code', 'feature_disabled');
    expect(CompanyApplication::count())->toBe(0);
});

it('takes an application with a private CR document, one open application per customer', function () {
    companiesOn();
    Storage::fake('local');
    $res = $this->withHeaders(['Accept' => 'application/json'])
        ->post('/api/v1/me/company/application', applyFields($this->w) + ['document' => companyPdf()])->assertCreated();
    $res->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.status_label', 'Under review')->assertJsonPath('data.has_document', true)
        ->assertJsonPath('data.contact_email', 'buyer@pearl.qa')->assertJsonPath('data.contact_phone', '+97455123456');
    $a = CompanyApplication::firstOrFail();
    expect($a->document_mime)->toBe('application/pdf')->and($a->document_path)->toStartWith('company-documents/'.$a->id.'/')
        ->and($a->address_snapshot['street_number'])->toBe('850');
    Storage::disk('local')->assertExists($a->document_path);
    // The document's path never leaves the server.
    expect(json_encode($res->json()))->not->toContain('company-documents');

    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertStatus(409)->assertJsonPath('code', 'company_application_open');
    expect(CompanyApplication::count())->toBe(1)
        ->and(AuditLog::where('action', 'company.application_submitted')->count())->toBe(1);

    $this->getJson('/api/v1/me/company')->assertOk()->assertJsonPath('data.application.status', 'submitted')->assertJsonPath('data.company', null);
});

it('re-encodes a picture of the CR and refuses anything that is not a picture or a PDF', function () {
    companiesOn();
    Storage::fake('local');
    $this->withHeaders(['Accept' => 'application/json'])
        ->post('/api/v1/me/company/application', applyFields($this->w) + ['document' => UploadedFile::fake()->createWithContent('cr.pdf', '<script>alert(1)</script>')])
        ->assertStatus(422)->assertJsonPath('code', 'media_invalid');
    $this->withHeaders(['Accept' => 'application/json'])
        ->post('/api/v1/me/company/application', applyFields($this->w) + ['document' => UploadedFile::fake()->image('cr.png', 800, 600)])->assertCreated();
    $a = CompanyApplication::firstOrFail();
    expect($a->document_mime)->toBe('image/jpeg')->and($a->document_path)->toEndWith('.jpg');
});

it('validates the application in plain words and only accepts the customer\'s own address', function () {
    companiesOn();
    $this->postJson('/api/v1/me/company/application', applyFields($this->w, ['contact_phone' => '1234', 'monthly_spend' => 'lots', 'cr_number' => '<b>']))
        ->assertStatus(422)->assertJsonValidationErrors(['contact_phone', 'monthly_spend', 'cr_number']);
    $other = User::factory()->create();
    $foreign = $other->addresses()->create(['recipient_name' => 'X', 'recipient_phone' => '+97455000000', 'zone_number' => '66', 'street_number' => '1', 'building_number' => '1']);
    $this->postJson('/api/v1/me/company/application', applyFields($this->w, ['address_id' => $foreign->id]))->assertStatus(422)->assertJsonPath('code', 'company_address_invalid');
});

it('lets staff approve: the company is created with the applicant as owner and admin, audited and notified', function () {
    companiesOn();
    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertCreated();
    $staff = staffWithRole('admin');
    $company = app(CompanyApplicationService::class)->approve(CompanyApplication::firstOrFail(), $staff, ['discount_percent' => '8', 'credit_limit' => '20000', 'payment_terms_days' => 15]);

    expect($company->owner_id)->toBe($this->w->customer->id)->and((string) $company->discount_percent)->toBe('8.00')->and($company->payment_terms_days)->toBe(15)
        ->and(CompanyMember::where('company_id', $company->id)->where('user_id', $this->w->customer->id)->value('role'))->toBe('admin')
        ->and(CompanyApplication::firstOrFail()->status)->toBe('approved')
        ->and(AuditLog::where('action', 'company.application_approved')->exists())->toBeTrue()
        ->and(Notification::where('user_id', $this->w->customer->id)->where('event', 'company.application_approved')->exists())->toBeTrue();

    $this->getJson('/api/v1/me/company')->assertOk()->assertJsonPath('data.company.id', $company->id)->assertJsonPath('data.company.role', 'admin')
        ->assertJsonPath('data.company.is_owner', true)->assertJsonPath('data.application.status_label', 'Approved');
    // A member cannot apply again.
    $this->postJson('/api/v1/me/company/application', applyFields($this->w, ['cr_number' => '999']))->assertStatus(409)->assertJsonPath('code', 'already_in_company');
});

it('sends an application back for changes; the customer edits it and sends it again', function () {
    companiesOn();
    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertCreated();
    $svc = app(CompanyApplicationService::class);
    $svc->requestChanges(CompanyApplication::firstOrFail(), staffWithRole('admin'), 'Please send a clear copy of the CR.');

    $this->getJson('/api/v1/me/company')->assertJsonPath('data.application.status', 'changes_requested')
        ->assertJsonPath('data.application.reason', 'Please send a clear copy of the CR.')->assertJsonPath('data.application.can_edit', true);
    expect(Notification::where('event', 'company.application_changes_requested')->value('body'))->toContain('clear copy');

    $this->postJson('/api/v1/me/company/application', applyFields($this->w, ['name_en' => 'Pearl Facilities Management WLL']))->assertCreated()
        ->assertJsonPath('data.status', 'submitted');
    expect(CompanyApplication::count())->toBe(1)->and(CompanyApplication::first()->name_en)->toBe('Pearl Facilities Management WLL');
});

it('declines with a reason the customer sees, and a declined customer may apply again later', function () {
    companiesOn();
    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertCreated();
    app(CompanyApplicationService::class)->decline(CompanyApplication::firstOrFail(), staffWithRole('admin'), 'The CR number does not match the company name.');
    $this->getJson('/api/v1/me/company')->assertJsonPath('data.application.status', 'declined')->assertJsonPath('data.application.status_label', 'Declined')
        ->assertJsonPath('data.application.reason', 'The CR number does not match the company name.');
    expect(fn () => app(CompanyApplicationService::class)->decline(CompanyApplication::firstOrFail(), staffWithRole('admin'), 'again'))
        ->toThrow(DomainException::class);
    $this->postJson('/api/v1/me/company/application', applyFields($this->w, ['cr_number' => '654321']))->assertCreated();
    expect(CompanyApplication::count())->toBe(2);
});

it('does not tell the customer when the owner switched the event off', function () {
    companiesOn();
    app(NotificationRules::class)->set('company.application_declined', false);
    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertCreated();
    app(CompanyApplicationService::class)->decline(CompanyApplication::firstOrFail(), staffWithRole('admin'), 'Not a registered company.');
    expect(Notification::where('event', 'company.application_declined')->exists())->toBeFalse();
});

it('rate limits applications', function () {
    companiesOn();
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/me/company/application', applyFields($this->w, ['contact_phone' => 'x']))->assertStatus(422);
    }
    $this->postJson('/api/v1/me/company/application', applyFields($this->w))->assertStatus(429);
    expect(Company::count())->toBe(0);
});

it('tells the store and the app whether company accounts are open, off by default', function () {
    $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.company_accounts_enabled', false);
    companiesOn();
    Cache::flush();
    $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.company_accounts_enabled', true);
});

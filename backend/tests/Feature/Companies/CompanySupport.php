<?php

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\Services\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

// Fixtures for the company-account tests (docs/api/COMPANY_ACCOUNTS.md). require_once keeps them defined once per run.

/** Switches company accounts on (and, with $onAccount, paying on account). */
function companiesOn(bool $onAccount = false): void
{
    app(Settings::class)->set('b2b.enabled', true);
    app(Settings::class)->set('b2b.pay_on_account.enabled', $onAccount);
}

/** An approved company owned by $owner (its first admin), with the given terms. */
function companyFor(User $owner, array $attrs = []): Company
{
    $company = Company::create($attrs + [
        'name_en' => 'Pearl Facilities WLL', 'name_ar' => 'اللؤلؤة للمرافق', 'cr_number' => 'CR'.random_int(100000, 999999),
        'contact_name' => 'Noor', 'contact_phone' => '+97455123456', 'contact_email' => 'buyer'.random_int(1, 99999).'@pearl.qa',
        'status' => 'active', 'owner_id' => $owner->id, 'discount_percent' => '0', 'credit_limit' => '0', 'payment_terms_days' => 30,
        'on_account_enabled' => false, 'approved_at' => now(),
    ]);
    CompanyMember::create(['company_id' => $company->id, 'user_id' => $owner->id, 'role' => 'admin', 'is_owner' => true]);

    return $company;
}

/** A company that may pay on account up to $limit. */
function creditCompany(User $owner, string $limit = '5000.00', array $attrs = []): Company
{
    return companyFor($owner, $attrs + ['on_account_enabled' => true, 'credit_limit' => $limit, 'payment_terms_days' => 30]);
}

function companyCart(object $w, int $qty = 1, ?string $variantId = null): void
{
    test()->postJson('/api/v1/cart/items', ['variant_id' => $variantId ?? $w->v1->id, 'quantity' => $qty])->assertSuccessful();
}

function companyQuote(object $w, array $extra = []): array
{
    return test()->postJson('/api/v1/checkout/quote', $extra + ['address_id' => $w->address->id, 'for_company' => true, 'payment_method' => 'cod'])->assertOk()->json('data');
}

/** Quotes and places a company order: the response. */
function companyPlace(object $w, array $extra = [])
{
    $options = $extra + ['address_id' => $w->address->id, 'for_company' => true, 'payment_method' => 'cod'];
    $quote = test()->postJson('/api/v1/checkout/quote', $options)->assertOk()->json('data');

    return test()->postJson('/api/v1/checkout/orders', $options + ['quote_hash' => $quote['quote_hash']], ['Idempotency-Key' => (string) Str::uuid()]);
}

function companyOrder($response): Order
{
    return Order::findOrFail($response->json('data.order.id'));
}

/** A one-page PDF built at run time (no binary fixture in the repository). */
function companyPdf(string $name = 'cr.pdf'): UploadedFile
{
    $body = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    return UploadedFile::fake()->createWithContent($name, $body)->mimeType('application/pdf');
}

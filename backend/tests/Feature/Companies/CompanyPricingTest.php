<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Companies\Models\CompanyPriceRule;
use App\Domain\Companies\Models\CompanyProductPrice;
use App\Domain\Companies\Services\CompanyPricing;
use App\Domain\Deals\Models\Deal;
use App\Domain\Identity\Models\User;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Settings\Services\Settings;
use App\Support\Money;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/CompanySupport.php';
require_once __DIR__.'/../Deals/DealFixtures.php';

beforeEach(function () {
    $this->w = commerceWorld();
    companiesOn();
    $this->company = companyFor($this->w->customer, ['discount_percent' => '10']);
});

it('prices a company order at the company\'s percentage, with the normal price kept for the strike-through', function () {
    companyCart($this->w, 2);
    $q = companyQuote($this->w, ['po_number' => '  PO-7781 ']);
    $line = collect($q['lines'])->first();
    expect($line['unit_price']['source'])->toBe('company')->and($line['unit_price']['regular']['amount'])->toBe('1000.00')->and($line['unit_price']['final']['amount'])->toBe('900.00');
    expect($q['totals']['subtotal']['amount'])->toBe('1800.00')
        ->and($q['company']['id'])->toBe($this->company->id)->and($q['company']['po_number'])->toBe('PO-7781')
        ->and($q['company']['savings']['amount'])->toBe('200.00');

    // The same cart, personal: normal prices, no company block.
    $personal = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'cod'])->assertOk()->json('data');
    expect($personal['totals']['subtotal']['amount'])->toBe('2000.00')->and($personal['company'])->toBeNull()
        ->and($personal['quote_hash'])->not->toBe($q['quote_hash']);
});

it('applies fixed prices first, then the nearest category percentage, then the company percentage', function () {
    $pricing = app(CompanyPricing::class);
    $root = Category::factory()->create();
    $child = Category::factory()->create(['parent_id' => $root->id, 'path' => '/'.$root->id.'/', 'depth' => 1]);
    $this->w->p1->update(['category_id' => $child->id]);
    $this->w->p2->update(['category_id' => $root->id]);
    $v1 = $this->w->v1->fresh('product');
    $v2 = $this->w->v2->fresh('product');
    $normal1 = Money::of('1000.00');
    $normal2 = Money::of('250.00');

    expect($pricing->unitPrice($this->company, $v1, $normal1)->toDecimal())->toBe('900.00');            // company 10 %

    CompanyPriceRule::create(['company_id' => $this->company->id, 'category_id' => $root->id, 'percent' => '20']);
    $pricing = new CompanyPricing;
    expect($pricing->unitPrice($this->company, $v1, $normal1)->toDecimal())->toBe('800.00')              // parent category 20 %
        ->and($pricing->unitPrice($this->company, $v2, $normal2)->toDecimal())->toBe('200.00');

    CompanyPriceRule::create(['company_id' => $this->company->id, 'category_id' => $child->id, 'percent' => '15']);
    $pricing = new CompanyPricing;
    expect($pricing->unitPrice($this->company, $v1, $normal1)->toDecimal())->toBe('850.00');            // own category 15 %

    CompanyProductPrice::create(['company_id' => $this->company->id, 'product_id' => $this->w->p1->id, 'price' => '870.00']);
    $pricing = new CompanyPricing;
    expect($pricing->unitPrice($this->company, $v1, $normal1)->toDecimal())->toBe('870.00');            // product fixed price

    CompanyProductPrice::create(['company_id' => $this->company->id, 'product_id' => $this->w->p1->id, 'product_variant_id' => $v1->id, 'price' => '860.00']);
    $pricing = new CompanyPricing;
    expect($pricing->unitPrice($this->company, $v1, $normal1)->toDecimal())->toBe('860.00');            // variant fixed price
});

it('never prices below the cost when it is known, and never more than 50 % off when it is not', function () {
    $pricing = new CompanyPricing;
    CompanyProductPrice::create(['company_id' => $this->company->id, 'product_id' => $this->w->p1->id, 'price' => '100.00']);
    $v1 = $this->w->v1->fresh('product');
    expect($pricing->unitPrice($this->company, $v1, Money::of('1000.00'))->toDecimal())->toBe('500.00');   // no cost: 50 % at most

    $this->w->p1->update(['cost_price' => '612.3401']);
    $pricing = new CompanyPricing;
    $v1 = $this->w->v1->fresh('product');
    expect($pricing->unitPrice($this->company, $v1, Money::of('1000.00'))->toDecimal())->toBe('612.35');   // the cost, rounded up

    // A fixed price above the normal price is no company price at all.
    CompanyProductPrice::where('product_id', $this->w->p1->id)->update(['price' => '1200.00']);
    $pricing = new CompanyPricing;
    expect($pricing->unitPrice($this->company, $v1, Money::of('1000.00')))->toBeNull()
        ->and(CompanyPricing::ceilMinor('612.3400'))->toBe(61234)->and(CompanyPricing::ceilMinor('0.001'))->toBe(1);
});

it('keeps the lower of a deal and the company price, never both', function () {
    makeDeal(['discount_value' => '30']);                                      // 30 % off p1: 700.00 against the company's 900.00
    companyCart($this->w, 1);
    $q = companyQuote($this->w);
    expect($q['totals']['subtotal']['amount'])->toBe('900.00')->and($q['totals']['discount']['amount'])->toBe('200.00');

    // A small deal (5 %: 950.00) loses to the company price (900.00): no deal discount.
    Deal::query()->update(['discount_value' => '5']);
    $q = companyQuote($this->w);
    expect($q['totals']['subtotal']['amount'])->toBe('900.00')->and($q['totals']['discount']['amount'])->toBe('0.00');
});

it('does not take a promotion or a coupon off company prices', function () {
    $promo = Promotion::create(['name_en' => 'Ten off', 'name_ar' => 'خصم', 'type' => 'percentage', 'value' => '10', 'scope' => 'order',
        'requires_coupon' => true, 'is_active' => true]);
    Coupon::create(['promotion_id' => $promo->id, 'code' => 'SAVE10']);
    companyCart($this->w, 1);
    $q = companyQuote($this->w, ['coupon_code' => 'SAVE10']);
    expect($q['totals']['subtotal']['amount'])->toBe('900.00')->and($q['totals']['discount']['amount'])->toBe('0.00');
    // The same coupon still works on a personal order.
    $personal = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'cod', 'coupon_code' => 'SAVE10'])->json('data');
    expect($personal['totals']['discount']['amount'])->toBe('100.00');
});

it('shows company prices for products on screen to members only', function () {
    $this->postJson('/api/v1/me/company/prices', ['variant_ids' => [$this->w->v1->id, $this->w->v2->id]])->assertOk()
        ->assertJsonPath('data.prices.0.company.amount', fn ($v) => in_array($v, ['900.00', '225.00'], true))
        ->assertJsonCount(2, 'data.prices');
    $this->actingAs(User::factory()->create(), 'sanctum');
    Sanctum::actingAs(User::factory()->create(), ['customer']);
    $this->postJson('/api/v1/me/company/prices', ['variant_ids' => [$this->w->v1->id]])->assertStatus(403)->assertJsonPath('code', 'not_company_member');
});

it('refuses for_company to someone who is not in an active company, and while the feature is off', function () {
    companyCart($this->w, 1);
    $this->company->update(['status' => 'suspended']);
    $q = companyQuote($this->w);
    expect(collect($q['errors'])->pluck('code')->all())->toContain('company_checkout_unavailable')->and($q['can_place_order'])->toBeFalse();

    $this->company->update(['status' => 'active']);
    app(Settings::class)->set('b2b.enabled', false);
    $q = companyQuote($this->w);
    expect(collect($q['errors'])->pluck('code')->all())->toContain('feature_disabled');
    // A personal order is not affected.
    $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'cod'])->assertOk()->assertJsonPath('data.can_place_order', true);
});

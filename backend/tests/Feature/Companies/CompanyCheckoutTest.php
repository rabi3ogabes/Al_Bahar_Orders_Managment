<?php

use App\Domain\Companies\Models\CompanyLedgerEntry;
use App\Domain\Companies\Services\CompanyLedger;
use App\Domain\Companies\Services\CompanyStatement;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\InvoiceService;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Settings\Services\Settings;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/CompanySupport.php';

beforeEach(function () {
    $this->w = commerceWorld();
    companiesOn(onAccount: true);
    $this->company = creditCompany($this->w->customer, '5000.00', ['discount_percent' => '10']);
});

it('places an order for the company: company prices, the company and the PO number on the order and on a new invoice', function () {
    companyCart($this->w, 1);
    $res = companyPlace($this->w, ['po_number' => 'PO-2201'])->assertCreated();
    $order = companyOrder($res);
    expect($order->company_id)->toBe($this->company->id)->and($order->po_number)->toBe('PO-2201')
        ->and($order->company_snapshot['cr_number'])->toBe($this->company->cr_number)->and((string) $order->subtotal)->toBe('900.00')
        ->and($order->items->first()->price_source)->toBe('company')->and((string) $order->items->first()->unit_price)->toBe('1000.00');
    $res->assertJsonPath('data.order.company.name', 'Pearl Facilities WLL')->assertJsonPath('data.order.po_number', 'PO-2201');

    $invoice = app(InvoiceService::class)->issue($order->fresh());
    expect($invoice->snapshot['buyer_company']['cr_number'])->toBe($this->company->cr_number)->and($invoice->snapshot['buyer_company']['po_number'])->toBe('PO-2201');
    $html = view('documents.invoice', ['invoice' => $invoice, 's' => $invoice->snapshot, 'locale' => 'en'])->render();
    expect($html)->toContain('PO-2201')->toContain($this->company->cr_number)->toContain('Pearl Facilities WLL');
});

it('pays on account: the order is confirmed unpaid, never expires, and the company owes it', function () {
    companyCart($this->w, 1);
    $q = companyQuote($this->w, ['payment_method' => 'on_account']);
    $method = collect($q['payment_methods'])->firstWhere('code', 'on_account');
    expect($method['available'])->toBeTrue()->and($method['credit']['available']['amount'])->toBe('5000.00')->and($q['can_place_order'])->toBeTrue();

    $order = companyOrder(companyPlace($this->w, ['payment_method' => 'on_account'])->assertCreated());
    $payment = Payment::where('order_id', $order->id)->firstOrFail();
    expect($order->status)->not->toBe(OrderStatus::PendingPayment)->and($order->payment_status)->toBe(PaymentStatus::Pending)
        ->and($payment->provider)->toBe('on_account')->and($payment->method)->toBe('on_account');

    $debit = CompanyLedgerEntry::where('order_id', $order->id)->firstOrFail();
    expect($debit->type)->toBe('order')->and($debit->direction)->toBe('debit')->and($debit->money()->toDecimal())->toBe((string) $order->grand_total)
        ->and($debit->due_date->toDateString())->toBe(BusinessTime::local($order->placed_at)->startOfDay()->addDays(30)->toDateString())
        ->and(app(CompanyLedger::class)->balance($this->company)->toDecimal())->toBe((string) $order->grand_total);

    $this->travel(3)->days();
    app(PaymentService::class)->expireUnpaidOrders();
    expect($order->fresh()->status)->not->toBe(OrderStatus::Cancelled)->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('refuses on account above the credit left, with the reason in plain words', function () {
    $this->company->update(['credit_limit' => '500.00']);
    companyCart($this->w, 1);
    $q = companyQuote($this->w, ['payment_method' => 'on_account']);
    $method = collect($q['payment_methods'])->firstWhere('code', 'on_account');
    expect($method['available'])->toBeFalse()->and($method['reason'])->toBe('credit_limit_reached')
        ->and(collect($q['errors'])->pluck('code')->all())->toContain('credit_limit_reached')->and($q['can_place_order'])->toBeFalse();
    expect(collect($q['errors'])->firstWhere('code', 'credit_limit_reached')['message'])->toContain('QAR 500.00');
    $this->withHeaders(['X-Locale' => 'ar'])->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'for_company' => true, 'payment_method' => 'on_account'])
        ->assertOk()->assertJsonPath('data.errors.0.message', fn ($m) => str_contains($m, 'الرصيد المتاح'));
    companyPlace($this->w, ['payment_method' => 'on_account'])->assertStatus(422);
    expect(Order::count())->toBe(0);
});

it('refuses on account while an invoice is overdue beyond the terms', function () {
    CompanyLedgerEntry::create(['company_id' => $this->company->id, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => '100.00',
        'entry_date' => now()->subDays(45)->toDateString(), 'note' => 'Opening balance']);
    companyCart($this->w, 1);
    $q = companyQuote($this->w, ['payment_method' => 'on_account']);
    expect(collect($q['payment_methods'])->firstWhere('code', 'on_account')['reason'])->toBe('account_overdue')
        ->and(collect($q['errors'])->pluck('code')->all())->toContain('account_overdue');
    // Cash on delivery stays open to the company.
    expect(companyQuote($this->w)['can_place_order'])->toBeTrue();
});

it('does not offer on account while the owner switch is off, nor for a company without credit, nor on a personal order', function () {
    companyCart($this->w, 1);
    app(Settings::class)->set('b2b.pay_on_account.enabled', false);
    $q = companyQuote($this->w, ['payment_method' => 'on_account']);
    expect(collect($q['payment_methods'])->pluck('code')->all())->not->toContain('on_account')
        ->and(collect($q['errors'])->pluck('code')->all())->toContain('payment_method_unavailable');

    app(Settings::class)->set('b2b.pay_on_account.enabled', true);
    $this->company->update(['on_account_enabled' => false]);
    expect(collect(companyQuote($this->w, ['payment_method' => 'on_account'])['payment_methods'])->firstWhere('code', 'on_account')['reason'])->toBe('not_enabled_for_company');

    $this->company->update(['on_account_enabled' => true]);
    $personal = $this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id, 'payment_method' => 'on_account'])->json('data');
    expect(collect($personal['payment_methods'])->pluck('code')->all())->not->toContain('on_account')->and($personal['can_place_order'])->toBeFalse();
});

it('checks the limit again under a lock when the order is placed', function () {
    companyCart($this->w, 1);
    $q = companyQuote($this->w, ['payment_method' => 'on_account']);
    // Between the quote and the tap on "Place order", another order used the credit.
    CompanyLedgerEntry::create(['company_id' => $this->company->id, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => '4500.00',
        'entry_date' => now()->toDateString(), 'note' => 'Other order']);
    $res = $this->postJson('/api/v1/checkout/orders', ['address_id' => $this->w->address->id, 'for_company' => true, 'payment_method' => 'on_account',
        'quote_hash' => $q['quote_hash']], ['Idempotency-Key' => (string) Str::uuid()]);
    expect($res->status())->toBeIn([409, 422])->and(json_encode($res->json()))->not->toContain('SQLSTATE');
    expect(Order::count())->toBe(0);
});

it('credits the account when an order on account is cancelled', function () {
    companyCart($this->w, 1);
    $order = companyOrder(companyPlace($this->w, ['payment_method' => 'on_account'])->assertCreated());
    app(OrderService::class)->cancelOrder($order->fresh(), staffWithRole('admin'), 'customer_request');
    $types = CompanyLedgerEntry::where('order_id', $order->id)->orderBy('created_at')->pluck('type')->all();
    expect($types)->toBe(['order', 'cancellation'])->and(app(CompanyLedger::class)->balance($this->company)->toDecimal())->toBe('0.00');
});

it('records what the company paid, settles the oldest orders first and marks them paid', function () {
    companyCart($this->w, 1);
    $first = companyOrder(companyPlace($this->w, ['payment_method' => 'on_account'])->assertCreated());
    companyCart($this->w, 1, $this->w->v2->id);
    $second = companyOrder(companyPlace($this->w, ['payment_method' => 'on_account'])->assertCreated());
    $ledger = app(CompanyLedger::class);
    $accountant = staffWithRole('accountant');

    $ledger->recordPayment($this->company, $accountant, ['amount' => (string) $first->grand_total, 'method' => 'bank_transfer', 'reference' => 'TRX-1', 'date' => now()->toDateString()]);
    expect($first->fresh()->payment_status)->toBe(PaymentStatus::Paid)->and($second->fresh()->payment_status)->toBe(PaymentStatus::Pending)
        ->and($ledger->balance($this->company)->toDecimal())->toBe((string) $second->grand_total);
    expect(fn () => $ledger->recordPayment($this->company, $accountant, ['amount' => '1.00', 'method' => 'cash', 'reference' => 'trx-1', 'date' => now()->toDateString()]))
        ->toThrow(DomainException::class);

    // A paid order is never made unpaid: cancelling it credits the account instead.
    app(OrderService::class)->cancelOrder($first->fresh(), staffWithRole('admin'), 'customer_request');
    expect($first->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($ledger->balance($this->company)->toDecimal())->toBe(Money::of((string) $second->grand_total)->minus(Money::of((string) $first->grand_total))->toDecimal());
});

it('builds the monthly statement with its opening and closing balance, and its PDF', function () {
    $mk = fn (string $date, string $dir, string $amount, string $type = 'adjustment') => CompanyLedgerEntry::create(['company_id' => $this->company->id,
        'type' => $type, 'direction' => $dir, 'amount' => $amount, 'entry_date' => $date, 'note' => 'n', 'method' => $type === 'payment' ? 'cheque' : null]);
    $mk('2026-10-20', 'debit', '1000.00');
    $mk('2026-11-02', 'debit', '250.50');
    $mk('2026-11-15', 'credit', '600.00', 'payment');
    $mk('2026-12-01', 'debit', '99.00');
    $s = app(CompanyStatement::class)->build($this->company, CompanyStatement::month('2026-11'));
    expect($s['opening']->toDecimal())->toBe('1000.00')->and($s['debits']->toDecimal())->toBe('250.50')->and($s['credits']->toDecimal())->toBe('600.00')
        ->and($s['closing']->toDecimal())->toBe('650.50')->and(count($s['lines']))->toBe(2)->and($s['lines'][1]['balance']->toDecimal())->toBe('650.50');

    $this->getJson('/api/v1/me/company/statement?month=2026-11')->assertOk()->assertJsonPath('data.opening_balance.amount', '1000.00')
        ->assertJsonPath('data.closing_balance.amount', '650.50')->assertJsonPath('data.lines.1.method_label', 'Cheque');
    $this->getJson('/api/v1/me/company/statement?month=2026-13')->assertStatus(422);
    $pdf = $this->get('/api/v1/me/company/statement/pdf?month=2026-11&lang=ar')->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf')->and(substr($pdf->getContent(), 0, 5))->toBe('%PDF-');

    $this->getJson('/api/v1/me/company/account')->assertOk()->assertJsonPath('data.balance.amount', '749.50')
        ->assertJsonPath('data.credit_limit.amount', '5000.00')->assertJsonPath('data.available.amount', '4250.50')->assertJsonPath('data.terms_days', 30);
});

it('shows the Fawran receiving details from the settings in how to pay, and nothing when Fawran is off', function () {
    $this->getJson('/api/v1/me/company/account')->assertOk()->assertJsonPath('data.how_to_pay.fawran', null)
        ->assertJsonPath('data.how_to_pay.reference', $this->company->cr_number);
    require_once __DIR__.'/../Fawran/FawranSupport.php';
    fawranOn();
    $this->getJson('/api/v1/me/company/account')->assertOk()->assertJsonPath('data.how_to_pay.fawran.account_name', 'Al Bahar Home & Living');
});

it('keeps company ledger lines append-only', function () {
    $e = CompanyLedgerEntry::create(['company_id' => $this->company->id, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => '10.00', 'entry_date' => now()->toDateString(), 'note' => 'x']);
    expect(fn () => DB::table('company_ledger_entries')->where('id', $e->id)->update(['amount' => '1.00']))->toThrow(QueryException::class);
});

it('works out overdue amounts from the due dates, oldest first', function () {
    $ledger = app(CompanyLedger::class);
    CompanyLedgerEntry::create(['company_id' => $this->company->id, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => '300.00', 'entry_date' => '2026-01-01', 'note' => 'a']);
    CompanyLedgerEntry::create(['company_id' => $this->company->id, 'type' => 'payment', 'direction' => 'credit', 'amount' => '200.00', 'entry_date' => '2026-02-01', 'method' => 'cash']);
    expect($ledger->overdue($this->company, CarbonImmutable::parse('2026-03-01'))->toDecimal())->toBe('100.00');
});

<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Branches\Models\BranchDeliveryZone;
use App\Domain\Checkout\Services\StaffOrderService;
use App\Domain\Orders\Models\Order;
use App\Domain\Partners\Services\PartnerReport;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Gateways\SadadGateway;
use App\Domain\Payments\Gateways\SadadWebhookSignature;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Services\CodSplit;
use App\Domain\Payments\Services\OfflinePaymentSwitch;
use App\Domain\Payments\Services\PaymentLinks;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Sales\OrderShow;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
 * After a card payment did not go through (docs/integrations/SADAD_AUDIT.md): the customer may pay on delivery instead, a card payment SADAD
 * confirms after that switch is `paid_after_cod` (never a second order), a payment link pays the order from any device, and SADAD's own fee
 * (`servicecharge`, status service only) replaces the dashboard estimate in reports.
 */

beforeEach(function () {
    config(['platform.payments.sadad' => array_merge(config('platform.payments.sadad'), [
        'enabled' => true, 'merchant_id' => '1234567', 'secret_key' => 'test-secret', 'website' => 'albahar.qa', 'checkout_url' => 'https://sandbox.sadad.example/webpurchase',
        'status_url' => null, 'mode' => 'sandbox',
    ])]);
    Cache::forget(SadadGateway::STATUS_API_PAUSE_KEY);
    $this->w = commerceWorld();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v1->id, 'quantity' => 1]);
    $res = quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'sadad'])->assertCreated();
    $this->order = Order::find($res->json('data.order.id'));
    $this->payment = Payment::find($res->json('data.payment.payment_id'));
});

function switchWebhook(array $data): TestResponse
{
    $data['signature'] = SadadWebhookSignature::make($data, 'test-secret');

    return test()->postJson('/webhooks/sadad', $data);
}

function cardResult(Payment $p, int $status, string $txn): array
{
    return ['websiteRefNo' => $p->id, 'transactionNumber' => $txn, 'transactionStatus' => $status, 'txnAmount' => $p->amount];
}

function switchToCash(Order $o, string $method = 'cod', ?string $key = null): TestResponse
{
    return test()->postJson('/api/v1/orders/'.$o->id.'/payment-method', ['payment_method' => $method], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

it('offers pay on delivery after a declined card and switches the order once, even on a double tap', function () {
    switchWebhook(cardResult($this->payment, 2, 'SD70000001'))->assertOk();
    expect($this->payment->fresh()->status)->toBe(PS::Failed);
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertOk()
        ->assertJsonPath('data.offline_switch.method', 'cod')->assertJsonPath('data.can_share_payment_link', true);

    $key = (string) Str::uuid();
    switchToCash($this->order, 'cod', $key)->assertOk()->assertJsonPath('data.outcome', 'switched')->assertJsonPath('data.payment_method', 'cod')
        ->assertJsonPath('data.order.status', 'confirmed')->assertJsonPath('data.order.can_pay', false);
    // The same tap again, or the other device with its own key: the same answer, nothing done twice.
    switchToCash($this->order, 'cod', $key)->assertOk()->assertJsonPath('data.outcome', 'already_switched');
    switchToCash($this->order)->assertOk()->assertJsonPath('data.outcome', 'already_switched');

    $o = $this->order->fresh();
    $offline = Payment::where('order_id', $o->id)->where('method', 'cod')->get();
    expect($o->status->value)->toBe('confirmed')->and($o->payment_method)->toBe('cod')->and($o->payment_due_at)->toBeNull()
        ->and($offline)->toHaveCount(1)->and($offline->first()->metadata['switched_from_card'])->toBeTrue()
        ->and(Order::count())->toBe(1)
        ->and(AuditLog::where('action', 'order.payment_switched')->count())->toBe(1)
        ->and(CodSplit::due($o)->toDecimal())->toBe(Money::of($o->grand_total)->toDecimal());
});

it('closes an open card attempt when switching', function () {
    switchToCash($this->order)->assertOk()->assertJsonPath('data.outcome', 'switched');
    expect($this->payment->fresh()->status)->toBe(PS::Cancelled)
        ->and(Payment::where('order_id', $this->order->id)->whereIn('status', ['pending', 'processing'])->where('method', 'sadad')->count())->toBe(0);
});

it('refuses the switch where checkout would not offer cash, with the reason in words', function () {
    BranchDeliveryZone::where('branch_id', $this->w->a->id)->update(['cod_enabled' => false]);
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertJsonPath('data.offline_switch.method', null)
        ->assertJsonPath('data.offline_switch.reason', 'not_offered_in_area');
    switchToCash($this->order)->assertStatus(409)->assertJsonPath('code', 'payment_switch_not_allowed')
        ->assertJsonPath('context.reason', 'not_offered_in_area')->assertJsonPath('message', __('checkout.offline_switch.reason.not_offered_in_area'));

    BranchDeliveryZone::where('branch_id', $this->w->a->id)->update(['cod_enabled' => true]);
    switchToCash($this->order, 'pay_at_pickup')->assertStatus(409)->assertJsonPath('context.reason', 'method_not_offered');
    $this->travelTo($this->order->payment_due_at->addMinute());
    switchToCash($this->order)->assertStatus(409)->assertJsonPath('context.reason', 'not_awaiting_payment');
    expect($this->order->fresh()->payment_method)->toBe('sadad');
});

it('asks SADAD first and does not switch when the card payment in fact went through', function () {
    app(Settings::class)->set('payments.sadad.status_url', 'https://sandbox.sadad.example/status');
    Http::fake(['sandbox.sadad.example/*' => Http::response(['transactionStatus' => 3, 'txnAmount' => $this->payment->amount, 'transactionNumber' => 'SD70000002'])]);

    switchToCash($this->order)->assertOk()->assertJsonPath('data.outcome', 'paid')->assertJsonPath('data.payment_method', 'sadad');
    expect($this->order->fresh()->payment_status->value)->toBe('paid')->and(Payment::where('order_id', $this->order->id)->where('method', 'cod')->count())->toBe(0);
});

it('paid_after_cod: a card payment after the switch makes the order paid by card, cancels the cash collection and raises a critical alert, with no second order', function () {
    switchToCash($this->order)->assertOk();
    switchWebhook(cardResult($this->payment, 3, 'SD70000003'))->assertOk()->assertJsonPath('status', 'success');

    $o = $this->order->fresh();
    $alert = PaymentAlert::where('code', 'paid_after_cod')->sole();
    expect(Order::count())->toBe(1)
        ->and($o->payment_status->value)->toBe('paid')->and($o->payment_method)->toBe('sadad')->and($o->status->value)->toBe('confirmed')
        ->and($this->payment->fresh()->status)->toBe(PS::Paid)->and($this->payment->fresh()->metadata['paid_after_cod']['action'])->toBe('marked_paid')
        ->and(Payment::where('order_id', $o->id)->where('method', 'cod')->sole()->status)->toBe(PS::Cancelled)
        ->and(CodSplit::due($o)->isPositive())->toBeFalse()
        ->and($alert->severity)->toBe('critical')->and($alert->details['action'])->toBe('marked_paid_do_not_collect_cash');

    // The same notice again changes nothing.
    switchWebhook(cardResult($this->payment, 3, 'SD70000003'))->assertOk();
    expect(PaymentAlert::where('code', 'paid_after_cod')->count())->toBe(1)->and($o->fresh()->paid_total)->toBe($this->payment->amount);
});

it('paid_after_cod: when the cash was already taken nothing on the order changes and staff are told to refund one', function () {
    switchToCash($this->order)->assertOk();
    $cash = Payment::where('order_id', $this->order->id)->where('method', 'cod')->sole();
    $cash->forceFill(['status' => PS::Paid, 'captured_amount' => $cash->amount, 'paid_at' => now()])->save();
    $this->order->forceFill(['payment_status' => PS::Paid, 'paid_total' => $cash->amount])->save();

    switchWebhook(cardResult($this->payment, 3, 'SD70000004'))->assertOk();
    $o = $this->order->fresh();
    $alert = PaymentAlert::where('code', 'paid_after_cod')->sole();
    expect($o->payment_method)->toBe('cod')->and($o->paid_total)->toBe($cash->amount)->and($cash->fresh()->status)->toBe(PS::Paid)
        ->and($this->payment->fresh()->status)->not->toBe(PS::Paid)->and($this->payment->fresh()->metadata['paid_after_cod']['action'])->toBe('review')
        ->and($alert->details['action'])->toBe('paid_twice_refund_one')->and(Order::count())->toBe(1);
});

it('paid_after_cod: a card amount that no longer matches the order is held for review', function () {
    switchToCash($this->order)->assertOk();
    switchWebhook(array_merge(cardResult($this->payment, 3, 'SD70000005'), ['txnAmount' => '1.00']))->assertOk();
    expect($this->order->fresh()->payment_method)->toBe('cod')
        ->and(PaymentAlert::where('code', 'paid_after_cod')->sole()->details['action'])->toBe('review');
});

it('shows the alert in the dashboard with the right instruction', function () {
    switchToCash($this->order)->assertOk();
    switchWebhook(cardResult($this->payment, 3, 'SD70000006'))->assertOk();
    $this->actingAs(staffWithRole('super_admin'))->get(route('admin.payment-alerts.index'))->assertOk()
        ->assertSee(__('payment_alerts.code.paid_after_cod'))->assertSee(__('payment_alerts.action_detail.paid_after_cod.marked_paid_do_not_collect_cash'));
});

it('payment link: a signed page with the order number and amount only, that opens a fresh SADAD attempt once per tap', function () {
    $link = $this->postJson('/api/v1/orders/'.$this->order->id.'/payment-link')->assertOk()->json('data');
    expect($link['url'])->toContain('/pay/'.$this->order->id)->toContain('signature=');

    auth()->forgetGuards(); // another device, not signed in
    $page = $this->get($link['url'])->assertOk()->assertSee($this->order->number)->assertSee('Pay with SADAD')
        ->assertDontSee($this->order->customer_name)->assertDontSee((string) $this->order->customer_phone)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/pay/'.$this->order->id)->assertStatus(410);
    $this->get(str_replace('signature=', 'signature=0', $link['url']))->assertStatus(410);
    $this->get($link['url'].'&lang=ar')->assertOk()->assertSee('ادفع عبر سداد');

    $nonce = (string) Str::uuid();
    $go = $this->post($link['url'], ['k' => $nonce]);
    $go->assertRedirect();
    expect($go->headers->get('Location'))->toContain('/payments/sadad/');
    $this->post($link['url'], ['k' => $nonce])->assertRedirect();
    $attempts = Payment::where('order_id', $this->order->id)->where('method', 'sadad')->orderBy('attempt')->get();
    expect($attempts)->toHaveCount(2)->and($attempts[0]->status)->toBe(PS::Cancelled)->and($attempts[1]->metadata['via'])->toBe('pay_link');

    // SADAD brings the payer back to the link's page (not the app), which then says the order is paid.
    $back = $this->get('/payments/sadad/return?ORDERID='.$attempts[1]->id)->assertOk();
    expect($back->viewData('deepLink'))->toContain('/pay/'.$this->order->id)->and($back->viewData('forceWeb'))->toBeTrue();
    switchWebhook(cardResult($attempts[1], 3, 'SD70000007'))->assertOk();
    $this->get($link['url'])->assertOk()->assertSee('This order is paid');
    expect($this->order->fresh()->payment_status->value)->toBe('paid');
});

it('payment link: none once the order is no longer waiting, and the page stops working when the payment time ends', function () {
    $url = app(PaymentLinks::class)->for($this->order)['url'];
    switchToCash($this->order)->assertOk();
    $this->postJson('/api/v1/orders/'.$this->order->id.'/payment-link')->assertStatus(409)->assertJsonPath('code', 'payment_link_not_available');
    $this->get($url)->assertOk()->assertSee('This payment link is no longer active');
    $this->post($url, ['k' => (string) Str::uuid()])->assertRedirect();
    expect(Payment::where('order_id', $this->order->id)->where('method', 'sadad')->count())->toBe(1);

    $this->travelTo($this->order->fresh()->confirmed_at->addDays(2));
    $this->get($url)->assertStatus(410);
});

it('payment link: staff can make one from the order page, audited; staff-placed orders send the same page', function () {
    $admin = staffWithRole('super_admin');
    $this->actingAs($admin);
    $this->order->forceFill(['placed_by_staff_id' => $admin->id])->save(); // a staff-placed order: the order page and the "send link" use the same page
    Livewire::test(OrderShow::class, ['order' => $this->order])->assertSee(__('sales_admin.pay_link_make'))
        ->call('makePayLink')->assertSet('payLink', fn ($v) => is_string($v) && str_contains($v, '/pay/'.$this->order->id))
        ->assertSee(__('sales_admin.pay_link_copy'));
    expect(AuditLog::where('action', 'order.payment_link_created')->count())->toBe(1)
        ->and(app(StaffOrderService::class)->paymentLink($admin, $this->order))->toContain('/pay/'.$this->order->id);
});

it('saves SADAD\'s own fee from its status service and uses it in the partner report instead of the estimate', function () {
    app(Settings::class)->set('payments.sadad.fee_percent', '2');
    switchWebhook(cardResult($this->payment, 3, 'SD70000008'))->assertOk(); // confirmed by the webhook: no fee in it
    app(Settings::class)->set('payments.sadad.status_url', 'https://sandbox.sadad.example/status');

    $report = fn () => collect(app(PartnerReport::class)->day(BusinessTime::now()->toDateString())['orders'])->firstWhere('id', $this->order->id);
    expect($report()['sadad']['fee_source'])->toBe('estimate')
        ->and($report()['sadad']['fee'])->toBe(Money::of($this->payment->amount)->percent('2')->toDecimal());

    Http::fake(['sandbox.sadad.example/*' => Http::response(['transactionStatus' => 3, 'txnAmount' => $this->payment->amount, 'transactionNumber' => 'SD70000008', 'servicecharge' => '3.25'])]);
    $this->travel(10)->minutes();
    expect(app(PaymentService::class)->collectProviderFees())->toBe(1)
        ->and($this->payment->fresh()->metadata['provider_fee']['amount'])->toBe('3.25')
        ->and($report()['sadad']['fee'])->toBe('3.25')->and($report()['sadad']['fee_source'])->toBe('sadad')
        ->and(app(PaymentService::class)->collectProviderFees())->toBe(0); // asked once
    Http::assertSentCount(1);
});

it('reads servicecharge only as a plain amount', function () {
    expect(SadadGateway::serviceCharge(['servicecharge' => '1.5']))->toBe('1.50')
        ->and(SadadGateway::serviceCharge(['serviceCharge' => 2]))->toBe('2.00')
        ->and(SadadGateway::serviceCharge(['servicecharge' => '-1']))->toBeNull()
        ->and(SadadGateway::serviceCharge(['servicecharge' => 'abc']))->toBeNull()
        ->and(SadadGateway::serviceCharge([]))->toBeNull()
        ->and(PartnerReport::reportedFee(['provider_fee' => ['amount' => '0.75']]))->toBe('0.75')
        ->and(PartnerReport::reportedFee([]))->toBeNull();
});

it('offers payment at the showroom for a pickup order only where the showroom takes payment', function () {
    $this->order->forceFill(['fulfillment_type' => 'pickup'])->save();
    $this->w->a->forceFill(['pay_at_pickup_enabled' => false])->save();
    expect(app(OfflinePaymentSwitch::class)->option($this->order->fresh())['reason'])->toBe('not_offered_at_branch');
    $this->w->a->forceFill(['pay_at_pickup_enabled' => true])->save();
    expect(app(OfflinePaymentSwitch::class)->option($this->order->fresh())['method'])->toBe('pay_at_pickup');
});

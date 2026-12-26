<?php

use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\SadadAmount;
use App\Domain\Payments\Gateways\SadadChecksum;
use App\Domain\Payments\Gateways\SadadConfig;
use App\Domain\Payments\Gateways\SadadGateway;
use App\Domain\Payments\Gateways\SadadWebhookSignature;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Finance\PaymentAlertIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
 * The SADAD rules (docs/integrations/SADAD.md): no customer charged without an order or a staff alert, one payment = one order, nothing is
 * "paid" without SADAD's own signed word, and no wrong amount goes through unnoticed. SADAD's server webhook always gets 200 {"status":"success"}.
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

/** SADAD's server webhook: JSON, sha256(secret + values sorted by key). */
function sadadWebhook(array $data, string $secret = 'test-secret'): TestResponse
{
    $data['signature'] = SadadWebhookSignature::make($data, $secret);

    return test()->postJson('/webhooks/sadad', $data);
}

/** The customer's browser coming back to CALLBACK_URL with SADAD's signed form. */
function sadadBrowserReturn(array $data): TestResponse
{
    $data['checksumhash'] = SadadChecksum::generate(json_encode(['postData' => $data, 'secretKey' => urlencode('test-secret')]), urlencode('test-secret').'1234567');

    return test()->post('/payments/sadad/return', $data);
}

function paidWebhook(Payment $p, string $txn, array $extra = []): array
{
    return array_merge(['websiteRefNo' => $p->id, 'transactionNumber' => $txn, 'transactionStatus' => 3, 'txnAmount' => $p->amount], $extra);
}

it('pays from SADAD\'s webhook format (status 3) and always answers {"status":"success"}', function () {
    sadadWebhook(paidWebhook($this->payment, 'SD10000001'))->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('outcome', 'paid');

    expect($this->payment->fresh()->status->value)->toBe('paid')->and($this->payment->fresh()->provider_reference)->toBe('SD10000001')
        ->and($this->order->fresh()->status->value)->toBe('confirmed')->and($this->order->fresh()->payment_status->value)->toBe('paid');
});

it('ignores a forged webhook: still 200 success, nothing changes, one deduplicated record for staff', function () {
    $forged = paidWebhook($this->payment, 'SD10000002') + ['signature' => str_repeat('a', 64)];
    $this->postJson('/webhooks/sadad', $forged)->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('outcome', 'invalid_signature');
    $this->postJson('/webhooks/sadad', $forged)->assertOk()->assertJsonPath('outcome', 'invalid_signature');
    sadadWebhook(paidWebhook($this->payment, 'SD10000003'), 'a-wrong-secret-key')->assertOk()->assertJsonPath('outcome', 'invalid_signature');

    expect($this->payment->fresh()->status->value)->toBe('pending')->and($this->order->fresh()->status->value)->toBe('pending_payment');
    $alert = PaymentAlert::where('code', 'invalid_checksum')->sole();
    expect($alert->severity)->toBe('info')->and($alert->occurrences)->toBe(3)
        ->and(json_encode(PaymentWebhookEvent::where('signature_valid', false)->pluck('payload')))->not->toContain(str_repeat('a', 64));
});

it('turns the same webhook three times into one payment, and a verified browser return plus the webhook into one too', function () {
    foreach ([1, 2, 3] as $i) {
        sadadWebhook(paidWebhook($this->payment, 'SD10000004'))->assertOk()->assertJsonPath('status', 'success');
    }
    sadadBrowserReturn(['ORDERID' => $this->payment->id, 'RESPCODE' => '1', 'TXNAMOUNT' => $this->payment->amount, 'transaction_number' => 'SD10000004'])->assertOk();

    expect($this->order->fresh()->paid_total)->toBe($this->payment->amount)->and(Payment::where('order_id', $this->order->id)->where('status', 'paid')->count())->toBe(1)
        ->and(PaymentAlert::where('severity', 'critical')->count())->toBe(0);
});

it('pays from a verified browser return even before the webhook arrives', function () {
    sadadBrowserReturn(['ORDERID' => $this->payment->id, 'RESPCODE' => '1', 'TXNAMOUNT' => $this->payment->amount, 'transaction_number' => 'SD10000005'])
        ->assertOk()->assertSee('sadad\\/'.$this->payment->id.'\\/status', false); // the waiting page asks a signed status link
    expect($this->payment->fresh()->status->value)->toBe('paid');

    sadadWebhook(paidWebhook($this->payment, 'SD10000005'))->assertOk()->assertJsonPath('outcome', 'already_paid');
    expect($this->order->fresh()->paid_total)->toBe($this->payment->amount);
});

it('never trusts an unsigned browser "paid": the payment stays open, the order is kept past its window and finance is alerted', function () {
    $this->post('/payments/sadad/return', ['ORDERID' => $this->payment->id, 'RESPCODE' => '1', 'TXNAMOUNT' => $this->payment->amount])->assertOk();
    expect($this->payment->fresh()->status->value)->toBe('pending')->and($this->payment->fresh()->metadata['browser_signal']['status'])->toBe('paid');
    $this->getJson('/api/v1/payments/'.$this->payment->id)->assertJsonPath('data.confirming', true);

    $this->travel(31)->minutes();
    expect(app(PaymentService::class)->expireUnpaidOrders())->toBe(0);
    expect($this->order->fresh()->status->value)->toBe('pending_payment')
        ->and(PaymentAlert::where('code', 'browser_paid_unconfirmed')->sole()->severity)->toBe('critical');
});

it('tells the customer why a payment failed, then accepts another card under the same reference', function () {
    sadadWebhook(['websiteRefNo' => $this->payment->id, 'transactionNumber' => 'SD20000001', 'transactionStatus' => 2, 'txnAmount' => $this->payment->amount, 'message' => 'Insufficient funds'])
        ->assertOk()->assertJsonPath('outcome', 'failed');
    $this->getJson('/api/v1/payments/'.$this->payment->id)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_code', 'bank_declined')
        ->assertJsonPath('data.failure_reason', __('checkout.payment_declined_reason', ['reason' => 'Insufficient funds']));

    // SADAD lets the customer try another card on the same page: a success with a new transaction number reopens and pays the attempt.
    sadadWebhook(paidWebhook($this->payment, 'SD20000002'))->assertOk()->assertJsonPath('outcome', 'paid');
    expect($this->payment->fresh()->status->value)->toBe('paid')->and($this->payment->fresh()->metadata['reopened']['from'])->toBe('failed')
        ->and($this->order->fresh()->status->value)->toBe('confirmed');

    // The 25-minute-late decline of the first card changes nothing.
    sadadWebhook(['websiteRefNo' => $this->payment->id, 'transactionNumber' => 'SD20000001', 'transactionStatus' => 2, 'txnAmount' => $this->payment->amount, 'message' => 'Insufficient funds'])
        ->assertOk()->assertJsonPath('outcome', 'duplicate');
    expect($this->payment->fresh()->status->value)->toBe('paid');
});

it('shows a cancellation by the customer as such, not as a bank decline', function () {
    sadadWebhook(['websiteRefNo' => $this->payment->id, 'transactionNumber' => 'SD20000003', 'transactionStatus' => 'cancelled transaction', 'txnAmount' => $this->payment->amount])->assertOk();
    $this->getJson('/api/v1/payments/'.$this->payment->id)->assertJsonPath('data.failure_code', 'cancelled_by_customer')
        ->assertJsonPath('data.failure_reason', __('checkout.payment_cancelled_by_customer'));
});

it('pays an attempt a retry replaced when its late success arrives, and cancels the newer open attempt', function () {
    sadadWebhook(['websiteRefNo' => $this->payment->id, 'transactionNumber' => 'SD30000001', 'transactionStatus' => 2, 'txnAmount' => $this->payment->amount])->assertOk();
    $retry = Payment::find($this->postJson('/api/v1/orders/'.$this->order->id.'/payments', [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.payment_id'));

    sadadWebhook(paidWebhook($this->payment, 'SD30000002'))->assertOk()->assertJsonPath('outcome', 'paid');
    expect($this->payment->fresh()->status->value)->toBe('paid')->and($retry->fresh()->status->value)->toBe('cancelled')
        ->and($this->order->fresh()->paid_total)->toBe($this->payment->amount);
});

it('raises a critical alert for a second charge instead of recording it silently', function () {
    sadadWebhook(paidWebhook($this->payment, 'SD40000001'))->assertOk();
    sadadWebhook(paidWebhook($this->payment, 'SD40000002'))->assertOk()->assertJsonPath('outcome', 'duplicate_charge');

    expect($this->order->fresh()->paid_total)->toBe($this->payment->amount)
        ->and(PaymentAlert::where('code', 'duplicate_charge')->sole()->severity)->toBe('critical');
});

it('holds a wrong amount for review, and pays an amount SADAD did not send with a warning', function () {
    sadadWebhook(paidWebhook($this->payment, 'SD50000001', ['txnAmount' => '1.00']))->assertOk()->assertJsonPath('outcome', 'amount_mismatch');
    expect($this->payment->fresh()->status->value)->toBe('processing')->and($this->order->fresh()->status->value)->toBe('pending_payment')
        ->and(PaymentAlert::where('code', 'amount_mismatch')->sole()->severity)->toBe('critical');

    $other = $this->payment->replicate(['provider_reference', 'idempotency_key']);
    $other->forceFill(['status' => 'pending', 'metadata' => []])->save();
    $p = $other->fresh();
    $data = ['websiteRefNo' => $p->id, 'transactionNumber' => 'SD50000002', 'transactionStatus' => 3];
    sadadWebhook($data)->assertOk();
    expect(PaymentAlert::where('code', 'amount_unverifiable')->sole()->severity)->toBe('warning');
});

it('reads SADAD amounts in riyals or dirhams, with commas, and says when it cannot', function () {
    foreach (['198', '198.0', '198.00', 198, 198.0, '198.004', 'QAR 198.00', '19800'] as $v) {
        expect(SadadAmount::compare('198.00', $v))->toBe(SadadAmount::MATCH);
    }
    expect(SadadAmount::compare('1093.00', '1,093.00'))->toBe(SadadAmount::MATCH)
        ->and(SadadAmount::compare('198.00', '197.99'))->toBe(SadadAmount::MISMATCH)
        ->and(SadadAmount::compare('198.00', '19700'))->toBe(SadadAmount::MISMATCH)
        ->and(SadadAmount::compare('198.00', null))->toBe(SadadAmount::UNVERIFIABLE)
        ->and(SadadAmount::compare('198.00', 'abc'))->toBe(SadadAmount::UNVERIFIABLE)
        ->and(SadadAmount::normalized('198.00', '19800'))->toBe('198.00');
});

it('matches the SDK\'s dummy reference by amount only when one customer could be meant', function () {
    sadadWebhook(paidWebhook($this->payment, 'SD60000001', ['websiteRefNo' => SadadGateway::DUMMY_REFERENCE]))->assertOk()->assertJsonPath('outcome', 'paid');
    expect($this->payment->fresh()->status->value)->toBe('paid');
});

it('does not guess between two customers: a dummy reference with the same amount for both raises "charged, no order"', function () {
    $other = $this->payment->replicate(['provider_reference', 'idempotency_key']);
    $other->forceFill(['user_id' => User::factory()->create()->id, 'status' => 'pending', 'metadata' => []])->save();

    sadadWebhook(paidWebhook($this->payment, 'SD60000002', ['websiteRefNo' => SadadGateway::DUMMY_REFERENCE]))->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('outcome', 'unmatched');
    expect($this->payment->fresh()->status->value)->toBe('pending')->and($other->fresh()->status->value)->toBe('pending')
        ->and(PaymentAlert::where('code', 'charged_no_order')->sole()->provider_reference)->toBe('SD60000002');
});

it('raises "charged, no order" for a success with a reference we never issued', function () {
    sadadWebhook(['websiteRefNo' => (string) Str::uuid(), 'transactionNumber' => 'SD70000001', 'transactionStatus' => 3, 'txnAmount' => '4321.00'])
        ->assertOk()->assertJsonPath('outcome', 'unmatched');
    expect(PaymentAlert::where('code', 'charged_no_order')->sole()->severity)->toBe('critical');
});

it('never resurrects an order that expired: a late capture is flagged for a refund or re-creation', function () {
    $this->travel(31)->minutes();
    app(PaymentService::class)->expireUnpaidOrders();
    sadadWebhook(paidWebhook($this->payment, 'SD80000001'))->assertOk()->assertJsonPath('outcome', 'late_capture_review');

    expect($this->order->fresh()->status->value)->toBe('cancelled')->and($this->payment->fresh()->metadata)->toHaveKey('late_capture')
        ->and(PaymentAlert::where('code', 'charged_no_order')->sole()->payment_id)->toBe($this->payment->id);
});

it('finishes a verified webhook copy that failed half-way on the next reconciliation', function () {
    $payload = paidWebhook($this->payment, 'SD90000001') + ['_source' => 'webhook'];
    PaymentWebhookEvent::create(['provider' => 'sadad', 'provider_event_id' => 'SD90000001:paid', 'payload_hash' => hash('sha256', 'x'), 'payload' => $payload,
        'signature_valid' => true, 'status' => 'failed', 'attempts' => 1, 'ip' => '127.0.0.1']);
    $this->travel(3)->minutes();

    expect(app(PaymentService::class)->retryStoredEvents())->toBe(1)->and($this->payment->fresh()->status->value)->toBe('paid')
        ->and(PaymentWebhookEvent::where('provider_event_id', 'SD90000001:paid')->sole()->status)->toBe('processed');
});

it('still answers SADAD with success when our own code fails, and tells staff', function () {
    $this->mock(PaymentService::class)->shouldReceive('handleCallback')->andThrow(new RuntimeException('boom'));
    sadadWebhook(paidWebhook($this->payment, 'SD91000001'))->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('outcome', 'error');
    expect(PaymentAlert::where('code', 'processing_error')->count())->toBe(1);
});

it('pauses SADAD\'s status service for 30 minutes after it fails, with a timeout and the raw token', function () {
    app(Settings::class)->set('payments.sadad.status_url', 'https://sandbox.sadad.example/status');
    app(Settings::class)->set('payments.sadad.api_token', 'raw-token-'.str_repeat('7', 12), secret: true);
    Http::fake(['sandbox.sadad.example/*' => Http::sequence()->push('Service Unavailable', 503)
        ->push(['transactionStatus' => 3, 'txnAmount' => $this->payment->amount, 'transactionNumber' => 'SD92000001'])]);

    expect(app(SadadGateway::class)->fetchStatus($this->payment))->toBeNull()->and(SadadGateway::statusApiPaused())->toBeTrue()
        ->and(app(SadadGateway::class)->fetchStatus($this->payment))->toBeNull();
    Http::assertSentCount(1);
    expect(PaymentAlert::where('code', 'status_api_down')->sole()->severity)->toBe('warning');

    Cache::forget(SadadGateway::STATUS_API_PAUSE_KEY);
    expect(app(SadadGateway::class)->fetchStatus($this->payment)->status)->toBe('paid');
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'raw-token-'.str_repeat('7', 12)));
});

it('uses the SADAD settings saved in the dashboard, and the sandbox key in sandbox mode', function () {
    config(['platform.payments.sadad' => array_merge(config('platform.payments.sadad'), ['enabled' => false, 'secret_key' => null])]);
    expect(app(SadadConfig::class)->usable())->toBeFalse();

    $settings = app(Settings::class);
    $settings->set('payments.sadad.enabled', true);
    $settings->set('payments.sadad.mode', 'sandbox');
    $settings->set('payments.sadad.secret_key', 'live-key-'.str_repeat('1', 10), secret: true);
    $settings->set('payments.sadad.secret_key_sandbox', 'sandbox-key-'.str_repeat('2', 10), secret: true);
    expect(app(SadadConfig::class)->usable())->toBeTrue()->and(app(SadadConfig::class)->secretKey())->toBe('sandbox-key-'.str_repeat('2', 10));

    sadadWebhook(paidWebhook($this->payment, 'SD93000001'), 'live-key-'.str_repeat('1', 10))->assertOk()->assertJsonPath('outcome', 'invalid_signature');
    sadadWebhook(paidWebhook($this->payment, 'SD93000001'), 'sandbox-key-'.str_repeat('2', 10))->assertOk()->assertJsonPath('outcome', 'paid');

    $settings->set('payments.sadad.mode', 'live');
    expect(app(SadadConfig::class)->secretKey())->toBe('live-key-'.str_repeat('1', 10));
});

it('offers SADAD at checkout only when it is switched on and can sign a payment', function () {
    $sadadOffer = function () {
        $this->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v2->id, 'quantity' => 1])->assertCreated();

        return collect($this->postJson('/api/v1/checkout/quote', ['address_id' => $this->w->address->id])->assertOk()->json('data.payment_methods'))->firstWhere('code', 'sadad');
    };
    config(['platform.payments.sadad' => array_merge(config('platform.payments.sadad'), ['secret_key' => null])]); // switched on, no key: cannot sign
    expect($sadadOffer())->toMatchArray(['available' => false, 'reason' => 'temporarily_unavailable']);

    app(Settings::class)->set('payments.sadad.secret_key', 'dash-key-'.str_repeat('3', 10), secret: true); // the key saved in the dashboard
    expect($sadadOffer())->toMatchArray(['available' => true]);
});

it('lists payment alerts for finance, critical first, and lets an override holder resolve one with a note', function () {
    sadadWebhook(['websiteRefNo' => (string) Str::uuid(), 'transactionNumber' => 'SD94000001', 'transactionStatus' => 3, 'txnAmount' => '50.00'])->assertOk();
    $this->postJson('/webhooks/sadad', paidWebhook($this->payment, 'SD94000002') + ['signature' => 'x'])->assertOk();
    $admin = staffWithRole('admin');

    Livewire::actingAs($admin)->test(PaymentAlertIndex::class)
        ->assertSee(__('payment_alerts.code.charged_no_order'))->assertSee(__('payment_alerts.code.invalid_checksum'))
        ->call('askResolve', PaymentAlert::where('code', 'charged_no_order')->sole()->id)->set('note', 'Refunded in SADAD, ref 555')->call('resolve')->assertHasNoErrors();

    $alert = PaymentAlert::where('code', 'charged_no_order')->sole();
    expect($alert->resolved_at)->not->toBeNull()->and($alert->resolution)->toBe('Refunded in SADAD, ref 555')->and($alert->resolved_by)->toBe($admin->id);
    $this->actingAs($admin)->get(route('admin.payment-alerts.index'))->assertOk();
});

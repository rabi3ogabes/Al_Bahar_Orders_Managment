<?php

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Settings\Services\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

// Fixtures for the Fawran tests (docs/api/FAWRAN.md). require_once keeps them defined once per run.

/** Switches Fawran on with an account name, a Fawran mobile and an IBAN (a valid Qatar test IBAN), with the settings given on top. */
function fawranOn(array $settings = []): void
{
    $s = app(Settings::class);
    // The settings given win over the defaults ('iban' => null leaves no IBAN).
    foreach ($settings + ['enabled' => true, 'account_name' => 'Al Bahar Home & Living', 'alias_mobile' => '55551234', 'iban' => 'QA58DOHB00001234567890ABCDEFG',
        'bank_name' => 'Doha Bank'] as $key => $value) {
        $s->set('payments.fawran.'.$key, $value);
    }
}

/** Puts $qty of the first product in the cart and places a Fawran order: [order, response]. */
function fawranPlace(object $w, int $qty = 1): array
{
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => $qty])->assertSuccessful();
    $res = quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'fawran'])->assertCreated();

    return [Order::findOrFail($res->json('data.order.id')), $res];
}

/** The report a customer sends from the app: the order's whole amount, the last 4 digits of their mobile and a screenshot (unless $receipt is false). */
function fawranReport(Order $order, array $fields = [], bool $receipt = true): TestResponse
{
    $data = $fields + ['sender_name' => 'Noor Al-Kuwari', 'sender_account_hint' => '4321', 'sender_bank' => 'QNB', 'bank_reference' => 'FWR'.random_int(100000, 999999),
        'reported_amount' => (string) $order->fresh()->grand_total, 'sent_at' => now()->subMinutes(2)->toIso8601String()];
    if ($receipt && ! array_key_exists('receipt', $fields)) {
        $data['receipt'] = UploadedFile::fake()->image('transfer.jpg', 600, 1200);
    }

    return test()->withHeaders(['Accept' => 'application/json'])->post('/api/v1/orders/'.$order->id.'/fawran-transfer', array_filter($data, fn ($v) => $v !== null));
}

function fawranLatest(Order $order): FawranTransfer
{
    return FawranTransfer::where('order_id', $order->id)->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
}

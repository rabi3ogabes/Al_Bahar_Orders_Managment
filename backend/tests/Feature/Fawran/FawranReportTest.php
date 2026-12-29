<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settings\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/FawranSupport.php';

/*
 * The customer reports the transfer they sent (POST orders/{id}/fawran-transfer, docs/api/FAWRAN.md): checked, kept as plain text, the receipt
 * cleaned and kept private; the order then waits for a person and is never cancelled by the clock.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld();
    fawranOn();
    [$this->order] = fawranPlace($this->w);
});

it('records the report: the payment awaits verification and the stock is held with no end', function () {
    $res = fawranReport($this->order, ['bank_reference' => 'ft-2026-000123', 'sent_at' => '2026-12-29T09:15:00+03:00'])->assertOk()
        ->assertJsonPath('data.fawran.state', 'awaiting_verification')->assertJsonPath('data.fawran.can_report', false)
        ->assertJsonPath('data.fawran.report_due_at', null)->assertJsonPath('data.fawran.last_report.status', 'submitted')
        ->assertJsonPath('data.fawran.last_report.reported_amount.amount', (string) $this->order->grand_total)
        ->assertJsonPath('data.fawran.last_report.sender_name', 'Noor Al-Kuwari')->assertJsonPath('data.fawran.last_report.sender_account_hint', '4321')
        ->assertJsonPath('data.fawran.last_report.sender_bank', 'QNB')->assertJsonPath('data.fawran.last_report.bank_reference', 'FT-2026-000123')
        ->assertJsonPath('data.fawran.last_report.has_receipt', true)
        ->assertJsonPath('data.fawran.can_switch_to', [])->assertJsonPath('data.payment_status', 'processing')->assertJsonPath('data.can_pay', false);
    expect($res->json('data.fawran.server_now'))->not->toBeNull()
        ->and(CarbonImmutable::parse($res->json('data.fawran.last_report.sent_at'))->utc()->toIso8601String())->toBe('2026-12-29T06:15:00+00:00');
    // Exactly what the order page answers.
    $page = $this->getJson('/api/v1/orders/'.$this->order->id)->assertOk()->json();
    expect(array_keys($res->json()))->toBe(array_keys($page))->and(array_keys($res->json('data')))->toBe(array_keys($page['data']));

    $t = fawranLatest($this->order);
    $payment = Payment::find($t->payment_id);
    expect($t->status)->toBe('submitted')->and($t->bank_reference)->toBe('FT-2026-000123')->and($t->sender_account_hint)->toBe('4321')
        ->and($t->sent_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-29 06:15')
        ->and($t->expected_amount)->toBe((string) $this->order->grand_total)->and($t->branch_id)->toBe($this->w->a->id)
        ->and($payment->status)->toBe(PS::Processing)->and($this->order->fresh()->payment_status)->toBe(PS::Processing)
        ->and($this->order->fresh()->status->value)->toBe('pending_payment');
    expect(StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $this->order->items()->pluck('id'))->value('expires_at'))->toBeNull();
    expect(AuditLog::where('action', 'payment.fawran_reported')->exists())->toBeTrue();

    // The receipt is on the private disk; its path never appears in an answer.
    expect($t->receipt_disk)->toBe('local')->and(Storage::disk('local')->exists($t->receipt_path))->toBeTrue()
        ->and($res->getContent())->not->toContain('fawran-receipts')->and(json_encode($t->toArray()))->not->toContain('fawran-receipts');

    // While it waits: no second report (not even the same one again), no switch to cash.
    fawranReport($this->order, ['bank_reference' => 'ft-2026-000123'])->assertStatus(409)->assertJsonPath('code', 'fawran_report_not_allowed');
    $this->postJson('/api/v1/orders/'.$this->order->id.'/payment-method', ['payment_method' => 'cod'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('code', 'payment_switch_not_allowed');
    expect(FawranTransfer::where('order_id', $this->order->id)->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('fawran-receipts/'.$this->order->id))->toHaveCount(1);
});

it('checks every field of the report', function (array $fields, string $error) {
    fawranReport($this->order, $fields)->assertStatus(422)->assertJsonValidationErrors($error);
    expect(FawranTransfer::count())->toBe(0);
})->with([
    'no name' => [['sender_name' => ''], 'sender_name'],
    'a one-letter name' => [['sender_name' => 'N'], 'sender_name'],
    'three digits' => [['sender_account_hint' => '123'], 'sender_account_hint'],
    'a whole number instead of the last 4 digits' => [['sender_account_hint' => '55551234'], 'sender_account_hint'],
    'no amount' => [['reported_amount' => ''], 'reported_amount'],
    'a zero amount' => [['reported_amount' => '0.00'], 'reported_amount'],
    'three decimals' => [['reported_amount' => '10.005'], 'reported_amount'],
    'markup in the reference' => [['bank_reference' => '<b>1</b>'], 'bank_reference'],
    'a reference too long' => [['bank_reference' => str_repeat('A', 65)], 'bank_reference'],
    'sent tomorrow' => [['sent_at' => '2099-01-01T10:00:00+03:00'], 'sent_at'],
]);

it('accepts a phone clock a little fast, not more', function () {
    fawranReport($this->order, ['sent_at' => now()->addMinutes(5)->setTimezone('Asia/Qatar')->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('sent_at');
    fawranReport($this->order, ['sent_at' => now()->addMinute()->setTimezone('Asia/Qatar')->toIso8601String()])->assertOk();
});

it('requires the receipt unless the owner made it optional, and accepts only pictures', function () {
    fawranReport($this->order, [], receipt: false)->assertStatus(422)->assertJsonValidationErrors('receipt');
    fawranReport($this->order, ['receipt' => UploadedFile::fake()->create('statement.pdf', 20, 'application/pdf')], receipt: false)
        ->assertStatus(422)->assertJsonValidationErrors('receipt');
    fawranReport($this->order, ['receipt' => UploadedFile::fake()->image('huge.jpg')->size(9000)], receipt: false)
        ->assertStatus(422)->assertJsonValidationErrors('receipt');

    app(Settings::class)->set('payments.fawran.require_receipt', false);
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertJsonPath('data.fawran.require_receipt', false);
    fawranReport($this->order, [], receipt: false)->assertOk()->assertJsonPath('data.fawran.state', 'awaiting_verification')
        ->assertJsonPath('data.fawran.last_report.has_receipt', false);
    expect(fawranLatest($this->order)->hasReceipt())->toBeFalse();
});

it('keeps what the customer typed as plain text and reads Arabic digits', function () {
    $amount = strtr((string) $this->order->grand_total, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
    fawranReport($this->order, ['sender_name' => "<b>Noor</b>\u{202E} Al  Kuwari<script></script>", 'sender_account_hint' => '٤٣٢١',
        'sender_bank' => "<i>QNB</i>\n", 'reported_amount' => $amount])->assertOk();
    $t = fawranLatest($this->order);
    expect($t->sender_name)->toBe('Noor Al Kuwari')->and($t->sender_account_hint)->toBe('4321')->and($t->sender_bank)->toBe('QNB')
        ->and($t->reported_amount)->toBe((string) $this->order->grand_total);
});

it('writes the receipt again as a plain JPEG, without what the phone put in it', function () {
    $img = imagecreatetruecolor(400, 800);
    ob_start();
    imagejpeg($img);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\0GPS 25.2854N 51.5310E SECRET-DEVICE";
    $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    $path = tempnam(sys_get_temp_dir(), 'rcpt');
    file_put_contents($path, $withExif);
    expect($withExif)->toContain('SECRET-DEVICE');

    fawranReport($this->order, ['receipt' => new UploadedFile($path, 'IMG_0001.jpg', 'image/jpeg', null, true)], receipt: false)->assertOk();
    $t = fawranLatest($this->order);
    $stored = Storage::disk('local')->get($t->receipt_path);
    expect(str_starts_with($stored, "\xFF\xD8"))->toBeTrue()->and($stored)->not->toContain('SECRET-DEVICE')->and($stored)->not->toContain('25.2854N')
        ->and($t->receipt_path)->toEndWith('.jpg')->and($t->receipt_path)->not->toContain('IMG_0001');
});

it('stores a PNG screenshot as JPEG', function () {
    fawranReport($this->order, ['receipt' => UploadedFile::fake()->image('screen.png', 300, 600)], receipt: false)->assertOk();
    $t = fawranLatest($this->order);
    expect($t->receipt_path)->toEndWith('.jpg')->and(str_starts_with(Storage::disk('local')->get($t->receipt_path), "\xFF\xD8"))->toBeTrue();
});

it('refuses a report once the time to report has run out', function () {
    $this->travel(31)->minutes();
    fawranReport($this->order)->assertStatus(409)->assertJsonPath('code', 'fawran_report_window_passed');
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertJsonPath('data.fawran.state', 'expired')->assertJsonPath('data.fawran.can_report', false);
});

it('refuses a report on an order paid another way', function () {
    $this->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v2->id, 'quantity' => 1]);
    $cod = Order::find(quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id'));
    fawranReport($cod)->assertStatus(409)->assertJsonPath('code', 'fawran_report_not_allowed');
});

it("treats someone else's order as not found", function () {
    Sanctum::actingAs(User::factory()->create(), ['customer']);
    fawranReport($this->order)->assertNotFound();
    $this->withHeaders(['Accept' => 'application/json'])->post('/api/v1/orders/not-a-uuid/fawran-transfer', [])->assertNotFound();
    expect(FawranTransfer::count())->toBe(0);
});

it('allows ten reports an hour per customer and says how long to wait', function () {
    foreach (range(1, 10) as $i) {
        $this->withHeaders(['Accept' => 'application/json'])->post('/api/v1/orders/'.$this->order->id.'/fawran-transfer', [])->assertStatus(422);
    }
    $res = $this->withHeaders(['Accept' => 'application/json'])->post('/api/v1/orders/'.$this->order->id.'/fawran-transfer', [])
        ->assertStatus(429)->assertJsonPath('code', 'too_many_requests')->assertHeader('Retry-After');
    expect($res->json('context.retry_after'))->toBeInt()->toBeGreaterThan(0)->toBeLessThanOrEqual(3600);
});

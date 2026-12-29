<?php

use App\Domain\Notifications\Models\Notification;
use App\Domain\Operations\Services\AttentionFeed;
use App\Domain\Operations\Support\OpsAge;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Services\FawranService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/FawranSupport.php';

/*
 * The clock (docs/api/FAWRAN.md): an order with no report waiting is cancelled when its time to report runs out; one whose report waits is never
 * cancelled, and the branch then the admins are told once each. Also the customer's switch to paying on delivery.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld();
    fawranOn();
    [$this->order] = fawranPlace($this->w);
});

it('cancels an order whose transfer was never reported once the time runs out, and frees its stock', function () {
    $this->travel(29)->minutes();
    $this->artisan('orders:expire-unpaid')->assertSuccessful();
    expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPayment);

    $this->travel(2)->minutes();
    $this->artisan('orders:expire-unpaid')->assertSuccessful();
    $o = $this->order->fresh();
    expect($o->status)->toBe(OrderStatus::Cancelled)->and($o->payment_status)->toBe(PS::Expired)
        ->and(Payment::where('order_id', $o->id)->sole()->status)->toBe(PS::Expired)
        ->and(stockOf($this->w->a, $this->w->v1)['reserved'])->toBe(0);
    $this->getJson('/api/v1/orders/'.$o->id)->assertJsonPath('data.fawran.state', 'expired');
});

it('never cancels an order whose reported transfer waits to be checked', function () {
    fawranReport($this->order)->assertOk();
    $this->travel(3)->days();
    $this->artisan('orders:expire-unpaid')->assertSuccessful();
    $this->artisan('inventory:expire-reservations')->assertSuccessful();
    expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPayment)->and($this->order->fresh()->payment_status)->toBe(PS::Processing)
        ->and(stockOf($this->w->a, $this->w->v1)['reserved'])->toBe(1);

    // Checked late, still confirmed.
    actingAsStaff(staffWithRole('branch_manager', $this->w->a));
    $this->postJson('/api/v1/admin/fawran-transfers/'.fawranLatest($this->order)->id.'/verify', ['received_amount' => (string) $this->order->grand_total, 'confirm_checked_bank' => true])->assertOk();
    expect($this->order->fresh()->payment_status)->toBe(PS::Paid);
});

it('cancels a turned-down order not reported again once the retry time runs out', function () {
    fawranReport($this->order)->assertOk();
    app(FawranService::class)->reject(fawranLatest($this->order), staffWithRole('admin'), 'not_received');

    $this->travel(23)->hours();
    $this->artisan('orders:expire-unpaid')->assertSuccessful();
    $this->artisan('inventory:expire-reservations')->assertSuccessful();
    expect($this->order->fresh()->status)->toBe(OrderStatus::PendingPayment)->and(stockOf($this->w->a, $this->w->v1)['reserved'])->toBe(1);

    $this->travel(61)->minutes();
    $this->artisan('orders:expire-unpaid')->assertSuccessful();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)->and(stockOf($this->w->a, $this->w->v1)['reserved'])->toBe(0);
});

it('tells the branch once, then the admins once, and the decision clears it', function () {
    $mgrA = staffWithRole('branch_manager', $this->w->a);
    $mgrB = staffWithRole('branch_manager', $this->w->b);
    fawranReport($this->order)->assertOk();
    $t = fawranLatest($this->order);
    $item = fn () => app(AttentionFeed::class)->for($mgrA)->items->firstWhere('category', 'fawran_transfer_waiting');

    expect($item()?->state)->toBe(OpsAge::OK)->and($item()?->subject)->toBe($this->order->number)
        ->and(app(AttentionFeed::class)->for($mgrB)->items->firstWhere('category', 'fawran_transfer_waiting'))->toBeNull();

    $this->travel(29)->minutes();
    $this->artisan('payments:fawran-alerts')->assertSuccessful();
    expect(Notification::where('event', FawranService::STAFF_EVENT)->count())->toBe(0);

    $this->travel(2)->minutes();
    $this->artisan('payments:fawran-alerts')->assertSuccessful();
    $this->artisan('payments:fawran-alerts')->assertSuccessful();
    expect(Notification::where('event', FawranService::STAFF_EVENT)->where('user_id', $mgrA->id)->count())->toBe(1)
        ->and(Notification::where('event', FawranService::STAFF_EVENT)->where('user_id', $mgrB->id)->count())->toBe(0)
        ->and(PaymentAlert::count())->toBe(0)->and($item()?->state)->toBe(OpsAge::AMBER);

    $this->travel(90)->minutes();
    $this->artisan('payments:fawran-alerts')->assertSuccessful();
    $this->artisan('payments:fawran-alerts')->assertSuccessful();
    $alert = PaymentAlert::where('code', 'fawran_unverified')->sole();
    expect($alert->resolved_at)->toBeNull()->and(Notification::where('event', FawranService::STAFF_EVENT)->count())->toBe(1)
        ->and($item()?->state)->toBe(OpsAge::RED);

    app(FawranService::class)->verify($t, $mgrA, (string) $this->order->grand_total);
    expect($alert->fresh()->resolved_at)->not->toBeNull()->and($item())->toBeNull();
});

it('lets the customer pay on delivery instead while nothing is paid and nothing waits to be checked', function () {
    $switch = fn () => $this->postJson('/api/v1/orders/'.$this->order->id.'/payment-method', ['payment_method' => 'cod'], ['Idempotency-Key' => (string) Str::uuid()]);

    // Turned down: the customer may switch.
    fawranReport($this->order)->assertOk();
    $switch()->assertStatus(409)->assertJsonPath('context.reason', 'transfer_awaiting_verification');
    app(FawranService::class)->reject(fawranLatest($this->order), staffWithRole('admin'), 'not_received');
    $switch()->assertOk()->assertJsonPath('data.outcome', 'switched')->assertJsonPath('data.payment_method', 'cod')->assertJsonPath('data.order.status', 'confirmed');

    $o = $this->order->fresh();
    expect($o->payment_method)->toBe('cod')->and($o->payment_status)->toBe(PS::Pending)->and($o->payment_due_at)->toBeNull()
        ->and(Payment::where('order_id', $o->id)->where('method', 'cod')->sole()->metadata['switched_from'])->toBe('fawran')
        ->and($o->history()->where('kind', 'payment_method')->where('to_status', 'cod')->value('reason'))->toBe('switched_from_fawran');
    $this->getJson('/api/v1/orders/'.$o->id)->assertJsonPath('data.fawran', null);
});

it('never changes how a paid Fawran order was paid', function () {
    fawranReport($this->order)->assertOk();
    app(FawranService::class)->verify(fawranLatest($this->order), staffWithRole('admin'), (string) $this->order->grand_total);
    $this->postJson('/api/v1/orders/'.$this->order->id.'/payment-method', ['payment_method' => 'cod'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('context.reason', 'not_awaiting_payment');
    expect($this->order->fresh()->payment_method)->toBe('fawran')->and($this->order->fresh()->payment_status)->toBe(PS::Paid);

    // Nor does the clock make it unpaid.
    $this->travel(5)->days();
    $this->artisan('orders:expire-unpaid')->assertSuccessful();
    expect($this->order->fresh()->payment_status)->toBe(PS::Paid)->and($this->order->fresh()->status)->not->toBe(OrderStatus::Cancelled);
});

it('lets the customer switch before reporting anything', function () {
    $this->postJson('/api/v1/orders/'.$this->order->id.'/payment-method', ['payment_method' => 'cod'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()->assertJsonPath('data.outcome', 'switched');
    expect($this->order->fresh()->payment_method)->toBe('cod')->and(Payment::where('order_id', $this->order->id)->where('method', 'fawran')->sole()->status)->toBe(PS::Cancelled);
});

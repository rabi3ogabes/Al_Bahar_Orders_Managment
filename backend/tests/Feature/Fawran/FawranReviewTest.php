<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Events\FawranTransferUpdated;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Services\WalletService;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/FawranSupport.php';

/*
 * Staff check the bank account and decide (docs/api/FAWRAN.md, /api/v1/admin/fawran-transfers): confirmed for the order's amount (more is paid back
 * through a payment alert, less is refused), or turned down with a reason (the customer may report again). Once, by the order's branch or an admin.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld();
    fawranOn();
    [$this->order] = fawranPlace($this->w);
    fawranReport($this->order, ['bank_reference' => 'FT555001'])->assertOk();
    $this->t = fawranLatest($this->order);
    $this->expected = (string) $this->order->fresh()->grand_total;
    $this->customer = $this->w->customer;
    $this->mgrA = staffWithRole('branch_manager', $this->w->a);
});

function decide(string $id, string $action, array $body = []): TestResponse
{
    return test()->postJson('/api/v1/admin/fawran-transfers/'.$id.'/'.$action, $body);
}

it('lists the reports waiting, oldest first, with what the person needs to check', function () {
    actingAsStaff($this->mgrA);
    $list = $this->getJson('/api/v1/admin/fawran-transfers')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('meta.counts', ['submitted' => 1, 'verified' => 0, 'rejected' => 0])
        ->assertJsonPath('meta.staff_alert_minutes', 30)->assertJsonPath('meta.admin_alert_minutes', 120);
    $row = $list->json('data.0');
    expect($row['id'])->toBe($this->t->id)->and($row['order']['number'])->toBe($this->order->number)->and($row['branch']['id'])->toBe($this->w->a->id)
        ->and($row['expected_amount']['amount'])->toBe($this->expected)->and($row['amount_matches'])->toBeTrue()->and($row['attempt'])->toBe(1)
        ->and($row['sender_account_hint'])->toBe('4321')->and($row['bank_reference'])->toBe('FT555001')->and($row['duplicate_reference'])->toBeNull()
        ->and($row['status'])->toBe('submitted')->and($row['waiting_minutes'])->toBe(0)->and($row['reviewed_by'])->toBeNull()->and($row['reviewed_at'])->toBeNull()
        ->and(array_keys($row['order']))->toContain('id', 'number', 'customer_name', 'customer_phone')
        ->and(array_keys($row['reported_amount']))->toBe(['amount', 'currency', 'formatted'])
        ->and($row['receipt_url'])->toContain('signature=')->and(json_encode($row))->not->toContain('fawran-receipts');

    $this->getJson('/api/v1/admin/fawran-transfers/'.$this->t->id)->assertOk()->assertJsonPath('data.earlier_reports', []);
    $this->getJson('/api/v1/admin/fawran-transfers?status=verified')->assertOk()->assertJsonCount(0, 'data');
});

it('confirms a transfer for the exact amount: the order is paid and goes to the branch', function () {
    actingAsStaff($this->mgrA);
    decide($this->t->id, 'verify', ['received_amount' => $this->expected])->assertStatus(422)->assertJsonValidationErrors('confirm_checked_bank');
    decide($this->t->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true, 'note' => 'Seen in QNB statement'])->assertOk()
        ->assertJsonPath('data.status', 'verified')->assertJsonPath('data.received_amount.amount', $this->expected)
        ->assertJsonPath('data.reviewed_by.id', $this->mgrA->id);

    $o = $this->order->fresh();
    $p = Payment::find($this->t->payment_id);
    expect($o->payment_status)->toBe(PS::Paid)->and($o->status)->not->toBe(OrderStatus::PendingPayment)->and($o->status)->not->toBe(OrderStatus::Cancelled)
        ->and((string) $o->paid_total)->toBe($this->expected)
        ->and($p->status)->toBe(PS::Paid)->and((string) $p->captured_amount)->toBe($this->expected)->and($p->provider_reference)->toBeNull()
        ->and($p->metadata['fawran']['bank_reference'])->toBe('FT555001');
    expect(AuditLog::where('action', 'payment.fawran_verified')->where('actor_id', $this->mgrA->id)->exists())->toBeTrue()
        ->and(Notification::where('user_id', $this->customer->id)->where('event', 'order.fawran_verified')->exists())->toBeTrue()
        ->and(PaymentAlert::count())->toBe(0);

    Sanctum::actingAs($this->customer, ['customer']);
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertJsonPath('data.fawran.state', 'verified')->assertJsonPath('data.fawran.can_report', false)
        ->assertJsonPath('data.fawran.last_report.review_note', null)->assertJsonPath('data.fawran.can_switch_to', []);
});

it('refuses less than the order cost', function () {
    actingAsStaff($this->mgrA);
    decide($this->t->id, 'verify', ['received_amount' => '1.00', 'confirm_checked_bank' => true])->assertStatus(422)->assertJsonPath('code', 'fawran_amount_short');
    expect($this->t->fresh()->status)->toBe('submitted')->and($this->order->fresh()->payment_status)->toBe(PS::Processing);
});

it('confirms more than the order cost for the order amount and asks finance to send the difference back', function () {
    actingAsStaff($this->mgrA);
    $received = Money::of($this->expected)->plus(Money::of('25.50'))->toDecimal();
    decide($this->t->id, 'verify', ['received_amount' => $received, 'confirm_checked_bank' => true])->assertOk();
    $p = Payment::find($this->t->payment_id);
    expect((string) $p->captured_amount)->toBe($this->expected)->and($p->metadata['fawran_overpaid']['difference'])->toBe('25.50')
        ->and($this->t->fresh()->received_amount)->toBe($received);
    $alert = PaymentAlert::where('code', 'fawran_overpaid')->sole();
    expect((string) $alert->amount)->toBe('25.50')->and($alert->payment_id)->toBe($p->id)->and($alert->resolved_at)->toBeNull();
});

it('adds the overpayment to the customer wallet when the wallet is on, with a note for finance instead of a critical alert', function () {
    app(Settings::class)->set('wallet.enabled', true);
    actingAsStaff($this->mgrA);
    $received = Money::of($this->expected)->plus(Money::of('25.50'))->toDecimal();
    decide($this->t->id, 'verify', ['received_amount' => $received, 'confirm_checked_bank' => true])->assertOk();
    // Deciding again cannot credit twice (the credit is keyed to the transfer).
    decide($this->t->id, 'verify', ['received_amount' => $received, 'confirm_checked_bank' => true])->assertStatus(409);
    $p = Payment::find($this->t->payment_id);
    $customer = User::find($this->order->user_id);
    expect((string) $p->captured_amount)->toBe($this->expected)
        ->and(app(WalletService::class)->balance($customer)->toDecimal())->toBe('25.50')
        ->and($p->metadata['fawran_overpaid']['wallet_entry_id'])->not->toBeNull()
        ->and(PaymentAlert::where('code', 'fawran_overpaid')->count())->toBe(0);
    $alert = PaymentAlert::where('code', 'fawran_overpaid_to_wallet')->sole();
    expect($alert->severity)->toBe('info')->and((string) $alert->amount)->toBe('25.50');
});

it('decides once: a second decision is refused', function () {
    actingAsStaff($this->mgrA);
    decide($this->t->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true])->assertOk();
    decide($this->t->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true])->assertStatus(409)->assertJsonPath('code', 'fawran_already_decided');
    // Who decided, how and when, so the app can say it instead of a bare error.
    decide($this->t->id, 'reject', ['reason' => 'not_received'])->assertStatus(409)->assertJsonPath('code', 'fawran_already_decided')
        ->assertJsonPath('context.status', 'verified')->assertJsonPath('context.reviewed_by', ['id' => $this->mgrA->id, 'name' => $this->mgrA->name])
        ->assertJsonPath('context.reviewed_at', BusinessTime::iso($this->t->fresh()->reviewed_at));

    // Two people at the same time: the second one, holding the transfer as it was before the first decision, is refused all the same.
    $stale = FawranTransfer::find($this->t->id);
    expect(fn () => app(FawranService::class)->verify($stale, $this->mgrA, $this->expected))->toThrow(DomainException::class);
    expect(Payment::where('order_id', $this->order->id)->where('status', 'paid')->count())->toBe(1)
        ->and((string) $this->order->fresh()->paid_total)->toBe($this->expected);
});

it('turns a transfer down, lets the customer report again, then confirms the new report', function () {
    actingAsStaff($this->mgrA);
    decide($this->t->id, 'reject', ['reason' => 'other'])->assertStatus(422)->assertJsonValidationErrors('note');
    decide($this->t->id, 'reject', ['reason' => 'made_up'])->assertStatus(422)->assertJsonValidationErrors('reason');
    decide($this->t->id, 'reject', ['reason' => 'wrong_amount', 'note' => 'Only QAR 10 arrived'])->assertOk()->assertJsonPath('data.status', 'rejected');

    $o = $this->order->fresh();
    expect($o->status)->toBe(OrderStatus::PendingPayment)->and($o->payment_status)->toBe(PS::Failed)
        ->and(Payment::find($this->t->payment_id)->status)->toBe(PS::Failed)
        ->and((int) round(now()->diffInHours($o->payment_due_at)))->toBe(24)
        ->and(StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $o->items()->pluck('id'))->sole()->expires_at->equalTo($o->payment_due_at))->toBeTrue()
        ->and(AuditLog::where('action', 'payment.fawran_rejected')->exists())->toBeTrue()
        ->and(Notification::where('user_id', $this->customer->id)->where('event', 'order.fawran_rejected')->exists())->toBeTrue();

    Sanctum::actingAs($this->customer, ['customer']);
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertJsonPath('data.fawran.state', 'rejected')->assertJsonPath('data.fawran.can_report', true)
        ->assertJsonPath('data.fawran.last_report.reject_reason', 'wrong_amount')->assertJsonPath('data.fawran.last_report.reject_reason_label', __('fawran.reason.wrong_amount'))
        ->assertJsonPath('data.fawran.last_report.review_note', 'Only QAR 10 arrived')->assertJsonPath('data.fawran.can_switch_to', ['cod']);
    fawranReport($this->order, ['bank_reference' => 'FT555002'])->assertOk()->assertJsonPath('data.fawran.state', 'awaiting_verification');
    $second = fawranLatest($this->order);
    expect($second->id)->not->toBe($this->t->id)->and(Payment::find($second->payment_id)->attempt)->toBe(2);

    actingAsStaff($this->mgrA);
    $shown = $this->getJson('/api/v1/admin/fawran-transfers/'.$second->id)->assertOk()->assertJsonPath('data.attempt', 2)->assertJsonCount(1, 'data.earlier_reports')
        ->assertJsonPath('data.earlier_reports.0.id', $this->t->id)->assertJsonPath('data.earlier_reports.0.reject_reason', 'wrong_amount');
    expect($shown->json('data.receipt_url'))->toContain('signature=')->and($shown->json('data.earlier_reports.0'))->not->toHaveKey('receipt_url');
    $this->getJson('/api/v1/admin/fawran-transfers?status=rejected')->assertJsonPath('meta.counts', ['submitted' => 1, 'verified' => 0, 'rejected' => 1]);
    decide($second->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true])->assertOk();
    expect($this->order->fresh()->payment_status)->toBe(PS::Paid)->and((string) $this->order->fresh()->paid_total)->toBe($this->expected);
});

it('shows and lets decide only the order\'s branch and the admins', function () {
    $mgrB = staffWithRole('branch_manager', $this->w->b);
    actingAsStaff($mgrB);
    $this->getJson('/api/v1/admin/fawran-transfers')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/fawran-transfers/'.$this->t->id)->assertNotFound();
    decide($this->t->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true])->assertNotFound();
    decide($this->t->id, 'reject', ['reason' => 'not_received'])->assertNotFound();
    expect(fn () => app(FawranService::class)->verify($this->t, $mgrB, $this->expected))->toThrow(DomainException::class);

    // Without the permission at all: refused before anything is looked up.
    actingAsStaff(staffWithRole('marketing_manager'));
    $this->getJson('/api/v1/admin/fawran-transfers')->assertForbidden();

    $admin = staffWithRole('admin');
    actingAsStaff($admin);
    $this->getJson('/api/v1/admin/fawran-transfers')->assertOk()->assertJsonCount(1, 'data');
    decide($this->t->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true])->assertOk();
    expect($this->t->fresh()->reviewed_by)->toBe($admin->id);
});

it('opens the receipt only through a fresh signed link, for a permitted person', function () {
    actingAsStaff($this->mgrA);
    $url = $this->getJson('/api/v1/admin/fawran-transfers')->json('data.0.receipt_url');
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(strtok($url, '?'))->assertForbidden(); // no signature
    $this->get($url.'x')->assertForbidden(); // tampered

    actingAsStaff(staffWithRole('branch_manager', $this->w->b));
    $this->get($url)->assertNotFound(); // a valid link is no use to someone of another branch

    actingAsStaff($this->mgrA);
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden(); // expired
});

it('warns when the same bank reference was used on another order', function () {
    $this->postJson('/api/v1/cart/items', ['variant_id' => $this->w->v2->id, 'quantity' => 1]);
    $other = Order::find(quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'fawran'])->assertCreated()->json('data.order.id'));
    fawranReport($other, ['bank_reference' => 'ft555001'])->assertOk();

    actingAsStaff(staffWithRole('admin'));
    $rows = collect($this->getJson('/api/v1/admin/fawran-transfers')->assertOk()->json('data'))->keyBy('order.number');
    expect($rows[$other->number]['duplicate_reference'])->toBe(['order_number' => $this->order->number, 'status' => 'submitted'])
        ->and($rows[$this->order->number]['duplicate_reference'])->toBe(['order_number' => $other->number, 'status' => 'submitted']);
});

it('tells the branch\'s open apps when a report arrives and when it is decided', function () {
    Event::fake([FawranTransferUpdated::class]);
    [$order] = fawranPlace($this->w);
    fawranReport($order)->assertOk();
    $t = fawranLatest($order);
    Event::assertDispatched(FawranTransferUpdated::class, fn (FawranTransferUpdated $e) => $e->branchId === $this->w->a->id
        && $e->broadcastAs() === 'fawran.transfer.updated' && $e->broadcastOn()[0]->name === 'private-branches.'.$this->w->a->id
        && $e->payload['id'] === $t->id && $e->payload['status'] === 'submitted' && $e->payload['number'] === $order->number && $e->payload['waiting'] === 2
        && ! str_contains(json_encode($e->broadcastWith()), (string) $order->customer_phone));

    actingAsStaff($this->mgrA);
    decide($t->id, 'reject', ['reason' => 'not_received'])->assertOk();
    Event::assertDispatched(FawranTransferUpdated::class, fn (FawranTransferUpdated $e) => $e->payload['id'] === $t->id && $e->payload['status'] === 'rejected'
        && $e->payload['waiting'] === 1 && $e->payload['reviewed_at'] !== null);
    Event::assertDispatchedTimes(FawranTransferUpdated::class, 2);

    // Refused: nothing is announced.
    decide($t->id, 'verify', ['received_amount' => $this->expected, 'confirm_checked_bank' => true])->assertStatus(409);
    Event::assertDispatchedTimes(FawranTransferUpdated::class, 2);
});

it('puts the waiting transfer in the staff app\'s Needs attention, pointing at the transfer', function () {
    actingAsStaff($this->mgrA);
    $line = collect($this->getJson('/api/v1/admin/dispatch/attention')->assertOk()->json('data.items'))->firstWhere('kind', 'fawran_transfer_waiting');
    expect($line)->not->toBeNull()->and($line['target'])->toBe('verify_transfer')->and($line['in_app'])->toBeTrue()
        ->and($line['transfer_id'])->toBe($this->t->id)->and($line['order_id'])->toBe($this->order->id)->and($line['subject'])->toBe($this->order->number);
});

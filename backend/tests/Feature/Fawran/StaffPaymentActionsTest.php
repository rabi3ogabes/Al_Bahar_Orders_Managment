<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Payments\Services\StaffPaymentChange;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Finance\FawranTransferIndex;
use App\Livewire\Admin\Sales\OrderShow;
use App\Support\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

require_once __DIR__.'/FawranSupport.php';

/*
 * The team's payment actions on an order (docs/api/FAWRAN.md, "Staff payment actions on the order"): the branch or an admin confirms a Fawran payment
 * found in the bank account (with or without a customer report), and changes the way of paying between Fawran and cash while nothing is paid. A Fawran
 * order waits for its payment before it is prepared; one switched while being prepared is not handed over until it is paid.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld();
    fawranOn();
    $this->mgrA = staffWithRole('branch_manager', $this->w->a);
});

function payAction(Order $order, string $what, array $body = []): TestResponse
{
    return $what === 'show' ? test()->getJson('/api/v1/admin/orders/'.$order->id.'/payment')
        : test()->postJson('/api/v1/admin/orders/'.$order->id.'/'.$what, $body);
}

function cashOrder(object $w): Order
{
    actingAsCustomer($w->customer);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1])->assertSuccessful();

    return Order::with('fulfillments')->findOrFail(quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id'));
}

it('confirms a Fawran payment from the order when the customer reported nothing: paid, confirmed, recorded as the team\'s', function () {
    [$order] = fawranPlace($this->w);
    $due = (string) $order->fresh()->grand_total;
    actingAsStaff($this->mgrA);

    payAction($order, 'show')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.order.payment_method', 'fawran')->assertJsonPath('data.order.status', 'pending_payment')
        ->assertJsonPath('data.amount_due.amount', $due)->assertJsonPath('data.fawran.confirm.allowed', true)
        ->assertJsonPath('data.fawran.waiting_transfer_id', null)->assertJsonPath('data.fawran.pay_to.alias_mobile', '+974 5555 1234')
        ->assertJsonPath('data.change_to.0.method', 'cod')->assertJsonPath('data.change_to.0.available', true);

    payAction($order, 'fawran-payment', ['received_amount' => $due])->assertStatus(422)->assertJsonValidationErrors('confirm_checked_bank');
    payAction($order, 'fawran-payment', ['received_amount' => '1.00', 'confirm_checked_bank' => true])->assertStatus(422)
        ->assertJsonPath('code', 'fawran_amount_short');
    expect($order->fresh()->payment_status)->not->toBe(PS::Paid);

    payAction($order, 'fawran-payment', ['received_amount' => $due, 'confirm_checked_bank' => true, 'bank_reference' => 'FT900100', 'note' => 'Seen in QNB'])
        ->assertOk()->assertJsonPath('data.order.payment_status', 'paid')->assertJsonPath('data.fawran.confirm.allowed', false)
        ->assertJsonPath('data.fawran.confirm.reason', 'already_paid')->assertJsonPath('data.change_to.0.available', false)
        ->assertJsonPath('data.change_to.0.reason', 'already_paid');

    $o = $order->fresh();
    $t = fawranLatest($order);
    expect($o->payment_status)->toBe(PS::Paid)->and($o->status)->toBe(OrderStatus::Confirmed)->and((string) $o->paid_total)->toBe($due)
        ->and($t->source)->toBe(FawranTransfer::SOURCE_STAFF)->and($t->status)->toBe(FawranTransfer::VERIFIED)->and($t->reviewed_by)->toBe($this->mgrA->id)
        ->and($t->bank_reference)->toBe('FT900100')->and($t->hasReceipt())->toBeFalse()
        ->and(AuditLog::where('action', 'payment.fawran_recorded')->where('actor_id', $this->mgrA->id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'payment.fawran_verified')->where('actor_id', $this->mgrA->id)->exists())->toBeTrue()
        ->and(Notification::where('user_id', $this->w->customer->id)->where('event', 'order.fawran_verified')->exists())->toBeTrue();

    // Done once: a second confirmation is refused, nothing paid twice.
    payAction($order, 'fawran-payment', ['received_amount' => $due, 'confirm_checked_bank' => true])->assertStatus(409)->assertJsonPath('code', 'fawran_order_closed');
    expect(FawranTransfer::where('order_id', $order->id)->count())->toBe(1);
});

it('leaves a report the customer sent to be decided, and does not switch to cash while it waits', function () {
    [$order] = fawranPlace($this->w);
    fawranReport($order)->assertOk();
    $t = fawranLatest($order);
    actingAsStaff($this->mgrA);

    payAction($order, 'show')->assertOk()->assertJsonPath('data.fawran.confirm.allowed', false)
        ->assertJsonPath('data.fawran.confirm.reason', 'fawran_report_waiting')->assertJsonPath('data.fawran.waiting_transfer_id', $t->id)
        ->assertJsonPath('data.change_to.0.available', false)->assertJsonPath('data.change_to.0.reason', 'transfer_awaiting_verification');
    payAction($order, 'fawran-payment', ['received_amount' => (string) $order->fresh()->grand_total, 'confirm_checked_bank' => true])
        ->assertStatus(409)->assertJsonPath('code', 'fawran_report_waiting')->assertJsonPath('context.transfer_id', $t->id);
    payAction($order, 'payment-method', ['method' => 'cod'])->assertStatus(409)->assertJsonPath('code', 'payment_change_not_allowed')
        ->assertJsonPath('context.reason', 'transfer_awaiting_verification');
    expect($order->fresh()->payment_method)->toBe('fawran')->and(FawranTransfer::where('order_id', $order->id)->count())->toBe(1);
});

it('lets only the order\'s branch and the admins act, and refuses those without the permission', function () {
    [$order] = fawranPlace($this->w);
    actingAsStaff(staffWithRole('branch_manager', $this->w->b));
    payAction($order, 'show')->assertNotFound();
    payAction($order, 'fawran-payment', ['received_amount' => '1.00', 'confirm_checked_bank' => true])->assertNotFound();
    payAction($order, 'payment-method', ['method' => 'cod'])->assertNotFound();
    $this->getJson('/api/v1/admin/fawran-orders')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/orders/not-a-uuid/payment')->assertNotFound();

    actingAsStaff(staffWithRole('marketing_manager'));
    payAction($order, 'show')->assertForbidden();
    $this->getJson('/api/v1/admin/fawran-orders')->assertForbidden();

    $admin = actingAsStaff(staffWithRole('admin'));
    payAction($order, 'payment-method', ['method' => 'cod'])->assertOk()->assertJsonPath('meta.changed', true);
    expect(AuditLog::where('action', 'order.payment_method_changed')->value('actor_id'))->toBe($admin->id);
});

it('switches a Fawran order to cash on delivery: confirmed like a cash order, the stock kept, the customer told; a repeat changes nothing', function () {
    [$order] = fawranPlace($this->w);
    $first = Payment::where('order_id', $order->id)->sole();
    actingAsStaff($this->mgrA);

    payAction($order, 'payment-method', ['method' => 'cod', 'note' => 'The customer called: <b>cash</b> please'])->assertOk()
        ->assertJsonPath('meta.changed', true)->assertJsonPath('data.order.payment_method', 'cod')->assertJsonPath('data.order.status', 'confirmed')
        ->assertJsonPath('data.fawran.confirm.reason', 'not_fawran')->assertJsonPath('data.change_to.0.method', 'fawran');

    $o = $order->fresh();
    $new = Payment::where('order_id', $order->id)->orderByDesc('attempt')->first();
    expect($o->payment_method)->toBe('cod')->and($o->status)->toBe(OrderStatus::Confirmed)->and($o->payment_due_at)->toBeNull()
        ->and($first->fresh()->status)->toBe(PS::Cancelled)->and($new->method)->toBe('cod')->and($new->status)->toBe(PS::Pending)
        ->and($new->metadata['switched_by_staff'])->toBeTrue()->and($new->metadata['switched_from'])->toBe('fawran')
        ->and(StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $o->items()->pluck('id'))->where('status', 'active')->whereNotNull('expires_at')->exists())->toBeFalse()
        ->and(OrderStatusHistory::where('order_id', $o->id)->where('kind', 'payment_method')->where('to_status', 'cod')->where('reason', 'changed_by_staff')->exists())->toBeTrue();
    $audit = AuditLog::where('action', 'order.payment_method_changed')->sole();
    expect($audit->actor_id)->toBe($this->mgrA->id)->and($audit->metadata['note'])->toBe('The customer called: cash please');
    $n = Notification::where('user_id', $this->w->customer->id)->where('event', 'order.payment_method_changed')->sole();
    expect($n->body)->toContain($o->number)->toContain('Cash on delivery');

    // A double tap: nothing new.
    payAction($order, 'payment-method', ['method' => 'cod'])->assertOk()->assertJsonPath('meta.changed', false);
    expect(Payment::where('order_id', $order->id)->count())->toBe(2)->and(AuditLog::where('action', 'order.payment_method_changed')->count())->toBe(1);
});

it('tells a customer where to send the money when the shop\'s account is a company one with only a CR number, in their language', function () {
    fawranOn(['account_type' => 'corporate', 'alias_mobile' => null, 'iban' => null, 'cr_number' => 'CR-12345']);
    $this->w->customer->forceFill(['locale' => 'ar'])->save();
    $order = cashOrder($this->w);
    actingAsStaff($this->mgrA);

    payAction($order, 'payment-method', ['method' => 'fawran'])->assertOk()->assertJsonPath('data.order.status', 'pending_payment');
    $n = Notification::where('user_id', $this->w->customer->id)->where('event', 'order.payment_method_changed')->sole();
    expect($n->body)->toContain(__('fawran.method.cr', [], 'ar').' 12345')
        ->and($n->body)->not->toContain('إلى  ')->not->toContain('إلى و');
});

it('switches a cash order that was not started to Fawran: it waits for the transfer, with the time to pay, and is confirmed once paid', function () {
    $order = cashOrder($this->w);
    expect($order->status)->toBe(OrderStatus::Confirmed);
    actingAsStaff($this->mgrA);

    payAction($order, 'show')->assertOk()->assertJsonPath('data.change_to.0.method', 'fawran')->assertJsonPath('data.change_to.0.available', true)
        ->assertJsonPath('data.change_to.0.label', 'Fawran bank transfer');
    payAction($order, 'payment-method', ['method' => 'pay_at_pickup'])->assertStatus(409)->assertJsonPath('context.reason', 'delivery_order');
    payAction($order, 'payment-method', ['method' => 'fawran'])->assertOk()->assertJsonPath('data.order.status', 'pending_payment')
        ->assertJsonPath('data.fawran.confirm.allowed', true);

    $o = $order->fresh();
    expect($o->payment_method)->toBe('fawran')->and($o->status)->toBe(OrderStatus::PendingPayment)
        ->and($o->payment_due_at->between(now()->addHours(23), now()->addHours(25)))->toBeTrue()
        ->and(StockReservation::where('reference_type', 'order_item')->whereIn('reference_id', $o->items()->pluck('id'))->where('status', 'active')->whereNull('expires_at')->exists())->toBeFalse()
        ->and(app(FawranService::class)->state($o))->toBe('awaiting_transfer');
    $n = Notification::where('user_id', $this->w->customer->id)->where('event', 'order.payment_method_changed')->sole();
    expect($n->body)->toContain('Fawran')->toContain('+974 5555 1234');

    // It is now in the list of orders waiting for a Fawran payment, and the customer may report the transfer like any Fawran order.
    $this->getJson('/api/v1/admin/fawran-orders')->assertOk()->assertJsonPath('data.0.id', $o->id)->assertJsonPath('data.0.status', 'pending_payment')
        ->assertJsonPath('meta.total', 1);

    payAction($order, 'fawran-payment', ['received_amount' => (string) $o->grand_total, 'confirm_checked_bank' => true])->assertOk();
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)->and($order->fresh()->payment_status)->toBe(PS::Paid);
    $this->getJson('/api/v1/admin/fawran-orders')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps an order switched to Fawran on its way, and never hands it over before the payment is confirmed', function () {
    $order = cashOrder($this->w);
    $f = $order->fulfillments->first();
    $driver = staffWithRole('delivery_employee', $this->w->a);
    BranchEmployee::where('user_id', $driver->id)->update(['is_delivery_driver' => true]);
    $svc = app(DeliveryService::class);
    $d = $svc->pickUp($svc->assignDriver($svc->create($f, $this->mgrA), $driver, $this->mgrA), $driver);
    $d = $svc->outForDelivery($d, $driver, 25.3, 51.5);
    expect((string) $d->fresh()->cod_amount)->toBe((string) $order->grand_total);

    actingAsStaff($this->mgrA);
    payAction($order, 'payment-method', ['method' => 'fawran'])->assertOk()->assertJsonPath('data.order.status', 'out_for_delivery');
    $o = $order->fresh();
    expect($o->payment_due_at)->toBeNull()->and((string) $d->fresh()->cod_amount)->toBe('0.00')
        ->and(app(FawranService::class)->state($o))->toBe('awaiting_transfer');

    expect(fn () => $svc->deliver($d->fresh(), $driver, 'Noor', UploadedFile::fake()->image('door.jpg')))
        ->toThrow(fn (DomainException $e) => expect($e->errorCode)->toBe('order_awaiting_payment'));

    payAction($order, 'fawran-payment', ['received_amount' => (string) $o->grand_total, 'confirm_checked_bank' => true])->assertOk()
        ->assertJsonPath('data.order.status', 'out_for_delivery')->assertJsonPath('data.order.payment_status', 'paid');
    $svc->deliver($d->fresh(), $driver, 'Noor', UploadedFile::fake()->image('door.jpg'));
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('withdraws a delivery offered for an order that goes back to waiting for its Fawran payment', function () {
    $order = cashOrder($this->w);
    $d = app(DeliveryService::class)->create($order->fulfillments->first(), $this->mgrA);
    actingAsStaff($this->mgrA);
    payAction($order, 'payment-method', ['method' => 'fawran'])->assertOk()->assertJsonPath('data.order.status', 'pending_payment');
    expect($d->fresh()->status->value)->toBe('cancelled')
        ->and(AuditLog::where('action', 'delivery.cancelled')->where('auditable_id', $d->id)->first()?->metadata['reason'])->toBe('awaiting_payment');
});

it('refuses a change with money on the order, on a closed order, or to an unavailable way of paying', function () {
    $svc = app(StaffPaymentChange::class);

    // Fawran switched off: no switch to it.
    $cash = cashOrder($this->w);
    actingAsStaff($this->mgrA);
    app(Settings::class)->set('payments.fawran.enabled', false);
    expect($svc->problem($cash, 'fawran'))->toBe('fawran_unavailable');
    fawranOn(['max_order' => '10.00']);
    expect($svc->problem($cash, 'fawran'))->toBe('outside_limits');
    fawranOn(['max_order' => null]);

    // Paid: nothing to switch.
    actingAsCustomer($this->w->customer);
    [$fw] = fawranPlace($this->w);
    actingAsStaff($this->mgrA);
    payAction($fw, 'fawran-payment', ['received_amount' => (string) $fw->fresh()->grand_total, 'confirm_checked_bank' => true])->assertOk();
    payAction($fw, 'payment-method', ['method' => 'cod'])->assertStatus(409)->assertJsonPath('context.reason', 'already_paid')
        ->assertJsonPath('context.reason_label', 'This order is already paid.');

    // Cancelled: closed.
    actingAsCustomer($this->w->customer);
    [$gone] = fawranPlace($this->w);
    actingAsStaff($this->mgrA);
    app(OrderService::class)->cancelOrder($gone->fresh(), $this->mgrA, 'customer_request', 'Changed their mind');
    expect($svc->problem($gone->fresh(), 'cod'))->toBe('order_closed');
    payAction($gone, 'fawran-payment', ['received_amount' => (string) $gone->grand_total, 'confirm_checked_bank' => true])->assertStatus(409)
        ->assertJsonPath('code', 'fawran_order_closed');

    // Not a way of paying staff may change (a card order).
    $card = Order::query()->whereKey($cash->id)->first();
    $card->forceFill(['payment_method' => 'sadad'])->save();
    expect($svc->blocker($card))->toBe('method_not_changeable')->and($svc->options($card)[0]['reason'])->toBe('method_not_changeable');
    payAction($card, 'payment-method', ['method' => 'wallet'])->assertStatus(422)->assertJsonValidationErrors('method');
});

it('confirms and switches from the dashboard order page, and lists Fawran orders waiting for payment on the Fawran page', function () {
    [$order] = fawranPlace($this->w);
    $this->actingAs($this->mgrA);

    Livewire::test(FawranTransferIndex::class)->set('tab', 'awaiting')->assertSee($order->number)
        ->assertSee(__('payment_change.ui.confirm_btn'))->assertSee(__('payment_change.ui.switch_cash'));

    // Opened from the list with ?pay=confirm: the confirmation window is open with the amount due.
    $page = Livewire::withQueryParams(['pay' => 'confirm'])->test(OrderShow::class, ['order' => $order])
        ->assertSet('dialog', 'fawran_confirm')->assertSet('showDialog', true)->assertSet('form.amount', (string) $order->grand_total)
        ->assertSee(__('payment_change.ui.title'));
    $page->call('confirmDialog')->assertHasErrors('form.checked');
    $page->set('form.checked', true)->call('confirmDialog')->assertHasNoErrors()->assertSet('showDialog', false);
    expect($order->fresh()->payment_status)->toBe(PS::Paid)->and(fawranLatest($order)->source)->toBe('staff');

    // A cash order: change it to Fawran from the window.
    $cash = cashOrder($this->w);
    $this->actingAs($this->mgrA);
    Livewire::test(OrderShow::class, ['order' => $cash])->call('open', 'payment_method')->assertSet('form.method', 'fawran')
        ->assertSee(__('payment_change.ui.to_fawran_waits', ['hours' => 24]))
        ->set('form.note', 'Customer prefers Fawran')->call('confirmDialog')->assertHasNoErrors()->assertSet('showDialog', false);
    expect($cash->fresh()->payment_method)->toBe('fawran')->and($cash->fresh()->status)->toBe(OrderStatus::PendingPayment);

    // An order manager of the same branch sees the order but not the payment actions (no Fawran permission), and cannot open them.
    $this->actingAs(staffWithRole('order_manager', $this->w->a));
    $other = Livewire::withQueryParams(['pay' => 'method'])->test(OrderShow::class, ['order' => $cash->fresh()])
        ->assertSet('showDialog', false)->assertDontSee(__('payment_change.ui.title'));
    $other->call('open', 'payment_method')->assertForbidden();
});

it('tells the branch home how many Fawran orders wait for their payment, also to a person who cannot confirm it', function () {
    [$order] = fawranPlace($this->w);
    $home = fn () => test()->getJson('/api/v1/admin/dispatch/overview?branch_id='.$this->w->a->id)->assertOk();
    $queue = fn () => collect(test()->getJson('/api/v1/admin/dispatch/queue?stage=new&branch_id='.$this->w->a->id)->assertOk()->json('data'))->pluck('order_id');

    // An order manager sees the number (the order is not in the lists yet) even without the right to confirm the money.
    actingAsStaff(staffWithRole('order_manager', $this->w->a));
    $home()->assertJsonPath('data.awaiting_payment', 1)->assertJsonPath('data.new', 0);
    expect($queue())->not->toContain($order->id);
    // Another branch's home does not count it.
    actingAsStaff(staffWithRole('branch_manager', $this->w->b));
    test()->getJson('/api/v1/admin/dispatch/overview?branch_id='.$this->w->b->id)->assertOk()->assertJsonPath('data.awaiting_payment', 0);

    // Once the branch confirms the payment the order leaves the count and enters the New list.
    actingAsStaff($this->mgrA);
    payAction($order, 'fawran-payment', ['received_amount' => (string) $order->fresh()->grand_total, 'confirm_checked_bank' => true])->assertOk();
    $home()->assertJsonPath('data.awaiting_payment', 0)->assertJsonPath('data.new', 1);
    expect($queue())->toContain($order->id);
});

it('has every new word in English and Arabic', function () {
    $en = require lang_path('en/payment_change.php');
    $ar = require lang_path('ar/payment_change.php');
    $keys = fn (array $a, string $p = '') => collect($a)->flatMap(fn ($v, $k) => is_array($v) ? (fn () => [])() + collect($v)->keys()->map(fn ($kk) => $p.$k.'.'.$kk)->all() : [$p.$k])->sort()->values()->all();
    expect($keys($ar))->toBe($keys($en));
    foreach (['en', 'ar'] as $l) {
        app()->setLocale($l);
        expect(__('notifications.order.payment_method_changed.title'))->not->toBe('notifications.order.payment_method_changed.title')
            ->and(__('errors.payment_change_not_allowed'))->not->toBe('errors.payment_change_not_allowed')
            ->and(__('errors.fawran_report_waiting'))->not->toBe('errors.fawran_report_waiting');
    }
});

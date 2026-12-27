<?php

use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Models\DeliveryDecline;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Marketing\Services\LoyaltyService;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Data\GatewayResult;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\PaymentService;
use App\Livewire\Admin\Finance\PaymentIndex;
use App\Support\DomainException;

/** What happens to the stock, the money and the job when an order does not reach the customer. */
function undeliveredOrder(object $w): Order
{
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);

    return Order::with('fulfillments')->find(quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->json('data.order.id'));
}

/** Turns the order into an online one (the gateway itself is covered in PaymentsTest). */
function madeOnline(Order $o, array $order = []): Payment
{
    Order::whereKey($o->id)->update(['payment_method' => 'sadad'] + $order);
    $p = Payment::where('order_id', $o->id)->firstOrFail();
    $p->forceFill(['method' => 'sadad', 'provider' => 'sadad'])->save();

    return $p->fresh();
}

function failedDelivery(Order $o, $mgr): Delivery
{
    $svc = app(DeliveryService::class);

    return $svc->fail($svc->pickUp($svc->create($o->fulfillments->first(), $mgr), $mgr), $mgr, 'customer_unreachable', 'x');
}

beforeEach(function () {
    $this->w = commerceWorld();
    $this->mgr = staffWithRole('order_manager', $this->w->a);
    $this->svc = app(DeliveryService::class);
    $this->orders = app(OrderService::class);
});

it('refuses to cancel an order whose failed delivery is still with the driver, and loses no stock', function () {
    $before = stockOf($this->w->a, $this->w->v1);
    $o = undeliveredOrder($this->w);
    $d = failedDelivery($o, $this->mgr);

    expect(fn () => $this->orders->cancelOrder($o->fresh(), $this->mgr, 'customer_request'))->toThrow(DomainException::class)
        ->and(fn () => $this->orders->transition($o->fulfillments->first(), FS::Cancelled, null, 'x', system: true))->toThrow(DomainException::class)
        ->and($o->fulfillments->first()->fresh()->status)->toBe(FS::Failed);

    $this->svc->returnToBranch($d, $this->mgr);
    expect(stockOf($this->w->a, $this->w->v1))->toBe($before)->and($o->fresh()->status->value)->toBe('returned');
});

it('puts the goods back on the shelf when a parcel is cancelled after the failed job was given out again from the branch', function () {
    $before = stockOf($this->w->a, $this->w->v1);
    $o = undeliveredOrder($this->w);
    $d = failedDelivery($o, $this->mgr);
    $d = $this->svc->reschedule($d, $this->mgr, now()->addDay()->toIso8601String());
    $this->svc->assignDriver($d, driverFor([$this->w->a]), staffWithRole('branch_manager', $this->w->a));

    $this->orders->cancelOrder($o->fresh(), $this->mgr, 'customer_request');
    expect(stockOf($this->w->a, $this->w->v1))->toBe($before)->and($o->fresh()->status->value)->toBe('cancelled')
        ->and($d->fresh()->status->value)->toBe('cancelled');
});

it('asks finance to refund a paid order that came back undelivered, once', function () {
    $o = undeliveredOrder($this->w);
    $p = madeOnline($o);
    app(PaymentService::class)->markPaid($p, 'REF1');
    $d = $this->svc->returnToBranch(failedDelivery($o, $this->mgr), $this->mgr);
    $this->svc->returnToBranch($d->fresh(), $this->mgr);

    $refunds = Refund::where('order_id', $o->id)->get();
    expect($refunds)->toHaveCount(1)->and($refunds[0]->status)->toBe('requested')->and($refunds[0]->amount)->toBe($p->fresh()->captured_amount);
});

it('closes the cash payment of an order that came back undelivered and gives the redeemed points back', function () {
    $o = undeliveredOrder($this->w);
    $loyalty = app(LoyaltyService::class);
    $loyalty->adjust($o->user, 100, 'gift', $this->mgr);
    $loyalty->redeem($o->user, 50, $o->id);
    $this->svc->returnToBranch(failedDelivery($o, $this->mgr), $this->mgr);

    expect(Payment::where('order_id', $o->id)->first()->status->value)->toBe('cancelled')
        ->and($o->fresh()->payment_status->value)->toBe('cancelled')
        ->and($loyalty->account($o->user)->fresh()->balance)->toBe(100)->and(Refund::count())->toBe(0);
});

it('keeps an order whose online payment came with another amount until finance resolves it', function () {
    $o = undeliveredOrder($this->w);
    $p = madeOnline($o, ['status' => 'pending_payment', 'payment_due_at' => now()->subMinute()]);
    $svc = app(PaymentService::class);
    $paid = new GatewayResult(true, 'paid', eventId: 'e1', paymentReference: $p->id, providerReference: 'TX9', amount: '1.00');
    expect($svc->apply($p, $paid, 'callback'))->toBe('amount_mismatch')->and($svc->apply($p, $paid, 'status_check'))->toBe('amount_mismatch')
        ->and($svc->expireUnpaidOrders())->toBe(0)->and($o->fresh()->status->value)->toBe('pending_payment')
        ->and(PaymentIndex::applyFlag(Payment::query(), 'amount_mismatch')->count())->toBe(1);

    $svc->resolveReview($p->fresh(), staffWithRole('super_admin'), 'Given back by bank transfer');
    expect($svc->expireUnpaidOrders())->toBe(1)->and($o->fresh()->status->value)->toBe('cancelled');
});

it('keeps the held money on the finance list when the order is cancelled before it is resolved', function () {
    $o = undeliveredOrder($this->w);
    $p = madeOnline($o, ['status' => 'pending_payment', 'payment_due_at' => now()->addHour()]);
    app(PaymentService::class)->apply($p, new GatewayResult(true, 'paid', eventId: 'e1', paymentReference: $p->id, providerReference: 'TX9', amount: '1.00'), 'callback');
    $this->orders->cancelOrder($o->fresh(), $this->mgr, 'customer_request');

    expect($p->fresh()->status->value)->toBe('cancelled')->and($p->fresh()->metadata['late_capture']['amount'])->toBe('1.00')
        ->and(PaymentIndex::applyFlag(Payment::query(), 'needs_attention')->count())->toBe(1);
});

it('gives the job to another driver when the one who accepted it gives it up', function () {
    $this->w->a->update(['dispatch_mode' => 'auto']);
    $o = undeliveredOrder($this->w);
    $drivers = collect([driverFor([$this->w->a]), driverFor([$this->w->a])]);
    $f = $o->fulfillments->first();
    foreach ([FS::Accepted, FS::Preparing, FS::Ready] as $s) {
        $this->orders->transition($f->fresh(), $s, $this->mgr);
    }
    $first = Delivery::where('order_fulfillment_id', $f->id)->first() ?? app(DispatchService::class)->onFulfillmentReady($f->fresh());
    $giver = $drivers->firstWhere('id', $first->driver_id);
    $this->svc->accept($first->fresh(), $giver);
    $this->svc->cancel($first->fresh(), $giver, 'car broke down');

    $next = $f->fresh()->activeDelivery();
    expect($next->id)->not->toBe($first->id)->and($next->status->value)->toBe('assigned')->and($next->driver_id)->not->toBe($giver->id)
        ->and(DeliveryDecline::where('driver_id', $giver->id)->count())->toBe(1);

    // The second gives up too: it waits for a person, and going on duty again never brings it back to either of them.
    $second = $drivers->firstWhere('id', $next->driver_id);
    $this->svc->accept($next->fresh(), $second);
    $this->svc->cancel($next->fresh(), $second, 'sick');
    app(DispatchService::class)->assignWaiting($giver);
    expect($f->fresh()->activeDelivery()->status->value)->toBe('pending');
});

it('leaves the choice to the branch when a dispatcher cancels the delivery', function () {
    $this->w->a->update(['dispatch_mode' => 'auto']);
    [$f] = readyOrder($this->w);
    driverFor([$this->w->a]);
    $d = $f->activeDelivery() ?? $this->svc->create($f, $this->mgr);
    $this->svc->cancel($d, $this->mgr, 'wrong branch');
    expect(Delivery::where('order_fulfillment_id', $f->id)->whereNot('status', 'cancelled')->count())->toBe(0);
});

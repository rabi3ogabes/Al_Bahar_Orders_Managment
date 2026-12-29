<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Fulfillment\Models\PickupVerification;
use App\Domain\Fulfillment\Services\PickupService;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Orders\Services\OrderService;

/*
| The short code under the customer's QR ("K7M-4QX"): the pass API gives it, and the counter can type it instead of scanning
| (POST /admin/pickup/verify), at its own branch only, for a pass that is waiting and not expired, with wrong codes throttled per staff member.
*/

/** A pay-at-pickup order of branch A (2 + 1 items) with its pass issued; the customer stays signed in. Returns [order, part, world]. */
function shortCodeReadyPickup(?object $w = null): array
{
    $w ??= commerceWorld();
    actingAsCustomer($w->customer);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 2]);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => 1]);
    $order = Order::with('fulfillments.pickup')->find(quoteAndPlace(['fulfillment_type' => 'pickup', 'branch_id' => $w->a->id, 'payment_method' => 'pay_at_pickup'])->assertCreated()->json('data.order.id'));
    $f = $order->fulfillments->first();
    app(PickupService::class)->markReady($f, staffWithRole('pickup_employee', $w->a));

    return [$order->fresh(), $f->fresh(), $w];
}

function shortCodeOf(OrderFulfillment $f): string
{
    return app(PickupService::class)->pass($f->pickup->fresh())['manual_code'];
}

/** A code shaped right that is not this pass's code. */
function wrongShortCode(string $code): string
{
    return $code === 'K7M-4QX' ? 'K7M-4QY' : 'K7M-4QX';
}

function verifyCode(string $code, string $branchId)
{
    return test()->postJson('/api/v1/admin/pickup/verify', ['code' => $code, 'branch_id' => $branchId]);
}

it('gives the customer the short code with the QR, grouped like K7M-4QX, and a new pass gives a new code', function () {
    [$order, $f, $w] = shortCodeReadyPickup();

    $pass = $this->getJson("/api/v1/orders/{$order->id}/fulfillments/{$f->id}/pickup-pass")->assertOk()->json('data');
    expect($pass['manual_code'])->toMatch('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{3}-[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{3}$/')
        ->and($pass['manual_code'])->toBe(shortCodeOf($f))
        ->and($pass['qr_payload'])->toStartWith('ABPK1.')->and($pass['expires_at'])->not->toBeNull()->and($pass['status'])->toBe('ready')
        ->and($pass['branch']['id'])->toBe($w->a->id);
    // Asking again gives the same code (nothing random, nothing stored).
    $this->getJson("/api/v1/orders/{$order->id}/fulfillments/{$f->id}/pickup-pass")->assertOk()->assertJsonPath('data.manual_code', $pass['manual_code']);

    $this->travel(2)->seconds();
    app(PickupService::class)->reissue($f, staffWithRole('pickup_employee', $w->a), 'lost the phone');
    $new = $this->getJson("/api/v1/orders/{$order->id}/fulfillments/{$f->id}/pickup-pass")->assertOk()->json('data.manual_code');
    expect($new)->not->toBe($pass['manual_code']);

    actingAsStaff(staffWithRole('pickup_employee', $w->a));
    verifyCode($pass['manual_code'], $w->a->id)->assertStatus(422)->assertJsonPath('data.result', 'invalid_code');
    verifyCode($new, $w->a->id)->assertOk()->assertJsonPath('data.result', 'success');
});

it('verifies a typed short code at the counter in any case, with or without the dash, and the goods can be handed over', function () {
    [$order, $f, $w] = shortCodeReadyPickup();
    $code = shortCodeOf($f);
    $counter = actingAsStaff(staffWithRole('pickup_employee', $w->a));

    $typed = strtolower(str_replace('-', ' ', $code)); // "k7m 4qx"
    $res = verifyCode($typed, $w->a->id)->assertOk();
    expect($res->json('data.result'))->toBe('success')->and($res->json('data.reservation_id'))->toBe($f->pickup->id)
        ->and($res->json('data.order.number'))->toBe($order->number)->and($res->json('data.items'))->toHaveCount(2);
    verifyCode(str_replace('-', '', $code), $w->a->id)->assertOk()->assertJsonPath('data.result', 'success');

    expect(PickupVerification::where('result', 'success')->where('verified_by', $counter->id)->count())->toBe(2)
        ->and(AuditLog::where('action', 'pickup.verified_by_code')->first()?->metadata)->toMatchArray(['result' => 'success', 'via' => 'code']);

    $this->postJson("/api/v1/admin/pickup/{$f->pickup->id}/handover", ['collection' => ['tender' => 'cash', 'amount' => $order->grand_total]])
        ->assertOk()->assertJsonPath('data.status', 'collected');
    // Collected: the code stops working with the pass.
    verifyCode($code, $w->a->id)->assertStatus(422)->assertJsonPath('data.result', 'invalid_code')->assertJsonPath('data.reservation_id', null);
});

it('only counts at its own branch: another branch\'s counter is told the code does not match, and nothing is revealed', function () {
    [, $f, $w] = shortCodeReadyPickup();
    $code = shortCodeOf($f);

    actingAsStaff(staffWithRole('pickup_employee', $w->b));
    verifyCode($code, $w->b->id)->assertStatus(422)->assertJsonPath('data.result', 'invalid_code')->assertJsonPath('data.order', null);
    // Nor can branch B's staff ask at branch A.
    verifyCode($code, $w->a->id)->assertForbidden();
    // Someone with every branch (an admin) asking at branch B: still only B's passes.
    actingAsStaff(staffWithRole('admin'));
    verifyCode($code, $w->b->id)->assertStatus(422)->assertJsonPath('data.result', 'invalid_code');
    expect($f->pickup->fresh()->status)->toBe('ready');
});

it('stops working when the pass expires, like the QR', function () {
    [, $f, $w] = shortCodeReadyPickup();
    $code = shortCodeOf($f);
    $qr = app(PickupService::class)->pass($f->pickup->fresh())['qr_payload'];
    actingAsStaff(staffWithRole('pickup_employee', $w->a));

    $this->travel(config('platform.pickup.token_ttl_hours') - 1)->hours();
    verifyCode($code, $w->a->id)->assertOk();
    $this->travel(2)->hours();
    verifyCode($code, $w->a->id)->assertStatus(422)->assertJsonPath('data.result', 'invalid_code');
    verifyCode($qr, $w->a->id)->assertStatus(422)->assertJsonPath('data.result', 'expired');
});

it('locks typed codes after five wrong ones by the same person, for fifteen minutes; the QR and colleagues still work', function () {
    [, $f, $w] = shortCodeReadyPickup();
    $code = shortCodeOf($f);
    $qr = app(PickupService::class)->pass($f->pickup->fresh())['qr_payload'];
    $counter = staffWithRole('pickup_employee', $w->a);
    actingAsStaff($counter);

    foreach (range(1, PickupService::CODE_ATTEMPTS) as $_) {
        verifyCode(wrongShortCode($code), $w->a->id)->assertStatus(422)->assertJsonPath('data.result', 'invalid_code');
    }
    // Even the right code is refused now, and the answer says for how long.
    verifyCode($code, $w->a->id)->assertStatus(429)->assertJsonPath('code', 'pickup_code_locked')->assertJsonPath('context.minutes', PickupService::CODE_LOCK_MINUTES);
    expect(PickupVerification::where('verified_by', $counter->id)->where('result', 'invalid_code')->count())->toBe(PickupService::CODE_ATTEMPTS)
        ->and(AuditLog::where('action', 'pickup.verification_failed')->count())->toBe(PickupService::CODE_ATTEMPTS);
    // The QR is unguessable: scanning is never locked.
    verifyCode($qr, $w->a->id)->assertOk()->assertJsonPath('data.result', 'success');
    // A colleague is not locked by someone else's typing.
    actingAsStaff(staffWithRole('pickup_employee', $w->a));
    verifyCode($code, $w->a->id)->assertOk();

    actingAsStaff($counter);
    $this->travel(PickupService::CODE_LOCK_MINUTES - 1)->minutes();
    verifyCode($code, $w->a->id)->assertStatus(429);
    $this->travel(2)->minutes();
    verifyCode($code, $w->a->id)->assertOk()->assertJsonPath('data.result', 'success');
});

it('does not clear the count on a right code, so right and wrong codes cannot be mixed to keep guessing', function () {
    [, $f, $w] = shortCodeReadyPickup();
    $code = shortCodeOf($f);
    actingAsStaff(staffWithRole('pickup_employee', $w->a));

    foreach (range(1, PickupService::CODE_ATTEMPTS - 1) as $_) {
        verifyCode(wrongShortCode($code), $w->a->id)->assertStatus(422);
    }
    verifyCode($code, $w->a->id)->assertOk();
    verifyCode(wrongShortCode($code), $w->a->id)->assertStatus(422);
    verifyCode($code, $w->a->id)->assertStatus(429)->assertJsonPath('code', 'pickup_code_locked');
});

it('refuses a code two waiting passes share, without counting it as a wrong try', function () {
    [, $f1, $w] = shortCodeReadyPickup();
    [, $f2] = shortCodeReadyPickup($w);
    // Two passes with one code is about one chance in a million at a busy branch: force it.
    app()->instance(PickupService::class, new class(app(OrderService::class), app(ReservationService::class), app(AccessControl::class), app(AuditLogger::class)) extends PickupService
    {
        protected function manualCodeFor(string $reservationId, $issuedAt): string
        {
            return 'K7M4QX';
        }
    });
    $counter = actingAsStaff(staffWithRole('pickup_employee', $w->a));

    foreach (range(1, PickupService::CODE_ATTEMPTS + 1) as $_) {
        verifyCode('K7M-4QX', $w->a->id)->assertStatus(422)->assertJsonPath('data.result', 'ambiguous_code')->assertJsonPath('data.reservation_id', null);
    }
    expect(PickupVerification::where('verified_by', $counter->id)->where('result', 'ambiguous_code')->whereNull('pickup_reservation_id')->count())->toBe(PickupService::CODE_ATTEMPTS + 1)
        ->and([$f1->pickup->fresh()->status, $f2->pickup->fresh()->status])->toBe(['ready', 'ready']);

    // Once one of them is collected, the code is unique again.
    $f1->pickup->forceFill(['status' => 'collected', 'token_used_at' => now()])->save();
    verifyCode('K7M-4QX', $w->a->id)->assertOk()->assertJsonPath('data.reservation_id', $f2->pickup->id);
});

<?php

use App\Domain\Trust\Models\CustomerTrustEvent;

/** COD trust rules (docs/api/COD_TRUST.md): what the driver app records when a cash-on-delivery attempt fails. */
it('records a refusal from the driver app once per attempt, even when the step is sent twice', function () {
    $x = deliveryAt('out_for_delivery');
    $url = "/api/v1/admin/deliveries/{$x->delivery->id}/fail";
    $this->postJson($url, ['reason_code' => 'refused'])->assertOk();
    $this->postJson($url, ['reason_code' => 'refused'])->assertOk();
    $e = CustomerTrustEvent::sole();
    expect($e->user_id)->toBe($x->customer->id)->and($e->kind)->toBe('refused')->and($e->payment_method)->toBe('cod')->and($e->recorded_by)->toBe($x->driver->id);
});

it('does not record failures that are not the customer\'s doing', function () {
    $x = deliveryAt('out_for_delivery');
    $this->postJson("/api/v1/admin/deliveries/{$x->delivery->id}/fail", ['reason_code' => 'wrong_address'])->assertOk();
    expect(CustomerTrustEvent::count())->toBe(0);
});

<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\Services\Settings;
use App\Domain\Trust\Models\CustomerTrustEvent;
use App\Domain\Trust\Services\CodTrust;
use App\Livewire\Admin\Organization\SettingsIndex;
use App\Livewire\Admin\Sales\CustomerShow;
use App\Livewire\Admin\Trust\CustomerTrust;
use Livewire\Livewire;

/** COD trust rules (docs/api/COD_TRUST.md): refusals pause cash on delivery for a while; admins can override; nothing changes while it is off. */
function codTrustOn(array $settings = []): void
{
    app(Settings::class)->set('cod_trust.enabled', true);
    foreach ($settings as $k => $v) {
        app(Settings::class)->set('cod_trust.'.$k, $v);
    }
}

/** A refused cash-on-delivery order of the world's customer, $daysAgo days ago (as the driver app records it). */
function codRefusal(object $w, int $daysAgo = 1, string $kind = 'refused', string $method = 'cod'): Order
{
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => 1])->assertCreated();
    $order = Order::with('fulfillments')->find(quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id'));
    CustomerTrustEvent::create(['user_id' => $w->customer->id, 'order_id' => $order->id, 'order_fulfillment_id' => $order->fulfillments->first()->id,
        'kind' => $kind, 'reason_code' => $kind === 'refused' ? 'refused' : 'customer_unreachable', 'payment_method' => $method, 'occurred_at' => now()->subDays($daysAgo), 'amount' => $order->grand_total]);

    return $order;
}

function codOption(object $w): array
{
    test()->postJson('/api/v1/cart/items', ['variant_id' => $w->v2->id, 'quantity' => 1]);
    $q = test()->postJson('/api/v1/checkout/quote', ['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertOk()->json('data');

    return collect($q['payment_methods'])->firstWhere('code', 'cod') + ['_errors' => collect($q['errors'])->pluck('code')->all()];
}

beforeEach(function () {
    $this->w = commerceWorld();
});

it('pauses cash on delivery after the set number of refusals, with a polite reason in the quote', function () {
    codTrustOn();
    codRefusal($this->w);
    expect(codOption($this->w)['available'])->toBeTrue(); // one refusal: still fine

    codRefusal($this->w);
    $cod = codOption($this->w);
    expect($cod['available'])->toBeFalse()->and($cod['reason'])->toBe('cod_restricted')->and($cod['message'])->toBe(__('cod_trust.restricted'))
        ->and($cod['_errors'])->toContain('payment_method_unavailable');
    // The other ways to pay stay open.
    $this->postJson('/api/v1/checkout/quote', ['fulfillment_type' => 'pickup', 'branch_id' => $this->w->b->id, 'payment_method' => 'pay_at_pickup'])
        ->assertJsonPath('data.can_place_order', true);
    expect(app(CodTrust::class)->status($this->w->customer))->toMatchArray(['restricted' => true, 'counted' => 2, 'reason' => 'refusals']);
});

it('only counts refusals inside the window, and follows the set number', function () {
    codTrustOn(['refusals' => 3, 'window_days' => 30]);
    codRefusal($this->w, 40); // too old
    codRefusal($this->w, 5);
    codRefusal($this->w, 2);
    expect(codOption($this->w)['available'])->toBeTrue();
    codRefusal($this->w, 1);
    expect(codOption($this->w)['available'])->toBeFalse();

    $this->travel(31)->days(); // the window moves on: cash on delivery comes back by itself
    expect(codOption($this->w)['available'])->toBeTrue();
});

it('counts unreachable customers only when the setting says so, and never card orders or orders delivered in the end', function () {
    codTrustOn();
    codRefusal($this->w, 1, 'unreachable');
    codRefusal($this->w, 1, 'unreachable');
    expect(codOption($this->w)['available'])->toBeTrue();
    app(Settings::class)->set('cod_trust.count_unreachable', true);
    expect(codOption($this->w)['available'])->toBeFalse();

    app(Settings::class)->set('cod_trust.count_unreachable', false);
    codRefusal($this->w, 1, 'refused', 'sadad'); // already paid by card: costs the business nothing
    $taken = codRefusal($this->w);
    $taken->fulfillments->first()->forceFill(['status' => 'delivered'])->save(); // refused once, then taken on the next attempt
    expect(app(CodTrust::class)->status($this->w->customer)['counted'])->toBe(0)->and(codOption($this->w)['available'])->toBeTrue();
});

it('lets an admin always allow or always block cash on delivery for a customer, with a reason, audited', function () {
    codTrustOn();
    codRefusal($this->w);
    codRefusal($this->w);
    $admin = staffWithRole('admin');
    app(CodTrust::class)->setOverride($this->w->customer, 'allow', 'Long-standing customer, the refusals were our mistake', $admin);
    expect(codOption($this->w)['available'])->toBeTrue()
        ->and(AuditLog::where('action', 'customer.cod_override')->where('actor_id', $admin->id)->count())->toBe(1);

    app(CodTrust::class)->setOverride($this->w->customer, 'block', 'Repeated fake orders', $admin);
    CustomerTrustEvent::query()->delete();
    expect(codOption($this->w)['reason'])->toBe('cod_restricted')->and(app(CodTrust::class)->status($this->w->customer)['reason'])->toBe('blocked');

    app(CodTrust::class)->setOverride($this->w->customer, 'auto', 'Back to the rules', $admin);
    expect(codOption($this->w)['available'])->toBeTrue();
});

it('can refuse cash on delivery for a large first order, only while a limit is set', function () {
    codTrustOn(['first_order_max' => '100.00']);
    $cod = codOption($this->w);
    expect($cod['available'])->toBeFalse()->and($cod['reason'])->toBe('cod_first_order_limit')->and($cod['limits']['max']['amount'])->toBe('100.00');

    app(Settings::class)->set('cod_trust.first_order_max', '0.00');
    $first = quoteAndPlace(['address_id' => $this->w->address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.order.id');
    Order::whereKey($first)->update(['status' => 'completed']); // the first order went well
    app(Settings::class)->set('cod_trust.first_order_max', '100.00');
    expect(codOption($this->w)['available'])->toBeTrue(); // not a first order any more
});

it('changes nothing at checkout while the rules are off, but keeps the history', function () {
    codRefusal($this->w);
    codRefusal($this->w);
    codRefusal($this->w);
    app(CodTrust::class)->setOverride($this->w->customer, 'block', 'Testing', staffWithRole('admin'));
    app(Settings::class)->set('cod_trust.first_order_max', '1.00');
    expect(codOption($this->w)['available'])->toBeTrue()->and(app(CodTrust::class)->status($this->w->customer)['restricted'])->toBeFalse()
        ->and(app(CodTrust::class)->summary($this->w->customer)['refused'])->toBe(3);
});

it('shows the trust card on the customer page and saves an override from it', function () {
    codTrustOn();
    codRefusal($this->w);
    codRefusal($this->w);
    actingAsStaff(staffWithRole('admin'));
    Livewire::test(CustomerShow::class, ['customer' => $this->w->customer])->assertOk()->assertSeeHtml('data-testid="cod-paused"')
        ->set('tab', 'trust')->assertOk();
    Livewire::test(CustomerTrust::class, ['customer' => $this->w->customer])->assertOk()->assertSee(__('cod_trust.admin.kind.refused'))
        ->set('mode', 'allow')->set('reason', 'ok')->call('save')->assertHasErrors()
        ->set('reason', 'Known customer, verified by phone')->call('save')->assertHasNoErrors();
    expect(app(CodTrust::class)->status($this->w->customer)['mode'])->toBe('allow');

    actingAsStaff(staffWithRole('customer_support')); // can see, cannot change
    Livewire::test(CustomerTrust::class, ['customer' => $this->w->customer])->assertOk()->call('save')->assertForbidden();
});

it('keeps every COD trust setting editable in Settings', function () {
    actingAsStaff(staffWithRole('super_admin'));
    Livewire::test(SettingsIndex::class)->set('tab', 'cod_trust')->assertOk()
        ->set('values.cod_trust.cod_trust__enabled', true)->set('values.cod_trust.cod_trust__refusals', '3')->set('values.cod_trust.cod_trust__window_days', '60')
        ->set('values.cod_trust.cod_trust__first_order_max', '750.00')->call('save')->assertHasNoErrors();
    expect(app(CodTrust::class)->enabled())->toBeTrue()->and((int) app(Settings::class)->get('cod_trust.refusals'))->toBe(3)
        ->and((string) app(Settings::class)->get('cod_trust.first_order_max'))->toBe('750.00');
});

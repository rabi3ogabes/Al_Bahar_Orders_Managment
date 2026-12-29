<?php

use App\Domain\Kits\Models\Kit;
use App\Domain\Kits\Models\KitItem;
use App\Livewire\Admin\Kits\KitIndex;
use Livewire\Livewire;

it('lets marketing build a kit with a live saving example, and keeps sold kits', function () {
    $w = commerceWorld();
    $admin = staffWithRole('marketing_manager');

    $c = Livewire::actingAs($admin)->test(KitIndex::class)->assertOk()->assertSee('No kits yet')
        ->call('create')
        ->set('form.name_en', 'Laundry day')->set('form.name_ar', 'باقة الغسيل')
        ->call('addVariant', $w->v1->id)->call('addVariant', $w->v2->id)->set('items.1.quantity', 2)
        ->set('form.pricing_type', Kit::FIXED)->set('form.price', '1200.00')
        ->assertSeeHtml('data-kit-example')->assertSee('The customer saves');
    $c->call('save')->assertHasNoErrors();

    $kit = Kit::where('name_en', 'Laundry day')->firstOrFail();
    expect($kit->slug)->toBe('laundry-day')->and($kit->price)->toBe('1200.00')->and($kit->percent_off)->toBeNull()
        ->and(KitItem::where('kit_id', $kit->id)->orderBy('sort_order')->pluck('quantity')->all())->toBe([1, 2]);

    // A kit needs at least two items.
    Livewire::actingAs($admin)->test(KitIndex::class)->call('create')->set('form.name_en', 'One')->set('form.name_ar', 'واحد')
        ->call('addVariant', $w->v1->id)->set('form.percent_off', 10)->call('save');
    expect(Kit::where('name_en', 'One')->exists())->toBeFalse();

    // Sold kits stay: the delete button is gone and the service refuses.
    actingAsCustomer($w->customer);
    test()->postJson('/api/v1/cart/kits', ['kit_id' => $kit->id])->assertCreated();
    quoteAndPlace(['address_id' => $w->address->id, 'payment_method' => 'cod'])->assertCreated();
    Livewire::actingAs($admin)->test(KitIndex::class)->assertSee('Laundry day')->call('askDelete', $kit->id)->call('deleteKit');
    expect(Kit::whereKey($kit->id)->exists())->toBeTrue();
});

it('keeps kits to the people allowed to manage them', function () {
    Livewire::actingAs(staffWithRole('order_manager', commerceWorld()->a))->test(KitIndex::class)->assertForbidden();
});

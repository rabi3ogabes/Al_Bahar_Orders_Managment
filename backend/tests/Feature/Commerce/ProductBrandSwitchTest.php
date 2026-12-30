<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Organization\SettingsIndex;
use Livewire\Livewire;

// The dashboard switch "Show the brand name on products" (Settings → General & brand): off by default, served to the
// apps and the web store by /app-config, so product cards and pages hide the brand line until the owner turns it on.

it('is off by default and served by /app-config', function () {
    $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.show_product_brand', false);

    app(Settings::class)->set('customer_app.show_product_brand', true);
    $this->getJson('/api/v1/app-config')->assertJsonPath('data.show_product_brand', true);
});

it('can be switched in Settings → General & brand with an audit entry, by staff who may edit settings only', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    expect(SettingsIndex::schema()['general'])->toHaveKey('customer_app.show_product_brand');

    Livewire::test(SettingsIndex::class)->assertSet('values.general.customer_app__show_product_brand', false)
        ->set('values.general.customer_app__show_product_brand', true)->call('save')->assertHasNoErrors();
    expect((bool) app(Settings::class)->get('customer_app.show_product_brand'))->toBeTrue();
    $log = AuditLog::where('action', 'settings.updated')->latest('created_at')->first();
    expect($log->metadata['key'] ?? null)->toBe('customer_app.show_product_brand')->and($log->new_values['value'] ?? null)->toBeTrue();

    $this->actingAs(staffWithRole('auditor'));
    Livewire::test(SettingsIndex::class)->set('values.general.customer_app__show_product_brand', false)->call('save')->assertForbidden();
    expect((bool) app(Settings::class)->get('customer_app.show_product_brand'))->toBeTrue();
});

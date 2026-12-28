<?php

use App\Domain\Auctions\Models\Auction;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchDeliveryZone;
use App\Domain\Branches\Models\DeliverySlot;
use App\Domain\Branches\Models\DeliveryZone;
use App\Domain\Cms\Models\BrandTheme;
use App\Domain\Cms\Services\ThemeService;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Services\PaymentAlerts;
use App\Livewire\Admin\Auctions\AuctionConsole;
use App\Livewire\Admin\Branches\BranchEditor;
use App\Livewire\Admin\Content\ThemeIndex;
use App\Livewire\Admin\Finance\PaymentAlertIndex;
use App\Livewire\Admin\Insights\PartnerAccessPage;
use App\Livewire\Admin\Marketing\JourneyIndex;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->superAdmin()->create();
});

function customTheme(): BrandTheme
{
    return BrandTheme::create(['key' => 'promo-'.random_int(100, 999), 'kind' => 'custom', 'name_en' => 'Promo', 'name_ar' => 'عرض',
        'colors' => BrandTheme::where('key', 'qatar-maroon')->value('colors'), 'recur_start' => '12-10', 'recur_end' => '12-20', 'priority' => 100, 'is_enabled' => true]);
}

describe('appearance', function () {
    beforeEach(function () {
        app(ThemeService::class)->seedPresets();
        Cache::flush();
    });

    it('explains instead of failing when the look switched on by hand is deleted, and keeps it', function () {
        $t = customTheme();
        app(ThemeService::class)->force($t);
        Livewire::actingAs($this->admin)->test(ThemeIndex::class)->call('delete', $t->id)
            ->assertOk()->assertDispatched('toast', type: 'error', message: __('theme_admin.delete_live'));
        expect(BrandTheme::find($t->id))->not->toBeNull();
    });

    it('confirms a delete and an on/off switch with a translated toast', function () {
        $t = customTheme();
        Livewire::actingAs($this->admin)->test(ThemeIndex::class)
            ->call('toggle', $t->id)->assertDispatched('toast', type: 'success', message: __('admin.saved'))
            ->call('delete', $t->id)->assertDispatched('toast', type: 'success', message: __('admin.deleted'));
        expect(BrandTheme::find($t->id))->toBeNull();
    });

    it('previews the sample product with the price in the reader\'s format', function () {
        $this->actingAs($this->admin)->withSession(['locale' => 'ar'])->get(route('admin.appearance.index'))->assertOk()
            ->assertSee('سائل غسيل الأطباق')->assertSee('45.00 ر.ق')->assertDontSee('QAR 45.00');
    });
});

describe('branch editor', function () {
    it('confirms switching a zone and removing a time slot', function () {
        $branch = Branch::factory()->create();
        $link = BranchDeliveryZone::create(['branch_id' => $branch->id, 'delivery_zone_id' => DeliveryZone::factory()->create()->id, 'delivery_fee' => '15.00', 'priority' => 10]);
        $slot = DeliverySlot::create(['branch_id' => $branch->id, 'fulfillment_type' => 'delivery', 'day_of_week' => 2, 'starts_at' => '14:00', 'ends_at' => '16:00', 'capacity' => 5]);

        Livewire::actingAs($this->admin)->test(BranchEditor::class, ['branch' => $branch])
            ->call('toggleZone', $link->id)->assertDispatched('toast', type: 'success', message: __('admin.saved'))
            ->call('removeSlot', $slot->id)->assertDispatched('toast', type: 'success', message: __('admin.deleted'));
        expect($link->fresh()->is_active)->toBeFalse()->and($slot->fresh()->is_active)->toBeFalse();
    });

    it('labels the icon-only slot delete button and the cash-on-delivery column', function () {
        $branch = Branch::factory()->create();
        DeliverySlot::create(['branch_id' => $branch->id, 'fulfillment_type' => 'delivery', 'day_of_week' => 2, 'starts_at' => '14:00', 'ends_at' => '16:00', 'capacity' => 5]);
        Livewire::actingAs($this->admin)->test(BranchEditor::class, ['branch' => $branch])->set('tab', 'slots')
            ->assertSeeHtml('aria-label="'.__('admin.delete').'"');
        Livewire::actingAs($this->admin)->test(BranchEditor::class, ['branch' => $branch])->set('tab', 'zones')
            ->assertSee(__('branches.cod_enabled'))->assertDontSeeHtml('<th>COD</th>');
    });
});

it('names each role permission box in words, not by its internal key', function () {
    $role = Role::query()->where('key', 'branch_manager')->firstOrFail();
    $html = $this->actingAs($this->admin)->get(route('admin.roles.edit', $role))->assertOk()->getContent();
    expect($html)->not->toContain('aria-label="branches.view"')
        ->and(preg_match('/aria-label="[^"]+ · '.preg_quote(__('org_admin.action_view'), '/').'"/u', $html))->toBe(1);
});

it('translates and labels the rich-text toolbar', function () {
    app()->setLocale('ar');
    $html = Blade::render('<x-admin.rich-text id="body-ar" dir="rtl" wire:model="body" />');
    expect($html)->toContain('role="toolbar"')->toContain('aria-label="تنسيق النص"')->toContain('aria-label="عريض"')->toContain('aria-label="قائمة نقطية"')
        ->not->toContain('title="Bold"');
});

it('shows SKU in Arabic on the product editor', function () {
    $product = commerceWorld()->p1;
    $this->actingAs($this->admin)->withSession(['locale' => 'ar'])->get(route('admin.products.edit', $product))->assertOk()->assertSee('رمز المنتج');
});

it('shows journey revenue in the reader\'s money format', function () {
    app()->setLocale('ar');
    Livewire::actingAs($this->admin)->test(JourneyIndex::class)->assertSee('0.00 ر.ق')->assertDontSee('0.00 QAR');
    Livewire::actingAs($this->admin)->test(JourneyIndex::class, ['tab' => 'recovered'])->assertSee('0.00 ر.ق')->assertDontSee('0.00 QAR');
});

describe('decision windows ask a question and name the action', function () {
    it('on the test sign-in codes switch', function () {
        $this->actingAs($this->admin)->get(route('admin.providers.index'))->assertOk()
            ->assertSee('Turn off the test sign-in codes?')->assertSee('Turn off test codes');
    });

    it('in the auction console', function () {
        $w = auctionWorld();
        Livewire::actingAs($this->admin)->test(AuctionConsole::class, ['lot' => $w->lot])
            ->call('ask', 'cancel')->assertSee('Cancel this lot?')
            ->call('ask', 'block', $this->admin->id)->assertSee('Block this bidder?');
        expect($w->auction)->toBeInstanceOf(Auction::class);
        $this->actingAs($this->admin)->get(route('admin.auctions.edit', $w->auction))->assertOk()->assertSee('Cancel this auction?');
    });
});

describe('validation messages show next to their field', function () {
    it('on the partner form', function () {
        $c = Livewire::actingAs($this->admin)->test(PartnerAccessPage::class)->call('openCreate')
            ->set('contact', str_repeat('x', 200))->set('expiresOn', '2000-01-01')->call('savePartner')->assertHasErrors(['name', 'contact', 'expiresOn']);
        foreach (['name', 'contact', 'expiresOn'] as $field) {
            $c->assertSee($c->errors()->first($field));
        }
    });

    it('on the payment alert resolution note', function () {
        $alert = app(PaymentAlerts::class)->raise('charged_no_order', 'dash-review-1', null, 'SD0001', '50.00');
        expect($alert)->toBeInstanceOf(PaymentAlert::class);
        $c = Livewire::actingAs($this->admin)->test(PaymentAlertIndex::class)->call('askResolve', $alert->id)->set('note', 'ok')->call('resolve')->assertHasErrors(['note']);
        $c->assertSee($c->errors()->first('note'));
    });
});

it('dims and blocks a button while its request is running, so it cannot be sent twice', function () {
    expect(file_get_contents(resource_path('css/app.css')))->toContain(':is(.btn, .btn-primary, .btn-brass, .btn-secondary, .btn-ghost, .btn-danger)[data-loading]')
        ->toContain('form[data-loading] :is(button[type=submit], button:not([type]))');
});

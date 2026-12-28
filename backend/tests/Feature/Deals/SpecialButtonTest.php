<?php

use App\Domain\Cms\Services\AppFooterService;
use App\Domain\Cms\Services\ThemeService;
use App\Livewire\Admin\Content\AppFooterIndex;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// The Auctions / Offers button of the customer app's menu (Appearance > App footer): one of the two or neither, with its own icon or picture.

beforeEach(function () {
    Storage::fake('public');
    $this->seed(RolesAndPermissionsSeeder::class);
    app(ThemeService::class)->seedPresets();
    Cache::flush();
});

function specialPage()
{
    return Livewire::actingAs(staffWithRole('marketing_manager'))->test(AppFooterIndex::class);
}

/** @return array<string, array<string, mixed>> the switched-on items the app gets, by key */
function menuServed(): array
{
    return collect(test()->getJson('/api/v1/theme')->assertOk()->json('data.footer.items'))->where('enabled', true)->keyBy('key')->all();
}

function squarePicture(int $w = 300, int $h = 300): UploadedFile
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, (int) imagecolorallocate($im, 200, 40, 60));
    ob_start();
    imagepng($im);

    return UploadedFile::fake()->createWithContent('icon.png', (string) ob_get_clean());
}

it('switches between auctions and offers in the same place, even in a full menu', function () {
    $c = specialPage()->assertViewHas('special', 'auctions')->call('pickSpecial', 'deals')->assertViewHas('special', 'deals')->call('save')->assertHasNoErrors();
    expect(array_keys(menuServed()))->toBe(['home', 'categories', 'deals', 'cart', 'account']);
    $c->call('pickSpecial', 'auctions')->call('save')->assertHasNoErrors();
    expect(array_keys(menuServed()))->toBe(['home', 'categories', 'auctions', 'cart', 'account']);
});

it('turns both off, and back on in the same place with the same icon', function () {
    $c = specialPage()->call('pickIcon', 'crown')->call('pickSpecial', 'off')->assertViewHas('special', 'off')->call('save')->assertHasNoErrors();
    expect(array_keys(menuServed()))->toBe(['home', 'categories', 'cart', 'account']);
    $c->call('pickSpecial', 'auctions')->call('save')->assertHasNoErrors();
    expect(array_keys(menuServed()))->toBe(['home', 'categories', 'auctions', 'cart', 'account'])->and(menuServed()['auctions']['icon'])->toBe('crown');
});

it('keeps the button raised in the middle when it is switched, and flat after both were off', function () {
    $c = specialPage()->call('pickCenter', 'auctions')->call('pickSpecial', 'deals')->assertSet('form.center', 'deals')->call('save')->assertHasNoErrors();
    $this->getJson('/api/v1/theme')->assertJsonPath('data.footer.center', 'deals');
    $c->call('pickSpecial', 'off')->assertSet('form.center', 'none')->call('save')->assertHasNoErrors();
    $this->getJson('/api/v1/theme')->assertJsonPath('data.footer.center', 'none');
});

it('remembers the look of each button while switching before the save', function () {
    specialPage()->call('pickIcon', 'gift')->call('pickSpecial', 'deals')->assertViewHas('specialItem', fn ($i) => $i['icon'] === null)
        ->call('pickIcon', 'percent')->call('pickSpecial', 'auctions')->assertViewHas('specialItem', fn ($i) => $i['icon'] === 'gift')
        ->call('pickSpecial', 'deals')->assertViewHas('specialItem', fn ($i) => $i['icon'] === 'percent');
});

it('keeps only the chosen one when both were in the menu', function () {
    $items = array_map(fn ($k) => ['key' => $k, 'enabled' => true, 'icon' => null, 'label_en' => null, 'label_ar' => null], ['home', 'auctions', 'deals', 'cart']);
    app(AppFooterService::class)->save(['items' => $items] + app(AppFooterService::class)->defaults());
    specialPage()->assertViewHas('special', 'both')->call('pickSpecial', 'deals')->call('save')->assertHasNoErrors();
    expect(array_keys(menuServed()))->toBe(['home', 'deals', 'cart']);
    // Three are left: the last of the two cannot go, or the menu would be too small.
    specialPage()->call('pickSpecial', 'off')->assertViewHas('special', 'deals')->assertDispatched('toast');
});

it('says so when there is no room for the button', function () {
    $items = array_map(fn ($k) => ['key' => $k, 'enabled' => true, 'icon' => null, 'label_en' => null, 'label_ar' => null], ['home', 'categories', 'orders', 'cart', 'account']);
    app(AppFooterService::class)->save(['items' => $items] + app(AppFooterService::class)->defaults());
    specialPage()->assertViewHas('special', 'off')->call('pickSpecial', 'auctions')->assertViewHas('special', 'off')->assertDispatched('toast');
});

it('uses a ready-made design as the icon, and an app icon takes it away again', function () {
    $c = specialPage()->call('pickIcon', 'preset:dhow')->call('save')->assertHasNoErrors()->assertViewHas('dirty', false);
    $item = menuServed()['auctions'];
    expect($item['image_url'])->toStartWith('http')->toEndWith('brand/icon-presets/dhow.png')->and($item)->not->toHaveKey('image')->and($item['icon'])->toBeNull();
    $c->call('pickIcon', 'star')->call('save')->assertHasNoErrors();
    expect(menuServed()['auctions'])->not->toHaveKey('image_url')->toMatchArray(['icon' => 'star']);
});

it('uses an own picture, small and square, and cleans up the old ones', function () {
    $c = specialPage()->set('picture', squarePicture(900, 500))->assertViewHas('dirty', true)->call('save')->assertHasNoErrors()->assertSet('picture', null)->assertViewHas('dirty', false);
    $url = menuServed()['auctions']['image_url'];
    $file = Storage::disk('public')->files('footer-icon')[0];
    $info = getimagesizefromstring((string) Storage::disk('public')->get($file));
    expect($url)->toEndWith($file)->and([$info[0], $info[1], $info['mime']])->toBe([256, 256, 'image/webp']);

    $c->set('picture', squarePicture())->call('save')->set('picture', squarePicture())->call('save')->assertHasNoErrors();
    expect(Storage::disk('public')->files('footer-icon'))->toHaveCount(2)->and(menuServed()['auctions']['image_url'])->not->toBe($url);
    // Another icon in the item list wins over the picture.
    $c->set('form.items.2.icon', 'crown')->call('save')->assertHasNoErrors();
    expect(menuServed()['auctions'])->not->toHaveKey('image_url');
});

it('refuses unusable pictures and hand-made addresses', function () {
    foreach ([squarePicture(40, 40), UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')] as $bad) {
        specialPage()->set('picture', $bad)->assertHasErrors('picture')->assertSet('picture', null);
    }
    foreach (['https://evil.test/x.png', 'preset:nope', 'footer-icon/../../.env', '../x'] as $bad) {
        $form = app(AppFooterService::class)->defaults();
        $form['items'][2]['image'] = $bad;
        expect(fn () => app(AppFooterService::class)->save($form))->toThrow(ValidationException::class);
    }
    expect(Storage::disk('public')->files('footer-icon'))->toBe([]);
});

it('does not let read-only staff touch the button', function () {
    $c = Livewire::actingAs(staffWithRole('auditor'))->test(AppFooterIndex::class);
    $c->call('pickSpecial', 'off')->assertForbidden();
    Livewire::actingAs(staffWithRole('auditor'))->test(AppFooterIndex::class)->call('pickIcon', 'star')->assertForbidden();
});

it('has every icon and text in Arabic and English', function () {
    $en = require lang_path('en/footer_admin.php');
    $ar = require lang_path('ar/footer_admin.php');
    expect(array_diff(array_keys($en), array_keys($ar)))->toBe([]);
    foreach (AppFooterService::ICONS as $icon) {
        expect($en)->toHaveKey('icon_'.$icon)->and($ar)->toHaveKey('icon_'.$icon);
    }
});

<?php

use App\Domain\Branding\Services\SiteIconService;
use App\Domain\Identity\Models\User;
use App\Domain\Settings\Models\SystemSetting;
use App\Livewire\Admin\Organization\SiteIconPage;
use App\Support\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->dir = sys_get_temp_dir().'/albahar-icon-'.getmypid().'-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->dir);
    config(['platform.storefront_shell' => $this->dir.'/index.html']);
    file_put_contents($this->dir.'/index.html', '<!doctype html><html lang="en" dir="ltr"><head>'."\n"
        .'    <link rel="icon" type="image/svg+xml" href="/store/favicon.svg" />'."\n".'    <link rel="manifest" href="/store/manifest.webmanifest" />'."\n"
        .'    <link rel="apple-touch-icon" href="/store/icons/apple-touch-icon.png" />'."\n".'<title>Al Bahar</title></head><body><div id="root"></div></body></html>');
    file_put_contents($this->dir.'/manifest.webmanifest', json_encode(['id' => '/', 'name' => 'Al Bahar', 'start_url' => '/', 'icons' => [['src' => 'icons/icon-192.png']]]));
});

afterEach(fn () => File::deleteDirectory($this->dir));

/** A square PNG: one colour with a white middle, or a transparent edge. */
function iconPng(int $size = 600, bool $transparent = false, ?int $height = null): string
{
    $im = imagecreatetruecolor($size, $height ?? $size);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, $transparent ? imagecolorallocatealpha($im, 0, 0, 0, 127) : imagecolorallocate($im, 10, 90, 160));
    imagefilledrectangle($im, intdiv($size, 3), intdiv($size, 3), intdiv($size * 2, 3), intdiv($size * 2, 3), imagecolorallocate($im, 255, 255, 255));
    $path = tempnam(sys_get_temp_dir(), 'icon');
    imagepng($im, $path);

    return $path;
}

function iconUpload(int $size = 600, ?int $height = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent('icon.png', (string) file_get_contents(iconPng($size, false, $height)));
}

it('leaves the site exactly as it was while no icon is chosen', function () {
    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('/store/favicon.svg')->toContain('/store/manifest.webmanifest')->not->toContain('site-icon');
    $this->get('/site.webmanifest')->assertNotFound();
    $this->get('/admin/login')->assertOk()->assertSee('/favicon.ico', false)->assertSee('brand/logo-mark.svg', false);
});

it('lets the super admin change the icon: every size is made, and the store, its manifest and the dashboard use it', function () {
    $owner = User::factory()->superAdmin()->create();
    Livewire::actingAs($owner)->test(SiteIconPage::class)->assertOk()->set('image', iconUpload())->call('save')->assertHasNoErrors()->assertSet('image', null);

    $version = app(SiteIconService::class)->isCustom() ? SystemSetting::where('group', 'branding')->where('key', 'site_icon')->firstOrFail()->value['v'] : null;
    foreach (['favicon-32' => 32, 'mark-128' => 128, 'apple-touch-icon' => 180, 'icon-192' => 192, 'icon-512' => 512, 'icon-maskable-192' => 192, 'icon-maskable-512' => 512] as $name => $size) {
        $info = getimagesizefromstring((string) Storage::disk('public')->get("site-icon/$version/$name.png"));
        expect([$info[0], $info[1], $info['mime']])->toBe([$size, $size, 'image/png']);
    }

    auth()->logout();
    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain("site-icon/$version/favicon-32.png")->toContain("site-icon/$version/apple-touch-icon.png")->toContain('href="/site.webmanifest"')
        ->not->toContain('/store/favicon.svg')->not->toContain('/store/manifest.webmanifest');
    $manifest = $this->get('/site.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
    expect($manifest['id'])->toBe('/')->and($manifest['name'])->toBe('Al Bahar')->and($manifest['icons'])->toHaveCount(4)
        ->and($manifest['icons'][3]['purpose'])->toBe('maskable')->and($manifest['icons'][3]['src'])->toContain("site-icon/$version/icon-maskable-512.png");
    $this->get('/admin/login')->assertOk()->assertSee("site-icon/$version/favicon-32.png", false)->assertSee("site-icon/$version/mark-128.png", false);
    expect(DB::table('audit_logs')->where('action', 'settings.updated')->count())->toBe(1);
});

it('uses a new address for every upload and keeps only the icon in use and the one before it', function () {
    $svc = app(SiteIconService::class);
    $urls = [];
    foreach (range(1, 3) as $i) {
        $svc->replace(iconPng());
        $urls[] = $svc->url('icon-192.png');
    }
    expect(array_unique($urls))->toHaveCount(3)->and(Storage::disk('public')->directories('site-icon'))->toHaveCount(2);
});

it('goes back to the original icon', function () {
    $owner = User::factory()->superAdmin()->create();
    app(SiteIconService::class)->replace(iconPng());
    Livewire::actingAs($owner)->test(SiteIconPage::class)->call('restore');
    expect(app(SiteIconService::class)->isCustom())->toBeFalse()->and(app(SiteIconService::class)->faviconUrl())->toBe('/favicon.ico');
});

it('offers the ready-made designs next to the original one and puts the chosen one in use at once', function () {
    $svc = app(SiteIconService::class);
    $page = Livewire::actingAs(User::factory()->superAdmin()->create())->test(SiteIconPage::class)->assertViewHas('active', 'original');
    $urls = [];
    foreach (SiteIconService::PRESETS as $key) {
        expect(array_slice((array) getimagesize(SiteIconService::presetPath($key)), 0, 2))->toBe([1024, 1024]);
        $page->assertSee("data-icon-choice=\"$key\"", false)->call('choose', $key)->assertHasNoErrors()->assertViewHas('active', $key);
        expect($svc->activePreset())->toBe($key)->and($svc->isCustom())->toBeTrue();
        $urls[] = $svc->url('icon-192.png');
        // The very picture, not a neighbour: shrunk to 16 x 16 it looks the same as the design it was made from.
        $made = imagescale(imagecreatefromstring((string) Storage::disk('public')->get('site-icon/'.basename(dirname($svc->url('icon-512.png'))).'/icon-512.png')), 16, 16, IMG_BOX);
        $source = imagescale(imagecreatefrompng(SiteIconService::presetPath($key)), 16, 16, IMG_BOX);
        $off = 0;
        foreach (range(0, 255) as $i) {
            $a = imagecolorsforindex($made, (int) imagecolorat($made, $i % 16, intdiv($i, 16)));
            $b = imagecolorsforindex($source, (int) imagecolorat($source, $i % 16, intdiv($i, 16)));
            $off += abs($a['red'] - $b['red']) + abs($a['green'] - $b['green']) + abs($a['blue'] - $b['blue']);
        }
        expect($off / 256)->toBeLessThan(6);
    }
    expect(array_unique($urls))->toHaveCount(10)->and(Storage::disk('public')->directories('site-icon'))->toHaveCount(2);
    foreach (['en', 'ar'] as $lang) {
        foreach (['original', ...SiteIconService::PRESETS] as $key) {
            expect(Lang::has("site_icon_admin.preset_$key", $lang, false))->toBeTrue();
        }
    }

    $audits = DB::table('audit_logs')->where('action', 'settings.updated')->count();
    $svc->usePreset($svc->activePreset());
    expect(DB::table('audit_logs')->where('action', 'settings.updated')->count())->toBe($audits);

    $page->set('image', iconUpload())->call('save')->assertHasNoErrors()->assertViewHas('active', 'own');
    $page->call('restore')->assertViewHas('active', 'original');
});

it('refuses a design that does not exist, and anyone but the super admin', function () {
    Livewire::actingAs(User::factory()->superAdmin()->create())->test(SiteIconPage::class)->call('choose', '../../secret')->assertDispatched('toast', type: 'error');
    expect(app(SiteIconService::class)->isCustom())->toBeFalse();
    $owner = User::factory()->superAdmin()->create();
    $page = Livewire::actingAs($owner)->test(SiteIconPage::class);
    $owner->forceFill(['is_super_admin' => false])->save();
    $page->call('choose', 'dhow')->assertForbidden();
});

it('fills the square behind a transparent picture only where phones need it', function () {
    app(SiteIconService::class)->replace(iconPng(600, true), '#112233');
    $dir = Storage::disk('public')->directories('site-icon')[0];
    $corner = function (string $file) use ($dir) {
        $im = imagecreatefromstring((string) Storage::disk('public')->get("$dir/$file"));

        return imagecolorsforindex($im, imagecolorat($im, 0, 0));
    };
    expect($corner('icon-192.png')['alpha'])->toBe(127)
        ->and($corner('apple-touch-icon.png'))->toMatchArray(['red' => 0x11, 'green' => 0x22, 'blue' => 0x33, 'alpha' => 0])
        ->and($corner('icon-maskable-512.png'))->toMatchArray(['red' => 0x11, 'green' => 0x22, 'blue' => 0x33, 'alpha' => 0]);
});

it('refuses pictures that are not square, too small, or not pictures, and keeps the icon in use', function () {
    $page = Livewire::actingAs(User::factory()->superAdmin()->create())->test(SiteIconPage::class);
    $page->set('image', iconUpload(600, 500))->call('save')->assertHasErrors('image');
    $page->set('image', iconUpload(300))->call('save')->assertHasErrors('image');
    $page->set('image', UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->call('save')->assertHasErrors('image');
    $page->set('image', UploadedFile::fake()->createWithContent('icon.png', '<?php echo 1;'))->call('save')->assertHasErrors('image');
    $page->set('image', iconUpload())->set('background', 'red')->call('save')->assertHasErrors('background');
    expect(app(SiteIconService::class)->isCustom())->toBeFalse()->and(Storage::disk('public')->directories('site-icon'))->toBe([]);
    expect(fn () => app(SiteIconService::class)->replace(iconPng(300)))->toThrow(DomainException::class);
});

it('is closed to everyone but the super admin, including staff who may edit settings', function () {
    $admin = staffWithRole('admin');
    $this->actingAs($admin)->get(route('admin.site-icon'))->assertForbidden();
    Livewire::actingAs($admin)->test(SiteIconPage::class)->assertForbidden();
    $this->actingAs($admin)->get(route('admin.profile'))->assertOk()->assertDontSee(route('admin.site-icon'), false);

    // Rights taken away while the page is open: the action itself refuses.
    $owner = User::factory()->superAdmin()->create();
    $page = Livewire::actingAs($owner)->test(SiteIconPage::class)->assertOk();
    $owner->forceFill(['is_super_admin' => false])->save();
    $page->call('restore')->assertForbidden();
    expect(app(SiteIconService::class)->isCustom())->toBeFalse();

    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.site-icon'))->assertOk()->assertSee('Website icon');
});

it('has the same texts in Arabic and English', function () {
    expect(array_keys(require lang_path('ar/site_icon_admin.php')))->toBe(array_keys(require lang_path('en/site_icon_admin.php')));
});

<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Branding\Services\IntroWelcomeService;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Models\UserRole;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Organization\IntroWelcomePage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// The owner's own first page of the customer app's intro: Organization → "App first page", served as `intro.welcome` by GET /api/v1/app-config.

beforeEach(fn () => Storage::fake('public'));

/** A real picture file; $corner is the colour of its top left quarter. */
function welcomeUpload(int $w = 1200, int $h = 1500, string $type = 'jpeg', string $name = 'page.jpg'): UploadedFile
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, (int) imagecolorallocate($im, 20, 90, 160));
    imagefilledrectangle($im, 0, 0, intdiv($w, 2), intdiv($h, 2), (int) imagecolorallocate($im, 220, 30, 40));
    ob_start();
    $type === 'png' ? imagepng($im) : ($type === 'webp' ? imagewebp($im) : imagejpeg($im, null, 95));

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

function welcomePage()
{
    return Livewire::actingAs(staffWithRole('super_admin'))->test(IntroWelcomePage::class)->assertOk();
}

/** @param list<string> $keys A company-wide member of staff with only these permissions. */
function welcomeStaff(array $keys): User
{
    test()->seed(RolesAndPermissionsSeeder::class);
    $role = Role::create(['key' => 'w'.bin2hex(random_bytes(4)), 'name_en' => 'Limited', 'name_ar' => 'محدود', 'scope' => 'global', 'is_system' => false]);
    $role->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id'));
    $user = User::factory()->staff()->create();
    UserRole::create(['user_id' => $user->id, 'role_id' => $role->id, 'branch_id' => null]);

    return $user;
}

function welcomeServed(): ?array
{
    return test()->getJson('/api/v1/app-config')->assertOk()->assertJsonCount(3, 'data.intro.slides')->json('data.intro.welcome');
}

it('says null until a page is made, next to the three slides', function () {
    $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.intro.welcome', null);
    expect(array_keys($this->getJson('/api/v1/app-config')->json('data.intro')))->toBe(['slides', 'welcome']);
});

it('publishes a picture with words, in both languages', function () {
    welcomePage()->set('image', welcomeUpload())->set('form.enabled', true)->set('form.title_en', '  Hala  <b>Qatar</b> ')->set('form.title_ar', 'حيّاكم الله')
        ->set('form.body_en', 'Everything for home.')->set('form.body_ar', 'كل شي لبيتكم.')->call('save')->assertHasNoErrors()
        ->assertSet('image', null)->assertSet('form.title_en', 'Hala Qatar')->assertSee('data-live="1"', false);

    $w = welcomeServed();
    expect($w['layout'])->toBe('image_text')->and($w['title'])->toBe(['en' => 'Hala Qatar', 'ar' => 'حيّاكم الله'])
        ->and($w['body'])->toBe(['en' => 'Everything for home.', 'ar' => 'كل شي لبيتكم.'])
        ->and($w['image']['en'])->toBe($w['image']['ar'])->and($w['image']['en']['url'])->toStartWith('http')->toEndWith('.webp')
        ->and([$w['image']['en']['width'], $w['image']['en']['height']])->toBe([1200, 1500]);
    expect(getimagesizefromstring((string) Storage::disk('public')->get(Storage::disk('public')->files('intro-welcome')[0]))['mime'])->toBe('image/webp');
    expect(AuditLog::where('action', 'settings.updated')->count())->toBe(1);
});

it('publishes a picture on its own: words written before are kept for later but never sent', function () {
    welcomePage()->set('image', welcomeUpload())->set('form.enabled', true)->set('form.layout', 'image_only')->set('form.title_en', 'Kept')->call('save')->assertHasNoErrors();
    $w = welcomeServed();
    expect($w['layout'])->toBe('image_only')->and($w['title'])->toBe(['en' => null, 'ar' => null])->and($w['body'])->toBe(['en' => null, 'ar' => null]);
    expect(app(IntroWelcomeService::class)->page()['title']['en'])->toBe('Kept');
});

it('sends null for a language without words, never the other language', function () {
    welcomePage()->set('image', welcomeUpload())->set('form.enabled', true)->set('form.title_ar', 'أهلاً')->call('save')->assertHasNoErrors();
    expect(welcomeServed()['title'])->toBe(['en' => null, 'ar' => 'أهلاً']);
});

it('can have its own Arabic picture, and lose it again', function () {
    $page = welcomePage()->set('image', welcomeUpload())->set('image_ar', welcomeUpload(900, 900, 'png', 'ar.png'))->set('form.enabled', true)->set('form.layout', 'image_only')->call('save')->assertHasNoErrors();
    $w = welcomeServed();
    expect($w['image']['ar']['url'])->not->toBe($w['image']['en']['url'])->and($w['image']['ar']['width'])->toBe(900);

    $page->set('dropArabic', true)->call('save')->assertHasNoErrors()->assertSet('dropArabic', false);
    expect(welcomeServed()['image']['ar'])->toBe(welcomeServed()['image']['en']);
});

it('disappears from the app when it is turned off, and keeps everything for the next time', function () {
    $page = welcomePage()->set('image', welcomeUpload())->set('form.enabled', true)->set('form.title_en', 'Hala')->call('save');
    $url = welcomeServed()['image']['en']['url'];
    $page->set('form.enabled', false)->call('save')->assertHasNoErrors()->assertSee('data-live="0"', false);
    expect(welcomeServed())->toBeNull();
    $page->set('form.enabled', true)->call('save')->assertHasNoErrors();
    expect(welcomeServed()['image']['en']['url'])->toBe($url);
});

it('cannot be turned on without a picture, or with a text page that says nothing', function () {
    welcomePage()->set('form.enabled', true)->set('form.title_en', 'Hala')->call('save')->assertHasErrors('image');
    welcomePage()->set('image', welcomeUpload())->set('form.enabled', true)->call('save')->assertHasErrors('form.title_en');
    expect(welcomeServed())->toBeNull()->and(Storage::disk('public')->allFiles('intro-welcome'))->toBe([]);
    // A draft may be incomplete.
    welcomePage()->set('form.title_en', 'Later')->call('save')->assertHasNoErrors();
});

it('refuses files that are not usable pictures and changes nothing', function () {
    foreach ([
        UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'),
        UploadedFile::fake()->create('big.jpg', IntroWelcomeService::MAX_KB + 10, 'image/jpeg'),
        welcomeUpload(500, 900), welcomeUpload(700, 2400),
    ] as $bad) {
        welcomePage()->set('image', $bad)->assertHasErrors('image')->assertSet('image', null);
    }
    // The save checks again, and a good picture next to a bad one is not kept either.
    expect(fn () => app(IntroWelcomeService::class)->save(['enabled' => true, 'layout' => 'image_only'], welcomeUpload(), welcomeUpload(300, 300)))->toThrow(ValidationException::class);
    expect(welcomeServed())->toBeNull()->and(Storage::disk('public')->allFiles('intro-welcome'))->toBe([]);
});

it('refuses texts that are too long or carry control characters', function () {
    $page = welcomePage()->set('image', welcomeUpload())->set('form.enabled', true);
    $page->set('form.title_en', str_repeat('x', 41))->call('save')->assertHasErrors('form.title_en');
    $page->set('form.title_en', 'ok')->set('form.body_ar', "نص\x07")->call('save')->assertHasErrors('form.body_ar');
    $page->set('form.body_ar', '')->set('form.layout', 'video')->call('save')->assertHasErrors('form.layout');
    expect(welcomeServed())->toBeNull();
});

it('stores a large photo at phone size, the right way up, without its hidden data', function () {
    $file = welcomeUpload(3000, 2400);
    // Marks the photo as "turn me a quarter clockwise" (EXIF orientation 6), the way a phone held upright does.
    $jpeg = (string) file_get_contents($file->getRealPath());
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
    $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    welcomePage()->set('image', UploadedFile::fake()->createWithContent('photo.jpg', $jpeg))->set('form.layout', 'image_only')->set('form.enabled', true)->call('save')->assertHasNoErrors();

    $w = welcomeServed()['image']['en'];
    expect([$w['width'], $w['height']])->toBe([1440, 1800]);
    $bytes = (string) Storage::disk('public')->get(Storage::disk('public')->files('intro-welcome')[0]);
    $im = imagecreatefromstring($bytes);
    $at = fn (int $x, int $y) => imagecolorsforindex($im, imagecolorat($im, $x, $y));
    expect($at(1300, 100)['red'])->toBeGreaterThan(180)->and($at(100, 100)['red'])->toBeLessThan(70)->and($bytes)->not->toContain('Exif');
})->skip(! function_exists('exif_read_data'), 'needs the exif extension');

it('gives every new picture a new address and keeps only the last two', function () {
    $page = welcomePage()->set('form.enabled', true)->set('form.layout', 'image_only');
    $urls = [];
    foreach (range(1, 3) as $i) {
        $page->set('image', welcomeUpload())->call('save')->assertHasNoErrors();
        $urls[] = welcomeServed()['image']['en']['url'];
    }
    expect(array_unique($urls))->toHaveCount(3)->and(Storage::disk('public')->files('intro-welcome'))->toHaveCount(2);
});

it('never serves a damaged or hand-made setting', function (mixed $value) {
    app(Settings::class)->set(IntroWelcomeService::SETTING, $value);
    expect(welcomeServed())->toBeNull();
    welcomePage();
})->with([
    'text' => ['oops'],
    'no picture' => [['enabled' => true, 'layout' => 'image_only']],
    'path outside the folder' => [['enabled' => true, 'layout' => 'image_only', 'image' => ['path' => '../.env', 'width' => 10, 'height' => 10]]],
    'no size' => [['enabled' => true, 'layout' => 'image_only', 'image' => ['path' => 'intro-welcome/6f1f5f0e-1111-4222-8333-444455556666.webp']]],
]);

it('shows the page to staff who may see settings, and lets only those who may edit change it', function () {
    $viewer = welcomeStaff(['settings.view']);
    $this->actingAs($viewer)->get(route('admin.intro-welcome'))->assertOk()->assertSee('App first page');
    Livewire::actingAs($viewer)->test(IntroWelcomePage::class)->call('save')->assertForbidden();
    Livewire::actingAs($viewer)->test(IntroWelcomePage::class)->set('form.enabled', true)->assertForbidden();
    $this->actingAs(welcomeStaff(['orders.view']))->get(route('admin.intro-welcome'))->assertForbidden();
});

it('has the same texts in Arabic and English', function () {
    expect(array_keys(require lang_path('ar/intro_welcome_admin.php')))->toBe(array_keys(require lang_path('en/intro_welcome_admin.php')));
});

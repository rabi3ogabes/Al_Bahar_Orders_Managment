<?php

namespace App\Domain\Cms\Services;

use App\Domain\Branding\Services\SiteIconService;
use App\Domain\Settings\Services\Settings;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The customer app's bottom menu ("footer"): which of five looks it has and which destinations it shows, set from the
 * dashboard (Appearance > App footer). Stored as one plain array in the settings table (app.footer) and published inside
 * the public theme payload, so the apps pick it up with the colours. Everything is checked against fixed allow-lists.
 */
class AppFooterService
{
    public const SETTING = 'app.footer';

    public const DESIGNS = ['classic', 'floating', 'minimal', 'bubble', 'glass'];

    /** Where a footer item can lead. The app owns the route behind each key. */
    public const ITEMS = ['home', 'categories', 'auctions', 'deals', 'cart', 'account', 'orders', 'wishlist', 'search', 'support', 'notifications'];

    /** Icon keys the app can draw. Each item has a default one (see DEFAULT_ICONS). */
    public const ICONS = ['home', 'grid', 'gavel', 'bag', 'person', 'receipt', 'heart', 'search', 'headset', 'bell', 'tag', 'star', 'store', 'gift', 'flame', 'bolt', 'timer', 'crown', 'percent', 'megaphone', 'sparkles', 'truck'];

    public const DEFAULT_ICONS = [
        'home' => 'home', 'categories' => 'grid', 'auctions' => 'gavel', 'deals' => 'flame', 'cart' => 'bag', 'account' => 'person',
        'orders' => 'receipt', 'wishlist' => 'heart', 'search' => 'search', 'support' => 'headset', 'notifications' => 'bell',
    ];

    /**
     * The "middle button": which item the app draws as the raised round button in the exact middle of the bar. `none` is the plain bar (and what an
     * older saved footer, without the field, means). Only an item that is switched on can be the middle button; today that is Auctions or Deals.
     */
    public const CENTERS = ['none', 'auctions', 'deals'];

    /** The one button the owner switches between, or turns off altogether (pickSpecial on the dashboard page). */
    public const SPECIAL = ['auctions', 'deals'];

    /** Own pictures of a button, on the media disk: footer-icon/<uuid>.webp. The ready-made ones are the website icon designs, "preset:<key>". */
    public const PICTURE_FOLDER = 'footer-icon';

    public const PICTURE_MAX_KB = 4096;

    public const PICTURE_MIN = 96;

    private const PICTURE_SIZE = 256;

    public const MAX_ITEMS = 5;

    public const MIN_ENABLED = 3;

    public function __construct(private readonly Settings $settings, private readonly ThemeService $themes) {}

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return [
            'design' => 'classic', 'show_labels' => true, 'cart_badge' => true, 'accent' => null, 'center' => 'none',
            'items' => array_map(fn (string $k) => ['key' => $k, 'enabled' => true, 'icon' => null, 'label_en' => null, 'label_ar' => null], ['home', 'categories', 'auctions', 'cart', 'account']),
        ];
    }

    /** What the apps get: the saved footer, or the default when nothing valid is saved. Plain arrays only. @return array<string, mixed> */
    public function config(): array
    {
        $saved = $this->settings->get(self::SETTING);
        if (! is_array($saved)) {
            return $this->defaults();
        }
        try {
            return $this->validate($saved);
        } catch (ValidationException) {
            return $this->defaults();
        }
    }

    /**
     * Strict check of a footer config: allow-lists, at most 5 entries, at least 3 switched on, Home always there and on.
     * Returns the cleaned array (unknown fields dropped) or throws a ValidationException.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(array $input): array
    {
        $validator = Validator::make($input, [
            'design' => ['required', Rule::in(self::DESIGNS)],
            'show_labels' => ['required', 'boolean'],
            'cart_badge' => ['required', 'boolean'],
            'accent' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'center' => ['nullable', 'string', Rule::in(self::CENTERS)],
            'items' => ['required', 'array', 'min:'.self::MIN_ENABLED, 'max:'.self::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.key' => ['required', 'string', Rule::in(self::ITEMS), 'distinct'],
            'items.*.enabled' => ['required', 'boolean'],
            'items.*.icon' => ['nullable', 'string', Rule::in(self::ICONS)],
            'items.*.image' => ['nullable', 'string', 'regex:'.self::picturePattern()],
            'items.*.label_en' => ['nullable', 'string', 'max:20'],
            'items.*.label_ar' => ['nullable', 'string', 'max:20'],
        ]);
        $validator->after(function ($v) use ($input) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $items = array_values($input['items']);
            $enabled = array_filter($items, fn ($i) => filter_var($i['enabled'], FILTER_VALIDATE_BOOLEAN));
            if (count($enabled) < self::MIN_ENABLED) {
                $v->errors()->add('items', __('footer_admin.err_min_enabled', ['n' => self::MIN_ENABLED]));
            }
            if (! array_filter($enabled, fn ($i) => $i['key'] === 'home')) {
                $v->errors()->add('items', __('footer_admin.err_home'));
            }
            $center = (string) ($input['center'] ?? 'none');
            if ($center !== 'none' && ! array_filter($enabled, fn ($i) => $i['key'] === $center)) {
                $v->errors()->add('center', __('footer_admin.err_center', ['item' => __('footer_admin.item_'.$center)]));
            }
        });
        $data = $validator->validate();

        $label = fn ($v) => ($t = trim(strip_tags((string) $v))) === '' ? null : $t;

        return [
            'design' => $data['design'],
            'show_labels' => (bool) $data['show_labels'],
            'cart_badge' => (bool) $data['cart_badge'],
            'accent' => ! empty($data['accent']) ? strtoupper($data['accent']) : null,
            'center' => $data['center'] ?? 'none',
            'items' => array_map(fn (array $i) => [
                'key' => $i['key'], 'enabled' => (bool) $i['enabled'], 'icon' => $i['icon'] ?? null,
                'label_en' => $label($i['label_en'] ?? null), 'label_ar' => $label($i['label_ar'] ?? null),
            ] + (empty($i['image']) ? [] : ['image' => $i['image']]), array_values($data['items'])),
        ];
    }

    /**
     * Validates and stores the footer, and clears the public theme cache so the apps see it at once.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function save(array $input): array
    {
        $clean = $this->validate($input);
        $before = $this->pictures($this->config());
        $this->settings->set(self::SETTING, $clean);
        $this->themes->forget();
        // The pictures in use and the ones before them stay (a phone may hold the last answer for a minute); older ones go.
        $keep = [...$this->pictures($clean), ...$before];
        $this->disk()->delete(array_values(array_diff($this->disk()->files(self::PICTURE_FOLDER), $keep)));

        return $clean;
    }

    /** What the apps get: config() with the address of a button's own picture next to its icon (older apps draw the icon). @return array<string, mixed> */
    public function payload(): array
    {
        $config = $this->config();
        foreach ($config['items'] as $i => $item) {
            unset($config['items'][$i]['image']);
            if (! empty($item['image'])) {
                $config['items'][$i]['image_url'] = $this->pictureUrl($item['image']);
            }
        }

        return $config;
    }

    /** Absolute address of a button picture. */
    public function pictureUrl(?string $image): ?string
    {
        if ($image === null || preg_match(self::picturePattern(), $image) !== 1) {
            return null;
        }
        if (str_starts_with($image, 'preset:')) {
            return asset('brand/icon-presets/'.substr($image, 7).'.png');
        }
        $url = $this->disk()->url($image);

        return str_starts_with($url, '/') ? url($url) : $url;
    }

    /** Refuses a picture that cannot be used, before anything is stored. @throws ValidationException keyed `picture` */
    public static function checkPicture(UploadedFile $file): void
    {
        $min = self::PICTURE_MIN;
        Validator::make(['picture' => $file], ['picture' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::PICTURE_MAX_KB, "dimensions:min_width=$min,min_height=$min,max_width=5000,max_height=5000"]],
            ['picture.dimensions' => __('footer_admin.picture_size', ['min' => $min])], ['picture' => __('footer_admin.picture')])->validate();
        if (@getimagesize((string) $file->getRealPath()) === false) {
            throw ValidationException::withMessages(['picture' => __('footer_admin.picture_bad')]);
        }
    }

    /** Stores a button picture: the middle square of it, redrawn small. Returns its path; nothing uses it until the footer is saved with it. */
    public function storePicture(UploadedFile $file): string
    {
        self::checkPicture($file);
        $source = @imagecreatefromstring((string) file_get_contents((string) $file->getRealPath()));
        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages(['picture' => __('footer_admin.picture_bad')]);
        }
        [$w, $h] = [imagesx($source), imagesy($source)];
        $side = min($w, $h);
        $canvas = imagecreatetruecolor(self::PICTURE_SIZE, self::PICTURE_SIZE);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::PICTURE_SIZE, self::PICTURE_SIZE, $side, $side);
        ob_start();
        imagewebp($canvas, null, 90);
        $path = self::PICTURE_FOLDER.'/'.Str::uuid().'.webp';
        if (! $this->disk()->put($path, (string) ob_get_clean(), 'public')) {
            throw ValidationException::withMessages(['picture' => __('footer_admin.picture_bad')]);
        }

        return $path;
    }

    private static function picturePattern(): string
    {
        return '#^(preset:('.implode('|', SiteIconService::PRESETS).')|'.self::PICTURE_FOLDER.'/[0-9a-f-]{36}\.webp)$#D';
    }

    /** @param array<string, mixed> $config @return list<string> */
    private function pictures(array $config): array
    {
        return array_values(array_filter(array_column($config['items'], 'image')));
    }

    private function disk()
    {
        return Storage::disk(config('platform.media.disk'));
    }

    /** Puts the original five-tab footer back. @return array<string, mixed> */
    public function reset(): array
    {
        $this->settings->set(self::SETTING, $this->defaults());
        $this->themes->forget();

        return $this->defaults();
    }
}

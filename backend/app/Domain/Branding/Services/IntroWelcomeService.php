<?php

namespace App\Domain\Branding\Services;

use App\Domain\Settings\Services\Settings;
use App\Rules\IntroText;
use App\Support\DomainException;
use App\Support\IntroSlides;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The first page of the customer app's intro, made on the dashboard (Organization > App first page): a picture with a title and text, or a picture
 * alone. It comes BEFORE the three built-in slides (App\Support\IntroSlides) and is off until the owner turns it on; while it is off, or has no
 * picture, `GET /app-config` says `intro.welcome: null` and the app opens on its own slides as it always did.
 *
 * Everything is one setting (`customer_app.intro_welcome`), so a save is all or nothing. The Arabic picture is optional: a picture that has words in
 * it needs one per language, any other picture serves both. Pictures are redrawn as WebP (which drops everything else that was in the file) and get a
 * new name every time, because phones keep a picture by its address.
 *
 * @phpstan-type Picture array{path: string, width: int, height: int}
 * @phpstan-type Page array{enabled: bool, layout: string, title: array{en: string, ar: string}, body: array{en: string, ar: string}, image: Picture|null, image_ar: Picture|null}
 */
class IntroWelcomeService
{
    public const SETTING = 'customer_app.intro_welcome';

    public const LAYOUTS = ['image_text', 'image_only'];

    public const FOLDER = 'intro-welcome';

    public const MAX_KB = 8192;

    /** The shorter side of an upload must have at least this many pixels, or it looks soft on a phone. */
    public const MIN_SIDE = 600;

    /** The longer side of the stored picture. */
    public const MAX_EDGE = 1800;

    /** More pixels than this would take too much memory to open. */
    private const MAX_PIXELS = 50_000_000;

    /** Neither a ribbon nor a tower: the longer side is at most this many times the shorter one. */
    private const MAX_RATIO = 3;

    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private readonly Settings $settings) {}

    /** What is stored, whatever its state, in one known shape. @return Page */
    public function page(): array
    {
        $saved = $this->settings->get(self::SETTING);
        $saved = is_array($saved) ? $saved : [];
        $text = function (string $part) use ($saved): array {
            $row = is_array($saved[$part] ?? null) ? $saved[$part] : [];

            return ['en' => (string) IntroSlides::served($row['en'] ?? null, $part), 'ar' => (string) IntroSlides::served($row['ar'] ?? null, $part)];
        };

        return [
            'enabled' => ($saved['enabled'] ?? false) === true,
            'layout' => in_array($saved['layout'] ?? null, self::LAYOUTS, true) ? $saved['layout'] : self::LAYOUTS[0],
            'title' => $text('title'),
            'body' => $text('body'),
            'image' => $this->picture($saved['image'] ?? null),
            'image_ar' => $this->picture($saved['image_ar'] ?? null),
        ];
    }

    /**
     * The `intro.welcome` value of `GET /app-config`: null, or the page. Both languages always have a picture; a text is the admin's or null (then
     * that language shows the picture alone, never the other language's words).
     *
     * @return array{layout: string, image: array{en: array{url: string, width: int, height: int}, ar: array{url: string, width: int, height: int}}, title: array{en: string|null, ar: string|null}, body: array{en: string|null, ar: string|null}}|null
     */
    public function forApi(): ?array
    {
        $page = $this->page();
        if (! $page['enabled'] || $page['image'] === null) {
            return null;
        }
        $words = $page['layout'] === 'image_text';
        $image = fn (array $p): array => ['url' => (string) $this->url($p), 'width' => $p['width'], 'height' => $p['height']];
        $texts = fn (array $t): array => ['en' => $words && $t['en'] !== '' ? $t['en'] : null, 'ar' => $words && $t['ar'] !== '' ? $t['ar'] : null];

        return [
            'layout' => $page['layout'],
            'image' => ['en' => $image($page['image']), 'ar' => $image($page['image_ar'] ?? $page['image'])],
            'title' => $texts($page['title']),
            'body' => $texts($page['body']),
        ];
    }

    /** Absolute address of a stored picture. @param Picture|null $picture */
    public function url(?array $picture): ?string
    {
        if ($picture === null) {
            return null;
        }
        $url = $this->disk()->url($picture['path']);

        return str_starts_with($url, '/') ? url($url) : $url;
    }

    /**
     * Checks and stores the whole page. The picture in use stays unless a new one is sent; $dropArabic takes the Arabic one away.
     *
     * @param  array<string, mixed>  $input  enabled, layout, title_en, title_ar, body_en, body_ar
     * @return Page
     *
     * @throws ValidationException keyed by the input names, `image` and `image_ar`
     * @throws DomainException when a picture could not be stored
     */
    public function save(array $input, ?UploadedFile $image = null, ?UploadedFile $imageAr = null, bool $dropArabic = false): array
    {
        $current = $this->page();
        foreach (['title_en', 'title_ar', 'body_en', 'body_ar'] as $field) {
            $input[$field] = is_string($input[$field] ?? null) ? IntroSlides::clean($input[$field]) : '';
        }
        $rules = ['enabled' => ['required', 'boolean'], 'layout' => ['required', 'in:'.implode(',', self::LAYOUTS)]];
        foreach (IntroSlides::PARTS as $part) {
            foreach (IntroSlides::LANGS as $lang) {
                $rules["{$part}_{$lang}"] = ['nullable', 'string', 'max:'.IntroSlides::max($part), new IntroText];
            }
        }
        $clean = Validator::make($input, $rules, [], self::attributes())->validate();
        $enabled = filter_var($clean['enabled'], FILTER_VALIDATE_BOOL);
        $text = fn (string $field): string => (string) ($clean[$field] ?? '');

        if ($enabled && $image === null && $current['image'] === null) {
            throw ValidationException::withMessages(['image' => __('intro_welcome_admin.need_picture')]);
        }
        if ($enabled && $clean['layout'] === 'image_text' && $text('title_en').$text('title_ar').$text('body_en').$text('body_ar') === '') {
            throw ValidationException::withMessages(['title_en' => __('intro_welcome_admin.need_text')]);
        }

        $stored = [];
        try {
            foreach (['image' => $image, 'image_ar' => $imageAr] as $slot => $file) {
                if ($file !== null) {
                    $stored[$slot] = $this->store($file, $slot);
                }
            }
            $page = [
                'enabled' => $enabled,
                'layout' => $clean['layout'],
                'title' => ['en' => $text('title_en'), 'ar' => $text('title_ar')],
                'body' => ['en' => $text('body_en'), 'ar' => $text('body_ar')],
                'image' => $stored['image'] ?? $current['image'],
                'image_ar' => $stored['image_ar'] ?? ($dropArabic ? null : $current['image_ar']),
            ];
            if ($page !== $current) {
                $this->settings->set(self::SETTING, $page); // audited there
            }
        } catch (Throwable $e) {
            $this->disk()->delete(array_column($stored, 'path'));
            throw $e;
        }
        $this->prune([$page['image'], $page['image_ar'], $current['image'], $current['image_ar']]);

        return $page;
    }

    /**
     * Refuses a file that cannot be used, with the reason. The page calls it as soon as a picture is chosen, and the save calls it again. The size is
     * read from the header, so a small file that unpacks into a huge picture is refused before it takes any memory.
     *
     * @throws ValidationException
     */
    public static function check(UploadedFile $file, string $slot): string
    {
        Validator::make([$slot => $file], [$slot => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB]], [], self::attributes())->validate();
        $info = @getimagesize((string) $file->getRealPath());
        if (! $info || ! in_array($info['mime'], self::MIMES, true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$slot => __('intro_welcome_admin.unreadable')]);
        }
        if (min($info[0], $info[1]) < self::MIN_SIDE || max($info[0], $info[1]) > self::MAX_RATIO * min($info[0], $info[1])) {
            throw ValidationException::withMessages([$slot => __('intro_welcome_admin.wrong_size', ['min' => self::MIN_SIDE])]);
        }

        return $info['mime'];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        $names = ['image' => __('intro_welcome_admin.picture'), 'image_ar' => __('intro_welcome_admin.picture_ar')];
        foreach (IntroSlides::PARTS as $part) {
            foreach (IntroSlides::LANGS as $lang) {
                $names["{$part}_{$lang}"] = __("intro_admin.{$part}_label");
            }
        }

        return $names;
    }

    private function disk()
    {
        return Storage::disk(config('platform.media.disk'));
    }

    /** Only a file this service made: its own folder and name, with a sensible size. @return Picture|null */
    private function picture(mixed $value): ?array
    {
        if (! is_array($value) || preg_match('#^'.self::FOLDER.'/[0-9a-f-]{36}\.webp$#', (string) ($value['path'] ?? '')) !== 1) {
            return null;
        }
        [$width, $height] = [(int) ($value['width'] ?? 0), (int) ($value['height'] ?? 0)];

        return $width > 0 && $height > 0 ? ['path' => (string) $value['path'], 'width' => $width, 'height' => $height] : null;
    }

    /** @return Picture */
    private function store(UploadedFile $file, string $slot): array
    {
        $mime = self::check($file, $slot);
        $path = (string) $file->getRealPath();
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages([$slot => __('intro_welcome_admin.unreadable')]);
        }
        $image = $this->redraw($this->upright($image, $path, $mime));
        ob_start();
        $made = imagewebp($image, null, 86);
        $bytes = (string) ob_get_clean();
        $name = self::FOLDER.'/'.Str::uuid().'.webp';
        if (! $made || $bytes === '' || ! $this->disk()->put($name, $bytes, 'public')) {
            throw new DomainException(__('intro_welcome_admin.failed'));
        }

        return ['path' => $name, 'width' => imagesx($image), 'height' => imagesy($image)];
    }

    /** At most MAX_EDGE on the longer side, transparency kept. */
    private function redraw(GdImage $source): GdImage
    {
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_EDGE / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $canvas = imagecreatetruecolor($nw, $nh);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $canvas;
    }

    /** Applies the rotation a phone writes next to a photo, because that note is dropped with the rest. */
    private function upright(GdImage $image, string $file, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($file);
        $degrees = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        $turned = $degrees === 0 ? false : imagerotate($image, $degrees, 0);

        return $turned instanceof GdImage ? $turned : $image;
    }

    /** The pictures in use and the ones before them stay (a phone may still hold last minute's answer); the rest go. @param list<Picture|null> $keep */
    private function prune(array $keep): void
    {
        $keep = array_column(array_filter($keep), 'path');
        $this->disk()->delete(array_values(array_diff($this->disk()->files(self::FOLDER), $keep)));
    }
}

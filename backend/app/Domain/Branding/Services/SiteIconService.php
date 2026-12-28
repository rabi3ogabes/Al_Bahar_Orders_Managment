<?php

namespace App\Domain\Branding\Services;

use App\Domain\Settings\Services\Settings;
use App\Support\DomainException;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * The website icon the owner chose: browser tab, home-screen (PWA) icons and the round mark in the dashboard.
 *
 * One square picture is turned into every size at once, in a NEW folder per upload (site-icon/<version>/…): the files are served with a one year
 * cache, so a new address is what makes browsers fetch the new icon. The setting `branding.site_icon` holds the version in use; without it
 * every method answers with the icon that ships with the code. The icon of the phone apps is inside the app build and is not touched here.
 *
 * Besides an own picture there are ready-made designs (PRESETS, 1024 px files in public/brand/icon-presets). They go through the same path; their
 * version is worked out from the file, which is how the page knows which design is in use without a second setting that could disagree.
 */
class SiteIconService
{
    public const SETTING = 'branding.site_icon';

    public const MIN_SIZE = 512;

    public const MAX_SIZE = 4096;

    /** Shown behind a transparent picture where the platform needs a full square (Apple, maskable). The brand's maroon. */
    public const DEFAULT_BACKGROUND = '#8A1538';

    /** The ready-made designs, in the order the page shows them. Names: lang/{en,ar}/site_icon_admin.php `preset_<key>`. */
    public const PRESETS = ['sunset', 'dhow', 'bag', 'pearl', 'home', 'sofa', 'dallah', 'anchor', 'baa', 'wave'];

    private const FOLDER = 'site-icon';

    /** file name => [size, share of the canvas the picture fills, on a filled background] */
    private const FILES = [
        'favicon-32.png' => [32, 1.0, false],
        'mark-128.png' => [128, 1.0, false],
        'apple-touch-icon.png' => [180, 1.0, true],
        'icon-192.png' => [192, 1.0, false],
        'icon-512.png' => [512, 1.0, false],
        'icon-maskable-192.png' => [192, 0.8, true], // Android may cut everything outside the middle 80%
        'icon-maskable-512.png' => [512, 0.8, true],
    ];

    public function __construct(private readonly Settings $settings) {}

    public function isCustom(): bool
    {
        return $this->version() !== null;
    }

    /** Address of one generated file, or null while the original icon is in use. */
    public function url(string $file): ?string
    {
        $version = $this->version();

        return $version !== null && isset(self::FILES[$file]) ? $this->disk()->url(self::FOLDER."/$version/$file") : null;
    }

    public function faviconUrl(): string
    {
        return $this->url('favicon-32.png') ?? '/favicon.ico';
    }

    /** The round brand mark of the dashboard and the staff pages. */
    public function markUrl(): string
    {
        return $this->url('mark-128.png') ?? asset('brand/logo-mark.svg');
    }

    public function replace(string $path, string $background = self::DEFAULT_BACKGROUND): void
    {
        $this->publish($path, bin2hex(random_bytes(8)), $background);
    }

    /** Puts one of the ready-made designs in use. Choosing the one already in use changes nothing. */
    public function usePreset(string $key): void
    {
        if (! in_array($key, self::PRESETS, true)) {
            throw new DomainException(__('site_icon_admin.unknown_preset'));
        }
        if ($this->activePreset() !== $key) {
            $this->publish(self::presetPath($key), self::presetVersion($key), self::DEFAULT_BACKGROUND);
        }
    }

    /** The ready-made design in use, or null (the original icon, or an own picture). */
    public function activePreset(): ?string
    {
        $version = $this->version();
        foreach ($version === null ? [] : self::PRESETS as $key) {
            if (self::presetVersion($key) === $version) {
                return $key;
            }
        }

        return null;
    }

    public static function presetPath(string $key): string
    {
        return public_path("brand/icon-presets/$key.png");
    }

    private static function presetVersion(string $key): string
    {
        return substr((string) hash_file('sha256', self::presetPath($key)), 0, 16);
    }

    private function publish(string $path, string $version, string $background): void
    {
        $source = $this->open($path);
        foreach (self::FILES as $name => [$size, $scale, $filled]) {
            if (! $this->disk()->put(self::FOLDER."/$version/$name", $this->draw($source, $size, $scale, $filled ? $background : null), 'public')) {
                $this->disk()->deleteDirectory(self::FOLDER."/$version");
                throw new DomainException(__('site_icon_admin.failed'));
            }
        }
        $previous = $this->version();
        $this->settings->set(self::SETTING, $version); // audited there
        $this->prune([$version, $previous]);
    }

    /** Back to the icon that ships with the site. The files stay until the next upload, for pages that are still open. */
    public function reset(): void
    {
        if ($this->isCustom()) {
            $this->settings->set(self::SETTING, null);
        }
    }

    /** The store's web app manifest with the chosen icons. @param array<string, mixed> $manifest @return array<string, mixed> */
    public function manifest(array $manifest): array
    {
        if ($this->isCustom()) {
            $manifest['icons'] = [];
            foreach (['icon-192.png' => 'any', 'icon-512.png' => 'any', 'icon-maskable-192.png' => 'maskable', 'icon-maskable-512.png' => 'maskable'] as $file => $purpose) {
                $size = self::FILES[$file][0];
                $manifest['icons'][] = ['src' => $this->url($file), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];
            }
        }

        return $manifest;
    }

    private function version(): ?string
    {
        $version = $this->settings->get(self::SETTING);

        return is_string($version) && preg_match('/^[a-f0-9]{16}$/', $version) ? $version : null;
    }

    private function disk()
    {
        return Storage::disk(config('platform.media.disk'));
    }

    /** @param list<?string> $keep */
    private function prune(array $keep): void
    {
        foreach ($this->disk()->directories(self::FOLDER) as $directory) {
            if (! in_array(basename($directory), $keep, true)) {
                $this->disk()->deleteDirectory($directory);
            }
        }
    }

    /** The size is read from the header first, so a small file that unpacks into a huge picture is refused before it takes any memory. */
    private function open(string $path): GdImage
    {
        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new DomainException(__('site_icon_admin.unreadable'));
        }
        if ($info[0] !== $info[1] || $info[0] < self::MIN_SIZE || $info[0] > self::MAX_SIZE) {
            throw new DomainException(__('site_icon_admin.wrong_size', ['min' => self::MIN_SIZE, 'max' => self::MAX_SIZE]));
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            throw new DomainException(__('site_icon_admin.unreadable'));
        }
        imagepalettetotruecolor($image);

        return $image;
    }

    /** One PNG, redrawn pixel by pixel (nothing else that was inside the uploaded file is kept). */
    private function draw(GdImage $source, int $size, float $scale, ?string $background): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $fill = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($background !== null) {
            $corner = imagecolorsforindex($source, (int) imagecolorat($source, 0, 0));
            // An opaque picture brings its own background: its corner colour continues to the edge.
            [$r, $g, $b] = $corner['alpha'] === 0 ? [$corner['red'], $corner['green'], $corner['blue']] : sscanf($background, '#%02x%02x%02x');
            $fill = imagecolorallocate($canvas, $r, $g, $b);
        }
        imagefilledrectangle($canvas, 0, 0, $size, $size, $fill);
        imagealphablending($canvas, $background !== null);
        $inner = (int) round($size * $scale);
        $offset = intdiv($size - $inner, 2);
        imagecopyresampled($canvas, $source, $offset, $offset, 0, 0, $inner, $inner, imagesx($source), imagesy($source));

        ob_start();
        imagepng($canvas, null, 9);

        return (string) ob_get_clean();
    }
}

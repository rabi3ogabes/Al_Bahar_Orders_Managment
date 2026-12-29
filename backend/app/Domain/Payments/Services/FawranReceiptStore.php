<?php

namespace App\Domain\Payments\Services;

use App\Domain\Payments\Models\FawranTransfer;
use App\Support\DomainException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The screenshot of a Fawran transfer the customer sends with their report.
 *
 *  - Checked by its real content: jpeg, png or webp, at most 8 MB and a sane size.
 *  - DECODED and written again as a plain JPEG: every trace of the original (location, device, embedded data) is gone and the phone's rotation is
 *    applied. Kept large enough to read the small print of a bank screen.
 *  - Stored on the PRIVATE disk under fawran-receipts/{order}/{random}.jpg. Its path never leaves the server: staff open it through a short-lived signed
 *    URL (see {@see self::url()}) whose route checks their permission again.
 */
final class FawranReceiptStore
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    /** The longest side of a stored receipt, in pixels: a phone screenshot stays sharp, a camera photo of a screen is scaled down. */
    public const MAX_EDGE = 2400;

    /** Minutes a receipt link works. */
    public const URL_MINUTES = 10;

    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** The private disk: the same rule as the proofs of delivery and the claim photos (the public media disk is never used for evidence). */
    public function disk(): string
    {
        $disk = (string) config('platform.media.disk');

        return $disk === 'public' ? 'local' : $disk;
    }

    /**
     * Writes the cleaned picture and answers where it is (for the transfer row only).
     *
     * @return array{disk: string, path: string}
     *
     * @throws DomainException media_invalid when the file is not an acceptable picture
     */
    public function store(string $orderId, UploadedFile $file): array
    {
        if (! $file->isValid() || ! in_array($file->getMimeType(), self::MIMES, true) || $file->getSize() > self::MAX_BYTES) {
            throw DomainException::make('media_invalid');
        }
        $data = $this->reencode((string) $file->getRealPath());
        $path = 'fawran-receipts/'.$orderId.'/'.Str::uuid().'.jpg';
        Storage::disk($this->disk())->put($path, $data, ['visibility' => 'private', 'ContentType' => 'image/jpeg']);

        return ['disk' => $this->disk(), 'path' => $path];
    }

    /** Removes a stored receipt whose report could not be saved (the order changed while it was being processed). */
    public function discard(array $stored): void
    {
        rescue(fn () => Storage::disk($stored['disk'])->delete($stored['path']), report: false);
    }

    /** A link to the receipt that works for a few minutes; the route behind it checks the viewer's permission again. Null without a receipt. */
    public function url(FawranTransfer $t, bool $dashboard = false): ?string
    {
        if (! $t->hasReceipt()) {
            return null;
        }

        return URL::temporarySignedRoute($dashboard ? 'admin.fawran.receipt' : 'api.v1.admin.fawran-transfers.receipt', now()->addMinutes(self::URL_MINUTES), ['transfer' => $t->id]);
    }

    /** Streams the receipt. The caller has already decided the viewer may see it; a path that is not one the system wrote is refused. */
    public function response(FawranTransfer $t): Response
    {
        $disk = (string) $t->receipt_disk;
        $path = (string) $t->receipt_path;
        abort_unless(array_key_exists($disk, (array) config('filesystems.disks')), 404);
        abort_unless(preg_match('#^fawran-receipts/'.preg_quote($t->order_id, '#').'/[A-Za-z0-9._-]+$#', $path) === 1 && ! str_contains($path, '..'), 404);
        $storage = Storage::disk($disk);
        abort_unless($storage->exists($path), 404);

        return $storage->response($path, 'fawran-'.$t->id.'.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function reencode(string $file): string
    {
        $size = @getimagesize($file);
        // A tiny file can declare a gigantic canvas and exhaust memory when decoded.
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > 10000 || $size[1] > 10000 || $size[0] * $size[1] > 50_000_000) {
            throw DomainException::make('media_invalid');
        }
        $image = @imagecreatefromstring((string) file_get_contents($file));
        if (! $image instanceof GdImage) {
            throw DomainException::make('media_invalid');
        }
        $image = $this->upright($image, $file, (string) $size['mime']);
        [$w, $h] = [imagesx($image), imagesy($image)];
        if (max($w, $h) > self::MAX_EDGE) {
            $scale = self::MAX_EDGE / max($w, $h);
            $scaled = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC);
            if ($scaled instanceof GdImage) {
                $image = $scaled;
                [$w, $h] = [imagesx($image), imagesy($image)];
            }
        }
        // A picture with transparency becomes JPEG on a white background.
        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($flat, null, 88);

        return (string) ob_get_clean();
    }

    /** Applies the rotation a phone writes in the file (EXIF), because the metadata is dropped and the picture must still look the right way up. */
    private function upright(GdImage $image, string $file, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($file);
        $degrees = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        if ($degrees === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $degrees, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}

<?php

namespace App\Domain\Companies\Services;

use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Payments\Services\FawranReceiptStore;
use App\Support\DomainException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The commercial registration (CR) document a company sends with its application: a picture or a PDF, at most 5 MB.
 *  - Checked by its real content, never by its name. A picture is DECODED and written again as a plain JPEG (nothing of the original is kept);
 *    a PDF must start with the PDF signature and is kept as it is.
 *  - Stored on the PRIVATE disk under company-documents/{application}/{random}.{jpg|pdf}, never on the public media disk. Staff open it through
 *    a short-lived signed link whose route checks `companies.view` again; customers never get a link to it.
 */
final class CompanyDocumentStore
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_EDGE = 2400;

    public const URL_MINUTES = 10;

    private const IMAGES = ['image/jpeg', 'image/png', 'image/webp'];

    public function disk(): string
    {
        return app(FawranReceiptStore::class)->disk();
    }

    /**
     * @return array{disk: string, path: string, mime: string, size: int}
     *
     * @throws DomainException media_invalid when the file is not an acceptable picture or PDF
     */
    public function store(string $applicationId, UploadedFile $file): array
    {
        $mime = (string) $file->getMimeType();
        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES || $file->getSize() < 1) {
            throw DomainException::make('media_invalid');
        }
        if ($mime === 'application/pdf') {
            $data = (string) file_get_contents((string) $file->getRealPath());
            if (! str_starts_with($data, '%PDF-')) {
                throw DomainException::make('media_invalid');
            }
            $ext = 'pdf';
        } elseif (in_array($mime, self::IMAGES, true)) {
            $data = $this->reencode((string) $file->getRealPath());
            [$mime, $ext] = ['image/jpeg', 'jpg'];
        } else {
            throw DomainException::make('media_invalid');
        }
        $path = 'company-documents/'.$applicationId.'/'.Str::uuid().'.'.$ext;
        Storage::disk($this->disk())->put($path, $data, ['visibility' => 'private', 'ContentType' => $mime]);

        return ['disk' => $this->disk(), 'path' => $path, 'mime' => $mime, 'size' => strlen($data)];
    }

    /** @param  array{disk: string, path: string}  $stored */
    public function discard(array $stored): void
    {
        rescue(fn () => Storage::disk($stored['disk'])->delete($stored['path']), report: false);
    }

    /** A dashboard link to the document that works for a few minutes; the route checks `companies.view` again. Null without a document. */
    public function url(CompanyApplication $a): ?string
    {
        return $a->hasDocument() ? URL::temporarySignedRoute('admin.companies.document', now()->addMinutes(self::URL_MINUTES), ['application' => $a->id]) : null;
    }

    public function response(CompanyApplication $a): Response
    {
        $disk = (string) $a->document_disk;
        $path = (string) $a->document_path;
        abort_unless(array_key_exists($disk, (array) config('filesystems.disks')), 404);
        abort_unless(preg_match('#^company-documents/'.preg_quote($a->id, '#').'/[A-Za-z0-9-]+\.(jpg|pdf)$#', $path, $m) === 1, 404);
        $storage = Storage::disk($disk);
        abort_unless($storage->exists($path), 404);
        $pdf = $m[1] === 'pdf';

        return $storage->response($path, 'cr-'.Str::slug((string) $a->cr_number ?: $a->id).'.'.$m[1], [
            'Content-Type' => $pdf ? 'application/pdf' : 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            // A PDF opens in the browser's own viewer, inside a sandbox: no script of the file can run on the dashboard's origin.
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
        ]);
    }

    private function reencode(string $file): string
    {
        $size = @getimagesize($file);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > 10000 || $size[1] > 10000 || $size[0] * $size[1] > 50_000_000) {
            throw DomainException::make('media_invalid');
        }
        $image = @imagecreatefromstring((string) file_get_contents($file));
        if (! $image instanceof GdImage) {
            throw DomainException::make('media_invalid');
        }
        [$w, $h] = [imagesx($image), imagesy($image)];
        if (max($w, $h) > self::MAX_EDGE) {
            $scale = self::MAX_EDGE / max($w, $h);
            $scaled = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC);
            if ($scaled instanceof GdImage) {
                $image = $scaled;
                [$w, $h] = [imagesx($image), imagesy($image)];
            }
        }
        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($flat, null, 88);

        return (string) ob_get_clean();
    }
}

<?php

/*
 * Imports a supplier price list into the catalogue: brands, the category tree, the Size and Pack options,
 * products with a Single and a Box option per size, bilingual text, and photos.
 *
 * Photos come from Google Drive (link-shared files, by id). Each photo is centred on a square canvas of
 * its own background colour (the product fills 74% of the longer side, even margin, feathered edge) and
 * then stored through MediaService, which makes the WebP sizes the store and apps use.
 *
 * Run inside the app container, from the Laravel root:
 *   php import-price-list.php <payload.json> [--dry-run] [--only=P01,P02] [--images-dir=<dir>]
 *
 *   --dry-run      everything runs in one transaction that is rolled back; photos are fetched and framed
 *                  for the first product only, and nothing is written to storage.
 *   --only         import just these product keys.
 *   --images-dir   read photos from <dir>/<drive id>.<ext> instead of Google Drive (local testing).
 *
 * Safe to run again: a product whose SKU already exists is skipped.
 */

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAttribute;
use App\Domain\Catalog\Models\ProductAttributeValue;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\MediaService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$args = array_slice($argv, 1);
$payloadPath = $args[0] ?? null;
$dry = in_array('--dry-run', $args, true);
$only = null;
$imagesDir = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--only=')) {
        $only = array_filter(explode(',', substr($a, 7)));
    }
    if (str_starts_with($a, '--images-dir=')) {
        $imagesDir = rtrim(substr($a, 13), '/');
    }
}
if (! $payloadPath || ! is_file($payloadPath)) {
    fwrite(STDERR, "usage: php import-price-list.php <payload.json> [--dry-run] [--only=P01] [--images-dir=dir]\n");
    exit(2);
}
$payload = json_decode((string) file_get_contents($payloadPath), true, 512, JSON_THROW_ON_ERROR);

/** Fetch a photo's bytes from Drive (or the local test folder). */
function fetchImage(string $id, ?string $dir): string
{
    if ($dir) {
        foreach (glob($dir.'/'.$id.'.*') ?: [] as $f) {
            return (string) file_get_contents($f);
        }
        throw new RuntimeException("photo $id not in $dir");
    }
    $last = null;
    for ($try = 1; $try <= 3; $try++) {
        $r = Http::timeout(90)->get('https://drive.google.com/uc', ['export' => 'download', 'id' => $id]);
        if ($r->successful() && str_starts_with((string) $r->header('Content-Type'), 'image/')) {
            return $r->body();
        }
        $last = $r->status().' '.$r->header('Content-Type');
        sleep($try * 2);
    }
    throw new RuntimeException("photo $id could not be downloaded ($last)");
}

/**
 * Centre the product on a square canvas of the photo's own background colour.
 *
 * @return array{0: string, 1: array<string, mixed>} JPEG bytes and a short report
 */
function frameImage(string $bytes, float $fill = 0.74, int $threshold = 22): array
{
    $raw = @imagecreatefromstring($bytes);
    if ($raw === false) {
        throw new RuntimeException('not a readable image');
    }
    $w = imagesx($raw);
    $h = imagesy($raw);
    // Flatten any transparency onto white first.
    $src = imagecreatetruecolor($w, $h);
    imagefill($src, 0, 0, imagecolorallocate($src, 255, 255, 255));
    imagealphablending($src, true);
    imagecopy($src, $raw, 0, 0, 0, 0, $w, $h);
    imagedestroy($raw);

    // Background colour: per-channel median of the border strips.
    $b = max(2, intdiv(min($w, $h), 100));
    $step = max(1, intdiv(2 * ($w + $h) * $b, 6000));
    $ch = [[], [], []];
    $i = 0;
    $take = function (int $x, int $y) use ($src, &$ch, &$i, $step) {
        if ($i++ % $step) {
            return;
        }
        $c = imagecolorat($src, $x, $y);
        $ch[0][] = ($c >> 16) & 255;
        $ch[1][] = ($c >> 8) & 255;
        $ch[2][] = $c & 255;
    };
    for ($y = 0; $y < $b; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $take($x, $y);
            $take($x, $h - 1 - $y);
        }
    }
    for ($x = 0; $x < $b; $x++) {
        for ($y = 0; $y < $h; $y++) {
            $take($x, $y);
            $take($w - 1 - $x, $y);
        }
    }
    $bg = array_map(function (array $v) {
        sort($v);

        return $v[intdiv(count($v), 2)];
    }, $ch);

    // Product box, found on a small copy: rows and columns with enough pixels that differ from the background.
    $s = min(1.0, 500 / max($w, $h));
    $sw = max(1, (int) round($w * $s));
    $sh = max(1, (int) round($h * $s));
    $small = imagescale($src, $sw, $sh, IMG_BILINEAR_FIXED);
    $rows = array_fill(0, $sh, 0);
    $cols = array_fill(0, $sw, 0);
    for ($y = 0; $y < $sh; $y++) {
        for ($x = 0; $x < $sw; $x++) {
            $c = imagecolorat($small, $x, $y);
            $d = max(abs((($c >> 16) & 255) - $bg[0]), abs((($c >> 8) & 255) - $bg[1]), abs(($c & 255) - $bg[2]));
            if ($d > $threshold) {
                $rows[$y]++;
                $cols[$x]++;
            }
        }
    }
    imagedestroy($small);
    $minRow = max(2, (int) round($sw * 0.01));
    $minCol = max(2, (int) round($sh * 0.01));
    $ys = array_keys(array_filter($rows, fn ($n) => $n >= $minRow));
    $xs = array_keys(array_filter($cols, fn ($n) => $n >= $minCol));
    if (! $ys || ! $xs) {
        throw new RuntimeException('no product found in the photo');
    }
    $bx0 = max(0, (int) floor(min($xs) / $s));
    $by0 = max(0, (int) floor(min($ys) / $s));
    $bx1 = min($w, (int) ceil((max($xs) + 1) / $s));
    $by1 = min($h, (int) ceil((max($ys) + 1) / $s));
    $bw = $bx1 - $bx0;
    $bh = $by1 - $by0;

    $pad = (int) round(max($bw, $bh) * 0.04);
    $x0 = max(0, $bx0 - $pad);
    $y0 = max(0, $by0 - $pad);
    $x1 = min($w, $bx1 + $pad);
    $y1 = min($h, $by1 + $pad);

    $size = (int) max(1000, min(2000, round(max($bw, $bh) / $fill)));
    $scale = ($size * $fill) / max($bw, $bh);
    $cw = (int) round(($x1 - $x0) * $scale);
    $chh = (int) round(($y1 - $y0) * $scale);
    $ox = (int) round($size / 2 - (($bx0 + $bx1) / 2 - $x0) * $scale);
    $oy = (int) round($size / 2 - (($by0 + $by1) / 2 - $y0) * $scale);

    $canvas = imagecreatetruecolor($size, $size);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, $bg[0], $bg[1], $bg[2]));
    imagecopyresampled($canvas, $src, $ox, $oy, $x0, $y0, $cw, $chh, $x1 - $x0, $y1 - $y0);
    imagedestroy($src);

    // Feather the pasted edge into the fill colour so no seam can show.
    $f = max(4, (int) round($pad * $scale * 0.8));
    for ($y = max(0, $oy); $y < min($size, $oy + $chh); $y++) {
        $dy = min($y - $oy, $oy + $chh - 1 - $y);
        for ($x = max(0, $ox); $x < min($size, $ox + $cw); $x++) {
            $d = min($dy, $x - $ox, $ox + $cw - 1 - $x);
            if ($d >= $f) {
                if ($dy >= $f) {
                    $x = max($x, $ox + $cw - $f - 1); // skip the untouched middle of this row
                }

                continue;
            }
            $t = $d / $f;
            $t = $t * $t * (3 - 2 * $t);
            $c = imagecolorat($canvas, $x, $y);
            $r = (int) round($bg[0] + ((($c >> 16) & 255) - $bg[0]) * $t);
            $g = (int) round($bg[1] + ((($c >> 8) & 255) - $bg[1]) * $t);
            $bb = (int) round($bg[2] + (($c & 255) - $bg[2]) * $t);
            imagesetpixel($canvas, $x, $y, ($r << 16) | ($g << 8) | $bb);
        }
    }

    ob_start();
    imagejpeg($canvas, null, 92);
    $out = (string) ob_get_clean();
    imagedestroy($canvas);

    return [$out, ['source' => "{$w}x{$h}", 'background' => sprintf('#%02x%02x%02x', ...$bg), 'product_share_before' => round(max($bw / $w, $bh / $h), 2), 'output' => "{$size}x{$size}"]];
}

/** Turn framed JPEG bytes into an upload MediaService accepts. */
/** Temporary files made for uploads, removed when the script ends. */
$tempFiles = [];

function asUpload(string $jpeg, string $name): UploadedFile
{
    global $tempFiles;
    $base = tempnam(sys_get_temp_dir(), 'imp');
    $path = $base.'.jpg';
    file_put_contents($path, $jpeg);
    array_push($tempFiles, $base, $path);

    return new UploadedFile($path, $name, 'image/jpeg', null, true);
}

register_shutdown_function(function () use (&$tempFiles) {
    foreach ($tempFiles as $f) {
        @unlink($f);
    }
});

$actor = User::where('name', $payload['actor_name'] ?? 'Al Bahar Admin')->first();
if (! $actor) {
    fwrite(STDERR, "actor user not found\n");
    exit(1);
}
Auth::setUser($actor);

$products = app(ProductService::class);
$media = app(MediaService::class);
$categories = app(CategoryService::class);
$audit = app(AuditLogger::class);
$report = ['categories_created' => [], 'created' => [], 'skipped' => [], 'failed' => [], 'photos' => 0];
$t0 = microtime(true);

DB::beginTransaction();
try {
    // 1. Options: Size and Pack, with their values.
    $attr = [];
    $values = [];
    foreach ($payload['attributes'] as $a) {
        $attr[$a['code']] = ProductAttribute::firstOrCreate(['code' => $a['code']], [
            'name_en' => $a['name_en'], 'name_ar' => $a['name_ar'], 'type' => 'select',
            'is_filterable' => $a['is_filterable'], 'is_variant_axis' => true, 'sort_order' => $a['sort_order'],
        ]);
        foreach ($a['values'] as $v) {
            $values[$a['code']][$v['code']] = ProductAttributeValue::firstOrCreate(
                ['product_attribute_id' => $attr[$a['code']]->id, 'code' => $v['code']],
                ['value_en' => $v['value_en'], 'value_ar' => $v['value_ar'], 'sort_order' => $v['sort_order']],
            );
        }
    }

    // 2. Brands.
    $brands = [];
    foreach ($payload['brands'] as $br) {
        $brand = Brand::where('slug', $br['slug'])->first();
        if (! $brand) {
            $brand = Brand::create(['slug' => $br['slug'], 'name_en' => $br['name_en'], 'name_ar' => $br['name_ar'], 'status' => 'active', 'sort_order' => $br['sort_order']]);
            $audit->log('catalog.brand_created', $brand, [], ['slug' => $brand->slug, 'source' => 'price_list_import']);
        }
        $brands[$br['key']] = $brand;
    }

    // 3. The category tree, parents first. A category whose slug already exists is used as it is (never changed here);
    //    a new one is created with the payload's status, so a whole new tree can wait hidden until the switch.
    $cats = [];
    foreach ($payload['categories'] as $c) {
        $existing = Category::where('slug', $c['slug'])->first();
        if ($existing) {
            $cats[$c['key']] = $existing;

            continue;
        }
        $parent = $c['parent'] ?? null;
        if ($parent !== null && ! isset($cats[$parent])) {
            throw new RuntimeException("category '{$c['key']}': parent '{$parent}' must come before it");
        }
        $cats[$c['key']] = $categories->create([
            'parent_id' => $parent === null ? null : $cats[$parent]->id, 'slug' => $c['slug'], 'sort_order' => $c['sort_order'],
            'status' => $c['status'] ?? 'active',
            'translations' => [
                'en' => ['name' => $c['name_en'], 'description' => $c['description_en'] ?? null],
                'ar' => ['name' => $c['name_ar'], 'description' => $c['description_ar'] ?? null],
            ],
        ]);
        $report['categories_created'][] = $c['slug'];
    }

    // 4. Products.
    $photoTested = false;
    foreach ($payload['products'] as $p) {
        if ($only && ! in_array($p['key'], $only, true)) {
            continue;
        }
        if (Product::where('sku', $p['sku'])->exists()) {
            $report['skipped'][] = $p['key'].' '.$p['sku'];

            continue;
        }
        try {
            // Each product in its own nested transaction (a savepoint): one bad product is rolled back alone.
            $made = DB::transaction(function () use ($p, $values, $products, $media, $cats, $brands, $dry, $imagesDir, &$photoTested, &$report) {
                $variants = [];
                foreach ($p['sizes'] as $size) {
                    foreach (['single', 'box'] as $pack) {
                        $o = $size[$pack];
                        $variants[] = [
                            'sku' => $o['sku'], 'name_en' => $o['name_en'], 'name_ar' => $o['name_ar'], 'price' => $o['price'], 'status' => 'active',
                            'attribute_value_ids' => [$values['size'][$size['size_code']]->id, $values['pack'][$pack]->id],
                        ];
                    }
                }
                $product = $products->create([
                    'sku' => $p['sku'], 'price' => $variants[0]['price'], 'status' => $p['status'] ?? 'active', 'currency' => 'QAR',
                    'category_id' => $cats[$p['category']]->id, 'brand_id' => $brands[$p['brand']]->id,
                    'available_in_all_branches' => true, 'tags' => $p['tags'] ?? null,
                    'translations' => $p['translations'], 'variants' => $variants,
                ]);
                $bySku = $product->variants->keyBy('sku');

                // Photos: one size's photos belong to that size's Single and Box options; a product with one size keeps them product-wide.
                $multi = count($p['sizes']) > 1;
                foreach ($p['sizes'] as $size) {
                    foreach ($size['images'] as $n => $img) {
                        if ($dry && $photoTested) {
                            continue;
                        }
                        [$jpeg, $info] = frameImage(fetchImage($img['id'], $imagesDir));
                        if ($dry) {
                            $report['photo_test'][] = $p['key'].' '.$img['title'].' '.json_encode($info);

                            continue;
                        }
                        $alt = [$p['translations']['en']['name'].($multi ? ', '.$size['single']['name_en'] : ''), $p['translations']['ar']['name'].($multi ? '، '.$size['single']['name_ar'] : '')];
                        $file = Str::slug($p['translations']['en']['name']).'-'.Str::slug($size['single']['name_en']).'-'.($n + 1).'.jpg';
                        $targets = $multi ? [$bySku[$size['single']['sku']]->id, $bySku[$size['box']['sku']]->id] : [null];
                        foreach ($targets as $variantId) {
                            $media->storeProductImage($product, asUpload($jpeg, $file), $variantId, $alt[0], $alt[1]);
                            $report['photos']++;
                        }
                    }
                }
                if ($dry && ! $photoTested) {
                    $photoTested = true;
                }

                return count($variants);
            });
            $report['created'][] = $p['key'].' '.$p['sku'].' '.$p['translations']['en']['name'].' ('.$made.' options)';
        } catch (Throwable $e) {
            $report['failed'][] = $p['key'].' '.$p['sku'].': '.$e->getMessage();
        }
    }

    if (! $dry) {
        $audit->log('catalog.price_list_imported', null, [], [
            'source' => $payload['source'], 'created' => count($report['created']), 'skipped' => count($report['skipped']),
            'failed' => count($report['failed']), 'photos' => $report['photos'],
        ]);
    }
    $dry ? DB::rollBack() : DB::commit();
} catch (Throwable $e) {
    DB::rollBack();
    fwrite(STDERR, 'STOPPED, nothing saved: '.$e->getMessage()."\n");
    exit(1);
}

$report['mode'] = $dry ? 'dry-run (rolled back)' : 'committed';
$report['seconds'] = round(microtime(true) - $t0, 1);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";

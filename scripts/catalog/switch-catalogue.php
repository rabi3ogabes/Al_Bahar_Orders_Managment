<?php

/**
 * Puts a newly imported catalogue live and retires the old one, in one transaction, so shoppers never see a
 * mixed or empty store:
 *   - the payload's categories become visible, in the payload's order, with their descriptions and artwork;
 *   - the payload's products (imported as drafts) become active and are marked as new arrivals; the plan's
 *     picks are featured ("Curated for you");
 *   - every other product that is not archived yet is archived (kept with its orders, invoices and stock history;
 *     it can be restored from the dashboard);
 *   - the plan's old categories and brands are hidden once nothing visible is left in them;
 *   - "Shop by room" is pointed at the new categories;
 *   - the category, room and home caches are dropped.
 * Every product, category, brand and room change goes through the services' audit trail.
 *
 * Run from the Laravel app root (the app container's /var/www/html):
 *   php switch-catalogue.php <payload.json> <plan.json> [--dry-run] [--art-dir=<dir>] [--force]
 *
 *   --dry-run   everything runs in a transaction that is rolled back; no artwork is written.
 *   --art-dir   folder with the category artwork, one <slug>.webp per entry of the plan's "art" list.
 *   --force     archive even when the number of old products differs from the plan's expect_archive.
 */

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Room;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Catalog\Services\RoomService;
use App\Domain\Cms\Services\HomepageService;
use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$args = array_slice($argv, 1);
$dry = in_array('--dry-run', $args, true);
$force = in_array('--force', $args, true);
$artDir = null;
$files = [];
foreach ($args as $a) {
    if (str_starts_with($a, '--art-dir=')) {
        $artDir = rtrim(substr($a, 10), '/');
    } elseif (! str_starts_with($a, '--')) {
        $files[] = $a;
    }
}
if (count($files) !== 2) {
    fwrite(STDERR, "usage: php switch-catalogue.php <payload.json> <plan.json> [--dry-run] [--art-dir=dir] [--force]\n");
    exit(2);
}
$payload = json_decode(file_get_contents($files[0]), true, 512, JSON_THROW_ON_ERROR);
$plan = json_decode(file_get_contents($files[1]), true, 512, JSON_THROW_ON_ERROR);

$fail = function (string $why): never {
    fwrite(STDERR, "stopped: {$why}\n");
    exit(1);
};

$actor = User::where('name', $plan['actor_name'] ?? 'Al Bahar Admin')->first() ?? $fail('actor user not found');
Auth::setUser($actor);

// Preflight: everything the switch needs must already be there, before anything changes.
$newSkus = array_column($payload['products'], 'sku');
$new = Product::whereIn('sku', $newSkus)->get();
if ($new->count() !== count($newSkus)) {
    $fail('missing imported products: '.implode(', ', array_diff($newSkus, $new->pluck('sku')->all())));
}
$cats = [];
foreach ($payload['categories'] as $c) {
    $cats[$c['slug']] = Category::where('slug', $c['slug'])->first() ?? $fail("category {$c['slug']} not found");
}
$art = [];
foreach ($plan['art'] ?? [] as $slug) {
    if (! isset($cats[$slug])) {
        $fail("artwork for unknown category {$slug}");
    }
    if ($artDir === null) {
        continue;
    }
    $bytes = @file_get_contents("{$artDir}/{$slug}.webp");
    $info = $bytes === false ? false : @getimagesizefromstring($bytes);
    if (! $info || $info['mime'] !== 'image/webp') {
        $fail("artwork {$artDir}/{$slug}.webp missing or not a webp image");
    }
    $art[$slug] = $bytes;
}
$old = Product::whereNotIn('sku', $newSkus)->where('status', '!=', 'archived')->get();
if (! $force && $old->count() !== (int) ($plan['expect_archive'] ?? -1)) {
    $fail("{$old->count()} old products to archive, the plan expects ".($plan['expect_archive'] ?? '?').' (use --force if that is right)');
}

$products = app(ProductService::class);
$categories = app(CategoryService::class);
$audit = app(AuditLogger::class);
$disk = Storage::disk(config('platform.media.disk'));
$version = $plan['art_version'] ?? date('Ym');
$report = ['categories_shown' => [], 'artwork' => [], 'products_live' => 0, 'featured' => [], 'archived' => [], 'categories_hidden' => [],
    'kept_visible' => [], 'brands_hidden' => [], 'rooms' => []];
$t0 = microtime(true);

// Artwork first, under a new name each time (the files are not part of the transaction, and a new name never shows a cached old picture).
if (! $dry) {
    foreach ($art as $slug => $bytes) {
        $path = "categories/{$slug}-{$version}.webp";
        $disk->put($path, $bytes, 'public');
        $report['artwork'][] = $path;
    }
}

DB::beginTransaction();
try {
    // 1. The new tree, visible, in the payload's order, with its descriptions and artwork.
    foreach ($payload['categories'] as $c) {
        $data = ['status' => 'active', 'sort_order' => $c['sort_order'], 'translations' => [
            'en' => ['name' => $c['name_en'], 'description' => $c['description_en'] ?? null],
            'ar' => ['name' => $c['name_ar'], 'description' => $c['description_ar'] ?? null],
        ]];
        if (isset($art[$c['slug']])) {
            $data['image_path'] = "categories/{$c['slug']}-{$version}.webp";
        }
        $categories->update($cats[$c['slug']], $data);
        $report['categories_shown'][] = $c['slug'];
    }

    // 2. The new products go live, all as new arrivals; the plan's picks are featured.
    $featured = $plan['featured'] ?? [];
    foreach ($new as $p) {
        $isFeatured = in_array($p->sku, $featured, true);
        $products->update($p, ['status' => 'active', 'is_new_arrival' => true, 'is_featured' => $isFeatured], 'catalogue_switch');
        $report['products_live']++;
        if ($isFeatured) {
            $report['featured'][] = $p->sku;
        }
    }

    // 3. Everything else is archived (never deleted), with its home-page flags cleared.
    foreach ($old as $p) {
        $products->update($p, ['status' => 'archived', 'is_featured' => false, 'is_new_arrival' => false, 'is_bestseller' => false], 'catalogue_switch');
        $report['archived'][] = $p->sku;
    }

    // 4. Old categories and brands are hidden once nothing visible is left in them.
    foreach ($plan['retire_categories'] ?? [] as $slug) {
        $cat = Category::where('slug', $slug)->first();
        if (! $cat) {
            continue;
        }
        $left = Product::whereIn('category_id', $cat->descendantAndSelfIds())->where('status', '!=', 'archived')->count();
        if ($left > 0) {
            $report['kept_visible'][] = "{$slug} ({$left} products)";

            continue;
        }
        $categories->update($cat, ['status' => 'inactive']);
        $report['categories_hidden'][] = $slug;
    }
    foreach ($plan['retire_brands'] ?? [] as $slug) {
        $brand = Brand::where('slug', $slug)->where('status', 'active')->first();
        if (! $brand || Product::where('brand_id', $brand->id)->where('status', '!=', 'archived')->exists()) {
            continue;
        }
        $brand->update(['status' => 'inactive']);
        $audit->log('catalog.brand_updated', $brand, ['status' => 'active'], ['status' => 'inactive'], ['reason' => 'catalogue_switch']);
        $report['brands_hidden'][] = $slug;
    }

    // 5. "Shop by room": existing rooms point at the new categories; new rooms are added.
    foreach ($plan['rooms'] ?? [] as $r) {
        $room = Room::where('slug', $r['slug'])->first();
        if (! $room) {
            $room = Room::create(['slug' => $r['slug'], 'title_en' => $r['title_en'], 'title_ar' => $r['title_ar'],
                'description_en' => $r['description_en'] ?? null, 'description_ar' => $r['description_ar'] ?? null, 'is_active' => true, 'sort_order' => $r['sort_order']]);
            $audit->log('catalog.room_created', $room, [], ['slug' => $room->slug, 'reason' => 'catalogue_switch']);
        }
        $before = $room->categories()->pluck('slug')->all();
        $ids = collect($r['categories'])->map(fn ($s) => ($cats[$s] ?? Category::where('slug', $s)->first() ?? $fail("room category {$s} not found"))->id)->all();
        $room->categories()->sync($ids);
        if (isset($r['sort_order']) && $room->sort_order !== $r['sort_order']) {
            $room->update(['sort_order' => $r['sort_order']]);
        }
        $audit->log('catalog.room_updated', $room, ['categories' => $before], ['categories' => $r['categories']], ['reason' => 'catalogue_switch']);
        $report['rooms'][] = $r['slug'].' → '.implode(', ', $r['categories']);
    }

    $audit->log('catalog.catalogue_switched', null, [], [
        'source' => $payload['source'] ?? null, 'products_live' => $report['products_live'], 'archived' => count($report['archived']),
        'categories_shown' => count($report['categories_shown']), 'categories_hidden' => $report['categories_hidden'],
    ]);

    $dry ? DB::rollBack() : DB::commit();
} catch (Throwable $e) {
    DB::rollBack();
    foreach ($report['artwork'] as $path) {
        $disk->delete($path);
    }
    $fail(get_class($e).': '.$e->getMessage());
}

if (! $dry) {
    RoomService::flush();
    HomepageService::flush();
    foreach (['en', 'ar'] as $locale) {
        Cache::forget("catalog:categories:{$locale}");
    }
}

$report['mode'] = $dry ? 'dry-run (rolled back)' : 'committed';
$report['seconds'] = round(microtime(true) - $t0, 1);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";

<?php

namespace App\Http\Controllers;

use App\Domain\Branding\Services\SiteIconService;
use Illuminate\Http\Response;

/**
 * The store's web app manifest with the icon the owner chose. Everything else comes from the manifest built with the storefront; its `id` stays
 * the same, so a store already on a home screen is the same app. The shell points here only while a chosen icon is in use (StorefrontController).
 */
class SiteManifestController extends Controller
{
    public function show(SiteIconService $icons): Response
    {
        $shell = (string) (config('platform.storefront_shell') ?? public_path('store/index.html'));
        $file = dirname($shell).'/manifest.webmanifest';
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        // Without a chosen icon the built manifest's own (relative) icon paths only work from its own address.
        abort_unless(is_array($manifest) && $icons->isCustom(), 404);

        return response((string) json_encode($icons->manifest($manifest), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ]);
    }
}

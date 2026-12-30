<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branding\Services\IntroWelcomeService;
use App\Domain\Notifications\Services\WhatsAppUpdates;
use App\Domain\Settings\Services\Settings;
use App\Http\Controllers\Controller;
use App\Support\AlternatePhone;
use App\Support\IntroSlides;
use Illuminate\Http\JsonResponse;

/**
 * Small public settings the customer apps and the web store need before anyone signs in: the "Designed by" line of the intro screens
 * (edited in Settings → General & brand; an empty text means "do not show"), the words of the three intro slides (same page, "Intro screens":
 * a text is the admin's own or null, and null means "use the app's own words"), the owner's own page in front of them (`intro.welcome`, null when
 * there is none), whether customers may return orders, whether the alternative
 * phone number is asked for, whether company accounts are open to customers (Settings → Company accounts, docs/api/COMPANY_ACCOUNTS.md), and
 * how the staff and driver apps ask for an order status change (Settings → Checkout & fees: buttons or slide to confirm). No secrets.
 * Cached one minute at every layer: the dashboard drops its own settings cache on every save, and the answer is `public, max-age=60`, so a
 * change reaches a phone within a minute of it asking (the app asks at launch and whenever it comes back to the foreground).
 *
 * @tags App
 */
class AppConfigController extends Controller
{
    /** The stored style, or `buttons` for anything that is not one of the two (an old or hand-edited value never breaks the apps). */
    public static function statusStyle(Settings $settings): string
    {
        $style = $settings->get('ops.status_style', 'buttons');

        return is_string($style) && in_array($style, ['buttons', 'slide'], true) ? $style : 'buttons';
    }

    public function show(Settings $settings, IntroWelcomeService $welcome): JsonResponse
    {
        $line = fn (string $key): string => trim((string) $settings->get($key, ''));

        return response()->json(['data' => [
            'designed_by' => ['en' => $line('customer_app.designed_by_en'), 'ar' => $line('customer_app.designed_by_ar')],
            'intro' => IntroSlides::forApi($settings) + ['welcome' => $welcome->forApi()],
            'returns_enabled' => (bool) $settings->get('returns.enabled', true),
            'alternate_phone_enabled' => (bool) $settings->get(AlternatePhone::SETTING, true),
            // "Show the brand name on products": off by default, since every product's name already starts with its brand.
            'show_product_brand' => (bool) $settings->get('customer_app.show_product_brand', false),
            'wallet_enabled' => (bool) $settings->get('wallet.enabled', false), // docs/api/WALLET.md
            'referrals_enabled' => (bool) $settings->get('referrals.enabled', false), // docs/api/REFERRALS.md
            'company_accounts_enabled' => (bool) $settings->get('b2b.enabled', false), // docs/api/COMPANY_ACCOUNTS.md
            // "Order updates on WhatsApp": the account switch and the checkout offer show only while this is true (docs/api/WHATSAPP_UPDATES.md).
            'whatsapp_updates_enabled' => app(WhatsAppUpdates::class)->available(),
            'ops' => ['status_style' => self::statusStyle($settings)],
        ]])->header('Cache-Control', 'public, max-age=60');
    }
}

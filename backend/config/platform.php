<?php

/*
|--------------------------------------------------------------------------
| Platform configuration — Al Bahar Home & Living
|--------------------------------------------------------------------------
| Static, deploy-time configuration. Values that operations staff must be
| able to change without a deployment live in the `system_settings` table
| and are read through App\Domain\Settings\Services\Settings, which falls
| back to the defaults declared here.
*/

return [

    'brand' => [
        'name_en' => env('APP_NAME', 'Al Bahar Home & Living'),
        'name_ar' => env('APP_NAME_AR', 'البحار للمنزل والمعيشة'),
    ],

    // Public web store address (the admin "Preview store" button opens it). null = the same host as the API.
    'storefront_url' => env('STOREFRONT_URL'),

    'business_timezone' => env('APP_BUSINESS_TIMEZONE', 'Asia/Qatar'),
    'currency' => env('APP_CURRENCY', 'QAR'),
    'country' => 'QA',
    'supported_locales' => explode(',', env('APP_SUPPORTED_LOCALES', 'en,ar')),
    'rtl_locales' => ['ar'],

    'phone' => [
        // Country calling codes accepted for customer registration.
        'allowed_country_codes' => array_map('trim', explode(',', env('PHONE_ALLOWED_COUNTRY_CODES', '974'))),
        'default_country_code' => '974',
    ],

    'auth' => [
        'access_token_ttl_minutes' => (int) env('AUTH_ACCESS_TOKEN_TTL_MINUTES', 60),
        'refresh_token_ttl_days' => (int) env('AUTH_REFRESH_TOKEN_TTL_DAYS', 60),
        'password_login_enabled' => true,
        'max_sessions_per_user' => 10,
        // Admin web sessions: staff without TOTP enrolled are sent to their profile to enrol before anything else.
        'staff_two_factor_required' => (bool) env('STAFF_2FA_REQUIRED', true),
    ],

    'otp' => [
        'length' => 6,
        'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        'max_per_phone_per_hour' => 5,
        // Development convenience only. Hard-disabled outside local/testing in AppServiceProvider.
        'dev_echo' => (bool) env('OTP_DEV_ECHO', false),
        // TEMPORARY test mode until an SMS provider is connected: every login code is this fixed value and is
        // shown on screen. Ignored automatically once SMS_DRIVER is a real provider. Leave empty in production
        // with a provider.
        'test_code' => (string) env('OTP_TEST_CODE', ''),
    ],

    'checkout' => [
        'reservation_ttl_minutes' => 30,         // stock held for unpaid online payments
        'cod_reservation_ttl_minutes' => null,   // COD/pay-at-pickup holds until fulfilled/cancelled
        'cart_ttl_days' => 30,
        'max_quantity_per_line' => 50,
        // Settings → Checkout. Off: orders are never split across branches and the apps/web hide the "allow split shipment" switch.
        // On (default): the switch appears, but only while more than one active branch holds part of the customer's cart.
        'show_split_shipment' => true,
        'service_fee' => '0.00',
        'tax_rate_percent' => '0',               // Qatar: no VAT at time of writing; configurable.
        // Settings → Checkout & fees. The delivery / pickup date the product page, the cart and the checkout promise (docs/guides/DELIVERY_PROMISE_ASSEMBLY_AND_SHARING.md).
        // Off: customers see no date and checkout works exactly as before. `same_day_cutoff` (Qatar time) only matters for a branch that publishes no delivery
        // slots: a branch with slots is decided by its own slot booking cut-off.
        'promise_enabled' => true,
        'same_day_cutoff' => '15:00',
        // Paid assembly and installation: off hides it everywhere and nobody is charged. On (default): only products with an assembly fee offer it.
        // `assembly_extra_days` are added to the promised delivery date when the order has assembly (0 = no change).
        'assembly_enabled' => true,
        'assembly_extra_days' => 0,
        'allocation' => [
            'prefer_selected_branch' => true,
            'prefer_fewest_branches' => true,
            'prefer_nearest' => true,
            'allow_split' => true,
        ],
    ],

    // Settings → Checkout & fees: whether customers see (and can use) "Return order". Off hides the button in the apps and the web store and
    // the API refuses new return requests; requests already made are still handled in the dashboard.
    'returns' => [
        'enabled' => true,
    ],

    // Settings → Notifications → "Back in stock and price alerts" (docs/guides/ALERTS_AFTER_DELIVERY_AND_ROOMS.md). Back-in-stock alerts are a service the
    // customer asked for, so they are on; price-drop messages are marketing-style and ship OFF. A price drop needs both the percentage and the minimum
    // amount; no customer gets more than `max_price_pushes_per_week` of them; nothing goes out in the quiet hours (Qatar time; both empty = no quiet hours).
    'alerts' => [
        'back_in_stock_enabled' => true,
        'price_drop_enabled' => true,
        'price_drop_percent' => 5,
        'price_drop_min_amount' => '5.00',
        'max_price_pushes_per_week' => 3,
        'retention_days' => 90,
        'quiet_start' => '22:00',
        'quiet_end' => '08:00',
    ],

    // Settings → Checkout & fees → "Staff and driver apps: how to change an order status". `buttons` = a button per next step (as always);
    // `slide` = slide to confirm. Served to the apps by GET /api/v1/app-config (ops.status_style); anything else is read as `buttons`.
    'ops' => [
        'status_style' => 'buttons',
    ],

    // Texts the customer app shows on its intro screens, edited in Settings → General & brand. Empty hides the line.
    'customer_app' => [
        'designed_by_en' => 'Designed by Athar Qatar',
        'designed_by_ar' => 'تصميم أثر قطر',
        // The three intro slides of the customer app (Settings → General & brand → "Intro screens"). These are the SHIPPED texts: the dashboard
        // shows them as placeholders and in its live preview, and the app carries the same words in its language files (app_en.arb / app_ar.arb,
        // keys onboardingTitle1..3 / onboardingBody1..3; tests/Feature/Commerce/IntroSlidesTest.php keeps the two copies equal). They are NOT
        // settings values: an empty field in the dashboard means "use these", and GET /api/v1/app-config then sends null for that text.
        // Limits: a title up to 40 characters, a body up to 120 (App\Support\IntroSlides::TITLE_MAX / BODY_MAX). Three titles carry a no-break
        // space (U+00A0) so a line never ends on a lone word; text typed in the dashboard has its spaces folded.
        'intro_defaults' => [
            1 => [
                'title' => ['en' => 'Hala! For homes across Qatar', 'ar' => "حيّاكم الله! لكل بيت في\u{00A0}ديرتنا قطر"],
                'body' => [
                    'en' => 'Kitchen, cleaning, laundry and everyday home essentials, all in one place. Pick what suits your home.',
                    'ar' => 'مستلزمات المطبخ والتنظيف والغسيل وكل ما يحتاجه بيتكم، في مكان واحد. اختاروا اللي يناسبكم، على راحتكم.',
                ],
            ],
            2 => [
                'title' => ['en' => "From our branches to\u{00A0}you", 'ar' => 'من فروعنا إلى باب بيتكم'],
                'body' => [
                    'en' => 'No trouble: pick a delivery time, or collect from the nearest branch. Stock and prices are live.',
                    'ar' => 'ما يحتاج تتعبون: اختاروا وقت التوصيل، أو استلموا من أقرب فرع. المخزون والأسعار محدّثة أول بأول.',
                ],
            ],
            3 => [
                'title' => ['en' => 'Live auctions and great deals', 'ar' => "مزادات مباشرة وعروض\u{00A0}مميزة"],
                'body' => [
                    'en' => 'Bid live on special items, and catch limited-time deals on the essentials your home needs every day.',
                    'ar' => 'تفضّلوا، زايدوا مباشرة على منتجات مميزة، والحقوا عروضاً محدودة على مستلزمات بيتكم اليومية.',
                ],
            ],
        ],
        // Settings → General & brand → "Alternative phone number": whether customers are asked for a second number for the driver.
        // Off hides it in the apps, the web store and the dashboard and the API ignores it; saved numbers are kept (App\Support\AlternatePhone::enabled).
        'alternate_phone_enabled' => true,
    ],

    'pickup' => [
        'token_ttl_hours' => 72,
        'alternate_collector_enabled' => true,
    ],

    // Arrival estimates shown in the live order notification when an order has no booked time slot and no driver position yet.
    // Editable in Settings → Checkout (orders.* keys); these are the fallbacks.
    'orders' => [
        'default_prep_minutes' => 25,       // from order accepted until it is ready for the driver
        'default_delivery_minutes' => 20,   // typical drive from the branch to the customer
    ],

    // Search-engine tags and the sitemap (see App\Support\StorefrontSeo and SitemapController).
    'seo' => [
        'cache_seconds' => 300,             // page tags are rebuilt from the catalogue at most this often per address
        'sitemap_seconds' => 600,
    ],

    // The customer's live order notification (see docs/guides/LIVE_ORDER_NOTIFICATION.md).
    'live_order' => [
        'window_half_minutes' => 7,         // estimate ± this many minutes, rounded to 5
        'shift_minutes' => 5,               // push again when the arrival window end moves by at least this much
        'tick_seconds' => 20,               // driver position ticks re-check the estimate at most this often per order
        'estimate_seconds' => 15,           // an order's arrival estimate is re-worked at most this often
        'progress_steps' => 20,             // the bar is redrawn when its fill crosses one of this many steps (20 = every 5 %)
        'countdown_shift_seconds' => 60,    // push again when the point arrival time (the countdown) moves by at least this much
        'min_push_seconds' => 15,           // quiet progress pushes for one order are at least this far apart
        'keep_after_done_minutes' => 30,    // a finished order stays in the active list and may still be updated this long
        'ttl_seconds' => 14400,             // how long FCM/APNs hold an undelivered update (4 h)
        'max_active' => 10,                 // orders returned by GET /orders/active-progress
        'max_age_days' => 7,                // an order placed longer ago is never listed there
        // iPhone Live Activity (the order on the lock screen and in the Dynamic Island), sent straight to Apple: see docs/guides/IOS_LIVE_ACTIVITY.md.
        'activity_ttl_seconds' => 3600,     // Apple drops an update it cannot deliver within this long (the next card replaces it anyway)
        'activity_stale_minutes' => 30,     // the activity is marked stale when it has had no update for this long
        'activity_remote_start' => false,   // start the activity through the phone's push-to-start token when the app is closed (iOS 17.2+): switch on after a device test
        'activity_token_keep_days' => 2,    // switched-off tokens older than this are deleted (an activity lasts hours, not days)
        'apns_retries' => 2,                // a Live Activity push is retried this many times when Apple is busy or unreachable
        'apns_backoff_ms' => 250,           // pause before a retry, times the attempt number
    ],

    // Dashboard "Low stock" and the stock report: an item with no minimum of its own counts as low when this many or fewer are left.
    // Editable later as the setting inventory.low_stock_default (Settings reads the database first and falls back to this).
    'inventory' => [
        'low_stock_default' => 3,
    ],

    'payments' => [
        'online_payment_window_minutes' => 30,
        'sadad' => [
            'enabled' => (bool) env('SADAD_ENABLED', false),
            'mode' => env('SADAD_MODE', 'sandbox'),
            'merchant_id' => env('SADAD_MERCHANT_ID'),
            'secret_key' => env('SADAD_SECRET_KEY'),
            'website' => env('SADAD_WEBSITE'),
            'checkout_url' => env('SADAD_CHECKOUT_URL'),
            'status_url' => env('SADAD_STATUS_URL'),
            // Capabilities must be confirmed against the merchant agreement. See docs/integrations/SADAD.md.
            'capabilities' => [
                'hosted_checkout' => true,
                'status_api' => (bool) env('SADAD_STATUS_URL', false),
                'refund_api' => (bool) env('SADAD_REFUND_SUPPORTED', false),
                'void' => false,
                'authorize_capture' => false,
            ],
        ],
        // Fawran bank transfers (docs/api/FAWRAN.md). The owner fills these in Dashboard > Payments > Fawran (settings payments.fawran.*);
        // these are only the factory defaults. Nothing here is a secret.
        'fawran' => [
            'enabled' => false,
            'alias_mobile' => null,          // the Qatar mobile number registered for Fawran (8 digits)
            'iban' => null,                  // QA + 2 check digits + 4 letters + 21 letters/digits
            'account_name' => null,
            'bank_name' => null,
            'report_window_minutes' => 30,   // after placing the order, to report the transfer
            'require_receipt' => true,
            'retry_window_hours' => 24,      // after a rejection, to report again
            'staff_alert_minutes' => 30,     // a report waiting this long alerts the branch's verifiers
            'admin_alert_minutes' => 120,    // and this long raises a payment alert for the admins
            'min_order' => null,
            'max_order' => null,
        ],
    ],

    // Company accounts (B2B), docs/api/COMPANY_ACCOUNTS.md. Off until the owner switches it on in Settings > Company accounts.
    'b2b' => [
        'enabled' => false,
        'pay_on_account' => [
            'enabled' => false,          // approved companies may use "pay on account" for company orders (each company also needs a credit limit)
        ],
        'default_terms_days' => 30,      // 7 | 15 | 30: the payment terms a newly approved company starts with
        'max_members' => 20,             // people in one company account, the owner included
    ],

    'auctions' => [
        'cod_allowed_default' => false,
        'default_winner_payment_hours' => 48,
        'default_extension_window_seconds' => 120,
        'default_extension_seconds' => 120,
        'unpaid_winner_policy' => 'offer_next_bidder', // offer_next_bidder | relist | none
        'bid_rate_limit_per_minute' => 30,
        'hard_max_extensions' => 100, // anti-sniping never extends a lot more often than this, whatever the auction's own limit (or none)
        // How often lots are opened and closed on time: auto | every_5_seconds | every_minute | every_15_minutes | hourly (AuctionTickSchedule).
        // The owner's choice in Settings > Auctions wins over this.
        'tick_frequency' => env('AUCTIONS_TICK_FREQUENCY', 'auto'),
    ],

    'loyalty' => [
        'enabled' => true,
        'points_per_qar' => 1,
        'redeem_value_per_point' => '0.05', // QAR per point
        'max_redeem_percent' => 30,
        'points_expiry_days' => 365,
    ],

    // Referral programme: a customer shares a code; when the friend's first order completes, rewards are granted.
    // Reward type: balance (loyalty points worth the QAR amount) | coupon (a personal one-time coupon of a promotion).
    'referrals' => [
        'enabled' => false,
        'referrer_type' => 'balance', 'referrer_amount' => '25.00', 'referrer_promotion_id' => null, 'referrer_prefix' => 'FRIEND', 'referrer_valid_hours' => 720,
        'friend_type' => 'balance', 'friend_amount' => '12.50', 'friend_promotion_id' => null, 'friend_prefix' => 'WELCOME', 'friend_valid_hours' => 720,
        'min_order_amount' => '0.00',
        'max_rewards_per_referrer' => 0, // 0 = unlimited
        'validity_days' => 30,
        'share_link' => null, // null = the site URL
        'share_message_en' => 'Shop on the Al Bahar app with my code {{code}}. {{reward}} {{link}}',
        'share_message_ar' => 'تسوّق من تطبيق البحار باستخدام رمزي {{code}}. {{reward}} {{link}}',
        // Refer a friend, smarter rules (docs/api/REFERRALS.md): the reward waits until the friend's first order is delivered AND the return window
        // has passed; a referrer earns at most `monthly_cap` rewards a calendar month (0 = no cap, more wait for review); the friend must be a new
        // phone number; flagged referrals (same phone, device or address as the referrer) wait in the review queue.
        'return_window_days' => 7,
        'monthly_cap' => 10,
        'new_phone_only' => true,
        'review_flagged' => true,
        'friend_coupon_at_signup' => true,
    ],

    // The customer wallet, "Al Bahar wallet" (docs/api/WALLET.md). Off until an admin turns it on.
    'wallet' => [
        'enabled' => false,
        'refund_destination' => 'original', // original | wallet: where an automatic refund (cancellation, adjustment) goes
        'approval_above' => '500.00',       // a manual credit or debit above this needs a second admin (0 = every one does)
        'expiry_days' => 0,                 // 0 = wallet credit never expires
    ],

    // COD trust rules (docs/api/COD_TRUST.md): cash on delivery is paused for customers who keep refusing it. Off until an admin turns it on.
    'cod_trust' => [
        'enabled' => false,
        'refusals' => 2,           // refused cash deliveries within the window that pause cash on delivery
        'window_days' => 90,
        'count_unreachable' => false, // also count "customer unreachable / not at home"
        'count_no_shows' => false,    // also count pickup orders the customer never collected
        'first_order_max' => '0.00',  // the most a first order may leave to cash on delivery (0 = no limit)
    ],

    // Messages staff send to customers by hand from the customers pages (Settings → Messaging; these are the fallbacks).
    'messaging' => [
        'cooldown_hours' => 24,        // minimum gap between two marketing messages to the same customer (this feature and the automatic journeys); 0 = no guard
        'whatsapp_per_minute' => 40,   // how fast a bulk send hands WhatsApp messages to n8n
        'bulk_max' => 1000,            // most customers one send may reach
    ],

    'notifications' => [
        'abandoned_cart_min_interval_hours' => 24,
        'max_attempts' => 5,
        // WhatsApp order updates (docs/api/WHATSAPP_UPDATES.md), edited in Dashboard > Content > WhatsApp order updates (settings
        // notifications.whatsapp_updates.*). Off: customers see nothing and nothing is sent. The provider keys stay in Settings > Messaging providers.
        'whatsapp_updates' => [
            'enabled' => false,
            'sms_fallback' => false,     // when a WhatsApp update fails, send the same update by SMS (only if no SMS of it went out already)
            'quiet_start' => '22:00',    // Qatar time: updates that are not urgent wait until quiet_end; empty = no quiet hours
            'quiet_end' => '08:00',
            'templates' => [],           // event => {on, name, name_ar, language_en, language_ar, variables}
        ],
    ],

    // Maps: the tile provider, the default view and the optional routing service. Editable in Settings → Integrations
    // (map.* keys); these are the fallbacks. 'osm' is for development: its usage policy forbids heavy production traffic.
    'map' => [
        'provider' => 'osm',          // osm | maptiler | stadia | carto | custom
        'tile_url_light' => null,     // custom provider only: https template with {z}/{x}/{y}
        'tile_url_dark' => null,
        'attribution' => null,        // null = the provider's own credit line
        'retina' => true,
        'max_zoom' => null,           // null = the provider's maximum
        'center_lat' => '25.2854',    // Doha
        'center_lng' => '51.5310',
        'zoom' => 11,
        'routing_url' => null,        // OSRM-compatible base URL (https); null = straight-line ETA estimate
    ],

    // Live tracking rules (deploy-time tuning; not operator settings).
    'tracking' => [
        'stale_after_seconds' => 120,       // a marker older than this is shown greyed out
        'grace_minutes' => 10,              // the customer still sees the final position this long after delivery
        'max_fix_age_minutes' => 10,        // a GPS fix older than this is refused
        'future_skew_seconds' => 60,        // clock difference tolerated between phone and server
        'max_accuracy_m' => 500,            // a coarser fix is not used as the position
        'duplicate_radius_m' => 5,          // a fix this close to the last stored one is a duplicate...
        'duplicate_window_seconds' => 45,   // ...unless this long has passed (a stopped driver is still heard from)
        'service_margin_deg' => 1.0,        // fixes further than this (about 100 km) outside Qatar are refused
        'eta_road_factor' => 1.35,          // straight line to road distance
        'eta_speed_kmh' => 28,              // average city speed for the estimate
        'eta_cache_seconds' => 30,
        'eta_timeout_seconds' => 3,
        'route_max_points' => 300,
        'route_raw_limit' => 5000,
        'stop_min_seconds' => 120,          // standing still this long counts as a stop
        'stop_radius_m' => 40,
    ],

    'media' => [
        'disk' => env('MEDIA_DISK', 'public'),
        'max_image_kb' => 8192,
        'max_video_kb' => 102400,
        'image_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'video_mimes' => ['video/mp4', 'video/webm'],
        'thumbnail_widths' => [320, 640, 1280],
    ],
];

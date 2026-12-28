<?php

use App\Domain\Auctions\Models\AuctionBidder;
use App\Domain\Auctions\Services\AuctionPresenter;
use App\Domain\Auctions\Services\AuctionService;
use App\Domain\Auctions\Services\BidEngine;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchDeliveryZone;
use App\Domain\Branches\Models\DeliveryZone;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Models\OtpVerification;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\OtpService;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\CouponUsage;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Notifications\Channels\HttpSmsSender;
use App\Domain\Reports\Jobs\GenerateExportJob;
use App\Domain\Reports\Services\SchedulerHeartbeat;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/*
 * Server API and business-logic review: one test (or a few) per fix.
 */

/** The error a closure throws, as [code, status, message]. */
function reviewError(Closure $fn): array
{
    try {
        $fn();
    } catch (DomainException $e) {
        return [$e->errorCode, $e->status, $e->getMessage()];
    }

    return [null, null, null];
}

// ─── Sessions: renewing a token is not throttled per carrier address ─────────────────────────────────────────────────────────────

it('lets many customers behind one address renew their sessions, and still limits one token', function () {
    // Eight different phones behind the same mobile-carrier address: none is told "too many attempts" (the old shared bucket allowed five a minute).
    foreach (range(1, 8) as $i) {
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => Str::random(80)])->assertStatus(401)->assertJsonPath('code', 'refresh_invalid');
    }
    // One token hammered: the 11th try in a minute is refused, in the standard shape.
    $token = Str::random(80);
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $token])->assertStatus(401);
    }
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $token])->assertStatus(429)->assertJsonStructure(['message', 'code', 'request_id']);
    // A non-string value does not crash the limiter.
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => ['x']])->assertStatus(422);
});

it('still renews a real session through the new limiter', function () {
    User::factory()->create(['phone' => '+97466112299', 'password' => 'Secret123']);
    $first = $this->postJson('/api/v1/auth/login', ['phone' => '66112299', 'password' => 'Secret123'])->assertOk()->json('data.tokens');
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $first['refresh_token']])->assertOk()->assertJsonStructure(['data' => ['tokens' => ['access_token', 'refresh_token']]]);
});

// ─── SMS gateway errors reach the customer translated, never as gateway words or a server error ───────────────────────────────────

it('answers a missing, refusing or unreachable SMS gateway with a translated error', function () {
    Sleep::fake();
    config(['services.sms.http.url' => null]);
    expect(reviewError(fn () => (new HttpSmsSender)->send('+97455123456', 'Hello')))->toBe(['sms_not_configured', 503, __('errors.sms_not_configured')]);

    config(['services.sms.http.url' => 'https://sms.example.com/send', 'services.sms.http.auth_value' => 'k']);
    Http::fake(['sms.example.com/*' => Http::response(['error' => 'Internal gateway detail 7781'], 500)]);
    [$code, $status, $message] = reviewError(fn () => (new HttpSmsSender)->send('+97455123456', 'Hello'));
    expect($code)->toBe('sms_failed')->and($status)->toBe(502)->and($message)->toBe(__('errors.sms_failed'))->not->toContain('7781');

    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));
    app()->setLocale('ar');
    [$code, $status, $message] = reviewError(fn () => (new HttpSmsSender)->send('+97455123456', 'Hello'));
    expect($code)->toBe('sms_failed')->and($status)->toBe(502)->and($message)->toBe(__('errors.sms_failed'))->not->toContain('cURL');
});

it('lets the customer ask again at once when the SMS could not be sent, and answers the app in the standard shape', function () {
    Sleep::fake();
    config(['platform.otp.dev_echo' => false, 'platform.otp.test_code' => '', 'services.sms.driver' => 'http',
        'services.sms.http.url' => 'https://sms.example.com/send', 'services.sms.http.auth_value' => 'k']);
    $up = false;
    Http::fake(function () use (&$up) {
        return $up ? Http::response(['id' => 'm-1'], 200) : Http::response(['error' => 'down'], 503);
    });

    expect(reviewError(fn () => app(OtpService::class)->issue('+97455123456', OtpPurpose::Login))[0])->toBe('sms_failed');
    expect(OtpVerification::where('phone', '+97455123456')->count())->toBe(0);
    // Not "wait 60 seconds": nothing reached the phone, so "Send again" tries again.
    expect(reviewError(fn () => app(OtpService::class)->issue('+97455123456', OtpPurpose::Login))[0])->toBe('sms_failed');

    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123457'])->assertStatus(502)
        ->assertJsonPath('code', 'sms_failed')->assertJsonPath('message', __('errors.sms_failed'))->assertJsonStructure(['message', 'code', 'request_id']);

    // Once the gateway is back, the code is sent and the cooldown applies as before.
    $up = true;
    app(OtpService::class)->issue('+97455123456', OtpPurpose::Login);
    expect(OtpVerification::where('phone', '+97455123456')->count())->toBe(1)
        ->and(reviewError(fn () => app(OtpService::class)->issue('+97455123456', OtpPurpose::Login))[0])->toBe('otp_cooldown');
});

// ─── Auctions: registration never collides on a paddle number ─────────────────────────────────────────────────────────────────────

it('gives a free paddle number even when the numbers have a gap, and registers a double tap once', function () {
    $w = auctionWorld();
    expect(AuctionBidder::where('auction_id', $w->auction->id)->orderBy('paddle_number')->pluck('paddle_number')->all())->toBe(['101', '102']);
    // The first bidder's row is removed: counting rows would hand out 102 again, which belongs to the second bidder (a unique-key error).
    AuctionBidder::where('auction_id', $w->auction->id)->where('user_id', $w->u1->id)->delete();

    $u3 = User::factory()->create();
    $r = app(AuctionService::class)->register($u3, $w->auction->fresh());
    expect($r['bidder']->paddle_number)->toBe('103');

    $again = app(AuctionService::class)->register($u3, $w->auction->fresh());
    expect($again['bidder']->id)->toBe($r['bidder']->id)->and(AuctionBidder::where('auction_id', $w->auction->id)->where('user_id', $u3->id)->count())->toBe(1);

    Sanctum::actingAs(User::factory()->create(), ['customer']);
    $this->postJson("/api/v1/auctions/{$w->auction->id}/register", ['accept_terms' => true])->assertSuccessful()->assertJsonPath('data.paddle_number', '104');
});

// ─── Auctions: a list of lots reads what the viewer has on them in three queries, whatever its length ─────────────────────────────

it('presents a list of lots for a viewer with the same answer as one by one, in a fixed number of queries', function () {
    $w = auctionWorld();
    app(BidEngine::class)->setAutoBid($w->u1, $w->lot->id, Money::of('250.00'));
    DB::table('auction_watchlists')->insert(['user_id' => $w->u1->id, 'auction_lot_id' => $w->lot->id]);
    $presenter = app(AuctionPresenter::class);
    $lot = $w->lot->fresh();

    $one = $presenter->lot($lot, $w->u1);
    expect($one['my_status'])->toBe('leading')->and($one['is_watching'])->toBeTrue()->and($one['my_max_auto_bid'])->not->toBeNull();

    $strip = fn (array $l) => collect($l)->except('server_time')->all();
    DB::enableQueryLog();
    $list = $presenter->lots([$lot, $lot, $lot, $lot, $lot, $lot], $w->u1);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($queries)->toBeLessThanOrEqual(3)->and(array_map($strip, $list))->toBe(array_fill(0, 6, $strip($one)));

    // Someone else: no bid, no watch, no automatic maximum. A guest: nothing is read about anybody.
    $other = $presenter->lots([$lot], $w->u2)[0];
    expect($other['my_status'])->toBeNull()->and($other['is_watching'])->toBeFalse()->and($other['my_max_auto_bid'])->toBeNull()
        ->and($presenter->lots([$lot], null)[0]['my_status'])->toBeNull();

    // The customer's lists answer the same.
    Sanctum::actingAs($w->u1, ['customer']);
    $this->getJson('/api/v1/me/auctions/watchlist')->assertOk()->assertJsonPath('data.0.is_watching', true)->assertJsonPath('data.0.my_status', 'leading');
    $this->getJson('/api/v1/me/auctions/bids')->assertOk()->assertJsonPath('data.0.my_status', 'leading')->assertJsonPath('data.0.is_watching', true);
    $this->getJson("/api/v1/auctions/{$w->auction->id}")->assertOk()->assertJsonPath('data.lots.0.my_status', 'leading');
    $this->getJson('/api/v1/me/auctions/wins')->assertOk()->assertJsonCount(0, 'data');
});

// ─── Report exports: a negative amount stays a number, formulas stay text ─────────────────────────────────────────────────────────

it('keeps negative amounts as numbers in a CSV export and neutralises formulas', function () {
    expect(GenerateExportJob::cell('-120.00'))->toBe('-120.00')
        ->and(GenerateExportJob::cell('-5'))->toBe('-5')
        ->and(GenerateExportJob::cell('=HYPERLINK("http://x")'))->toBe("'=HYPERLINK(\"http://x\")")
        ->and(GenerateExportJob::cell('-2+3+cmd|"/C calc"!A0'))->toBe("'-2+3+cmd|\"/C calc\"!A0")
        ->and(GenerateExportJob::cell('@SUM(A1)'))->toBe("'@SUM(A1)")
        ->and(GenerateExportJob::cell("\t=1+1"))->toBe("'\t=1+1")
        ->and(GenerateExportJob::cell("\r=1+1"))->toBe("'\r=1+1")
        ->and(GenerateExportJob::cell('+97455123456'))->toBe("'+97455123456")
        ->and(GenerateExportJob::cell('Majlis sofa'))->toBe('Majlis sofa')
        ->and(GenerateExportJob::cell(42))->toBe(42)
        ->and(GenerateExportJob::cell(null))->toBeNull()
        ->and(GenerateExportJob::cell(['a' => 1]))->toBe('{"a":1}');
});

// ─── Scheduler: the customer-facing safety nets are on the health card, and dead app tokens are cleared ──────────────────────────

it('watches the customer-facing safety nets on the health card and clears dead app tokens daily', function () {
    Artisan::call('list');
    $names = collect(app(Schedule::class)->events())->map(fn ($e) => preg_match('/artisan[\'"]?\s+([A-Za-z0-9:_\-]+)/', (string) $e->command, $m) ? $m[1] : null)->filter()->values()->all();
    expect(SchedulerHeartbeat::TASKS)->toHaveKeys(['substitutions:expire', 'orders:remind-unaccepted', 'dispatch:watchdog'])
        ->and($names)->toContain(...array_keys(SchedulerHeartbeat::TASKS))->and($names)->toContain('sanctum:prune-expired');

    $user = User::factory()->create();
    $dead = $user->createToken('gone', ['customer'], now()->subDays(3))->accessToken;
    $live = $user->createToken('here', ['customer'], now()->addHour())->accessToken;
    Artisan::call('sanctum:prune-expired', ['--hours' => 24]);
    expect(DB::table('personal_access_tokens')->where('id', $dead->id)->exists())->toBeFalse()
        ->and(DB::table('personal_access_tokens')->where('id', $live->id)->exists())->toBeTrue();
});

// ─── Error shape: every refusal carries code and request_id ───────────────────────────────────────────────────────────────────────

it('answers a wrong current password and an empty live-activity removal in the standard error shape', function () {
    $user = User::factory()->create(['password' => 'Secret123']);
    Sanctum::actingAs($user, ['customer']);

    $this->putJson('/api/v1/me/password', ['current_password' => 'wrong', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])
        ->assertStatus(422)->assertJsonPath('code', 'invalid_password')->assertJsonStructure(['message', 'code', 'errors' => ['current_password'], 'request_id'])
        ->assertJsonPath('request_id', fn ($id) => is_string($id) && $id !== '');

    $this->deleteJson('/api/v1/me/live-activities', [])->assertStatus(422)->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['message', 'code', 'errors' => ['push_token'], 'request_id']);
});

// ─── Coupons: the per-customer limit of a coupon is checked under a lock ──────────────────────────────────────────────────────────

it('checks a coupon limited to one use per customer under a lock when its promotion has no limit of its own', function () {
    $w = commerceWorld();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);
    $promo = Promotion::create(['name_en' => 'Welcome', 'name_ar' => 'ترحيب', 'type' => 'percentage', 'value' => '10', 'scope' => 'order', 'requires_coupon' => true, 'is_active' => true]);
    $coupon = Coupon::create(['promotion_id' => $promo->id, 'code' => 'ONEEACH', 'per_customer_limit' => 1]);
    $opts = ['address_id' => $w->address->id, 'payment_method' => 'cod', 'coupon_code' => 'ONEEACH'];

    quoteAndPlace($opts)->assertCreated();
    expect(CouponUsage::where('coupon_id', $coupon->id)->where('status', 'applied')->count())->toBe(1);
    // The lock of this coupon and this customer was taken inside the order's transaction (held until it ends).
    $held = DB::selectOne("select exists(select 1 from pg_locks where locktype = 'advisory' and pid = pg_backend_pid() and objid = (hashtext(?)::bigint & 4294967295)::oid) as held",
        ['coupon:'.$coupon->id.':'.$w->customer->id])->held;
    expect($held)->toBeTrue();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $w->v1->id, 'quantity' => 1]);
    $q = $this->postJson('/api/v1/checkout/quote', $opts)->json('data');
    expect(collect($q['warnings'])->pluck('code'))->toContain('coupon_limit_reached');
});

// ─── Branch zones: editing a fee keeps the surcharge, and an empty priority is not a server error ─────────────────────────────────

it('keeps the oversized surcharge when a zone is edited without it, and takes empty values as "keep"', function () {
    $branch = Branch::factory()->create();
    $zone = DeliveryZone::factory()->create();
    actingAsStaff(staffWithRole('admin'));
    $url = "/api/v1/admin/branches/{$branch->id}/zones";

    $this->postJson($url, ['delivery_zone_id' => $zone->id, 'delivery_fee' => 20, 'oversized_surcharge' => 75, 'priority' => 5])->assertCreated()
        ->assertJsonPath('data.oversized_surcharge', '75.00');
    $this->postJson($url, ['delivery_zone_id' => $zone->id, 'delivery_fee' => 25])->assertCreated()->assertJsonPath('data.oversized_surcharge', '75.00');
    $this->postJson($url, ['delivery_zone_id' => $zone->id, 'delivery_fee' => 25, 'priority' => null, 'oversized_surcharge' => null])->assertCreated();
    $row = BranchDeliveryZone::where('branch_id', $branch->id)->where('delivery_zone_id', $zone->id)->sole();
    expect($row->oversized_surcharge)->toBe('75.00')->and($row->priority)->toBe(5)->and($row->delivery_fee)->toBe('25.00');

    // A new zone without them starts from the defaults.
    $zone2 = DeliveryZone::factory()->create();
    $this->postJson($url, ['delivery_zone_id' => $zone2->id, 'delivery_fee' => 30, 'priority' => null])->assertCreated()
        ->assertJsonPath('data.oversized_surcharge', '0.00')->assertJsonPath('data.priority', 100);
});

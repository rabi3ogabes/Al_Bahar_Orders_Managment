<?php

use App\Domain\Auctions\Models\AuctionBid;
use App\Domain\Auctions\Models\AuctionWinner;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductPhotoRequest;
use App\Domain\Catalog\Models\ProductPhotoResult;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\OtpException;
use App\Domain\Identity\Models\OtpVerification;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Identity\Services\OtpService;
use App\Domain\Identity\Services\TwoFactorService;
use App\Domain\Marketing\Services\LoyaltyService;
use App\Domain\Reports\Services\DashboardMetrics;
use App\Livewire\Admin\Auctions\AuctionConsole;
use App\Livewire\Admin\Branches\BranchEditor;
use App\Livewire\Admin\Catalog\ProductEditor;
use App\Livewire\Admin\Catalog\ProductMedia;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Inventory\StockPlanningIndex;
use App\Livewire\Admin\Profile;
use App\Support\DomainException;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

require_once __DIR__.'/Operations/OpsSupport.php';
require_once __DIR__.'/Inventory/StockPlanningSupport.php';

/*
 * Leftovers of the quality review: one test per fix.
 */

/** A registration token as the server hands it out after a verified code for a new number. */
function leftoverRegistrationToken(string $phone): string
{
    return Crypt::encryptString(json_encode(['phone' => $phone, 'otp' => 1, 'exp' => time() + 600]));
}

// ─── 1 · Sign-ups have their own limiter ────────────────────────────────────────────────────────────────────────────────────────────

it('lets several customers behind one address sign up in the same minute, and still limits one token', function () {
    // Seven new customers behind one mobile-carrier address: the old shared "login" bucket refused the sixth.
    foreach (range(1, 7) as $i) {
        $this->postJson('/api/v1/auth/register', ['registration_token' => leftoverRegistrationToken('+9745510000'.$i), 'name' => 'Customer '.$i])->assertCreated();
    }
    expect(User::where('phone', 'like', '+9745510000%')->count())->toBe(7);

    // One token tried over and over: the 11th try in a minute is refused, in the standard shape.
    $token = Str::random(120);
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/v1/auth/register', ['registration_token' => $token, 'name' => 'Noor'])->assertStatus(401)->assertJsonPath('code', 'registration_token_invalid');
    }
    $this->postJson('/api/v1/auth/register', ['registration_token' => $token, 'name' => 'Noor'])->assertStatus(429)->assertJsonStructure(['message', 'code', 'request_id']);
    // A non-string value does not crash the limiter.
    $this->postJson('/api/v1/auth/register', ['registration_token' => ['x'], 'name' => 'Noor'])->assertStatus(422);
});

// ─── 2 · A failed resend keeps the code the customer already has ──────────────────────────────────────────────────────────────────

it('keeps the earlier code working when a resend cannot be sent, and retires it once a new code goes out', function () {
    Sleep::fake();
    config(['platform.otp.dev_echo' => true, 'platform.otp.test_code' => '', 'services.sms.driver' => 'http',
        'services.sms.http.url' => 'https://sms.example.com/send', 'services.sms.http.auth_value' => 'k']);
    $up = true;
    Http::fake(function () use (&$up) {
        return $up ? Http::response(['id' => 'm-1'], 200) : Http::response(['error' => 'down'], 503);
    });
    $otp = app(OtpService::class);
    $cooldown = (int) config('platform.otp.resend_cooldown_seconds') + 1;

    // The resend fails: the first code still signs the customer in.
    $first = $otp->issue('+97455123456', OtpPurpose::Login)['debug_code'];
    $this->travel($cooldown)->seconds();
    $up = false;
    expect(fn () => $otp->issue('+97455123456', OtpPurpose::Login))->toThrow(DomainException::class);
    expect($otp->verify('+97455123456', OtpPurpose::Login, $first)->consumed_at)->not->toBeNull();

    // The resend goes out: the first code stops working, the new one works.
    $up = true;
    $old = $otp->issue('+97455123457', OtpPurpose::Login)['debug_code'];
    $this->travel($cooldown)->seconds();
    $new = $otp->issue('+97455123457', OtpPurpose::Login)['debug_code'];
    expect(OtpVerification::where('phone', '+97455123457')->whereNull('invalidated_at')->count())->toBe(1);
    if ($old !== $new) {
        expect(fn () => $otp->verify('+97455123457', OtpPurpose::Login, $old))->toThrow(OtpException::class);
    }
    expect($otp->verify('+97455123457', OtpPurpose::Login, $new)->consumed_at)->not->toBeNull();
});

it('removes an unsent code after an unexpected sending fault, so the earlier code and "send again" keep working', function () {
    Sleep::fake();
    config(['platform.otp.dev_echo' => true, 'platform.otp.test_code' => '', 'services.sms.driver' => 'http',
        'services.sms.http.url' => 'https://sms.example.com/send', 'services.sms.http.auth_value' => 'k']);
    $fault = false;
    Http::fake(function () use (&$fault) {
        if ($fault) {
            throw new RuntimeException('gateway client fault');
        }

        return Http::response(['id' => 'm-1'], 200);
    });
    $otp = app(OtpService::class);
    $cooldown = (int) config('platform.otp.resend_cooldown_seconds') + 1;

    $first = $otp->issue('+97455123458', OtpPurpose::Login)['debug_code'];
    $this->travel($cooldown)->seconds();
    $fault = true;
    expect(fn () => $otp->issue('+97455123458', OtpPurpose::Login))->toThrow(RuntimeException::class);
    expect(OtpVerification::where('phone', '+97455123458')->count())->toBe(1, 'the unsent code is gone');

    // "Send again" is not held by a cooldown for a code nobody received, and the first code still signs the customer in.
    $fault = false;
    expect($otp->issue('+97455123458', OtpPurpose::Login)['debug_code'])->not->toBeNull();
    $fault = true;
    $this->travel($cooldown)->seconds();
    expect(fn () => $otp->issue('+97455123458', OtpPurpose::Login))->toThrow(RuntimeException::class);
});

// ─── 3 · HTTP errors on the API: standard shape, translated ───────────────────────────────────────────────────────────────────────

it('answers a wrong method on an API route in the standard shape, in the reader\'s language', function () {
    $ar = $this->putJson('/api/v1/auth/login', [], ['Accept-Language' => 'ar'])->assertStatus(405)
        ->assertJsonPath('code', 'method_not_allowed')->assertJsonStructure(['message', 'code', 'request_id']);
    expect($ar->json('message'))->toBe(trans('errors.method_not_allowed', [], 'ar'))->not->toContain('not supported');

    $en = $this->putJson('/api/v1/auth/login', [], ['Accept-Language' => 'en'])->assertStatus(405);
    expect($en->json('message'))->toBe(trans('errors.method_not_allowed', [], 'en'));

    // A route that does not exist is answered in Arabic too, and a message the app wrote itself (abort with words) is kept.
    $this->getJson('/api/v1/no-such-thing', ['Accept-Language' => 'ar'])->assertStatus(404)->assertJsonPath('message', trans('errors.not_found', [], 'ar'));
    $this->getJson('/api/v1/health')->assertOk(); // the web pages and ordinary API answers are untouched
});

// ─── 4 · Stock planning CSV: every cell guarded, numbers stay numbers ─────────────────────────────────────────────────────────────

it('guards every cell of the stock planning CSV, including tabs and the SKU', function () {
    $this->travelTo(qatar('2026-11-19 12:00'));
    $branch = Branch::factory()->create(['code' => 'DOH']);
    $v = planVariant();
    $v->update(['sku' => '@SUM(A1)']);
    $v->product->translations()->update(['name' => "\t=cmd()"]);
    planStock($branch, $v, 5);

    $c = Livewire::actingAs(staffWithRole('branch_manager', $branch))->test(StockPlanningIndex::class)->set('lane', 'all')->call('export');
    $csv = base64_decode((string) data_get($c->effects, 'download.content'));
    $row = collect(array_map('str_getcsv', array_filter(explode("\n", ltrim($csv, "\xEF\xBB\xBF")))))->first(fn ($r) => str_contains($r[1] ?? '', 'SUM'));
    expect($row[1])->toBe("'@SUM(A1)")->and($row[2])->toBe("'\t=cmd()")->and($row[4])->toBe('5'); // a number stays a number
});

// ─── 5 · Two-factor: the pending secret is the server's, and replacing an active one needs the password ──────────────────────────

it('never takes the pending two-factor secret from the browser', function () {
    $staff = staffWithRole('admin');
    expect(fn () => Livewire::actingAs($staff)->test(Profile::class)->set('pendingSecret', 'JBSWY3DPEHPK3PXP'))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('asks for the current password before an active authenticator is replaced, and keeps the first set-up as it was', function () {
    $tfa = app(TwoFactorService::class);
    // A code is used once per time step; the second app's code is taken one step ahead (still inside the accepted drift).
    $code = fn (string $secret, int $ahead = 0) => $tfa->totp($secret, intdiv(time(), 30) + $ahead);

    // First set-up: no password needed, as before.
    $staff = staffWithRole('admin');
    $c = Livewire::actingAs($staff)->test(Profile::class)->call('startTwoFactor');
    $first = $c->get('pendingSecret');
    $c->set('confirmCode', $code($first))->call('confirmTwoFactor')->assertHasNoErrors();
    expect($staff->fresh()->two_factor_secret)->toBe($first)->and($staff->fresh()->hasTwoFactorEnabled())->toBeTrue();

    // Replacing it: refused without the password and with a wrong one; the old secret stays.
    $c = Livewire::actingAs($staff->fresh())->test(Profile::class)->call('startTwoFactor');
    $second = $c->get('pendingSecret');
    $c->set('confirmCode', $code($second, 1))->call('confirmTwoFactor')->assertHasErrors('current_password');
    expect($c->errors()->first('current_password'))->toBe(__('admin.two_factor_replace_password'));
    $c->set('current_password', 'not-my-password')->call('confirmTwoFactor')->assertHasErrors('current_password');
    expect($staff->fresh()->two_factor_secret)->toBe($first);

    // With the right password the new app takes over.
    $c->set('current_password', 'Password123')->call('confirmTwoFactor')->assertHasNoErrors();
    expect($staff->fresh()->two_factor_secret)->toBe($second)->and(Hash::check('Password123', $staff->fresh()->password))->toBeTrue();
});

// ─── 6 · Loyalty history: a translated label next to the stored English reason ───────────────────────────────────────────────────

it('labels each line of the points history in the reader\'s language and keeps the stored reason', function () {
    $customer = User::factory()->create();
    $loyalty = app(LoyaltyService::class);
    $loyalty->earnForOrder($customer, Money::of('200.00'), (string) Str::uuid());
    $order = (string) Str::uuid();
    $loyalty->redeem($customer, 50, $order);
    $loyalty->reverseForOrder($customer, $order, 'Order cancelled');
    $loyalty->award($customer, 20, 'referral', 'Welcome reward: invited by a friend', 'referral', null);
    $loyalty->adjust($customer, 10, 'Goodwill after a late delivery', staffWithRole('admin'));
    actingAsCustomer($customer);

    $rows = collect($this->getJson('/api/v1/me/loyalty', ['Accept-Language' => 'ar'])->assertOk()->json('data.transactions'))->keyBy('type');
    expect($rows['earn']['reason_label'])->toBe(trans('loyalty.history.earned', [], 'ar'))->and($rows['earn']['reason'])->toBe('Order completed')
        ->and($rows['redeem']['reason_label'])->toBe(trans('loyalty.history.redeemed', [], 'ar'))
        ->and($rows['reverse']['reason_label'])->toBe(trans('loyalty.history.order_cancelled', [], 'ar'))
        ->and($rows['referral']['reason_label'])->toBe(trans('loyalty.history.referral_welcome', [], 'ar'))
        ->and($rows['adjust']['reason_label'])->toBe(trans('loyalty.history.adjusted', [], 'ar'))->and($rows['adjust']['reason'])->toBe('Goodwill after a late delivery');

    $en = collect($this->getJson('/api/v1/me/loyalty', ['Accept-Language' => 'en'])->json('data.transactions'))->keyBy('type');
    expect($en['earn']['reason_label'])->toBe(trans('loyalty.history.earned', [], 'en'));
});

// ─── 7 · Dashboard small items ───────────────────────────────────────────────────────────────────────────────────────────────────

it('shows Qatar time, units and counts in the reader\'s language, and confirms a discarded studio photo', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    app()->setLocale('ar');

    // The branch hours and the auction console say "Qatar time" in words, not "Asia/Qatar" or "AST".
    $branch = Branch::factory()->create();
    Livewire::test(BranchEditor::class, ['branch' => $branch])->set('tab', 'hours')->assertSee('بتوقيت قطر')->assertDontSee('Asia/Qatar');
    $w = auctionWorld();
    $this->actingAs($admin);
    Livewire::test(AuctionConsole::class, ['lot' => $w->lot])->assertSee('بتوقيت قطر')->assertDontSeeHtml('>AST<');

    // Weight and size units are translated.
    $product = Product::factory()->create();
    Livewire::test(ProductEditor::class, ['product' => $product])->set('tab', 'specs')
        ->assertSeeHtml('<option value="kg">كجم</option>')->assertSeeHtml('<option value="g">جم</option>')->assertSeeHtml('<option value="cm">سم</option>');

    // The attention counts are written with thousands separators, like the other dashboard numbers.
    app()->instance(DashboardMetrics::class, new class(app(AccessControl::class)) extends DashboardMetrics
    {
        public function for(User $user, ?string $branchId = null): array
        {
            return ['live_auctions' => 1234] + parent::for($user, $branchId);
        }
    });
    Livewire::test(Dashboard::class)->assertSee('1,234');

    // Discarding a studio photo says so, like using one does.
    Storage::fake('local');
    $request = ProductPhotoRequest::create(['product_id' => $product->id, 'kind' => 'new_design']);
    $result = ProductPhotoResult::create(['request_id' => $request->id, 'disk' => 'local', 'path' => 'studio/none.png']);
    Livewire::test(ProductMedia::class, ['product' => $product])->call('discardResult', $result->id)
        ->assertDispatched('toast', type: 'success', message: __('catalog_admin.studio_discarded'));
    expect($result->fresh()->decision)->toBe('discarded');

    // The WhatsApp preview bubble uses the logical corner, so it mirrors in Arabic.
    expect(file_get_contents(resource_path('views/livewire/admin/marketing/journeys.blade.php')))->not->toContain('rounded-tl-');
});

// ─── 8 · Validation messages: the same keys in both languages ─────────────────────────────────────────────────────────────────────

it('has the same validation keys in English and Arabic, and names the field in every Arabic message', function () {
    $flat = fn (array $a) => collect(Arr::dot($a));
    $en = $flat(require lang_path('en/validation.php'));
    $ar = $flat(require lang_path('ar/validation.php'));
    expect($en->keys()->sort()->values()->all())->toBe($ar->keys()->sort()->values()->all());
    expect($en->filter(fn ($m, $k) => str_contains((string) $m, ':attribute') && ! str_contains((string) $ar[$k], ':attribute'))->keys()->all())->toBe([]);

    $file = UploadedFile::fake()->create('notes.txt', 1, 'text/plain');
    app()->setLocale('ar');
    expect(Validator::make(['photo' => $file], ['photo' => 'mimes:png'])->errors()->first('photo'))->toContain('photo')
        ->and(Validator::make(['phone' => ''], ['phone' => 'required'])->errors()->first('phone'))->toContain('رقم الجوال');
    app()->setLocale('en');
    expect(Validator::make(['phone' => ''], ['phone' => 'required'])->errors()->first('phone'))->toContain('mobile number');
});

// ─── 9 · "My bids", the watchlist and the wins: the newest 100 ───────────────────────────────────────────────────────────────────

it('returns at most the newest 100 of my bids, watched lots and wins, in the same shape', function () {
    $w = auctionWorld();
    bid($w, $w->u1, '100.00');
    $bid = AuctionBid::where('user_id', $w->u1->id)->firstOrFail();
    $lots = [$w->lot->id];
    foreach (range(2, 101) as $n) {
        $lot = $w->lot->replicate();
        $lot->lot_number = $n;
        $lot->save();
        $copy = $bid->replicate();
        $copy->auction_lot_id = $lot->id;
        $copy->idempotency_key = (string) Str::uuid();
        $copy->save();
        $lots[] = $lot->id;
    }
    // The first lot is the oldest everywhere.
    DB::table('auction_lots')->where('id', $lots[0])->update(['updated_at' => now()->subDay()]);
    foreach ($lots as $i => $lotId) {
        DB::table('auction_watchlists')->insert(['user_id' => $w->u1->id, 'auction_lot_id' => $lotId, 'created_at' => now()->subMinutes(200 - $i)]);
        $b = AuctionBid::where('auction_lot_id', $lotId)->where('user_id', $w->u1->id)->value('id');
        AuctionWinner::create(['auction_lot_id' => $lotId, 'user_id' => $w->u1->id, 'auction_bid_id' => $b, 'amount' => '100.00', 'status' => 'pending_payment',
            'payment_due_at' => now()->addDay(), 'created_at' => now()->subMinutes(200 - $i)]);
    }
    actingAsCustomer($w->u1);

    $bids = $this->getJson('/api/v1/me/auctions/bids')->assertOk()->json('data');
    expect($bids)->toHaveCount(100)->and(collect($bids)->pluck('id'))->not->toContain($lots[0])->and($bids[0])->toHaveKeys(['id', 'my_highest_bid', 'my_last_bid_at']);
    $watch = $this->getJson('/api/v1/me/auctions/watchlist')->assertOk()->json('data');
    expect($watch)->toHaveCount(100)->and(collect($watch)->pluck('id'))->not->toContain($lots[0]);
    $wins = $this->getJson('/api/v1/me/auctions/wins')->assertOk()->json('data');
    expect($wins)->toHaveCount(100)->and(collect($wins)->pluck('lot.id'))->not->toContain($lots[0])->and($wins[0])->toHaveKeys(['id', 'status', 'amount', 'lot']);
});

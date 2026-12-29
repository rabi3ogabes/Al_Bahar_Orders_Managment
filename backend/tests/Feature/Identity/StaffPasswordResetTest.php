<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Mail\StaffPasswordResetMail;
use App\Domain\Identity\Models\OtpVerification;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Identity\Services\TwoFactorService;
use App\Domain\Notifications\Contracts\SmsSender;
use App\Livewire\Admin\Auth\ForgotPassword;
use App\Livewire\Admin\Auth\Login;
use App\Livewire\Admin\Auth\ResetPassword;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

/**
 * "Forgot password?" for staff (StaffPasswordReset): the dashboard pages and the staff / driver app API.
 */
beforeEach(function () {
    // Real codes (no fixed test code, nothing echoed), sent through a phone that keeps what it received.
    config(['platform.otp.test_code' => '', 'platform.otp.dev_echo' => false, 'services.sms.driver' => 'null']);
    $this->sms = new class implements SmsSender
    {
        /** @var list<array{to: string, message: string}> */
        public array $sent = [];

        public function send(string $phoneE164, string $message, string $category = 'transactional'): array
        {
            $this->sent[] = ['to' => $phoneE164, 'message' => $message];

            return ['status' => 'sent', 'provider_message_id' => null];
        }

        public function name(): string
        {
            return 'test';
        }
    };
    app()->instance(SmsSender::class, $this->sms);
    Mail::fake();

    $this->staff = User::factory()->staff()->create(['email' => 'mona@albahar.qa', 'phone' => '+97455120001', 'password' => 'OldPassw0rdXyz']);
});

/** The last code texted to $phone. */
function resetCodeFor(object $sms, string $phone): string
{
    $last = collect($sms->sent)->where('to', $phone)->last();
    expect($last)->not->toBeNull();
    preg_match('/\b(\d{6})\b/', $last['message'], $m);

    return $m[1];
}

/** The token of the last reset e-mail queued for $email. */
function resetLinkTokenFor(string $email): string
{
    $token = null;
    Mail::assertQueued(StaffPasswordResetMail::class, function (StaffPasswordResetMail $mail) use ($email, &$token) {
        if ($mail->hasTo($email)) {
            $token = $mail->token;
        }

        return $mail->hasTo($email);
    });

    return $token;
}

describe('the pages', function () {
    it('links "Forgot password?" from the sign-in page, in English and Arabic', function () {
        expect(Route::has('admin.password.request'))->toBeTrue()->and(Route::has('admin.password.reset'))->toBeTrue();

        $this->get(route('admin.login'))->assertOk()->assertSee(route('admin.password.request'))->assertSee('Forgot password?');
        $this->withSession(['locale' => 'ar'])->get(route('admin.login'))->assertOk()->assertSee('نسيت كلمة المرور؟');
        $this->withSession(['locale' => 'ar'])->get(route('admin.password.request'))->assertOk()
            ->assertSee('dir="rtl"', false)->assertSee('البريد الإلكتروني أو رقم الجوال');
    });
});

describe('the same answer for every identifier', function () {
    it('answers an e-mail request the same way whether or not an active staff account uses it, and only that account gets a link', function () {
        User::factory()->create(['email' => 'customer@example.com']);
        User::factory()->staff()->suspended()->create(['email' => 'gone@albahar.qa']);
        $deactivated = User::factory()->staff()->create(['email' => 'left@albahar.qa']);
        $deactivated->forceFill(['status' => 'deactivated'])->save();

        foreach (['mona@albahar.qa', 'MONA@albahar.qa', 'nobody@albahar.qa', 'customer@example.com', 'gone@albahar.qa', 'left@albahar.qa'] as $email) {
            Livewire::test(ForgotPassword::class)->set('identifier', $email)->call('send')
                ->assertHasNoErrors()->assertSet('step', 'email_sent')->assertSee(__('password_reset.email_sent_title'));
        }

        Mail::assertQueuedCount(1);
        Mail::assertQueued(StaffPasswordResetMail::class, fn ($m) => $m->hasTo('mona@albahar.qa'));
        expect(DB::table('password_reset_tokens')->pluck('email')->all())->toBe(['mona@albahar.qa']);
    });

    it('answers a number the same way whether or not an active staff account uses it, and only that account gets a code', function () {
        User::factory()->create(['phone' => '+97455120002']);
        User::factory()->staff()->suspended()->create(['phone' => '+97455120003']);

        foreach (['5512 0001', '55120002', '+97455120003', '55129999'] as $phone) {
            Livewire::test(ForgotPassword::class)->set('identifier', $phone)->call('send')
                ->assertHasNoErrors()->assertSet('step', 'code')->assertSee(__('password_reset.code_title'));
        }

        expect($this->sms->sent)->toHaveCount(1)->and($this->sms->sent[0]['to'])->toBe('+97455120001')
            ->and(OtpVerification::pluck('phone')->all())->toBe(['+97455120001'])
            ->and(OtpVerification::first()->purpose->value)->toBe('password_reset');
    });

    it('gives the same "wrong code" answer for a real account and for an unknown number', function () {
        Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send')
            ->set('code', '000000')->call('verify')->assertHasErrors(['code'])->assertSee(__('password_reset.code_invalid'))->assertSet('step', 'code');
        Livewire::test(ForgotPassword::class)->set('identifier', '55129999')->call('send')
            ->set('code', '000000')->call('verify')->assertHasErrors(['code'])->assertSee(__('password_reset.code_invalid'))->assertSet('step', 'code');
    });

    it('refuses something that is neither an e-mail address nor a mobile number', function () {
        Livewire::test(ForgotPassword::class)->set('identifier', 'not-an-identifier')->call('send')
            ->assertHasErrors(['identifier'])->assertSet('step', 'request');
    });

    it('writes the request to the audit log, with the reason when nothing was sent', function () {
        Livewire::test(ForgotPassword::class)->set('identifier', 'mona@albahar.qa')->call('send');
        Livewire::test(ForgotPassword::class)->set('identifier', 'nobody@albahar.qa')->call('send');

        $sent = AuditLog::where('action', 'auth.password_reset_requested')->where('auditable_id', $this->staff->id)->firstOrFail();
        $ignored = AuditLog::where('action', 'auth.password_reset_requested')->whereNull('auditable_id')->firstOrFail();
        expect($sent->metadata)->toMatchArray(['channel' => 'admin_web', 'method' => 'email', 'outcome' => 'sent'])
            ->and($ignored->metadata)->toMatchArray(['outcome' => 'ignored', 'reason' => 'no_account'])
            ->and($ignored->metadata['email'])->not->toBe('nobody@albahar.qa'); // masked
    });
});

describe('the code path (a mobile number)', function () {
    it('resets the password, clears "must change password", signs out everywhere and writes the audit log', function () {
        config(['session.driver' => 'database']);
        $this->staff->forceFill(['must_change_password' => true])->save();
        $app = app(TokenService::class)->issue($this->staff, 'driver phone', 'android');
        DB::table('sessions')->insert(['id' => 'old-browser', 'user_id' => $this->staff->id, 'payload' => 'x', 'last_activity' => time()]);
        $oldStamp = (string) $this->staff->fresh()->session_stamp;

        $page = Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send')->assertSet('step', 'code');
        $page->set('code', resetCodeFor($this->sms, '+97455120001'))->call('verify')->assertHasNoErrors()->assertSet('step', 'password');
        $page->set('password', 'BrandNewPassw0rd')->set('password_confirmation', 'BrandNewPassw0rd')->call('save')
            ->assertHasNoErrors()->assertRedirect(route('admin.login'));

        $fresh = $this->staff->fresh();
        expect(Hash::check('BrandNewPassw0rd', $fresh->password))->toBeTrue()
            ->and($fresh->must_change_password)->toBeFalse()
            ->and((string) $fresh->session_stamp)->not->toBe($oldStamp)
            ->and(PersonalAccessToken::where('tokenable_id', $fresh->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('id', 'old-browser')->exists())->toBeFalse()
            ->and(session('status'))->toBe(__('password_reset.done'));
        expect(fn () => app(TokenService::class)->refresh($app['refresh_token']))->toThrow(DomainException::class);
        expect(AuditLog::where('action', 'auth.password_reset_completed')->where('auditable_id', $fresh->id)->where('actor_id', $fresh->id)->first()?->metadata)
            ->toMatchArray(['channel' => 'admin_web', 'method' => 'phone', 'was_temporary' => true]);
    });

    it('cannot reach the new-password step without a right code', function () {
        Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send')
            ->set('password', 'BrandNewPassw0rd')->set('password_confirmation', 'BrandNewPassw0rd')->call('save')
            ->assertSet('step', 'code')->assertNoRedirect();
        expect(Hash::check('OldPassw0rdXyz', $this->staff->fresh()->password))->toBeTrue();
    });

    it('sends nothing and accepts nothing while the fixed test code is on (anyone would know it)', function () {
        config(['platform.otp.test_code' => '123456']);
        Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send')->assertSet('step', 'code')
            ->set('code', '123456')->call('verify')->assertHasErrors(['code'])->assertSet('step', 'code');

        expect($this->sms->sent)->toBe([])->and(OtpVerification::count())->toBe(0);
    });

    it('stops at the code when the account was suspended after the code was sent', function () {
        $page = Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send');
        $this->staff->forceFill(['status' => 'suspended'])->save();

        $page->set('code', resetCodeFor($this->sms, '+97455120001'))->call('verify')->assertHasErrors(['code'])->assertSet('step', 'code');
    });

    it('does not let the customer reset endpoint use a staff code (the staff rule and checks would be skipped)', function () {
        Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send');
        $code = resetCodeFor($this->sms, '+97455120001');

        $this->postJson('/api/v1/auth/password/reset', ['phone' => '55120001', 'code' => $code, 'password' => 'weakpass1', 'password_confirmation' => 'weakpass1'])
            ->assertStatus(422)->assertJsonPath('code', 'otp_invalid');
        expect(Hash::check('OldPassw0rdXyz', $this->staff->fresh()->password))->toBeTrue()
            ->and(OtpVerification::first()->consumed_at)->toBeNull(); // the code still works in the staff flow
    });
});

describe('the link path (an e-mail address)', function () {
    it('resets the password through the e-mailed link, signs out everywhere, and the link works once', function () {
        $app = app(TokenService::class)->issue($this->staff, 'staff phone', 'ios');
        Livewire::test(ForgotPassword::class)->set('identifier', 'mona@albahar.qa')->call('send');
        $token = resetLinkTokenFor('mona@albahar.qa');

        $this->get(route('admin.password.reset', ['token' => $token, 'email' => 'mona@albahar.qa']))->assertOk()->assertSee(__('password_reset.new_password_title'));
        Livewire::withQueryParams(['email' => 'mona@albahar.qa'])->test(ResetPassword::class, ['token' => $token])
            ->assertSet('invalid', false)
            ->set('password', 'BrandNewPassw0rd')->set('password_confirmation', 'BrandNewPassw0rd')->call('save')
            ->assertHasNoErrors()->assertRedirect(route('admin.login'));

        expect(Hash::check('BrandNewPassw0rd', $this->staff->fresh()->password))->toBeTrue()
            ->and(PersonalAccessToken::where('tokenable_id', $this->staff->id)->count())->toBe(0)
            ->and(AuditLog::where('action', 'auth.password_reset_completed')->first()?->metadata)->toMatchArray(['method' => 'email']);
        expect(fn () => app(TokenService::class)->refresh($app['refresh_token']))->toThrow(DomainException::class);

        Livewire::withQueryParams(['email' => 'mona@albahar.qa'])->test(ResetPassword::class, ['token' => $token])->assertSet('invalid', true);
    });

    it('refuses an expired link, a wrong token and a link for an account that was suspended since', function () {
        Livewire::test(ForgotPassword::class)->set('identifier', 'mona@albahar.qa')->call('send');
        $token = resetLinkTokenFor('mona@albahar.qa');

        Livewire::withQueryParams(['email' => 'mona@albahar.qa'])->test(ResetPassword::class, ['token' => str_repeat('a', 64)])->assertSet('invalid', true)
            ->assertSee(__('password_reset.link_invalid'));

        $this->staff->forceFill(['status' => 'suspended'])->save();
        Livewire::withQueryParams(['email' => 'mona@albahar.qa'])->test(ResetPassword::class, ['token' => $token])->assertSet('invalid', true);
        $this->staff->forceFill(['status' => 'active'])->save();

        $this->travel(61)->minutes();
        Livewire::withQueryParams(['email' => 'mona@albahar.qa'])->test(ResetPassword::class, ['token' => $token])->assertSet('invalid', true);
        expect(Hash::check('OldPassw0rdXyz', $this->staff->fresh()->password))->toBeTrue();
    });

    it('sends the e-mail in the person\'s language, right-to-left in Arabic, with the link to the reset page', function () {
        $this->staff->forceFill(['locale' => 'ar'])->save();
        $html = (new StaffPasswordResetMail($this->staff->fresh(), 'tok123'))->locale('ar')->render();

        expect($html)->toContain('dir="rtl"')->toContain('اختيار كلمة مرور جديدة')
            ->toContain(e(route('admin.password.reset', ['token' => 'tok123', 'email' => 'mona@albahar.qa'])));
    });
});

describe('the password rule', function () {
    it('asks for the same strength as an administrator reset (12+ characters, upper and lower case, a number) and a matching confirmation', function (string $password, string $confirmation) {
        $page = Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send');
        $page->set('code', resetCodeFor($this->sms, '+97455120001'))->call('verify')->assertSet('step', 'password');

        $page->set('password', $password)->set('password_confirmation', $confirmation)->call('save')->assertHasErrors(['password'])->assertNoRedirect();
        expect(Hash::check('OldPassw0rdXyz', $this->staff->fresh()->password))->toBeTrue();
    })->with([
        'too short' => ['Short1Pass', 'Short1Pass'],
        'no upper case' => ['lowercaseonly123', 'lowercaseonly123'],
        'no number' => ['NoNumbersInHere', 'NoNumbersInHere'],
        'confirmation differs' => ['BrandNewPassw0rd', 'BrandNewPassw0rx'],
    ]);
});

describe('limits', function () {
    it('limits requests per person, with the same answer for an unknown identifier', function () {
        foreach (['mona@albahar.qa', 'nobody@albahar.qa'] as $email) {
            for ($i = 0; $i < 5; $i++) {
                Livewire::test(ForgotPassword::class)->set('identifier', $email)->call('send')->assertHasNoErrors();
            }
            Livewire::test(ForgotPassword::class)->set('identifier', $email)->call('send')
                ->assertHasErrors(['identifier'])->assertSee('Too many attempts')->assertSet('step', 'request');
        }
    });

    it('limits requests per caller address across different identifiers', function () {
        for ($i = 0; $i < 20; $i++) {
            Livewire::test(ForgotPassword::class)->set('identifier', "someone{$i}@albahar.qa")->call('send')->assertHasNoErrors();
        }
        Livewire::test(ForgotPassword::class)->set('identifier', 'mona@albahar.qa')->call('send')->assertHasErrors(['identifier']);
        Mail::assertNothingQueued();
    });

    it('limits code guesses per number', function () {
        $page = Livewire::test(ForgotPassword::class)->set('identifier', '55129999')->call('send');
        for ($i = 0; $i < 10; $i++) {
            $page->set('code', str_pad((string) $i, 6, '0'))->call('verify')->assertSee(__('password_reset.code_invalid'));
        }
        $page->set('code', '123456')->call('verify')->assertHasErrors(['code'])->assertSee('Too many attempts');
    });
});

describe('two-factor', function () {
    it('still asks for the two-factor code at the next sign-in', function () {
        $this->staff->forceFill(['two_factor_secret' => app(TwoFactorService::class)->generateSecret(), 'two_factor_confirmed_at' => now()])->save();

        $page = Livewire::test(ForgotPassword::class)->set('identifier', '55120001')->call('send');
        $page->set('code', resetCodeFor($this->sms, '+97455120001'))->call('verify');
        $page->set('password', 'BrandNewPassw0rd')->set('password_confirmation', 'BrandNewPassw0rd')->call('save')->assertRedirect(route('admin.login'));

        expect($this->staff->fresh()->hasTwoFactorEnabled())->toBeTrue();
        Livewire::test(Login::class)->set('email', 'mona@albahar.qa')->set('password', 'BrandNewPassw0rd')->call('login')
            ->assertRedirect(route('admin.two-factor.challenge'));
        expect(session('two_factor_passed'))->toBeFalse();
    });
});

describe('the staff and driver apps (API)', function () {
    it('resets the password over the API with a code, and answers an unknown number the same way', function () {
        $app = app(TokenService::class)->issue($this->staff, 'driver phone', 'android');

        $known = $this->postJson('/api/v1/admin/auth/password/forgot', ['identifier' => '5512 0001'])->assertOk();
        $unknown = $this->postJson('/api/v1/admin/auth/password/forgot', ['identifier' => '55129999'])->assertOk();
        expect(array_keys($known->json('data')))->toBe(array_keys($unknown->json('data')))
            ->and($known->json('data.method'))->toBe('phone')->and($known->json('data.phone'))->toBe('+97455120001')
            ->and($known->json('data'))->not->toHaveKey('debug_code');

        $this->postJson('/api/v1/admin/auth/password/verify', ['phone' => '55129999', 'code' => '000000'])->assertStatus(422)->assertJsonPath('code', 'reset_code_invalid');
        $this->postJson('/api/v1/admin/auth/password/verify', ['phone' => '55120001', 'code' => '000000'])->assertStatus(422)->assertJsonPath('code', 'reset_code_invalid');
        $ticket = $this->postJson('/api/v1/admin/auth/password/verify', ['phone' => '+97455120001', 'code' => resetCodeFor($this->sms, '+97455120001')])
            ->assertOk()->json('data.reset_token');

        $this->postJson('/api/v1/admin/auth/password/reset', ['reset_token' => $ticket, 'password' => 'weakpass', 'password_confirmation' => 'weakpass'])
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/v1/admin/auth/password/reset', ['reset_token' => $ticket, 'password' => 'BrandNewPassw0rd', 'password_confirmation' => 'BrandNewPassw0rd'])
            ->assertOk()->assertJsonPath('data.reset', true);
        // The ticket worked once.
        $this->postJson('/api/v1/admin/auth/password/reset', ['reset_token' => $ticket, 'password' => 'AnotherPassw0rd', 'password_confirmation' => 'AnotherPassw0rd'])
            ->assertStatus(422)->assertJsonPath('code', 'reset_ticket_invalid');

        expect(fn () => app(TokenService::class)->refresh($app['refresh_token']))->toThrow(DomainException::class);
        $this->postJson('/api/v1/admin/auth/login', ['phone' => '55120001', 'password' => 'BrandNewPassw0rd'])->assertOk()->assertJsonPath('data.must_change_password', false);
        expect(AuditLog::where('action', 'auth.password_reset_completed')->first()?->metadata)->toMatchArray(['channel' => 'staff_app', 'method' => 'phone']);
    });

    it('sends a link for an e-mail address and refuses a forged ticket', function () {
        $this->postJson('/api/v1/admin/auth/password/forgot', ['identifier' => 'mona@albahar.qa'])->assertOk()->assertJsonPath('data.method', 'email');
        Mail::assertQueued(StaffPasswordResetMail::class, fn ($m) => $m->hasTo('mona@albahar.qa'));

        $this->postJson('/api/v1/admin/auth/password/reset', ['reset_token' => 'forged', 'password' => 'BrandNewPassw0rd', 'password_confirmation' => 'BrandNewPassw0rd'])
            ->assertStatus(422)->assertJsonPath('code', 'reset_ticket_invalid');
        $this->postJson('/api/v1/admin/auth/password/forgot', ['identifier' => 'nonsense'])->assertStatus(422)->assertJsonValidationErrors(['identifier']);
    });

    it('limits requests per number over the API too', function () {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/admin/auth/password/forgot', ['identifier' => '55129999'])->assertOk();
        }
        $this->postJson('/api/v1/admin/auth/password/forgot', ['identifier' => '55129999'])->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
    });
});

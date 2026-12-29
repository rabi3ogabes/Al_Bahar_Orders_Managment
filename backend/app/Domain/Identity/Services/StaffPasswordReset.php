<?php

namespace App\Domain\Identity\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\OtpException;
use App\Domain\Identity\Mail\StaffPasswordResetMail;
use App\Domain\Identity\Models\OtpVerification;
use App\Domain\Identity\Models\User;
use App\Support\DomainException;
use App\Support\Phone;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password as Passwords;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use JsonException;
use LogicException;
use Throwable;

/**
 * "Forgot password?" for staff, shared by the dashboard sign-in page and the staff / driver apps.
 *
 *  - An e-mail address gets a link from Laravel's password broker (auth.passwords.users: 60 minutes, one use, one link a minute).
 *  - A mobile number gets a 6-digit code through the sign-in code sender (OtpService, purpose password_reset: WhatsApp and/or SMS as the
 *    owner chose). A right code is exchanged for a short-lived "ticket" that allows one password change, then the new password is chosen.
 *
 * Only an ACTIVE STAFF account gets a link or a code. Unknown addresses, customers and suspended or deactivated staff get nothing, and the
 * caller always shows the same answer: whether an account exists is never revealed (a wrong code for an unknown number reads exactly
 * like a wrong code for a real one). Requests and code checks are limited per person and per caller address.
 * While the fixed test code is on (OtpTestMode) no staff code is ever sent or accepted: anyone would know it.
 *
 * Finishing a reset uses the same password rule as an administrator's reset, clears "must change password", signs the person out
 * everywhere (app tokens, refresh tokens, browser sessions, remember-me) and closes any other reset link or code still open.
 * Two-factor is untouched: an account that has it is asked for the code at its next sign-in.
 */
class StaffPasswordReset
{
    /** How long a ticket (a code that was checked) allows the new password to be chosen. */
    public const TICKET_TTL = 600;

    private const TICKET_PURPOSE = 'staff_password_reset';

    /** Allowed attempts and window (seconds), per person (e-mail or number) and per caller address. */
    private const LIMITS = [
        'request' => ['identity' => [5, 3600], 'ip' => [20, 3600]],
        'verify' => ['identity' => [10, 3600], 'ip' => [30, 3600]],
        'link' => ['identity' => [10, 3600], 'ip' => [30, 3600]],
    ];

    public function __construct(
        private readonly OtpService $otp,
        private readonly OtpTestMode $testMode,
        private readonly TokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /** The rule for the new password: the same as when an administrator resets one (EmployeeEditor::resetPassword). */
    public static function passwordRule(): Password
    {
        return Password::min(12)->mixedCase()->numbers();
    }

    /**
     * What the person typed: an e-mail address (lower-cased) or a mobile number (E.164), or null when it is neither.
     *
     * @return array{0: 'email'|'phone', 1: string}|null
     */
    public static function parse(string $identifier): ?array
    {
        $identifier = trim($identifier);
        if (str_contains($identifier, '@')) {
            $email = mb_strtolower($identifier);

            return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? ['email', $email] : null;
        }
        $phone = Phone::normalize($identifier);

        return $phone !== null ? ['phone', $phone] : null;
    }

    /**
     * Sends a link (e-mail) or a code (number) to the account, if it is an active staff account; otherwise nothing is sent.
     * Returns nothing on purpose: the caller's answer must not depend on the outcome.
     *
     * @param  'email'|'phone'  $method
     * @param  string  $channel  admin_web | staff_app (written to the audit log)
     *
     * @throws DomainException 429 when this person or this address asked too often (the same for every identifier)
     */
    public function request(string $method, string $value, string $channel, ?string $ip = null, ?string $userAgent = null): void
    {
        $this->throttle('request', $value, $ip);
        $this->hit('request', $value, $ip);

        $user = $this->find($method, $value);
        $meta = ['channel' => $channel, 'method' => $method, $method => $value]; // the address or number is masked by the audit log
        if (! $this->eligible($user)) {
            if ($method === 'email') {
                Hash::make(Str::random(64)); // about as long as making a real link (the broker hashes its token): the time taken tells nothing either
            }
            $reason = $user === null ? 'no_account' : ($user->isStaff() ? 'inactive' : 'not_staff');
            $this->audit->log('auth.password_reset_requested', $reason === 'inactive' ? $user : 'User', [], [], $meta + ['outcome' => 'ignored', 'reason' => $reason]);

            return;
        }

        $outcome = $method === 'email' ? $this->sendLink($user) : $this->sendCode($user, $ip, $userAgent);
        $this->audit->log('auth.password_reset_requested', $user, [], [], $meta + $outcome);
    }

    /**
     * Checks a code sent to a number and returns a ticket that allows one password change within TICKET_TTL seconds.
     *
     * @throws DomainException 422 reset_code_invalid (wrong, expired or used code, or no such account: the same answer), 429 when limited
     */
    public function verifyCode(string $phone, string $code, string $channel, ?string $ip = null): string
    {
        $this->throttle('verify', $phone, $ip);

        $user = User::where('phone', $phone)->first();
        if (! $this->eligible($user) || $this->testMode->active()) {
            $this->hit('verify', $phone, $ip);

            throw $this->codeInvalid();
        }
        try {
            $this->otp->verify($phone, OtpPurpose::PasswordReset, $code);
        } catch (OtpException) {
            $this->hit('verify', $phone, $ip);
            $this->audit->log('auth.password_reset_code_failed', $user, [], [], ['channel' => $channel]);

            throw $this->codeInvalid();
        }

        return Crypt::encryptString(json_encode([
            'purpose' => self::TICKET_PURPOSE,
            'user' => $user->id,
            'stamp' => $this->stamp($user),
            'exp' => time() + self::TICKET_TTL,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Sets the new password with a ticket from verifyCode. A ticket works once: the password it was made for is gone afterwards.
     *
     * @throws DomainException 422 reset_ticket_invalid
     */
    public function resetWithTicket(string $ticket, string $password, string $channel): User
    {
        try {
            $data = json_decode(Crypt::decryptString($ticket), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->ticketInvalid();
        }
        $userId = is_array($data) && ($data['purpose'] ?? null) === self::TICKET_PURPOSE && (int) ($data['exp'] ?? 0) >= time() ? ($data['user'] ?? null) : null;
        $user = is_string($userId) ? User::find($userId) : null;
        if (! $this->eligible($user) || ! hash_equals($this->stamp($user), (string) ($data['stamp'] ?? ''))) {
            throw $this->ticketInvalid();
        }

        $this->complete($user, $password, 'phone', $channel);

        return $user;
    }

    /**
     * Sets the new password with the link from the e-mail (address + token).
     *
     * @throws DomainException 422 reset_link_invalid (unknown, expired or used link, or the account is no longer an active staff account), 429 when limited
     */
    public function resetWithLink(string $email, string $token, string $password, ?string $ip = null): User
    {
        $email = mb_strtolower(trim($email));
        $this->throttle('link', $email, $ip);

        $user = $this->find('email', $email);
        $done = null;
        if ($this->eligible($user)) {
            $this->broker()->reset(['email' => $user->email, 'token' => $token, 'password' => $password], function (CanResetPassword $account, string $password) use ($user, &$done) {
                $this->complete($user, $password, 'email', 'admin_web');
                $done = $user;
            });
        }
        if ($done === null) {
            $this->hit('link', $email, $ip);

            throw new DomainException('reset_link_invalid', __('password_reset.link_invalid'), 422);
        }

        return $done;
    }

    /** Whether an e-mail link can still be used, so the page can say so before a password is typed. It never says why not. */
    public function linkIsValid(string $email, string $token): bool
    {
        $user = $this->find('email', mb_strtolower(trim($email)));

        return $this->eligible($user) && $this->broker()->tokenExists($user, $token);
    }

    /**
     * True for an active staff account. When false, $user may still be an account (a customer, a suspended employee).
     *
     * @phpstan-assert-if-true =User $user
     */
    private function eligible(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive();
    }

    private function find(string $method, string $value): ?User
    {
        return User::query()
            ->when($method === 'email', fn ($q) => $q->whereRaw('lower(email) = ?', [$value]), fn ($q) => $q->where('phone', $value))
            ->first();
    }

    /** @return array{outcome: string, error?: string} */
    private function sendLink(User $user): array
    {
        try {
            $status = $this->broker()->sendResetLink(['email' => $user->email], function (CanResetPassword $account, string $token) use ($user) {
                // Queued: the answer takes as long whether or not a mail goes out, and a mail server fault never reaches the page.
                Mail::to($user->email)->locale($user->locale === 'ar' ? 'ar' : 'en')->queue(new StaffPasswordResetMail($user, $token));
            });
        } catch (Throwable $e) {
            report($e);

            return ['outcome' => 'not_sent', 'error' => 'mail_failed'];
        }

        // One link a minute per account (the broker's own throttle): a second request inside that minute sends nothing.
        return $status === PasswordBroker::RESET_LINK_SENT ? ['outcome' => 'sent'] : ['outcome' => 'not_sent', 'error' => 'link_throttled'];
    }

    /** @return array{outcome: string, error?: string} */
    private function sendCode(User $user, ?string $ip, ?string $userAgent): array
    {
        if ($this->testMode->active()) {
            return ['outcome' => 'not_sent', 'error' => 'test_codes_on'];
        }
        try {
            $this->otp->issue((string) $user->phone, OtpPurpose::PasswordReset, $ip, $userAgent);
        } catch (DomainException $e) {
            // Cooldown, hourly limit or no route got through: the page still shows the same answer.
            return ['outcome' => 'not_sent', 'error' => $e->errorCode];
        } catch (Throwable $e) {
            report($e);

            return ['outcome' => 'not_sent', 'error' => 'send_failed'];
        }

        return ['outcome' => 'sent'];
    }

    private function complete(User $user, string $password, string $method, string $channel): void
    {
        $wasTemporary = (bool) $user->must_change_password;
        $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
        // Whoever knew the old password, or kept a session, is out: every app session and refresh token, every browser session and the
        // remember-me cookie. Nobody is signed in by the reset itself: the person signs in again (with two-factor, if the account has it).
        $this->tokens->revokeAll($user, 'password_reset');
        $this->tokens->forgetWebSessions($user);
        // Any other way back in that is still open: the e-mail link and unused codes.
        if ($user->email) {
            $this->broker()->deleteToken($user);
        }
        if ($user->phone) {
            OtpVerification::where('phone', $user->phone)->where('purpose', OtpPurpose::PasswordReset)
                ->whereNull('consumed_at')->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
        }
        $this->audit->log('auth.password_reset_completed', $user, [], [], ['channel' => $channel, 'method' => $method, 'was_temporary' => $wasTemporary], actor: $user);
    }

    /** Ties a ticket to the account's current password and session stamp, so it stops working once either changes. */
    private function stamp(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->password.'|'.$user->session_stamp, (string) config('app.key'));
    }

    private function throttle(string $action, string $identity, ?string $ip): void
    {
        foreach ($this->keys($action, $identity, $ip) as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);

                throw new DomainException('too_many_requests', __('password_reset.throttled', ['minutes' => max(1, (int) ceil($seconds / 60))]), 429, ['seconds' => $seconds]);
            }
        }
    }

    private function hit(string $action, string $identity, ?string $ip): void
    {
        foreach ($this->keys($action, $identity, $ip) as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    /** @return array<string, array{int, int}> */
    private function keys(string $action, string $identity, ?string $ip): array
    {
        $limits = self::LIMITS[$action];

        return [
            'staff-reset-'.$action.':'.sha1($identity) => $limits['identity'],
            'staff-reset-'.$action.'-ip:'.($ip ?? 'none') => $limits['ip'],
        ];
    }

    private function codeInvalid(): DomainException
    {
        return new DomainException('reset_code_invalid', __('password_reset.code_invalid'), 422);
    }

    private function ticketInvalid(): DomainException
    {
        return new DomainException('reset_ticket_invalid', __('password_reset.ticket_expired'), 422);
    }

    private function broker(): PasswordBroker
    {
        $broker = Passwords::broker('users');
        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('The users password broker is not Laravel\'s password broker.');
        }

        return $broker;
    }
}

<?php

namespace App\Livewire\Admin\Auth;

use App\Domain\Identity\Services\StaffPasswordReset;
use App\Support\DomainException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Forgot password?" on the dashboard sign-in (see StaffPasswordReset). Steps:
 *  request → email_sent (an e-mail address: a link is on its way), or
 *  request → code (a mobile number: enter the 6-digit code) → password (choose the new one) → the sign-in page.
 * The answer after "Continue" is the same whether or not an account exists. The ticket a right code earns stays in the server session
 * (never in the page), so the "password" step cannot be reached without it.
 */
#[Layout('layouts.guest')]
class ForgotPassword extends Component
{
    private const TICKET = 'staff_password_reset.ticket';

    /** request | email_sent | code | password */
    #[Locked]
    public string $step = 'request';

    public string $identifier = '';

    /** The e-mail address or number (normalised) the request was made for. */
    #[Locked]
    public string $sentTo = '';

    public string $code = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?string $notice = null;

    public function mount(): void
    {
        session()->forget(self::TICKET);
    }

    public function send(StaffPasswordReset $reset): void
    {
        $this->validate(['identifier' => 'required|string|max:191'], [], ['identifier' => __('password_reset.identifier')]);
        $parsed = StaffPasswordReset::parse($this->identifier);
        if ($parsed === null) {
            $this->addError('identifier', __('password_reset.identifier_invalid'));

            return;
        }
        [$method, $value] = $parsed;
        if (! $this->attempt('identifier', fn () => $reset->request($method, $value, 'admin_web', request()->ip(), request()->userAgent()))) {
            return;
        }
        $this->sentTo = $value;
        $this->step = $method === 'email' ? 'email_sent' : 'code';
        $this->reset('code', 'notice');
    }

    public function resend(StaffPasswordReset $reset): void
    {
        if ($this->step !== 'code') {
            return;
        }
        $this->notice = null;
        if ($this->attempt('code', fn () => $reset->request('phone', $this->sentTo, 'admin_web', request()->ip(), request()->userAgent()))) {
            $this->notice = __('password_reset.resent');
        }
    }

    public function verify(StaffPasswordReset $reset): void
    {
        if ($this->step !== 'code') {
            return;
        }
        $this->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']], ['code.regex' => __('password_reset.code_invalid')], ['code' => __('password_reset.code')]);
        $ticket = null;
        if (! $this->attempt('code', function () use ($reset, &$ticket) {
            $ticket = $reset->verifyCode($this->sentTo, $this->code, 'admin_web', request()->ip());
        })) {
            return;
        }
        session([self::TICKET => $ticket]);
        $this->step = 'password';
        $this->reset('code', 'notice');
    }

    public function save(StaffPasswordReset $reset)
    {
        if ($this->step !== 'password') {
            return null;
        }
        $this->validate(['password' => ['required', 'confirmed', StaffPasswordReset::passwordRule()]], [], ['password' => __('admin.new_password')]);
        $ticket = (string) session()->pull(self::TICKET, '');
        try {
            $reset->resetWithTicket($ticket, $this->password, 'admin_web');
        } catch (DomainException $e) {
            // Too late or already used: start again from the first step.
            $this->reset();
            $this->addError('identifier', $e->getMessage());

            return null;
        }
        session()->flash('status', __('password_reset.done'));

        return $this->redirectRoute('admin.login', navigate: false);
    }

    public function restart(): void
    {
        session()->forget(self::TICKET);
        $this->reset();
    }

    public function render()
    {
        return view('livewire.admin.auth.forgot-password', [
            // The address or number as typed back to the person, kept left-to-right inside an Arabic sentence.
            'shownTo' => "\u{2066}".$this->sentTo."\u{2069}",
            'linkMinutes' => (int) config('auth.passwords.users.expire', 60),
            'codeMinutes' => (int) ceil(config('platform.otp.ttl_seconds') / 60),
        ])->title(__('password_reset.title'));
    }

    /** Runs a step of the reset; a refusal (too many attempts, a wrong code) becomes the field's error. */
    private function attempt(string $field, callable $step): bool
    {
        try {
            $step();
        } catch (DomainException $e) {
            $this->addError($field, $e->getMessage());

            return false;
        }

        return true;
    }
}

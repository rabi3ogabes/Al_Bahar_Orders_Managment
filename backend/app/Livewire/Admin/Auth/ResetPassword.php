<?php

namespace App\Livewire\Admin\Auth;

use App\Domain\Identity\Services\StaffPasswordReset;
use App\Support\DomainException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page the "forgot password" e-mail links to: choose a new password (see StaffPasswordReset::resetWithLink). An unknown, used or
 * expired link, or one for an account that is no longer an active staff account, only says "invalid or expired" and offers a new link.
 */
#[Layout('layouts.guest')]
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    #[Locked]
    public bool $invalid = false;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token, StaffPasswordReset $reset): void
    {
        $email = request()->query('email');
        $this->token = $token;
        $this->email = is_string($email) ? mb_strtolower(trim($email)) : '';
        $this->invalid = ! $reset->linkIsValid($this->email, $this->token);
    }

    public function save(StaffPasswordReset $reset)
    {
        if ($this->invalid) {
            return null;
        }
        $this->validate(['password' => ['required', 'confirmed', StaffPasswordReset::passwordRule()]], [], ['password' => __('admin.new_password')]);
        try {
            $reset->resetWithLink($this->email, $this->token, $this->password, request()->ip());
        } catch (DomainException $e) {
            $this->reset('password', 'password_confirmation');
            if ($e->status === 429) {
                $this->addError('password', $e->getMessage());
            } else {
                $this->invalid = true;
            }

            return null;
        }
        session()->flash('status', __('password_reset.done'));

        return $this->redirectRoute('admin.login', navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.auth.reset-password', ['shownEmail' => "\u{2066}".$this->email."\u{2069}"])->title(__('password_reset.title'));
    }
}

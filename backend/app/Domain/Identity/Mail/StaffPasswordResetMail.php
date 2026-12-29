<?php

namespace App\Domain\Identity\Mail;

use App\Domain\Identity\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The "forgot password" e-mail for a staff account: a link to the dashboard's reset page (see StaffPasswordReset). Sent in the person's
 * own language (Mail::to()->locale()), as a styled HTML part (right-to-left in Arabic) and a plain-text part.
 */
class StaffPasswordResetMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly User $user, public readonly string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('password_reset.mail_subject', ['brand' => $this->brand()]));
    }

    public function content(): Content
    {
        $rtl = in_array(app()->getLocale(), config('platform.rtl_locales', ['ar']), true);

        return new Content(view: 'emails.staff-password-reset', text: 'emails.staff-password-reset-text', with: [
            'url' => route('admin.password.reset', ['token' => $this->token, 'email' => $this->user->email]),
            'name' => $this->user->name,
            'brand' => $this->brand(),
            'minutes' => (int) config('auth.passwords.users.expire', 60),
            'lang' => app()->getLocale(),
            'dir' => $rtl ? 'rtl' : 'ltr',
        ]);
    }

    private function brand(): string
    {
        return (string) (app()->getLocale() === 'ar' ? config('platform.brand.name_ar') : config('platform.brand.name_en'));
    }
}

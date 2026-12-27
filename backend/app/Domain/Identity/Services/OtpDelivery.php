<?php

namespace App\Domain\Identity\Services;

use App\Domain\Notifications\Contracts\SmsSender;
use App\Domain\Notifications\Providers\MessagingGateway;
use App\Domain\Notifications\Providers\MessagingProviders;
use App\Domain\Settings\Services\Settings;
use App\Support\DomainException;
use Throwable;

/**
 * Where a sign-in code goes, as the owner chose in the dashboard (otp.channel):
 *  - sms (the default): exactly as before, through the SMS sender.
 *  - whatsapp: WhatsApp only. A failed WhatsApp send is not retried by SMS (the customer can still ask for SMS themselves).
 *  - whatsapp_sms: WhatsApp first; if it fails, SMS.
 * A choice that names WhatsApp while WhatsApp cannot carry codes (no provider, or no approved template saved) falls back to SMS, so a
 * provider change never locks customers out. The code is only ever in the provider request: never in a log, an event row or an exception.
 */
class OtpDelivery
{
    public const SETTING = 'otp.channel';

    public const CHANNELS = ['sms', 'whatsapp', 'whatsapp_sms'];

    public function __construct(
        private readonly Settings $settings,
        private readonly MessagingProviders $providers,
        private readonly MessagingGateway $gateway,
        private readonly SmsSender $sms,
    ) {}

    /** The saved choice (sms when nothing or something unknown is saved). */
    public function setting(): string
    {
        $v = $this->settings->get(self::SETTING, 'sms');

        return is_string($v) && in_array($v, self::CHANNELS, true) ? $v : 'sms';
    }

    /** The choice as it works now: WhatsApp is dropped while it cannot carry codes. */
    public function route(): string
    {
        return $this->setting() !== 'sms' && $this->whatsappReady() ? $this->setting() : 'sms';
    }

    public function whatsappReady(): bool
    {
        return $this->providers->whatsappCodesReady();
    }

    /** A real SMS route exists: a provider from the dashboard, or the server's SMS gateway (SMS_DRIVER=http). */
    public function smsReady(): bool
    {
        return $this->providers->configured('sms') || config('services.sms.driver') === 'http';
    }

    /**
     * Where the code goes first, and whether the customer may ask for SMS instead. Also the answer to a reset request for an unknown
     * number, which must look the same as a real one.
     *
     * @param  string|null  $asked  "sms" when the customer asked for SMS instead (honoured only while SMS is set up)
     * @return array{channel: string, can_use_sms: bool}
     */
    public function plan(?string $asked = null): array
    {
        $channel = $asked === 'sms' && $this->smsReady() ? 'sms' : ($this->route() === 'sms' ? 'sms' : 'whatsapp');

        return ['channel' => $channel, 'can_use_sms' => $channel === 'whatsapp' && $this->smsReady()];
    }

    /**
     * Sends the code. Only SMS tried: the SMS sender's own error, as before (sms_failed). WhatsApp tried and nothing got through:
     * otp_send_failed (502), with context.can_use_sms when the customer may still ask for SMS. Each failed WhatsApp send is recorded
     * (purpose otp) without the code.
     *
     * @return array{channel: string, can_use_sms: bool}
     *
     * @throws DomainException
     */
    public function send(string $phone, string $code, int $minutes, ?string $asked = null): array
    {
        $plan = $this->plan($asked);
        if ($plan['channel'] === 'sms') {
            $this->sendSms($phone, $code, $minutes);

            return $plan;
        }

        $result = $this->gateway->sendOtp($phone, $code, app()->getLocale(), __('auth.otp_whatsapp', ['code' => $code, 'minutes' => $minutes]));
        if ($result !== null && $result['ok']) {
            return $plan;
        }
        $this->gateway->record('whatsapp', $result['provider'] ?? $this->providers->chosen('whatsapp'), 'otp', $phone, $result ?? ['status' => 'failed', 'code' => 'not_configured']);

        if ($this->route() === 'whatsapp_sms' && $this->smsReady()) {
            try {
                $this->sendSms($phone, $code, $minutes);

                return ['channel' => 'sms', 'can_use_sms' => false];
            } catch (Throwable) {
                // A provider from the dashboard has recorded its own failure; the server's SMS gateway has no record of its own.
                if (! $this->providers->configured('sms')) {
                    $this->gateway->record('sms', $this->sms->name(), 'otp', $phone, ['status' => 'failed', 'code' => 'error']);
                }

                throw $this->failed(false);
            }
        }

        throw $this->failed($this->smsReady());
    }

    private function sendSms(string $phone, string $code, int $minutes): void
    {
        $this->sms->send($phone, __('auth.otp_sms', ['code' => $code, 'minutes' => $minutes]), 'otp');
    }

    private function failed(bool $canUseSms): DomainException
    {
        return new DomainException('otp_send_failed', __('errors.otp_send_failed'), 502, $canUseSms ? ['can_use_sms' => true] : []);
    }
}

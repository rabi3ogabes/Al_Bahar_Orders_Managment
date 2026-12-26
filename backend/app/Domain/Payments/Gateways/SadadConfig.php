<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Settings\Services\Settings;

/**
 * Where SADAD's settings come from: the dashboard (Settings → Integrations) first, the server environment
 * (config/platform.php → payments.sadad, i.e. SADAD_* variables) when the dashboard leaves a value empty.
 *
 * The secret key is chosen by the MODE set here, never by anything in a request: `live` uses the live key,
 * `sandbox` the sandbox key (falling back to the single older key field, so an installation that typed its test key
 * there keeps working). Test and live keys are meant to be different.
 */
final class SadadConfig
{
    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        $v = $this->settings->get('payments.sadad.enabled');

        return $v === null ? (bool) $this->env('enabled') : (bool) $v;
    }

    /** Switched on AND able to sign a payment: only then is SADAD offered at checkout. */
    public function usable(): bool
    {
        return $this->enabled() && $this->configured();
    }

    public function configured(): bool
    {
        return $this->merchantId() !== '' && $this->secretKey() !== '' && $this->checkoutUrl() !== '';
    }

    public function mode(): string
    {
        return in_array($m = (string) $this->pick('payments.sadad.mode', 'mode'), ['live', 'sandbox'], true) ? $m : 'sandbox';
    }

    public function merchantId(): string
    {
        return trim((string) $this->pick('payments.sadad.merchant_id', 'merchant_id'));
    }

    public function website(): string
    {
        return trim((string) $this->pick('payments.sadad.website', 'website'));
    }

    public function secretKey(): string
    {
        if ($this->mode() === 'sandbox' && ($k = (string) $this->settings->get('payments.sadad.secret_key_sandbox', '')) !== '') {
            return $k;
        }

        return (string) $this->pick('payments.sadad.secret_key', 'secret_key');
    }

    public function checkoutUrl(): string
    {
        return trim((string) $this->pick('payments.sadad.checkout_url', 'checkout_url'));
    }

    public function statusUrl(): string
    {
        return trim((string) $this->pick('payments.sadad.status_url', 'status_url'));
    }

    /** Token for SADAD's transaction-status API. SADAD expects it as the raw Authorization value (no "Bearer "). */
    public function apiToken(): string
    {
        return (string) $this->pick('payments.sadad.api_token', 'api_token');
    }

    /** @return array<string, bool> */
    public function capabilities(): array
    {
        $caps = (array) $this->env('capabilities');
        $caps['status_api'] = ($caps['status_api'] ?? false) || $this->statusUrl() !== '';

        return array_map('boolval', $caps);
    }

    private function pick(string $setting, string $env): mixed
    {
        $v = $this->settings->get($setting);

        return ($v === null || $v === '') ? $this->env($env) : $v;
    }

    private function env(string $key): mixed
    {
        return config('platform.payments.sadad.'.$key);
    }
}

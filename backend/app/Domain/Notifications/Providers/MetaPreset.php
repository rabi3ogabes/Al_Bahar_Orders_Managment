<?php

namespace App\Domain\Notifications\Providers;

/**
 * WhatsApp Cloud API (Meta), the official route. Messages go as free text (only inside the 24-hour window, as with any official API);
 * sign-in codes go as the approved Authentication template with a copy-code button, in Arabic or English by the customer's language
 * (one template name, two languages). Without a template name it sends messages but no codes.
 */
final class MetaPreset extends ProviderPreset
{
    public const API_VERSION = 'v21.0';

    public function key(): string
    {
        return 'meta';
    }

    public function channels(): array
    {
        return ['whatsapp'];
    }

    public function consoleUrl(): string
    {
        return 'https://business.facebook.com/latest/whatsapp_manager/';
    }

    public function fields(): array
    {
        return [
            ['key' => 'phone_number_id', 'secret' => false, 'required' => true, 'rule' => 'regex:/^\d{6,20}$/', 'example' => '106540352242922', 'channels' => ['whatsapp']],
            ['key' => 'access_token', 'secret' => true, 'required' => true, 'rule' => 'string|min:20|max:1000', 'example' => '••••••••••••••••••••••••••••••••', 'channels' => ['whatsapp']],
            ['key' => 'otp_template', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[a-z0-9_]{1,512}$/', 'example' => 'sign_in_code', 'channels' => ['whatsapp']],
            ['key' => 'otp_language_ar', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/', 'example' => 'ar', 'channels' => ['whatsapp']],
            ['key' => 'otp_language_en', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/', 'example' => 'en', 'channels' => ['whatsapp']],
            ['key' => 'api_version', 'secret' => false, 'required' => false, 'rule' => 'regex:/^v\d{1,2}\.\d{1,2}$/', 'example' => self::API_VERSION, 'channels' => ['whatsapp']],
        ];
    }

    public function request(array $c, string $to, string $message, string $channel): array
    {
        return $this->post($c, ['messaging_product' => 'whatsapp', 'to' => $this->digits($to), 'type' => 'text', 'text' => ['body' => $message]]);
    }

    public function sendsCodes(array $c): bool
    {
        return ($c['otp_template'] ?? '') !== '';
    }

    /** The Authentication template: the code fills the body and the copy-code button (Meta requires both). */
    public function otpRequest(array $c, string $to, string $code, string $locale, string $text): ?array
    {
        if (! $this->sendsCodes($c)) {
            return null;
        }
        $language = $locale === 'ar' ? (($c['otp_language_ar'] ?? '') ?: 'ar') : (($c['otp_language_en'] ?? '') ?: 'en');

        return $this->post($c, ['messaging_product' => 'whatsapp', 'to' => $this->digits($to), 'type' => 'template', 'template' => [
            'name' => $c['otp_template'],
            'language' => ['code' => $language],
            'components' => [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
            ],
        ]]);
    }

    public function usesTemplates(): bool
    {
        return true;
    }

    public function templateNameFits(string $name): bool
    {
        return preg_match('/^[a-z0-9_]{1,512}$/', $name) === 1;
    }

    /** An order update: the approved Utility template, its body variables {{1}}, {{2}}… in the order the dashboard set. */
    public function templateRequest(array $c, string $to, array $template, string $text): ?array
    {
        if (! $this->templateNameFits($template['name'])) {
            return null;
        }
        $params = array_map(fn (string $v) => ['type' => 'text', 'text' => $v], $template['params']);

        return $this->post($c, ['messaging_product' => 'whatsapp', 'to' => $this->digits($to), 'type' => 'template', 'template' => array_filter([
            'name' => $template['name'],
            'language' => ['code' => $template['language']],
            'components' => $params === [] ? null : [['type' => 'body', 'parameters' => $params]],
        ])]);
    }

    public function parse(int $http, array $json, array $c): array
    {
        $id = data_get($json, 'messages.0.id');
        if ($http >= 200 && $http < 300 && is_string($id) && $id !== '') {
            return $this->result(true, 'sent', $id);
        }
        $code = data_get($json, 'error.code');
        $message = data_get($json, 'error.message');

        return $this->result(false, 'failed', null, is_scalar($code) ? (string) $code : 'http_'.$http, is_string($message) ? $message : null);
    }

    /**
     * @param  array<string, string>  $c
     * @param  array<string, mixed>  $body
     * @return array{method: string, url: string, headers: array<string, string>, auth: null, type: string, body: array<string, mixed>}
     */
    private function post(array $c, array $body): array
    {
        $version = ($c['api_version'] ?? '') ?: self::API_VERSION;

        return ['method' => 'POST', 'url' => "https://graph.facebook.com/{$version}/".($c['phone_number_id'] ?? '').'/messages',
            'headers' => ['Authorization' => 'Bearer '.($c['access_token'] ?? ''), 'Accept' => 'application/json'], 'auth' => null, 'type' => 'json', 'body' => $body];
    }
}

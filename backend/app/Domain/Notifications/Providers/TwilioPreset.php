<?php

namespace App\Domain\Notifications\Providers;

/**
 * Twilio Programmable Messaging: SMS and WhatsApp through the same Messages API (WhatsApp numbers carry the "whatsapp:" prefix). Sign-in
 * codes on WhatsApp need an approved Authentication content template (ContentSid HX…); without one Twilio sends WhatsApp messages only.
 */
final class TwilioPreset extends ProviderPreset
{
    public function key(): string
    {
        return 'twilio';
    }

    public function channels(): array
    {
        return ['sms', 'whatsapp'];
    }

    public function consoleUrl(): string
    {
        return 'https://console.twilio.com/';
    }

    public function fields(): array
    {
        return [
            ['key' => 'account_sid', 'secret' => false, 'required' => true, 'rule' => 'regex:/^AC[0-9a-f]{32}$/i', 'example' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'channels' => ['sms', 'whatsapp']],
            ['key' => 'auth_token', 'secret' => true, 'required' => true, 'rule' => 'string|min:16|max:64', 'example' => '••••••••••••••••••••••••••••••••', 'channels' => ['sms', 'whatsapp']],
            ['key' => 'sms_from', 'secret' => false, 'required' => false, 'rule' => 'string|max:40', 'example' => '+15005550006  or  MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'channels' => ['sms']],
            ['key' => 'whatsapp_from', 'secret' => false, 'required' => false, 'rule' => 'regex:/^\+[1-9]\d{7,14}$/', 'example' => '+14155238886', 'channels' => ['whatsapp']],
            ['key' => 'whatsapp_otp_content_sid', 'secret' => false, 'required' => false, 'rule' => 'regex:/^HX[0-9a-f]{32}$/i', 'example' => 'HXxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'channels' => ['whatsapp']],
        ];
    }

    public function request(array $c, string $to, string $message, string $channel): array
    {
        $whatsapp = $channel === 'whatsapp';
        $from = $whatsapp ? ['From' => 'whatsapp:'.($c['whatsapp_from'] ?? '')]
            : (str_starts_with($c['sms_from'] ?? '', 'MG') ? ['MessagingServiceSid' => $c['sms_from']] : ['From' => $c['sms_from'] ?? '']);

        return ['method' => 'POST', 'url' => "https://api.twilio.com/2010-04-01/Accounts/{$c['account_sid']}/Messages.json", 'headers' => ['Accept' => 'application/json'],
            'auth' => [$c['account_sid'], $c['auth_token']], 'type' => 'form', 'body' => ['To' => ($whatsapp ? 'whatsapp:' : '').$to] + $from + ['Body' => $message]];
    }

    public function sendsCodes(array $c): bool
    {
        return ($c['whatsapp_otp_content_sid'] ?? '') !== '';
    }

    /** The Authentication content template, with the code as its variable {{1}}, instead of a Body. */
    public function otpRequest(array $c, string $to, string $code, string $locale, string $text): ?array
    {
        if (! $this->sendsCodes($c)) {
            return null;
        }
        $req = $this->request($c, $to, '', 'whatsapp');
        $req['body'] = ['To' => $req['body']['To'], 'From' => $req['body']['From'], 'ContentSid' => $c['whatsapp_otp_content_sid'], 'ContentVariables' => (string) json_encode(['1' => $code])];

        return $req;
    }

    public function usesTemplates(): bool
    {
        return true;
    }

    public function templateNameFits(string $name): bool
    {
        return preg_match('/^HX[0-9a-f]{32}$/i', $name) === 1;
    }

    /** An order update: the approved content template (its Content SID is the "template name"), the variables as {{1}}, {{2}}… */
    public function templateRequest(array $c, string $to, array $template, string $text): ?array
    {
        if (! $this->templateNameFits($template['name']) || ($c['whatsapp_from'] ?? '') === '') {
            return null;
        }
        $req = $this->request($c, $to, '', 'whatsapp');
        $vars = [];
        foreach (array_values($template['params']) as $i => $v) {
            $vars[(string) ($i + 1)] = $v;
        }
        $req['body'] = ['To' => $req['body']['To'], 'From' => $req['body']['From'], 'ContentSid' => $template['name']]
            + ($vars === [] ? [] : ['ContentVariables' => (string) json_encode($vars, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

        return $req;
    }

    public function parse(int $http, array $json, array $c): array
    {
        if ($http >= 200 && $http < 300 && isset($json['sid'])) {
            return $this->result(true, $this->map((string) ($json['status'] ?? 'queued')), (string) $json['sid']);
        }

        return $this->result(false, 'failed', null, isset($json['code']) ? (string) $json['code'] : 'http_'.$http, isset($json['message']) ? (string) $json['message'] : null);
    }

    public function statusRequest(array $c, string $id): array
    {
        return ['method' => 'GET', 'url' => "https://api.twilio.com/2010-04-01/Accounts/{$c['account_sid']}/Messages/{$id}.json", 'headers' => ['Accept' => 'application/json'],
            'auth' => [$c['account_sid'], $c['auth_token']], 'type' => 'query', 'body' => []];
    }

    public function parseStatus(int $http, array $json): ?string
    {
        return $http === 200 && isset($json['status']) ? $this->map((string) $json['status']) : null;
    }

    private function map(string $s): string
    {
        return match ($s) {
            'delivered', 'read' => 'delivered',
            'sent' => 'sent',
            'failed', 'undelivered', 'canceled' => 'failed',
            default => 'queued',
        };
    }
}

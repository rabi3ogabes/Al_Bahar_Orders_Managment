<?php

namespace App\Domain\Notifications\Providers;

/**
 * The owner's own WhatsApp gateway (for example OpenWA): an unofficial service that drives a normal WhatsApp number, so it takes free text
 * for messages and sign-in codes alike. Unofficial: WhatsApp can ban the number, so it is a backup, not the main route. One JSON POST to
 * the full send address, one header with the key; the recipient as a WhatsApp chat id (97455123456@c.us), plain digits or +E.164.
 */
final class WhatsAppGatewayPreset extends ProviderPreset
{
    public const FORMATS = ['jid', 'digits', 'e164'];

    public function key(): string
    {
        return 'whatsapp_gateway';
    }

    public function channels(): array
    {
        return ['whatsapp'];
    }

    public function consoleUrl(): string
    {
        return '';
    }

    public function fields(): array
    {
        return [
            ['key' => 'url', 'secret' => false, 'required' => true, 'rule' => 'url:https|max:300', 'example' => 'https://whatsapp.example.com/api/sessions/main/messages/send-text', 'channels' => ['whatsapp']],
            ['key' => 'auth_header', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[A-Za-z0-9-]{1,40}$/', 'example' => 'X-API-Key', 'channels' => ['whatsapp']],
            ['key' => 'auth_value', 'secret' => true, 'required' => true, 'rule' => 'string|min:4|max:300', 'example' => 'fake-gateway-key-0123', 'channels' => ['whatsapp']],
            ['key' => 'recipient_format', 'secret' => false, 'required' => false, 'rule' => 'in:'.implode(',', self::FORMATS), 'example' => 'jid', 'channels' => ['whatsapp'], 'options' => self::FORMATS],
            ['key' => 'field_to', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[A-Za-z0-9_.-]{1,40}$/', 'example' => 'chatId', 'channels' => ['whatsapp']],
            ['key' => 'field_message', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[A-Za-z0-9_.-]{1,40}$/', 'example' => 'text', 'channels' => ['whatsapp']],
            ['key' => 'field_message_id', 'secret' => false, 'required' => false, 'rule' => 'regex:/^[A-Za-z0-9_.-]{1,40}$/', 'example' => 'id', 'channels' => ['whatsapp']],
        ];
    }

    public function request(array $c, string $to, string $message, string $channel): array
    {
        $recipient = match ($c['recipient_format'] ?? '') {
            'digits' => $this->digits($to),
            'e164' => '+'.$this->digits($to),
            default => $this->digits($to).'@c.us',
        };

        return ['method' => 'POST', 'url' => $c['url'] ?? '', 'headers' => [(($c['auth_header'] ?? '') ?: 'X-API-Key') => $c['auth_value'] ?? '', 'Accept' => 'application/json'],
            'auth' => null, 'type' => 'json', 'body' => [(($c['field_to'] ?? '') ?: 'chatId') => $recipient, (($c['field_message'] ?? '') ?: 'text') => $message]];
    }

    public function parse(int $http, array $json, array $c): array
    {
        // Some gateways answer 200 with {"success": false, ...} when the session is down.
        if ($http >= 200 && $http < 300 && ($json['success'] ?? true) !== false) {
            $id = data_get($json, ($c['field_message_id'] ?? '') ?: 'id');

            return $this->result(true, 'sent', is_scalar($id) && (string) $id !== '' ? (string) $id : null);
        }
        $error = null;
        foreach (['message', 'error', 'error.message'] as $path) {
            $v = data_get($json, $path);
            if (is_string($v) && $v !== '') {
                $error = $v;
                break;
            }
        }

        return $this->result(false, 'failed', null, $http >= 200 && $http < 300 ? 'refused' : 'http_'.$http, $error);
    }
}

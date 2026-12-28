<?php

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Contracts\SmsSender;
use App\Support\DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Generic JSON-over-HTTPS SMS gateway adapter (most Qatar aggregators — e.g. Ooredoo/Vodafone resellers,
 * Unifonic, Twilio-compatible proxies — accept this shape). Endpoint, auth header and field names are
 * configured in config/services.php → sms.http, so switching provider needs no code change.
 * Its errors reach the customer (a sign-in code that could not be sent), so they carry the translated sentence, never the gateway's own words.
 */
class HttpSmsSender implements SmsSender
{
    public function send(string $phoneE164, string $message, string $category = 'transactional'): array
    {
        $cfg = config('services.sms.http');
        if (empty($cfg['url'])) {
            throw DomainException::make('sms_not_configured', 503);
        }
        $fields = $cfg['fields'];
        try {
            $response = Http::timeout(10)->retry(2, 500, throw: false)
                ->withHeaders([$cfg['auth_header'] => $cfg['auth_value']])
                ->post($cfg['url'], [
                    $fields['to'] => $phoneE164,
                    $fields['message'] => $message,
                    $fields['sender'] => config('services.sms.sender_id'),
                ]);
        } catch (ConnectionException) {
            // The gateway could not be reached (DNS, timeout): the same "could not send" as a refusal, not a server error.
            throw DomainException::make('sms_failed', 502, ['status' => 0]);
        }

        if (! $response->successful()) {
            throw DomainException::make('sms_failed', 502, ['status' => $response->status()]);
        }

        return ['status' => 'sent', 'provider_message_id' => (string) data_get($response->json(), $fields['message_id'] ?? 'id')];
    }

    public function name(): string
    {
        return 'http';
    }
}

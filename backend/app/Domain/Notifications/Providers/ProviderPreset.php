<?php

namespace App\Domain\Notifications\Providers;

/**
 * One SMS / WhatsApp provider: the fields the owner types (with a hint and a fake example), the request it sends, how to read the answer
 * and, where the provider offers it, how to ask for the delivery status. Pure: no network, no settings, so the exact request is testable.
 *
 * A request is ['method', 'url', 'headers', 'auth' => [user, password]|null, 'type' => form|json|query, 'body' => array].
 * A result is ['ok', 'status' (queued|sent|delivered|failed), 'id', 'code', 'error'].
 */
abstract class ProviderPreset
{
    abstract public function key(): string;

    /** @return list<string> */
    abstract public function channels(): array;

    abstract public function consoleUrl(): string;

    /**
     * @return list<array{key: string, secret: bool, required: bool, rule: string, example: string, channels: list<string>, options?: list<string>}> the label is
     *                                                                                                                                               lang messaging_providers.f.<provider>.<key>, its hint messaging_providers.h.<provider>.<key>;
     *                                                                                                                                               with options the page shows a choice (labels messaging_providers.o.<provider>.<key>.<option>)
     */
    abstract public function fields(): array;

    /**
     * @param  array<string, string>  $c  the saved fields
     * @return array{method: string, url: string, headers: array<string, string>, auth: array{0: string, 1: string}|null, type: string, body: array<string, mixed>}
     */
    abstract public function request(array $c, string $to, string $message, string $channel): array;

    /**
     * @param  array<string, mixed>  $json
     * @param  array<string, string>  $c
     * @return array{ok: bool, status: string, id: string|null, code: string|null, error: string|null}
     */
    abstract public function parse(int $http, array $json, array $c): array;

    /**
     * Can this provider send a sign-in code on WhatsApp with what was saved? The official WhatsApp APIs refuse free text to someone who has
     * not written to the business in the last 24 hours, so they need an approved Authentication template; a free-text gateway does not.
     *
     * @param  array<string, string>  $c
     */
    public function sendsCodes(array $c): bool
    {
        return true;
    }

    /**
     * The request for a sign-in code on WhatsApp, or null when this provider is not set up for codes. A free-text provider sends the ready
     * text; a template provider overrides this and passes the code as the template's variable. Like any request, it is never logged.
     *
     * @param  array<string, string>  $c
     * @return array{method: string, url: string, headers: array<string, string>, auth: array{0: string, 1: string}|null, type: string, body: array<string, mixed>}|null
     */
    public function otpRequest(array $c, string $to, string $code, string $locale, string $text): ?array
    {
        return $this->sendsCodes($c) ? $this->request($c, $to, $text, 'whatsapp') : null;
    }

    /**
     * Does this provider need an approved WhatsApp template for a message sent outside the customer's 24-hour window (an order update)? The
     * official APIs do (Meta, Twilio); a free-text gateway does not and sends the ready text instead.
     */
    public function usesTemplates(): bool
    {
        return false;
    }

    /** Is this a template name this provider can use? (Meta: a template name; Twilio: a Content SID.) */
    public function templateNameFits(string $name): bool
    {
        return true;
    }

    /**
     * The request for a WhatsApp order update (docs/api/WHATSAPP_UPDATES.md): the approved template with its variables in order where the
     * provider needs one, else the ready text. Like any request, it is never logged.
     *
     * @param  array<string, string>  $c
     * @param  array{name: string, language: string, params: list<string>}  $template
     * @return array{method: string, url: string, headers: array<string, string>, auth: array{0: string, 1: string}|null, type: string, body: array<string, mixed>}|null
     */
    public function templateRequest(array $c, string $to, array $template, string $text): ?array
    {
        return $text === '' ? null : $this->request($c, $to, $text, 'whatsapp');
    }

    /**
     * @param  array<string, string>  $c
     * @return array{method: string, url: string, headers: array<string, string>, auth: array{0: string, 1: string}|null, type: string, body: array<string, mixed>}|null
     */
    public function statusRequest(array $c, string $id): ?array
    {
        return null;
    }

    /** @param array<string, mixed> $json */
    public function parseStatus(int $http, array $json): ?string
    {
        return null;
    }

    protected function digits(string $e164): string
    {
        return ltrim($e164, '+');
    }

    /** @return array{ok: bool, status: string, id: string|null, code: string|null, error: string|null} */
    protected function result(bool $ok, string $status, ?string $id = null, ?string $code = null, ?string $error = null): array
    {
        return ['ok' => $ok, 'status' => $status, 'id' => $id, 'code' => $code, 'error' => $error];
    }
}

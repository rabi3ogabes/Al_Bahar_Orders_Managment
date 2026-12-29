<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Models\NotificationTemplate;

/** Resolves an AR/EN template for (event, channel, locale) and fills {{placeholders}}; falls back to lang files. */
class TemplateRenderer
{
    /** Events whose built-in words live in their feature's own lang file instead of notifications.php. */
    private const LANG = [
        'rating.request' => 'ratings.notifications.request', 'rating.reminder' => 'ratings.notifications.reminder', 'rating.apology' => 'ratings.notifications.apology',
        'stock.digest' => 'stock_alerts.notifications.digest',
    ];

    /** @return array{subject: string, body: string} */
    public function render(string $event, string $channel, string $locale, array $data): array
    {
        $tpl = NotificationTemplate::where('event', $event)->where('channel', $channel)->where('locale', $locale)->where('is_active', true)->first()
            ?? NotificationTemplate::where('event', $event)->where('channel', $channel)->where('locale', 'en')->where('is_active', true)->first();
        $key = self::LANG[$event] ?? 'notifications.'.$event;
        $subject = $tpl?->subject ?? trans($key.'.title', [], $locale);
        $body = $tpl?->body ?? trans($key.'.body', [], $locale);
        $fill = fn (string $s) => preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', fn ($m) => (string) ($data[$m[1]] ?? ''), $s);

        return ['subject' => $fill((string) $subject), 'body' => $fill((string) $body)];
    }
}

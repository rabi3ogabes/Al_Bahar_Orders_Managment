<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Marketing\Support\QuietHours;
use App\Domain\Notifications\Contracts\SmsSender;
use App\Domain\Notifications\Jobs\SendNotificationJob;
use App\Domain\Notifications\Models\MessageProviderEvent;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Models\NotificationPreference;
use App\Domain\Notifications\Models\WhatsAppUpdateConsent;
use App\Domain\Notifications\Models\WhatsAppUpdateSend;
use App\Domain\Notifications\Providers\MessagingGateway;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\Services\Settings;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Redactor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * WhatsApp order updates (docs/api/WHATSAPP_UPDATES.md). Off until the owner switches them on; while off, customers see nothing and nothing is sent.
 *
 *  - WHAT: a short list of order events (confirmed, out for delivery with the live tracking link, ready for pickup, delivered, delivery failed with
 *    new times to choose, payment link / Fawran reminder, refund). Each one is mapped in the dashboard to an approved template (Meta and Twilio
 *    refuse free text outside the customer's 24-hour window), in English and Arabic, with its variables in order.
 *  - WHO: only a customer who said yes ("Order updates on WhatsApp" in the account or at checkout), with the time and the place they said it. No
 *    means no, at any time.
 *  - HOW: as a channel of the normal notification pipeline (NotificationService). The notification controls still decide first (an event or its
 *    WhatsApp switched off there is never sent); one message per event per order (a unique row is the lock); queued with retries and backoff;
 *    updates that are not urgent wait for the end of the quiet hours (out for delivery and a failed delivery are urgent); an update that is no
 *    longer true when its turn comes (a payment reminder for an order that was paid) is dropped; SMS only when the admin chose it as a fallback.
 *  - LOGS: the notification log carries the delivery status (masked number, provider, message id), never the message text.
 */
class WhatsAppUpdates
{
    /**
     * The events, whether they are urgent (sent in the quiet hours too), and the variables a template can use, in the suggested order.
     *
     * @var array<string, array{urgent: bool, variables: list<string>}>
     */
    public const EVENTS = [
        'order.confirmed' => ['urgent' => false, 'variables' => ['name', 'order_number', 'total', 'order_link']],
        'order.out_for_delivery' => ['urgent' => true, 'variables' => ['name', 'order_number', 'tracking_link']],
        'order.ready_for_pickup' => ['urgent' => false, 'variables' => ['name', 'order_number', 'order_link']],
        'order.completed' => ['urgent' => false, 'variables' => ['name', 'order_number', 'order_link']],
        // A delivery that failed: the customer is offered new times (docs/guides/DELIVERY_FOLLOW_UPS.md).
        'delivery.slots_offered' => ['urgent' => true, 'variables' => ['name', 'order_number', 'until', 'order_link']],
        'payment.link' => ['urgent' => false, 'variables' => ['name', 'order_number', 'total', 'pay_link']],
        'payment.fawran_reminder' => ['urgent' => false, 'variables' => ['name', 'order_number', 'total', 'minutes_left', 'order_link']],
        'refund.processed' => ['urgent' => false, 'variables' => ['name', 'order_number', 'amount', 'order_link']],
    ];

    /** Where a customer said yes or no. */
    public const SOURCES = ['store_account', 'store_checkout', 'app_account', 'app_checkout'];

    public const READY = 'ready';

    public const PROVIDER_MISSING = 'provider_missing';

    public const TEMPLATE_MISSING = 'template_missing';

    public const SWITCHED_OFF = 'switched_off';

    public const RULES_OFF = 'rules_off';

    public const MAX_VARIABLES = 8;

    private const KEY = 'notifications.whatsapp_updates.';

    public function __construct(
        private readonly Settings $settings,
        private readonly MessagingGateway $gateway,
        private readonly NotificationRules $rules,
        private readonly TemplateRenderer $renderer,
    ) {}

    // ── Settings ──────────────────────────────────────────────────────────────────────────────────────────────────────

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::KEY.'enabled', false);
    }

    public function smsFallback(): bool
    {
        return (bool) $this->settings->get(self::KEY.'sms_fallback', false);
    }

    public function quietHours(): QuietHours
    {
        $read = function (string $k): ?string {
            $v = trim((string) $this->settings->get(self::KEY.$k, ''));

            return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1 ? $v : null;
        };

        return new QuietHours($read('quiet_start'), $read('quiet_end'));
    }

    /**
     * The mapping of one event, with its defaults filled in.
     *
     * @return array{on: bool, name: string, name_ar: string, language_en: string, language_ar: string, variables: list<string>}
     */
    public function template(string $event): array
    {
        $all = $this->settings->get(self::KEY.'templates', []);
        $raw = is_array($all) && is_array($all[$event] ?? null) ? $all[$event] : [];
        $allowed = self::EVENTS[$event]['variables'] ?? [];
        $vars = array_values(array_filter(is_array($raw['variables'] ?? null) ? $raw['variables'] : $allowed, fn ($v) => is_string($v) && in_array($v, $allowed, true)));

        return [
            'on' => (bool) ($raw['on'] ?? true),
            'name' => is_string($raw['name'] ?? null) ? $raw['name'] : '',
            'name_ar' => is_string($raw['name_ar'] ?? null) ? $raw['name_ar'] : '',
            'language_en' => is_string($raw['language_en'] ?? null) && $raw['language_en'] !== '' ? $raw['language_en'] : 'en',
            'language_ar' => is_string($raw['language_ar'] ?? null) && $raw['language_ar'] !== '' ? $raw['language_ar'] : 'ar',
            'variables' => array_values(array_unique($vars)),
        ];
    }

    /**
     * Saves one event's mapping. The name is the approved template's name (Meta) or its Content SID (Twilio); the Arabic name only when the
     * Arabic template is a different one; the variables are some of the event's own, in the order the template's {{1}}, {{2}}… expect them.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveTemplate(string $event, array $data, User $by): void
    {
        if (! isset(self::EVENTS[$event])) {
            throw DomainException::make('not_found', 404);
        }
        $errors = [];
        $name = trim((string) ($data['name'] ?? ''));
        $nameAr = trim((string) ($data['name_ar'] ?? ''));
        foreach (['name' => $name, 'name_ar' => $nameAr] as $field => $value) {
            if ($value !== '' && preg_match('/^[A-Za-z0-9_]{1,512}$/', $value) !== 1) {
                $errors[$field] = [__('whatsapp_updates_admin.err_name')];
            }
        }
        $langs = [];
        foreach (['language_en' => 'en', 'language_ar' => 'ar'] as $field => $default) {
            $value = trim((string) ($data[$field] ?? '')) ?: $default;
            if (preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $value) !== 1) {
                $errors[$field] = [__('whatsapp_updates_admin.err_language')];
            }
            $langs[$field] = $value;
        }
        $vars = is_array($data['variables'] ?? null) ? array_values(array_map('strval', $data['variables'])) : [];
        $allowed = self::EVENTS[$event]['variables'];
        if (array_diff($vars, $allowed) !== [] || count($vars) !== count(array_unique($vars)) || count($vars) > self::MAX_VARIABLES) {
            $errors['variables'] = [__('whatsapp_updates_admin.err_variables')];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $all = $this->settings->get(self::KEY.'templates', []);
        $all = is_array($all) ? $all : [];
        $all[$event] = ['on' => (bool) ($data['on'] ?? true), 'name' => $name, 'name_ar' => $nameAr] + $langs + ['variables' => $vars];
        $this->settings->set(self::KEY.'templates', $all);
        app(AuditLogger::class)->log('whatsapp_updates.template_saved', 'Setting', [], ['event' => $event, 'on' => $all[$event]['on'], 'template' => $name !== ''], actor: $by);
    }

    public function setEnabled(bool $on, User $by): void
    {
        $this->settings->set(self::KEY.'enabled', $on);
        app(AuditLogger::class)->log($on ? 'whatsapp_updates.switched_on' : 'whatsapp_updates.switched_off', 'Setting', [], ['enabled' => $on], actor: $by);
    }

    public function setSmsFallback(bool $on, User $by): void
    {
        $this->settings->set(self::KEY.'sms_fallback', $on);
        app(AuditLogger::class)->log('whatsapp_updates.sms_fallback_changed', 'Setting', [], ['sms_fallback' => $on], actor: $by);
    }

    /** Both times empty switches the quiet hours off; otherwise both are HH:MM, Qatar time. */
    public function setQuietHours(?string $from, ?string $to, User $by): void
    {
        $from = trim((string) $from);
        $to = trim((string) $to);
        $ok = fn (string $t) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) === 1;
        if (($from === '') !== ($to === '') || ($from !== '' && (! $ok($from) || ! $ok($to) || $from === $to))) {
            throw ValidationException::withMessages(['quiet' => [__('whatsapp_updates_admin.err_quiet')]]);
        }
        $this->settings->set(self::KEY.'quiet_start', $from);
        $this->settings->set(self::KEY.'quiet_end', $to);
        app(AuditLogger::class)->log('whatsapp_updates.quiet_hours_changed', 'Setting', [], ['from' => $from, 'to' => $to], actor: $by);
    }

    // ── Readiness ─────────────────────────────────────────────────────────────────────────────────────────────────────

    /** The provider order updates go through (meta, twilio, whatsapp_gateway…), or null when WhatsApp is not connected. */
    public function provider(): ?string
    {
        return ($this->gateway->whatsappForUpdates() ?? [null])[0]?->key();
    }

    /** Does the connected provider need approved templates (Meta, Twilio) or does it send the ready text (a gateway)? */
    public function needsTemplates(): bool
    {
        return ($this->gateway->whatsappForUpdates() ?? [null])[0]?->usesTemplates() ?? true;
    }

    /**
     * Where one event stands: ready, provider_missing (WhatsApp is not connected), template_missing (no approved template mapped, or one the
     * provider cannot use), switched_off (on this page) or rules_off (the notification or its WhatsApp is off in Notification controls).
     */
    public function status(string $event): string
    {
        if (! isset(self::EVENTS[$event])) {
            return self::SWITCHED_OFF;
        }
        $provider = $this->gateway->whatsappForUpdates();
        if ($provider === null) {
            return self::PROVIDER_MISSING;
        }
        [$preset] = $provider;
        $t = $this->template($event);
        if ($preset->usesTemplates() && ($t['name'] === '' || ! $preset->templateNameFits($t['name']) || ($t['name_ar'] !== '' && ! $preset->templateNameFits($t['name_ar'])))) {
            return self::TEMPLATE_MISSING;
        }
        if (! $t['on']) {
            return self::SWITCHED_OFF;
        }
        if (! $this->rules->enabled($event) || ! $this->rules->allows($event, 'whatsapp')) {
            return self::RULES_OFF;
        }

        return self::READY;
    }

    /** Customers see the switch and the checkout offer only while the owner has it on AND WhatsApp is connected. */
    public function available(): bool
    {
        return $this->enabled() && $this->gateway->whatsappForUpdates() !== null;
    }

    /** Does the pipeline send this event's WhatsApp as an order update (template, opt-in) instead of free text? */
    public function handles(string $event): bool
    {
        return isset(self::EVENTS[$event]) && $this->enabled();
    }

    // ── The customer's consent ────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Did the customer say yes, and not switch WhatsApp order messages off since in the older notification matrix
     * (me/notification-preferences, WhatsApp × order updates)? Either "no" wins.
     */
    public function optedIn(User $user): bool
    {
        return (bool) WhatsAppUpdateConsent::query()->whereKey($user->id)->value('opted_in')
            && NotificationPreference::query()->where('user_id', $user->id)->where('channel', 'whatsapp')->where('category', 'transactional')->value('is_enabled') !== false;
    }

    /**
     * What the account page and checkout need: whether to show anything at all, the customer's answer, and the number messages go to.
     *
     * @return array{available: bool, opted_in: bool, opted_in_at: string|null, source: string|null, phone: string|null, needs_phone: bool}
     */
    public function summary(User $user): array
    {
        $c = WhatsAppUpdateConsent::query()->find($user->id);
        $in = $c !== null && $this->optedIn($user);

        return ['available' => $this->available(), 'opted_in' => $in, 'opted_in_at' => $in ? BusinessTime::iso($c?->opted_in_at) : null,
            'source' => $c?->source, 'phone' => Phone::mask($user->phone), 'needs_phone' => ! $user->phone];
    }

    /**
     * The customer says yes or no. Yes needs the feature on (and WhatsApp connected) and a phone number on the account; no is always accepted,
     * also while the feature is off. Saying the same thing twice changes nothing (the first time stays). Every change is audited.
     */
    public function setConsent(User $user, bool $on, string $source): WhatsAppUpdateConsent
    {
        if (! in_array($source, self::SOURCES, true)) {
            throw ValidationException::withMessages(['source' => [__('validation.in', ['attribute' => 'source'])]]);
        }
        if ($on && ! $this->available()) {
            throw new DomainException('whatsapp_updates_unavailable', __('errors.whatsapp_updates_unavailable'), 422);
        }
        if ($on && ! $user->phone) {
            throw new DomainException('whatsapp_updates_no_phone', __('errors.whatsapp_updates_no_phone'), 422);
        }

        return DB::transaction(function () use ($user, $on, $source) {
            $c = WhatsAppUpdateConsent::query()->lockForUpdate()->find($user->id);
            if ($c !== null && $c->opted_in === $on && $this->optedIn($user) === $on) {
                return $c; // the same answer again: the first time stays
            }
            $c ??= new WhatsAppUpdateConsent(['user_id' => $user->id]);
            $c->fill(['opted_in' => $on, 'source' => $source] + ($on ? ['opted_in_at' => now()] : ['opted_out_at' => now()]))->save();
            // The older notification matrix has a WhatsApp switch for order messages: it follows this answer, so the two never disagree.
            NotificationPreference::query()->updateOrCreate(['user_id' => $user->id, 'channel' => 'whatsapp', 'category' => 'transactional'], ['is_enabled' => $on]);
            app(AuditLogger::class)->log($on ? 'whatsapp_updates.opted_in' : 'whatsapp_updates.opted_out', $user, [], ['opted_in' => $on], ['source' => $source], actor: $user);

            return $c;
        });
    }

    // ── Sending ───────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Queues the WhatsApp update of one event for one customer, once per order. Called by NotificationService after the notification controls and
     * the customer's preferences said yes. Returns whether it was queued (false: not ready, no consent, no order, or already sent for this order).
     *
     * @param  array<string, mixed>  $data  the event's placeholders; `reference` is the order id
     */
    public function queue(User $user, string $event, array $data, string $locale, bool $smsAlreadySent): bool
    {
        if (! $this->handles($event) || ! $user->phone || ! $this->optedIn($user) || $this->status($event) !== self::READY) {
            return false;
        }
        $reference = $data['reference'] ?? null;
        $order = is_string($reference) && Str::isUuid($reference) ? Order::query()->find($reference) : null;
        if ($order === null || $order->user_id !== $user->id) {
            return false;
        }
        $now = CarbonImmutable::now();
        $quiet = $this->quietHours();
        $after = ! self::EVENTS[$event]['urgent'] && $quiet->contains($now) ? $quiet->endAfter($now) : null;
        $id = (string) Str::uuid();
        // The lock: one row per order and event. A repeated event, a second worker or a replay finds it and sends nothing.
        $inserted = DB::table('whatsapp_update_sends')->insertOrIgnore(['id' => $id, 'order_id' => $order->id, 'user_id' => $user->id, 'event' => $event,
            'status' => 'queued', 'send_after' => $after, 'created_at' => $now, 'updated_at' => $now]);
        if ($inserted === 0) {
            return false;
        }
        $log = NotificationLog::create(['user_id' => $user->id, 'event' => $event, 'channel' => 'whatsapp', 'status' => 'queued']);
        WhatsAppUpdateSend::query()->whereKey($id)->update(['notification_log_id' => $log->id]);

        $lang = $locale === 'ar' ? 'ar' : 'en';
        $text = $this->renderer->render($event, 'whatsapp', $lang, $data);
        $sms = $this->renderer->render($event, 'sms', $lang, $data);
        $update = ['send_id' => $id, 'locale' => $lang, 'params' => $this->params($event, $order, $data, $lang), 'sms' => $sms['body'], 'sms_sent' => $smsAlreadySent];
        DB::afterCommit(fn () => SendNotificationJob::dispatch($log->id, $text['subject'], $text['body'], $data['deep_link'] ?? null, null, null, $update)->delay($after));

        return true;
    }

    /**
     * Sends one queued update (from SendNotificationJob). A refusal from the provider is final (the SMS fallback goes out when chosen); no answer
     * or a provider error is retried by the queue with backoff, and on the last try it counts as failed too.
     *
     * @param  array<string, mixed>  $update
     * @return array{0: string, 1: string|null, 2: string|null, 3: array<string, mixed>, 4: string}
     */
    public function deliver(NotificationLog $log, ?User $user, array $update, string $text, bool $lastTry): array
    {
        $send = WhatsAppUpdateSend::query()->find($update['send_id'] ?? null);
        $provider = $this->provider() ?? 'whatsapp';
        $skip = function (string $reason) use ($send, $provider): array {
            $send?->update(['status' => 'skipped', 'reason' => $reason]);

            return ['skipped', null, null, ['reason' => $reason], $provider];
        };
        if ($send === null) {
            return $skip('unknown');
        }
        if (! $user?->phone) {
            return $skip('no_phone');
        }
        if (! $this->enabled()) {
            return $skip('feature_off');
        }
        if (! $this->optedIn($user)) {
            return $skip('opted_out'); // the customer said no while it waited (quiet hours, a retry)
        }
        $status = $this->status($log->event);
        if ($status !== self::READY) {
            return $skip($status);
        }
        if (! $this->stillTrue($log->event, Order::query()->find($send->order_id))) {
            return $skip('outdated');
        }
        $t = $this->template($log->event);
        $ar = ($update['locale'] ?? 'en') === 'ar';
        $template = ['name' => $ar && $t['name_ar'] !== '' ? $t['name_ar'] : $t['name'], 'language' => $ar ? $t['language_ar'] : $t['language_en'],
            'params' => array_values(array_map('strval', (array) ($update['params'] ?? [])))];
        $r = $this->gateway->sendTemplate($user->phone, $template, $text);
        $masked = Phone::mask($user->phone);
        if ($r !== null && $r['ok']) {
            $send->update(['status' => 'sent', 'reason' => null]);

            return [$r['status'] === 'delivered' ? 'delivered' : 'sent', $masked, $r['id'], ['status' => $r['status']], $r['provider']];
        }
        $transient = $r !== null && (($r['code'] ?? null) === 'connection' || (int) ($r['http'] ?? 0) >= 500);
        if ($transient && ! $lastTry) {
            throw new RuntimeException('WhatsApp provider did not answer ('.($r['code'] ?? 'error').')'); // the queue tries again later
        }
        $r ??= ['ok' => false, 'status' => 'failed', 'id' => null, 'code' => 'not_configured', 'error' => null, 'http' => null, 'provider' => $provider];
        // Kept for Settings > Messaging providers ("why did my message not arrive?"): the provider's code and reason, a masked number, no text.
        $this->gateway->record('whatsapp', $r['provider'], 'message', $user->phone, $r);
        $fallback = $this->smsFallbackFor($log, $user, $update);
        $send->update(['status' => $fallback ? 'sms_fallback' : 'failed', 'reason' => substr((string) ($r['code'] ?? 'failed'), 0, 48)]);

        return ['failed', $masked, null, ['code' => $r['code'], 'error' => $r['error'], 'http' => $r['http'], 'sms_fallback' => $fallback], $r['provider']];
    }

    /**
     * "Send a test to my number": the event's template with sample values, in the chosen language, exactly as a customer would get it. The
     * feature may still be off (that is when the owner tests); WhatsApp and the template must be set up. Five tests per ten minutes per person.
     */
    public function sendTest(string $event, string $toE164, string $locale, User $by): MessageProviderEvent
    {
        if (! isset(self::EVENTS[$event])) {
            throw DomainException::make('not_found', 404);
        }
        $key = 'whatsapp-updates-test:'.$by->getKey();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw DomainException::make('too_many_requests', 429, ['seconds' => RateLimiter::availableIn($key)]);
        }
        $status = $this->status($event);
        if (in_array($status, [self::PROVIDER_MISSING, self::TEMPLATE_MISSING], true)) {
            throw new DomainException('whatsapp_updates_'.$status, __('whatsapp_updates_admin.status.'.$status), 422);
        }
        RateLimiter::hit($key, 600);
        $lang = $locale === 'ar' ? 'ar' : 'en';
        $t = $this->template($event);
        $sample = $this->sample($by, $lang);
        $params = array_map(fn (string $v) => (string) ($sample[$v] ?? ''), $t['variables']);
        $text = $this->renderer->render($event, 'whatsapp', $lang, $sample + ['link' => $sample['pay_link']])['body'];
        $template = ['name' => $lang === 'ar' && $t['name_ar'] !== '' ? $t['name_ar'] : $t['name'], 'language' => $lang === 'ar' ? $t['language_ar'] : $t['language_en'], 'params' => $params];
        $r = $this->gateway->sendTemplate($toE164, $template, $text)
            ?? ['ok' => false, 'status' => 'failed', 'id' => null, 'code' => 'not_configured', 'error' => null, 'http' => null, 'provider' => $this->provider() ?? 'whatsapp'];
        $row = $this->gateway->record('whatsapp', $r['provider'], 'test', $toE164, $r, $by->getKey());
        app(AuditLogger::class)->log('whatsapp_updates.test_sent', $row, [], ['event' => $event, 'locale' => $lang, 'status' => $row->status], actor: $by);

        return $row;
    }

    /** @return array<string, int> event => updates that went out in the last 30 days */
    public function sentCounts(): array
    {
        return NotificationLog::query()->where('channel', 'whatsapp')->whereIn('event', array_keys(self::EVENTS))->where('created_at', '>=', now()->subDays(30))
            ->whereIn('status', ['sent', 'delivered'])->selectRaw('event, count(*) as n')->groupBy('event')->pluck('n', 'event')->map(fn (mixed $n) => (int) $n)->all();
    }

    // ── Internals ─────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * The template's variables, in the order the dashboard set, in the customer's language.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function params(string $event, Order $order, array $data, string $locale): array
    {
        $site = rtrim((string) (config('platform.storefront_url') ?: config('app.url')), '/');
        $orderLink = $site.'/orders/'.$order->id;
        $values = [
            'name' => Str::before(trim((string) ($order->customer_name ?: ($data['name'] ?? ''))), ' '),
            'order_number' => (string) $order->number,
            'total' => Money::of($order->grand_total)->format($locale),
            'amount' => (string) ($data['amount'] ?? ''),
            'order_link' => $orderLink,
            'tracking_link' => $orderLink.'?track=1',
            'pay_link' => (string) ($data['link'] ?? $orderLink),
            'until' => (string) ($data['by_locale'][$locale]['until'] ?? $data['until'] ?? ''),
            'minutes_left' => (string) ($data['minutes_left'] ?? ''),
        ];

        return array_map(fn (string $v) => $values[$v] !== '' ? $values[$v] : '-', $this->template($event)['variables']);
    }

    /** @return array<string, string> made-up values for a test message */
    private function sample(User $by, string $locale): array
    {
        $site = rtrim((string) (config('platform.storefront_url') ?: config('app.url')), '/');
        $total = Money::of('125.50')->format($locale);

        return ['name' => Str::before(trim((string) $by->name), ' ') ?: 'Al Bahar', 'order_number' => '100234', 'total' => $total, 'amount' => $total,
            'order_link' => $site.'/account/orders', 'tracking_link' => $site.'/account/orders', 'pay_link' => $site.'/account/orders',
            'until' => (string) BusinessTime::local(now()->addDay())?->locale($locale)->translatedFormat('D j M, H:i'), 'minutes_left' => '10'];
    }

    /** An update that waited (quiet hours, retries) is only sent if it is still true. */
    private function stillTrue(string $event, ?Order $order): bool
    {
        if ($order === null) {
            return false;
        }

        return match ($event) {
            'payment.link', 'payment.fawran_reminder' => $order->status === OrderStatus::PendingPayment && ! $order->payment_status->isSettled(),
            'order.confirmed', 'order.ready_for_pickup', 'order.out_for_delivery' => ! in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned], true),
            default => true,
        };
    }

    /**
     * The SMS fallback, when the admin chose it: the same update by SMS, unless an SMS of it already went out, the notification controls switched
     * its SMS off, or the customer switched SMS off. Logged like any SMS, with the WhatsApp log it stands in for.
     *
     * @param  array<string, mixed>  $update
     */
    private function smsFallbackFor(NotificationLog $log, User $user, array $update): bool
    {
        $text = (string) ($update['sms'] ?? '');
        if (! $this->smsFallback() || ($update['sms_sent'] ?? false) || $text === '' || ! $this->rules->allows($log->event, 'sms')
            || ! app(NotificationService::class)->allowed($user, 'sms', NotificationCatalog::category($log->event), $log->event)) {
            return false;
        }
        $sms = app(SmsSender::class);
        $row = NotificationLog::create(['user_id' => $user->id, 'event' => $log->event, 'channel' => 'sms', 'status' => 'queued', 'response' => ['fallback_for' => $log->id]]);
        try {
            $r = $sms->send((string) $user->phone, $text, 'transactional');
        } catch (Throwable $e) {
            $row->update(['status' => 'failed', 'recipient' => Phone::mask($user->phone), 'provider' => $sms->name(), 'error' => substr($e->getMessage(), 0, 490)]);

            return false;
        }
        $status = ($r['status'] ?? 'failed') === 'sent' ? 'sent' : (string) ($r['status'] ?? 'failed');
        $row->update(['status' => $status, 'recipient' => Phone::mask($user->phone), 'provider' => $sms->name(), 'provider_message_id' => $r['provider_message_id'] ?? null,
            'response' => Redactor::redact($r + ['fallback_for' => $log->id]), 'sent_at' => in_array($status, ['sent', 'delivered'], true) ? now() : null]);

        return in_array($status, ['sent', 'delivered', 'queued'], true);
    }
}

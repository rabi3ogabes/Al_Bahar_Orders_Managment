<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Notifications\Contracts\SmsSender;
use App\Domain\Notifications\Jobs\SendNotificationJob;
use App\Domain\Notifications\Models\MessageProviderEvent;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Models\NotificationPreference;
use App\Domain\Notifications\Models\WhatsAppUpdateConsent;
use App\Domain\Notifications\Models\WhatsAppUpdateSend;
use App\Domain\Notifications\Providers\MessagingProviders;
use App\Domain\Notifications\Services\NotificationRules;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Notifications\Services\WhatsAppUpdates;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Content\WhatsAppUpdatesPage;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

require_once __DIR__.'/../Commerce/LiveOrderHelpers.php';
require_once __DIR__.'/../Fawran/FawranSupport.php';

/*
 * WhatsApp order updates (docs/api/WHATSAPP_UPDATES.md): off by default, the customer's own yes or no, an approved template per event, sent
 * through the normal notification pipeline once per order, quiet hours for what is not urgent, an SMS fallback only when chosen.
 * Meta and Twilio are faked at the HTTP edge; keys are built at run time so secret scanners never see a real-looking one.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Cache::flush();
    config(['services.sms.driver' => 'null', 'services.whatsapp.phone_number_id' => null, 'services.whatsapp.access_token' => null]);
    $this->wa = app(WhatsAppUpdates::class);
    $this->admin = staffWithRole('super_admin');
});

function wuMetaToken(): string
{
    return 'wu-meta-'.str_repeat('abcdef0123', 3);
}

function wuContentSid(): string
{
    return 'HX'.str_repeat('fedcba9876543210', 2);
}

/** Connects WhatsApp the way the dashboard does (sealed key), Meta by default. */
function wuConnect(string $provider = 'meta'): void
{
    $s = app(Settings::class);
    $fields = $provider === 'twilio'
        ? ['account_sid' => 'AC'.str_repeat('0123456789abcdef', 2), 'auth_token' => 'wu-twilio-'.str_repeat('9', 20), 'sms_from' => '+15005550006', 'whatsapp_from' => '+14155238886']
        : ['phone_number_id' => '106540352242922', 'access_token' => wuMetaToken()];
    foreach ($fields as $k => $v) {
        $s->set(MessagingProviders::settingKey($provider, $k), $v, secret: in_array($k, ['access_token', 'auth_token'], true));
    }
    $s->set(MessagingProviders::WHATSAPP, $provider);
    app(MessagingProviders::class)->touch();
}

/** Feature on, Meta connected, every event mapped to a template named after it. */
function wuReady(array $vars = ['name', 'order_number']): void
{
    wuConnect();
    $wa = app(WhatsAppUpdates::class);
    $by = User::where('type', 'staff')->firstOrFail();
    foreach (array_keys(WhatsAppUpdates::EVENTS) as $event) {
        $allowed = array_values(array_intersect($vars, WhatsAppUpdates::EVENTS[$event]['variables']));
        $wa->saveTemplate($event, ['name' => str_replace('.', '_', $event), 'variables' => $allowed], $by);
    }
    $wa->setEnabled(true, $by);
}

function wuMetaOk(): void
{
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.'.random_int(1000, 9999)]]], 200)]);
}

/** @return list<array<string, mixed>> the WhatsApp requests Meta received */
function wuSent(): array
{
    return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com'))->map(fn (Request $r) => $r->data())->values()->all();
}

/** The world's customer with an order of theirs, opted in to WhatsApp updates. */
function wuCustomer(bool $optIn = true): object
{
    $w = commerceWorld();
    $w->customer->forceFill(['name' => 'Noor Al-Kuwari', 'locale' => 'ar'])->save();
    $w->order = lopPlace($w);
    if ($optIn) {
        app(WhatsAppUpdates::class)->setConsent($w->customer, true, 'store_checkout');
    }

    return $w;
}

function wuNotify(object $w, string $event, array $extra = []): array
{
    return app(NotificationService::class)->notify($w->customer->fresh(), $event, $extra + ['order_number' => $w->order->number, 'name' => 'Noor',
        'total' => '250.00', 'deep_link' => 'albahar://orders/'.$w->order->id, 'reference' => $w->order->id]);
}

// ─── Off by default ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('is off by default: nothing for customers, opt-in refused, opt-out always accepted', function () {
    expect(config('platform.notifications.whatsapp_updates.enabled'))->toBeFalse()
        ->and(config('platform.notifications.whatsapp_updates.sms_fallback'))->toBeFalse()
        ->and($this->wa->enabled())->toBeFalse()->and($this->wa->available())->toBeFalse();
    $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.whatsapp_updates_enabled', false);

    actingAsCustomer();
    $this->getJson('/api/v1/me/whatsapp-updates')->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.opted_in', false);
    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => true, 'source' => 'store_account'])->assertStatus(422)->assertJsonPath('code', 'whatsapp_updates_unavailable');
    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => false, 'source' => 'store_account'])->assertOk()->assertJsonPath('data.opted_in', false);
});

it('shows the option only once the owner switched it on AND WhatsApp is connected', function () {
    $this->wa->setEnabled(true, $this->admin);
    expect($this->wa->available())->toBeFalse(); // on, but no provider: customers still see nothing
    $this->getJson('/api/v1/app-config')->assertJsonPath('data.whatsapp_updates_enabled', false);

    wuConnect();
    Cache::flush();
    expect($this->wa->available())->toBeTrue();
    $this->getJson('/api/v1/app-config')->assertJsonPath('data.whatsapp_updates_enabled', true);
});

it('sends nothing on WhatsApp while switched off, even to a customer who opted in before', function () {
    wuReady();
    $w = wuCustomer();
    $this->wa->setEnabled(false, $this->admin);
    Http::fake();

    $channels = wuNotify($w, 'order.confirmed');
    expect($channels)->not->toContain('whatsapp')->and(WhatsAppUpdateSend::count())->toBe(0)
        ->and(NotificationLog::where('channel', 'whatsapp')->count())->toBe(0)->and(wuSent())->toBe([]);
});

// ─── The customer's consent ───────────────────────────────────────────────────────────────────────────────────────────────────────

it('stores the yes with its time and place, audits it, and keeps the first time when said again', function () {
    wuReady();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Qatar'));
    $c = actingAsCustomer();

    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => true, 'source' => 'store_checkout'])->assertOk()
        ->assertJsonPath('data.available', true)->assertJsonPath('data.opted_in', true)->assertJsonPath('data.source', 'store_checkout')
        ->assertJsonPath('data.needs_phone', false);
    $row = WhatsAppUpdateConsent::findOrFail($c->id);
    expect($row->opted_in)->toBeTrue()->and($row->opted_in_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and(AuditLog::where('action', 'whatsapp_updates.opted_in')->where('auditable_id', $c->id)->count())->toBe(1)
        ->and(NotificationPreference::where('user_id', $c->id)->where('channel', 'whatsapp')->where('category', 'transactional')->value('is_enabled'))->toBeTrue();

    $this->travel(2)->hours();
    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => true, 'source' => 'app_account'])->assertOk()->assertJsonPath('data.source', 'store_checkout');
    expect(WhatsAppUpdateConsent::findOrFail($c->id)->opted_in_at->equalTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Qatar')))->toBeTrue()
        ->and(AuditLog::where('action', 'whatsapp_updates.opted_in')->count())->toBe(1);
});

it('lets the customer say no at any time, with its time and place, also while the feature is off', function () {
    wuReady();
    $c = actingAsCustomer();
    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => true, 'source' => 'app_checkout'])->assertOk();
    $this->wa->setEnabled(false, $this->admin);

    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => false, 'source' => 'app_account'])->assertOk()->assertJsonPath('data.opted_in', false);
    $row = WhatsAppUpdateConsent::findOrFail($c->id);
    expect($row->opted_in)->toBeFalse()->and($row->opted_out_at)->not->toBeNull()->and($row->source)->toBe('app_account')
        ->and(AuditLog::where('action', 'whatsapp_updates.opted_out')->count())->toBe(1)
        ->and(NotificationPreference::where('user_id', $c->id)->where('channel', 'whatsapp')->value('is_enabled'))->toBeFalse();
});

it('asks for a mobile number first and checks the source', function () {
    wuReady();
    actingAsCustomer(User::factory()->create(['phone' => null]));
    $this->getJson('/api/v1/me/whatsapp-updates')->assertJsonPath('data.needs_phone', true)->assertJsonPath('data.phone', null);
    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => true, 'source' => 'store_account'])->assertStatus(422)->assertJsonPath('code', 'whatsapp_updates_no_phone');
    $this->putJson('/api/v1/me/whatsapp-updates', ['opted_in' => true, 'source' => 'sms'])->assertStatus(422);
    $this->putJson('/api/v1/me/whatsapp-updates', ['source' => 'store_account'])->assertStatus(422);
});

it('needs a signed-in customer', function () {
    $this->getJson('/api/v1/me/whatsapp-updates')->assertUnauthorized();
    Sanctum::actingAs($this->admin, ['staff']);
    $this->getJson('/api/v1/me/whatsapp-updates')->assertForbidden();
});

it('treats WhatsApp switched off in the older notification matrix as a no', function () {
    wuReady();
    wuMetaOk();
    $w = wuCustomer();
    NotificationPreference::where('user_id', $w->customer->id)->where('channel', 'whatsapp')->update(['is_enabled' => false]);

    expect($this->wa->optedIn($w->customer))->toBeFalse();
    $this->getJson('/api/v1/me/whatsapp-updates')->assertJsonPath('data.opted_in', false);
    expect(wuNotify($w, 'order.confirmed'))->not->toContain('whatsapp')->and(wuSent())->toBe([]);
});

// ─── Templates and readiness ──────────────────────────────────────────────────────────────────────────────────────────────────────

it('says per event what is missing: the provider, then the template, then the switches', function () {
    expect($this->wa->status('order.confirmed'))->toBe(WhatsAppUpdates::PROVIDER_MISSING);
    wuConnect();
    expect($this->wa->status('order.confirmed'))->toBe(WhatsAppUpdates::TEMPLATE_MISSING);

    $this->wa->saveTemplate('order.confirmed', ['name' => 'order_confirmed', 'variables' => ['name', 'order_number', 'total']], $this->admin);
    expect($this->wa->status('order.confirmed'))->toBe(WhatsAppUpdates::READY)
        ->and($this->wa->template('order.confirmed'))->toMatchArray(['on' => true, 'name' => 'order_confirmed', 'language_en' => 'en', 'language_ar' => 'ar',
            'variables' => ['name', 'order_number', 'total']]);

    $this->wa->saveTemplate('order.confirmed', ['on' => false, 'name' => 'order_confirmed'], $this->admin);
    expect($this->wa->status('order.confirmed'))->toBe(WhatsAppUpdates::SWITCHED_OFF);

    $this->wa->saveTemplate('order.confirmed', ['on' => true, 'name' => 'order_confirmed'], $this->admin);
    app(NotificationRules::class)->set('order.confirmed', false, [], $this->admin); // the notification itself is off in Notification controls
    expect($this->wa->status('order.confirmed'))->toBe(WhatsAppUpdates::RULES_OFF);
    expect(AuditLog::where('action', 'whatsapp_updates.template_saved')->count())->toBe(3);
});

it('needs a Content SID on Twilio and nothing on a free-text gateway', function () {
    wuConnect('twilio');
    $this->wa->saveTemplate('order.completed', ['name' => 'order_delivered'], $this->admin);
    expect($this->wa->status('order.completed'))->toBe(WhatsAppUpdates::TEMPLATE_MISSING); // a Meta-style name is no Content SID
    $this->wa->saveTemplate('order.completed', ['name' => wuContentSid()], $this->admin);
    expect($this->wa->status('order.completed'))->toBe(WhatsAppUpdates::READY)->and($this->wa->needsTemplates())->toBeTrue();
});

it('refuses names, languages and variables that cannot work, in the admin\'s words', function (array $data, string $field) {
    try {
        $this->wa->saveTemplate('order.confirmed', $data, $this->admin);
        $this->fail('saved');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toBe([$field]);
    }
})->with([
    'spaces in the name' => [['name' => 'order confirmed'], 'name'],
    'a bad Arabic name' => [['name' => 'ok', 'name_ar' => 'طلب'], 'name_ar'],
    'a language that is no code' => [['name' => 'ok', 'language_ar' => 'Arabic'], 'language_ar'],
    'a variable of another event' => [['name' => 'ok', 'variables' => ['amount']], 'variables'],
    'a variable twice' => [['name' => 'ok', 'variables' => ['name', 'name']], 'variables'],
]);

// ─── The pipeline ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('sends the approved template with its variables in order, in the customer\'s language, and logs the status without the text', function () {
    wuReady(['order_number', 'name', 'total']);
    wuMetaOk();
    $w = wuCustomer();

    expect(wuNotify($w, 'order.confirmed'))->toContain('whatsapp');
    $sent = wuSent();
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['type'])->toBe('template')->and($sent[0]['to'])->toBe(ltrim($w->customer->phone, '+'))
        ->and($sent[0]['template']['name'])->toBe('order_confirmed')->and($sent[0]['template']['language']['code'])->toBe('ar')
        ->and(array_column($sent[0]['template']['components'][0]['parameters'], 'text'))->toBe([(string) $w->order->number, 'Noor', Money::of($w->order->grand_total)->format('ar')]);

    $log = NotificationLog::where('channel', 'whatsapp')->sole();
    expect($log->status)->toBe('sent')->and($log->event)->toBe('order.confirmed')->and($log->provider)->toBe('meta')
        ->and($log->recipient)->not->toBe($w->customer->phone)->and($log->provider_message_id)->toStartWith('wamid.')
        ->and(json_encode($log->response))->not->toContain('Noor')->not->toContain((string) $w->order->number);
    expect(WhatsAppUpdateSend::sole())->status->toBe('sent')->order_id->toBe($w->order->id)->notification_log_id->toBe($log->id);
});

it('sends each update once per order, however often the event fires', function () {
    wuReady();
    wuMetaOk();
    $w = wuCustomer();

    wuNotify($w, 'order.out_for_delivery');
    wuNotify($w, 'order.out_for_delivery');
    expect(wuSent())->toHaveCount(1)->and(WhatsAppUpdateSend::count())->toBe(1);

    wuNotify($w, 'order.completed'); // another event of the same order is its own update
    expect(wuSent())->toHaveCount(2)->and(WhatsAppUpdateSend::count())->toBe(2);
});

it('sends nothing to a customer who did not opt in, nor for someone else\'s order, nor for an event that is not an update', function () {
    wuReady();
    wuMetaOk();
    $w = wuCustomer(optIn: false);
    wuNotify($w, 'order.confirmed');

    $other = User::factory()->create();
    $this->wa->setConsent($other, true, 'app_account');
    app(NotificationService::class)->notify($other, 'order.confirmed', ['order_number' => $w->order->number, 'reference' => $w->order->id]);

    $this->wa->setConsent($w->customer, true, 'app_account');
    wuNotify($w, 'order.processing');

    expect(wuSent())->toBe([])->and(WhatsAppUpdateSend::count())->toBe(0);
});

it('holds updates that are not urgent until the quiet hours end, and sends out-for-delivery at once', function () {
    wuReady();
    $w = wuCustomer();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 23:30:00', 'Asia/Qatar'));
    Queue::fake();

    wuNotify($w, 'order.confirmed');
    wuNotify($w, 'order.out_for_delivery');
    $jobs = collect(Queue::pushed(SendNotificationJob::class))->filter(fn (SendNotificationJob $j) => $j->update !== null)->values();
    expect($jobs)->toHaveCount(2);
    $confirmed = $jobs->first(fn ($j) => NotificationLog::find($j->logId)->event === 'order.confirmed');
    $out = $jobs->first(fn ($j) => NotificationLog::find($j->logId)->event === 'order.out_for_delivery');
    expect(CarbonImmutable::instance($confirmed->delay)->setTimezone('Asia/Qatar')->format('Y-m-d H:i'))->toBe('2026-12-02 08:00')
        ->and($out->delay)->toBeNull()
        ->and(WhatsAppUpdateSend::where('event', 'order.confirmed')->sole()->send_after)->not->toBeNull();

    // No quiet hours: nothing waits.
    $this->wa->setQuietHours('', '', $this->admin);
    wuNotify($w, 'order.completed');
    $done = collect(Queue::pushed(SendNotificationJob::class))->first(fn ($j) => $j->update !== null && NotificationLog::find($j->logId)->event === 'order.completed');
    expect($done->delay)->toBeNull();
});

it('retries when the provider does not answer and marks it failed on the last try', function () {
    wuReady();
    $w = wuCustomer();
    Queue::fake();
    wuNotify($w, 'order.completed');
    $job = collect(Queue::pushed(SendNotificationJob::class))->first(fn ($j) => $j->update !== null);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Service unavailable']], 503)]);
    $log = NotificationLog::findOrFail($job->logId);

    expect(fn () => $this->wa->deliver($log, $w->customer, $job->update, $job->body, lastTry: false))->toThrow(RuntimeException::class);
    expect(WhatsAppUpdateSend::sole()->status)->toBe('queued');

    [$status] = $this->wa->deliver($log, $w->customer, $job->update, $job->body, lastTry: true);
    expect($status)->toBe('failed')->and(WhatsAppUpdateSend::sole()->status)->toBe('failed');
});

it('falls back to SMS only when the admin chose it, and never twice', function () {
    $sms = new class implements SmsSender
    {
        public array $sent = [];

        public function send(string $phoneE164, string $message, string $category = 'transactional'): array
        {
            $this->sent[] = $message;

            return ['status' => 'sent', 'provider_message_id' => 'sms-'.count($this->sent)];
        }

        public function name(): string
        {
            return 'fake';
        }
    };
    app()->instance(SmsSender::class, $sms);
    wuReady();
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template name does not exist', 'code' => 132001]], 400)]);
    $w = wuCustomer();

    wuNotify($w, 'order.completed');
    expect($sms->sent)->toBe([])->and(WhatsAppUpdateSend::sole()->status)->toBe('failed')
        ->and(NotificationLog::where('channel', 'whatsapp')->sole()->status)->toBe('failed')
        ->and(MessageProviderEvent::where('purpose', 'message')->sole()->error_code)->not->toBeNull();

    $this->wa->setSmsFallback(true, $this->admin);
    wuNotify($w, 'order.confirmed');
    $fallback = NotificationLog::where('channel', 'sms')->where('event', 'order.confirmed')->sole();
    expect($sms->sent)->toHaveCount(1)->and($sms->sent[0])->toContain((string) $w->order->number)
        ->and($fallback->response['fallback_for'])->toBe(NotificationLog::where('channel', 'whatsapp')->where('event', 'order.confirmed')->value('id'))
        ->and($fallback->status)->toBe('sent')
        ->and(WhatsAppUpdateSend::where('event', 'order.confirmed')->sole()->status)->toBe('sms_fallback');

    // "Ready for pickup" already goes by SMS (its own channel): no second SMS as a fallback.
    wuNotify($w, 'order.ready_for_pickup');
    expect(NotificationLog::where('channel', 'sms')->where('event', 'order.ready_for_pickup')->count())->toBe(1)->and($sms->sent)->toHaveCount(2)
        ->and(WhatsAppUpdateSend::where('event', 'order.ready_for_pickup')->sole()->status)->toBe('failed');
});

it('drops an update that is no longer true when its turn comes, and one the customer said no to while it waited', function () {
    wuReady();
    Http::fake();
    $w = wuCustomer();
    Queue::fake();
    wuNotify($w, 'payment.link', ['link' => 'https://pay.example.com/x']);
    wuNotify($w, 'order.completed');
    $jobs = collect(Queue::pushed(SendNotificationJob::class))->filter(fn ($j) => $j->update !== null)->keyBy(fn ($j) => NotificationLog::find($j->logId)->event);

    $w->order->forceFill(['status' => OrderStatus::Confirmed, 'payment_status' => PaymentStatus::Paid])->save();
    [$status, , , $response] = $this->wa->deliver(NotificationLog::find($jobs['payment.link']->logId), $w->customer, $jobs['payment.link']->update, 'x', true);
    expect($status)->toBe('skipped')->and($response['reason'])->toBe('outdated');

    $this->wa->setConsent($w->customer, false, 'app_account');
    [$status, , , $response] = $this->wa->deliver(NotificationLog::find($jobs['order.completed']->logId), $w->customer, $jobs['order.completed']->update, 'x', true);
    expect($status)->toBe('skipped')->and($response['reason'])->toBe('opted_out')->and(wuSent())->toBe([]);
});

it('sends Twilio updates as the content template with numbered variables', function () {
    wuConnect('twilio');
    $this->wa->saveTemplate('order.out_for_delivery', ['name' => wuContentSid(), 'variables' => ['order_number', 'tracking_link']], $this->admin);
    $this->wa->setEnabled(true, $this->admin);
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1', 'status' => 'queued'], 201)]);
    $w = wuCustomer();

    wuNotify($w, 'order.out_for_delivery');
    $req = collect(Http::recorded())->map(fn ($p) => $p[0])->first(fn (Request $r) => str_contains($r->url(), 'api.twilio.com'));
    $vars = json_decode($req->data()['ContentVariables'], true);
    expect($req->data()['ContentSid'])->toBe(wuContentSid())->and($req->data())->not->toHaveKey('Body')
        ->and($req->data()['To'])->toBe('whatsapp:'.$w->customer->phone)
        ->and($vars['1'])->toBe((string) $w->order->number)->and($vars['2'])->toEndWith('/orders/'.$w->order->id.'?track=1');
});

it('reminds a Fawran customer once before the order is released, on WhatsApp too when they said yes', function () {
    Storage::fake('local');
    wuReady(['name', 'order_number', 'minutes_left']);
    wuMetaOk();
    $w = commerceWorld();
    fawranOn();
    $this->wa->setConsent($w->customer, true, 'store_checkout');
    [$order] = fawranPlace($w);

    expect(app(FawranService::class)->remindUnreported())->toBe(0); // too early
    $this->travel(22)->minutes();
    $this->artisan('payments:fawran-reminders')->assertSuccessful();
    $this->artisan('payments:fawran-reminders')->assertSuccessful();

    expect(Order::find($order->id)->fawran_reminded_at)->not->toBeNull()
        ->and(Notification::where('user_id', $w->customer->id)->where('event', 'payment.fawran_reminder')->count())->toBe(1);
    $sent = wuSent();
    expect($sent)->toHaveCount(1)->and($sent[0]['template']['name'])->toBe('payment_fawran_reminder')
        ->and((int) $sent[0]['template']['components'][0]['parameters'][2]['text'])->toBeGreaterThan(0)->toBeLessThanOrEqual(10);
});

// ─── The dashboard ────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('shows the page with each update\'s status, and lets only editors change it', function () {
    wuConnect();
    $this->wa->saveTemplate('order.confirmed', ['name' => 'order_confirmed'], $this->admin);
    $this->actingAs($this->admin);

    Livewire::test(WhatsAppUpdatesPage::class)->assertOk()
        ->assertSee(__('whatsapp_updates_admin.title'))->assertSee(__('whatsapp_updates_admin.status.ready'))->assertSee(__('whatsapp_updates_admin.status.template_missing'))
        ->call('toggleEnabled')->call('toggleFallback')
        ->set('quietFrom', '23:00')->set('quietTo', '07:00')->call('saveQuiet')->assertHasNoErrors()
        ->set('quietFrom', '23:00')->set('quietTo', '')->call('saveQuiet')->assertHasErrors('quiet')
        ->call('edit', 'order.out_for_delivery')->assertSet('showEditor', true)
        ->assertSet('form.variables', ['name', 'order_number', 'tracking_link'])
        ->set('form.name', 'out_for_delivery')->call('toggleVariable', 'order_number')->call('toggleVariable', 'order_number')->call('moveVariable', 2, -1)
        ->assertSet('form.variables', ['name', 'order_number', 'tracking_link'])->call('moveVariable', 1, 1)
        ->call('saveTemplate')->assertHasNoErrors()->assertSet('showEditor', false)
        ->call('edit', 'order.completed')->set('form.name', 'bad name')->call('saveTemplate')->assertHasErrors('form.name');

    expect($this->wa->enabled())->toBeTrue()->and($this->wa->smsFallback())->toBeTrue()
        ->and($this->wa->quietHours()->from)->toBe('23:00')
        ->and($this->wa->template('order.out_for_delivery')['variables'])->toBe(['name', 'tracking_link', 'order_number']);

    $viewer = staffWithRole('marketing_manager');
    $this->actingAs($viewer);
    $page = Livewire::test(WhatsAppUpdatesPage::class);
    if (! app(AccessControl::class)->allows($viewer, 'notifications.edit')) {
        $page->call('toggleEnabled')->assertForbidden();
    }
    $this->actingAs($this->admin);
    $this->get('/admin/whatsapp-updates')->assertOk()->assertSee(__('whatsapp_updates_admin.events_title'));
    $this->get('/admin/notification-rules')->assertOk()->assertSee(route('admin.whatsapp-updates'));
    $this->actingAs(staffWithRole('order_manager'));
    $this->get('/admin/whatsapp-updates')->assertForbidden();
});

it('sends a test of an update to the admin\'s own number, with sample values, rate-limited', function () {
    wuConnect();
    $this->wa->saveTemplate('order.confirmed', ['name' => 'order_confirmed', 'variables' => ['name', 'order_number']], $this->admin);
    wuMetaOk();
    RateLimiter::clear('whatsapp-updates-test:'.$this->admin->id);
    $this->actingAs($this->admin);

    Livewire::test(WhatsAppUpdatesPage::class)->set('testEvent', 'order.confirmed')->set('testLocale', 'en')->set('testNumber', '5555 0123')
        ->call('sendTest')->assertHasNoErrors();
    $sent = wuSent();
    expect($sent)->toHaveCount(1)->and($sent[0]['to'])->toBe('97455550123')->and($sent[0]['template']['language']['code'])->toBe('en')
        ->and($sent[0]['template']['components'][0]['parameters'][1]['text'])->toBe('100234');
    expect(MessageProviderEvent::where('purpose', 'test')->sole())->status->toBe('sent')->recipient->not->toBe('+97455550123');
    expect(AuditLog::where('action', 'whatsapp_updates.test_sent')->count())->toBe(1);

    Livewire::test(WhatsAppUpdatesPage::class)->set('testEvent', 'order.completed')->call('sendTest'); // no template: refused, nothing sent
    expect(wuSent())->toHaveCount(1);

    foreach (range(1, 4) as $i) {
        $this->wa->sendTest('order.confirmed', '+97455550123', 'ar', $this->admin);
    }
    expect(fn () => $this->wa->sendTest('order.confirmed', '+97455550123', 'ar', $this->admin))->toThrow(DomainException::class);
});

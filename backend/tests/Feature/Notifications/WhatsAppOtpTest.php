<?php

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Models\OtpVerification;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\FreshTwoFactor;
use App\Domain\Identity\Services\OtpDelivery;
use App\Domain\Identity\Services\OtpService;
use App\Domain\Identity\Services\OtpTestMode;
use App\Domain\Notifications\Models\MessageProviderEvent;
use App\Domain\Notifications\Providers\MessagingProviders;
use App\Domain\Notifications\Providers\MessagingTester;
use App\Domain\Notifications\Providers\MetaPreset;
use App\Domain\Notifications\Providers\TwilioPreset;
use App\Domain\Notifications\Providers\WhatsAppGatewayPreset;
use App\Domain\Notifications\Services\WhatsAppClient;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Organization\MessagingProvidersPage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

// Sign-in codes on WhatsApp: Meta (the official route), Twilio (a content template) and an own gateway, with SMS as the backup.

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['platform.otp.dev_echo' => false, 'platform.otp.test_code' => '', 'services.sms.driver' => 'null']);
});

// Fixtures built at run time, so secret scanners never mistake the tests for leaked keys.
function waTwilioSid(): string
{
    return 'AC'.str_repeat('0123456789abcdef', 2);
}

function waContentSid(): string
{
    return 'HX'.str_repeat('0123456789abcdef', 2);
}

function waMetaToken(): string
{
    return 'test-meta-token-'.str_repeat('0123456789', 3);
}

/** @return array<string, array<string, string>> */
function waFields(): array
{
    return [
        'meta' => ['phone_number_id' => '106540352242922', 'access_token' => waMetaToken(), 'otp_template' => 'sign_in_code'],
        'twilio' => ['account_sid' => waTwilioSid(), 'auth_token' => 'tok-0123456789abcdef-secret', 'sms_from' => '+15005550006', 'whatsapp_from' => '+14155238886', 'whatsapp_otp_content_sid' => waContentSid()],
        'whatsapp_gateway' => ['url' => 'https://wa.example.com/api/sessions/main/messages/send-text', 'auth_value' => 'gw-key-0123456789'],
        'unifonic' => ['app_sid' => 'app-sid-0123456789abcdef', 'sender_id' => 'ALBAHAR'],
    ];
}

/** Saves providers the way the dashboard does (sealed secrets), and how codes go. */
function waSetup(string $whatsapp = 'meta', string $sms = 'none', string $channel = 'whatsapp', array $override = []): void
{
    $s = app(Settings::class);
    foreach (array_unique(array_filter([$whatsapp, $sms], fn ($p) => $p !== 'none')) as $provider) {
        foreach (array_merge(waFields()[$provider], $override[$provider] ?? []) as $k => $v) {
            $s->set(MessagingProviders::settingKey($provider, $k), $v, secret: in_array($k, ['access_token', 'auth_token', 'auth_value', 'app_sid'], true));
        }
    }
    $s->set(MessagingProviders::WHATSAPP, $whatsapp);
    $s->set(MessagingProviders::SMS, $sms);
    $s->set(OtpDelivery::SETTING, $channel);
    app(MessagingProviders::class)->touch();
}

/** The code a fake provider received, read back from the recorded request. */
function waSentCode(): string
{
    foreach (Http::recorded() as [$req]) {
        $data = $req->data();
        $code = data_get($data, 'template.components.0.parameters.0.text') ?? (isset($data['ContentVariables']) ? json_decode($data['ContentVariables'], true)['1'] : null);
        if (is_string($code)) {
            return $code;
        }
        foreach (['Body', 'text', 'message'] as $f) {
            if (isset($data[$f]) && preg_match('/\d{6}/', (string) $data[$f], $m)) {
                return $m[0];
            }
        }
    }
    throw new RuntimeException('No code was sent.');
}

// ─── The exact request of each provider ─────────────────────────────────────────────────────────────────────────────────────────

it('builds Meta\'s Authentication template exactly: the code in the body and the copy-code button, the language by locale', function () {
    $c = waFields()['meta'];
    $ar = (new MetaPreset)->otpRequest($c, '+97455123456', '482913', 'ar', 'ignored');
    expect($ar)->toBe(['method' => 'POST', 'url' => 'https://graph.facebook.com/v21.0/106540352242922/messages',
        'headers' => ['Authorization' => 'Bearer '.waMetaToken(), 'Accept' => 'application/json'], 'auth' => null, 'type' => 'json',
        'body' => ['messaging_product' => 'whatsapp', 'to' => '97455123456', 'type' => 'template', 'template' => [
            'name' => 'sign_in_code',
            'language' => ['code' => 'ar'],
            'components' => [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => '482913']]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => '482913']]],
            ],
        ]]]);
    expect((new MetaPreset)->otpRequest($c, '+97455123456', '482913', 'en', '')['body']['template']['language'])->toBe(['code' => 'en']);
    $custom = $c + ['otp_language_en' => 'en_US', 'otp_language_ar' => 'ar', 'api_version' => 'v22.0'];
    $en = (new MetaPreset)->otpRequest($custom, '+97455123456', '482913', 'en', '');
    expect($en['body']['template']['language'])->toBe(['code' => 'en_US'])->and($en['url'])->toBe('https://graph.facebook.com/v22.0/106540352242922/messages');
    expect((new MetaPreset)->otpRequest(['otp_template' => ''] + $c, '+97455123456', '482913', 'ar', ''))->toBeNull('no template: Meta is not set up for codes');
});

it('builds Meta\'s text message exactly and reads its answers and refusals', function () {
    $req = (new MetaPreset)->request(waFields()['meta'], '+97455123456', 'Your order is on its way', 'whatsapp');
    expect($req['body'])->toBe(['messaging_product' => 'whatsapp', 'to' => '97455123456', 'type' => 'text', 'text' => ['body' => 'Your order is on its way']])
        ->and($req['url'])->toBe('https://graph.facebook.com/v21.0/106540352242922/messages');
    $m = new MetaPreset;
    expect($m->parse(200, ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.ABC', 'message_status' => 'accepted']]], []))->toBe(['ok' => true, 'status' => 'sent', 'id' => 'wamid.ABC', 'code' => null, 'error' => null])
        ->and($m->parse(400, ['error' => ['message' => '(#132001) Template name does not exist in the translation', 'code' => 132001]], []))->toBe(['ok' => false, 'status' => 'failed', 'id' => null, 'code' => '132001', 'error' => '(#132001) Template name does not exist in the translation'])
        ->and($m->parse(500, [], [])['code'])->toBe('http_500');
});

it('sends Twilio WhatsApp codes as the content template (ContentSid + ContentVariables), never as a Body', function () {
    $c = waFields()['twilio'];
    $req = (new TwilioPreset)->otpRequest($c, '+97455123456', '482913', 'ar', 'text with 482913');
    expect($req['body'])->toBe(['To' => 'whatsapp:+97455123456', 'From' => 'whatsapp:+14155238886', 'ContentSid' => waContentSid(), 'ContentVariables' => '{"1":"482913"}'])
        ->and($req['auth'])->toBe([waTwilioSid(), 'tok-0123456789abcdef-secret'])->and($req['type'])->toBe('form');
    expect((new TwilioPreset)->otpRequest(['whatsapp_otp_content_sid' => ''] + $c, '+97455123456', '482913', 'ar', ''))->toBeNull();
    expect(validator(['v' => waContentSid()], ['v' => (new TwilioPreset)->fields()[4]['rule']])->passes())->toBeTrue()
        ->and(validator(['v' => 'HX123'], ['v' => (new TwilioPreset)->fields()[4]['rule']])->passes())->toBeFalse();
});

it('sends the own gateway free text to chatId 97455123456@c.us with the key header, or in the format it asks for', function () {
    $g = new WhatsAppGatewayPreset;
    $c = waFields()['whatsapp_gateway'];
    expect($g->request($c, '+97455123456', 'Hello', 'whatsapp'))->toBe(['method' => 'POST', 'url' => 'https://wa.example.com/api/sessions/main/messages/send-text',
        'headers' => ['X-API-Key' => 'gw-key-0123456789', 'Accept' => 'application/json'], 'auth' => null, 'type' => 'json', 'body' => ['chatId' => '97455123456@c.us', 'text' => 'Hello']]);
    expect($g->otpRequest($c, '+97455123456', '482913', 'en', 'Your code is 482913')['body'])->toBe(['chatId' => '97455123456@c.us', 'text' => 'Your code is 482913']);
    $other = $c + ['auth_header' => 'Authorization', 'field_to' => 'to', 'field_message' => 'body', 'recipient_format' => 'digits'];
    expect($g->request($other, '+97455123456', 'Hi', 'whatsapp')['body'])->toBe(['to' => '97455123456', 'body' => 'Hi'])
        ->and($g->request($other, '+97455123456', 'Hi', 'whatsapp')['headers'])->toHaveKey('Authorization')
        ->and($g->request(['recipient_format' => 'e164'] + $c, '+97455123456', 'Hi', 'whatsapp')['body']['chatId'])->toBe('+97455123456');
    expect($g->parse(201, ['data' => ['id' => 'true_97455123456@c.us_3EB0']], ['field_message_id' => 'data.id'])['id'])->toBe('true_97455123456@c.us_3EB0')
        ->and($g->parse(200, ['success' => false, 'message' => 'Session not connected'], [])['ok'])->toBeFalse()
        ->and($g->parse(401, ['error' => 'Invalid API key'], [])['error'])->toBe('Invalid API key');
});

it('counts Meta and the gateway as set up only with every required field, and as able to send codes only with a template where needed', function () {
    waSetup('meta', 'none', 'whatsapp', ['meta' => ['access_token' => '']]);
    $p = app(MessagingProviders::class);
    expect($p->complete('meta', 'whatsapp'))->toBeFalse()->and($p->configured('whatsapp'))->toBeFalse();
    waSetup('meta', 'none', 'whatsapp', ['meta' => ['otp_template' => '']]);
    expect($p->configured('whatsapp'))->toBeTrue()->and($p->whatsappCodesReady())->toBeFalse();
    waSetup('meta');
    expect($p->whatsappCodesReady())->toBeTrue();
    waSetup('whatsapp_gateway', 'none', 'whatsapp', ['whatsapp_gateway' => ['url' => '']]);
    expect($p->configured('whatsapp'))->toBeFalse();
    waSetup('whatsapp_gateway');
    expect($p->configured('whatsapp'))->toBeTrue()->and($p->whatsappCodesReady())->toBeTrue('a free-text gateway needs no template');
    waSetup('twilio', 'none', 'whatsapp', ['twilio' => ['whatsapp_otp_content_sid' => '']]);
    expect($p->configured('whatsapp'))->toBeTrue()->and($p->whatsappCodesReady())->toBeFalse();
});

// ─── The sign-in code request ──────────────────────────────────────────────────────────────────────────────────────────────────

it('sends the code on WhatsApp through Meta\'s template in the customer\'s language and says so', function () {
    waSetup('meta');
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'], ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonPath('data.channel', 'whatsapp')->assertJsonPath('data.can_use_sms', false)->assertJsonPath('message', __('auth.otp_sent_whatsapp', [], 'ar'))
        ->assertJsonMissingPath('data.debug_code');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v21.0/106540352242922/messages' && $r->hasHeader('Authorization', 'Bearer '.waMetaToken())
        && $r['template']['name'] === 'sign_in_code' && $r['template']['language'] === ['code' => 'ar'] && $r['to'] === '97455123456'
        && preg_match('/^\d{6}$/', $r['template']['components'][0]['parameters'][0]['text']) === 1
        && $r['template']['components'][1]['parameters'][0]['text'] === $r['template']['components'][0]['parameters'][0]['text']);
    expect(MessageProviderEvent::count())->toBe(0);

    // The code that went out signs in.
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '55123456', 'code' => waSentCode()])->assertOk()->assertJsonPath('data.status', 'registration_required');
});

it('offers SMS instead when SMS is connected too, and sends by SMS when the customer asks, with the usual cooldown', function () {
    waSetup('meta', 'unifonic');
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200),
        'api.unifonic.com/*' => Http::response(['success' => true, 'data' => ['MessageID' => '9', 'Status' => 'Queued']], 200)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'], ['Accept-Language' => 'en'])->assertOk()
        ->assertJsonPath('data.channel', 'whatsapp')->assertJsonPath('data.can_use_sms', true);
    // A resend by SMS waits for the cooldown like any resend.
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456', 'channel' => 'sms'])->assertStatus(429)->assertJsonPath('code', 'otp_cooldown');
    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456', 'channel' => 'sms'])->assertOk()
        ->assertJsonPath('data.channel', 'sms')->assertJsonPath('data.can_use_sms', false)->assertJsonPath('message', __('auth.otp_sent', [], 'en'));
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.unifonic.com') && $r['Recipient'] === '97455123456');
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456', 'channel' => 'whatsapp'])->assertStatus(422)->assertJsonValidationErrors('channel');
});

it('sends codes through the own gateway as free text, to the chat id, with its key header', function () {
    waSetup('whatsapp_gateway');
    Http::fake(['wa.example.com/*' => Http::response(['id' => 'gw-1'], 201)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'], ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('data.channel', 'whatsapp');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://wa.example.com/api/sessions/main/messages/send-text' && $r->hasHeader('X-API-Key', 'gw-key-0123456789')
        && $r['chatId'] === '97455123456@c.us' && str_contains($r['text'], 'Al Bahar') && preg_match('/\d{6}/', $r['text']) === 1);
});

it('sends Twilio WhatsApp codes with the content template through the API', function () {
    waSetup('twilio');
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'WA1', 'status' => 'queued'], 201)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'])->assertOk()->assertJsonPath('data.channel', 'whatsapp');
    Http::assertSent(fn (Request $r) => $r['To'] === 'whatsapp:+97455123456' && $r['ContentSid'] === waContentSid() && ! isset($r['Body'])
        && preg_match('/^\{"1":"\d{6}"\}$/', $r['ContentVariables']) === 1);
});

it('falls back to SMS when WhatsApp fails (whatsapp_sms), recording the WhatsApp failure without the code', function () {
    waSetup('meta', 'unifonic', 'whatsapp_sms');
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['error' => ['message' => 'Bad parameter '.$r['template']['components'][0]['parameters'][0]['text'], 'code' => 100]], 400),
        'api.unifonic.com/*' => Http::response(['success' => true, 'data' => ['MessageID' => '9', 'Status' => 'Queued']], 200)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'])->assertOk()->assertJsonPath('data.channel', 'sms')->assertJsonPath('data.can_use_sms', false);
    $code = waSentCode();
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.unifonic.com') && str_contains($r['Body'], $code));
    $e = MessageProviderEvent::sole();
    expect($e->channel)->toBe('whatsapp')->and($e->purpose)->toBe('otp')->and($e->provider)->toBe('meta')->and($e->status)->toBe('failed')->and($e->error_code)->toBe('100')
        ->and(json_encode($e->toArray()))->not->toContain($code);
    // The code that went by SMS signs in.
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '55123456', 'code' => $code])->assertOk();
});

it('goes straight to SMS when WhatsApp cannot send codes (no template), whatever the choice', function () {
    waSetup('meta', 'unifonic', 'whatsapp_sms', ['meta' => ['otp_template' => '']]);
    Http::fake(['api.unifonic.com/*' => Http::response(['success' => true, 'data' => ['MessageID' => '9', 'Status' => 'Queued']], 200)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'])->assertOk()->assertJsonPath('data.channel', 'sms');
    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com'));
    expect(app(OtpDelivery::class)->route())->toBe('sms')->and(MessageProviderEvent::count())->toBe(0);
});

it('answers 502 otp_send_failed when every route fails, records each failure, and keeps the code out of rows, logs and the answer', function () {
    waSetup('meta', 'twilio', 'whatsapp_sms', ['twilio' => ['whatsapp_otp_content_sid' => '']]);
    Log::spy();
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['error' => ['message' => 'Rejected code '.$r['template']['components'][0]['parameters'][0]['text'], 'code' => 131026]], 400),
        'api.twilio.com/*' => fn (Request $r) => Http::response(['code' => 30008, 'message' => 'Unknown error for '.$r['Body']], 400)]);
    $res = $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'], ['Accept-Language' => 'ar'])->assertStatus(502)
        ->assertJsonPath('code', 'otp_send_failed')->assertJsonPath('message', __('errors.otp_send_failed', [], 'ar'))->assertJsonMissingPath('context.can_use_sms');
    $code = waSentCode();
    Http::assertSentCount(2); // WhatsApp, then SMS: a refusal is never retried

    $events = MessageProviderEvent::orderBy('channel')->get();
    expect($events->pluck('channel')->all())->toBe(['sms', 'whatsapp'])->and($events->pluck('purpose')->unique()->all())->toBe(['otp'])
        ->and($events->pluck('error_code')->all())->toBe(['30008', '131026']);
    $dump = json_encode(DB::table('message_provider_events')->get()).json_encode(DB::table('audit_logs')->get()).$res->getContent();
    expect($dump)->not->toContain($code)->not->toContain(waMetaToken());
    Log::shouldNotHaveReceived('info', fn ($m, $ctx = []) => str_contains($m.json_encode($ctx), $code));
    Log::shouldNotHaveReceived('warning', fn ($m, $ctx = []) => str_contains($m.json_encode($ctx), $code));
    Log::shouldNotHaveReceived('error', fn ($m, $ctx = []) => str_contains($m.json_encode($ctx), $code));
    // The code reached nobody: it is gone, so the customer is not held back by a cooldown.
    expect(OtpVerification::count())->toBe(0);
});

it('lets the customer ask for SMS at once when WhatsApp alone fails and SMS is connected', function () {
    waSetup('meta', 'unifonic', 'whatsapp');
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Service unavailable', 'code' => 2]], 400),
        'api.unifonic.com/*' => Http::response(['success' => true, 'data' => ['MessageID' => '9', 'Status' => 'Queued']], 200)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'])->assertStatus(502)->assertJsonPath('code', 'otp_send_failed')->assertJsonPath('context.can_use_sms', true);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'api.unifonic.com')); // "WhatsApp only": no SMS on its own
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456', 'channel' => 'sms'])->assertOk()->assertJsonPath('data.channel', 'sms');
    expect(MessageProviderEvent::where('channel', 'whatsapp')->where('purpose', 'otp')->count())->toBe(1);
});

it('keeps SMS-only sign-in exactly as before: the default, the SMS sender and its own error', function () {
    waSetup('meta', 'unifonic', 'sms');
    Http::fake(['api.unifonic.com/*' => Http::response(['success' => true, 'data' => ['MessageID' => '9', 'Status' => 'Queued']], 200)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'])->assertOk()->assertJsonPath('data.channel', 'sms')->assertJsonPath('data.can_use_sms', false);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com'));
    app(Settings::class)->set(OtpDelivery::SETTING, null);
    expect(app(OtpDelivery::class)->setting())->toBe('sms');
});

it('keeps the test-code mode exactly as before: the fixed code, shown, by the SMS sender, nothing sent on WhatsApp', function () {
    config(['platform.otp.test_code' => '123456']);
    waSetup('meta', 'none', 'whatsapp');
    Http::fake();
    expect(app(OtpTestMode::class)->active())->toBeTrue();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456'])->assertOk()
        ->assertJsonPath('data.debug_code', '123456')->assertJsonPath('data.channel', 'sms')->assertJsonPath('data.can_use_sms', false);
    Http::assertNothingSent();
    app(OtpService::class)->verify('+97455123456', OtpPurpose::Login, '123456');
    expect(OtpVerification::firstOrFail()->consumed_at)->not->toBeNull()->and(app(OtpTestMode::class)->active())->toBeTrue();
});

it('answers a reset request for an unknown number the same way, without sending anything', function () {
    waSetup('meta', 'unifonic');
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    User::factory()->create(['phone' => '+97455123456', 'type' => 'customer']);
    $unknown = $this->postJson('/api/v1/auth/otp/request', ['phone' => '55999999', 'purpose' => 'password_reset'])->assertOk()->json();
    Http::assertNothingSent();
    $known = $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123456', 'purpose' => 'password_reset'])->assertOk()->json();
    expect($unknown)->toBe($known)->and($known['data']['channel'])->toBe('whatsapp')->and(OtpVerification::count())->toBe(1);
});

it('sends WhatsApp messages (not codes) through Meta as text', function () {
    waSetup('meta');
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.7']]], 200)]);
    expect(app(WhatsAppClient::class)->sendText('+97455123456', 'Your order is ready'))->toBe(['id' => 'wamid.7']);
    Http::assertSent(fn (Request $r) => $r['type'] === 'text' && $r['text'] === ['body' => 'Your order is ready']);
});

// ─── Proof before the test codes can go ──────────────────────────────────────────────────────────────────────────────────────────

it('asks for a received WhatsApp test once codes go by WhatsApp, and only SMS proof while they go by SMS', function () {
    config(['platform.otp.test_code' => '123456']);
    $owner = User::factory()->superAdmin()->create();
    waSetup('meta', 'unifonic', 'sms');
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.9']]], 200),
        'api.unifonic.com/*' => Http::response(['success' => true, 'data' => ['MessageID' => '9', 'Status' => 'Queued']], 200)]);
    $mode = app(OtpTestMode::class);
    $tester = app(MessagingTester::class);
    $tester->confirmReceived($tester->send('sms', '+97455123456', $owner), $owner);
    expect($mode->proofChannel())->toBe('sms')->and($mode->providerProven())->toBeTrue();

    foreach (['whatsapp', 'whatsapp_sms'] as $channel) {
        app(Settings::class)->set(OtpDelivery::SETTING, $channel);
        expect($mode->proofChannel())->toBe('whatsapp')->and($mode->providerProven())->toBeFalse("SMS proof does not count while codes go by WhatsApp ($channel)");
    }
    $event = $tester->sendCode('+97455123456', $owner);
    expect($event->channel)->toBe('whatsapp')->and($event->purpose)->toBe('test')->and($event->provider)->toBe('meta')->and($event->provider_message_id)->toBe('wamid.9');
    expect($mode->providerProven())->toBeFalse('sent is not received');
    $tester->confirmReceived($event, $owner);
    expect($mode->providerProven())->toBeTrue()->and($mode->canTurnOff())->toBeTrue();

    // A later change of the provider fields needs a new test.
    $this->travel(5)->seconds();
    app(MessagingProviders::class)->touch();
    expect($mode->providerProven())->toBeFalse();
});

it('falls back to SMS proof when WhatsApp cannot send codes', function () {
    waSetup('meta', 'unifonic', 'whatsapp', ['meta' => ['otp_template' => '']]);
    expect(app(OtpTestMode::class)->proofChannel())->toBe('sms');
});

// ─── The dashboard ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('lists Meta first as recommended and the own gateway as unofficial, and saves their fields with the secrets sealed', function () {
    $this->actingAs(staffWithRole('admin'));
    $c = Livewire::test(MessagingProvidersPage::class)->assertSeeInOrder([__('messaging_providers.option.meta'), __('messaging_providers.option.twilio'), __('messaging_providers.option.whatsapp_gateway')])
        ->set('whatsappProvider', 'meta')->assertSee(__('messaging_providers.recommended'))->assertSee(__('messaging_providers.steps.meta')[2])
        ->set('fields.meta.phone_number_id', 'abc')->call('save')->assertHasErrors(['fields.meta.phone_number_id', 'fields.meta.access_token']);
    $c->set('fields.meta.phone_number_id', '106540352242922')->set('fields.meta.access_token', waMetaToken())->set('fields.meta.otp_template', 'Sign In!')->call('save')->assertHasErrors('fields.meta.otp_template');
    $c->set('fields.meta.otp_template', 'sign_in_code')->call('save')->assertHasNoErrors();
    expect($c->get('fields')['meta']['access_token'])->toBe('');
    $row = DB::table('system_settings')->where('group', 'messaging')->where('key', 'meta_access_token')->first();
    expect($row->is_secret)->toBeTrue()->and($row->value)->not->toContain(waMetaToken())
        ->and(app(MessagingProviders::class)->whatsappCodesReady())->toBeTrue();
    $c->assertDontSee(waMetaToken())->assertSee(__('messaging_providers.codes_capable'));
    expect(DB::table('audit_logs')->get()->pluck('new_values')->join(' '))->not->toContain(waMetaToken());

    $g = Livewire::test(MessagingProvidersPage::class)->set('whatsappProvider', 'whatsapp_gateway')->assertSee(__('messaging_providers.gateway_warning'))
        ->assertSet('fields.whatsapp_gateway.recipient_format', 'jid')
        ->set('fields.whatsapp_gateway.url', 'https://127.0.0.1/send')->set('fields.whatsapp_gateway.auth_value', 'gw-key-0123456789')->call('save')->assertHasErrors('fields.whatsapp_gateway.url');
    $g->set('fields.whatsapp_gateway.url', 'https://wa.example.com/api/sessions/main/messages/send-text')->set('fields.whatsapp_gateway.recipient_format', 'nope')->call('save')->assertHasErrors('fields.whatsapp_gateway.recipient_format');
    $g->set('fields.whatsapp_gateway.recipient_format', 'digits')->call('save')->assertHasNoErrors();
    expect(app(MessagingProviders::class)->chosen('whatsapp'))->toBe('whatsapp_gateway')->and(app(MessagingProviders::class)->values('whatsapp_gateway')['recipient_format'])->toBe('digits')
        ->and(DB::table('system_settings')->where('key', 'whatsapp_gateway_auth_value')->value('is_secret'))->toBeTrue();

    $t = Livewire::test(MessagingProvidersPage::class)->set('whatsappProvider', 'twilio')->set('fields.twilio.account_sid', waTwilioSid())->set('fields.twilio.auth_token', 'tok-0123456789abcdef-secret')
        ->set('fields.twilio.whatsapp_from', '+14155238886')->set('fields.twilio.whatsapp_otp_content_sid', 'HX-not-a-sid')->call('save')->assertHasErrors('fields.twilio.whatsapp_otp_content_sid');
    $t->set('fields.twilio.whatsapp_otp_content_sid', waContentSid())->call('save')->assertHasNoErrors();
    expect(app(MessagingProviders::class)->whatsappCodesReady())->toBeTrue();
});

it('saves the code channel at once, offers only what is set up, and audits the change', function () {
    $this->actingAs(staffWithRole('admin'));
    $c = Livewire::test(MessagingProvidersPage::class)->assertSet('otpChannel', 'sms')->assertSee(__('messaging_providers.otp_channel_needs.whatsapp'))
        ->set('otpChannel', 'whatsapp')->assertHasErrors('otpChannel')->assertSet('otpChannel', 'sms')->assertSet('otpChannelSaved', false);
    expect(app(OtpDelivery::class)->setting())->toBe('sms');

    waSetup('meta', 'none', 'sms');
    $c = Livewire::test(MessagingProvidersPage::class)->set('otpChannel', 'whatsapp')->assertHasNoErrors()->assertSet('otpChannelSaved', true)->assertSee(__('messaging_providers.otp_channel_saved'));
    expect(app(OtpDelivery::class)->setting())->toBe('whatsapp');
    $c->set('otpChannel', 'whatsapp_sms')->assertHasErrors('otpChannel'); // no SMS connected
    expect(app(OtpDelivery::class)->setting())->toBe('whatsapp')
        ->and(DB::table('audit_logs')->where('action', 'settings.updated')->get()->filter(fn ($a) => str_contains((string) $a->metadata, 'otp.channel'))->count())->toBeGreaterThan(0);

    waSetup('meta', 'unifonic', 'whatsapp');
    Livewire::test(MessagingProvidersPage::class)->set('otpChannel', 'whatsapp_sms')->assertHasNoErrors();
    expect(app(OtpDelivery::class)->setting())->toBe('whatsapp_sms');

    // A template removed later: the page says codes go by SMS for now.
    waSetup('meta', 'unifonic', 'whatsapp_sms', ['meta' => ['otp_template' => '']]);
    Livewire::test(MessagingProvidersPage::class)->assertSee(__('messaging_providers.otp_channel_fallback'));

    $this->actingAs(staffWithRole('auditor'));
    Livewire::test(MessagingProvidersPage::class)->set('otpChannel', 'sms')->assertForbidden();
    expect(app(OtpDelivery::class)->setting())->toBe('whatsapp_sms');
});

it('sends a test code on WhatsApp from the page, records it as a test without the code, and lets an admin mark it received', function () {
    waSetup('meta');
    $this->actingAs(staffWithRole('admin'));
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.T']]], 200)]);
    $c = Livewire::test(MessagingProvidersPage::class)->assertSee(__('messaging_providers.send_test_code'))
        ->set('testNumber', '12')->call('sendTestCode')->assertHasErrors('testNumber')
        ->set('testNumber', '5512 3456')->call('sendTestCode')->assertHasNoErrors()->assertDispatched('toast', type: 'success');
    Http::assertSent(fn (Request $r) => $r['type'] === 'template' && $r['template']['name'] === 'sign_in_code' && $r['template']['language'] === ['code' => 'en']);
    $code = waSentCode();
    $e = MessageProviderEvent::sole();
    expect($e->purpose)->toBe('test')->and($e->channel)->toBe('whatsapp')->and($e->status)->toBe('sent')->and($e->recipient)->not->toContain('55123456');
    $c->call('confirmReceived', $e->id);
    expect($e->fresh()->confirmed_at)->not->toBeNull();
    expect(json_encode(DB::table('message_provider_events')->get()).json_encode(DB::table('audit_logs')->get()))->not->toContain($code)
        ->and(json_decode(DB::table('audit_logs')->where('action', 'messaging.test_sent')->value('new_values'), true)['kind'])->toBe('code');

    // Without a template the action explains what is missing and sends nothing.
    waSetup('meta', 'none', 'whatsapp', ['meta' => ['otp_template' => '']]);
    Livewire::test(MessagingProvidersPage::class)->assertSee(__('messaging_providers.otp_not_ready_test'))->set('testNumber', '55123456')->call('sendTestCode')->assertHasErrors('testNumber');
    Http::assertSentCount(1);

    $this->actingAs(staffWithRole('auditor'));
    Livewire::test(MessagingProvidersPage::class)->call('sendTestCode')->assertForbidden();
});

it('renders the new WhatsApp parts in Arabic', function () {
    waSetup('meta');
    $this->actingAs(staffWithRole('admin'));
    app()->setLocale('ar');
    Livewire::test(MessagingProvidersPage::class)->assertSee('تُرسل رموز الدخول عبر')->assertSee('واتساب، ثم رسالة نصية إن فشل')->assertSee('أرسل لي رمز اختبار على واتساب')
        ->set('whatsappProvider', 'meta')->assertSee('موصى به');
});

it('lets the owner turn the test codes off after a received WhatsApp test code', function () {
    config(['platform.otp.test_code' => '123456']);
    $owner = User::factory()->superAdmin()->create();
    $this->actingAs($owner);
    session(['two_factor_passed' => true]);
    app(FreshTwoFactor::class)->stamp();
    waSetup('whatsapp_gateway', 'none', 'whatsapp');
    Http::fake(['wa.example.com/*' => Http::response(['id' => 'gw-1'], 201)]);
    $tester = app(MessagingTester::class);
    $tester->confirmReceived($tester->sendCode('+97455123456', $owner), $owner);
    app(OtpTestMode::class)->turnOff($owner);
    expect(app(OtpTestMode::class)->active())->toBeFalse();

    // Real codes now go on WhatsApp.
    Http::fake(['wa.example.com/*' => Http::response(['id' => 'gw-2'], 201)]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '55123499'])->assertOk()->assertJsonPath('data.channel', 'whatsapp')->assertJsonMissingPath('data.debug_code');
});

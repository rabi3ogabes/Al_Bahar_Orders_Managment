<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Payments\Contracts\PaymentGateway;
use App\Domain\Payments\Data\GatewayResult;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\PaymentAlerts;
use App\Support\DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * SADAD (Qatar) hosted Web Checkout 2.1.
 *
 * Flow: the server creates the payment row (its UUID is the reference, made BEFORE the payment link) and a signed form → the customer's
 * browser posts it to SADAD → SADAD:
 *   - posts the result to our server-to-server WEBHOOK (POST /webhooks/sadad, registered in SADAD's merchant panel): the source of truth;
 *   - sends the customer's browser back to CALLBACK_URL (/payments/sadad/return). The browser return is a signal only: a checksum that
 *     verifies is applied like the webhook, one that does not never changes anything (it only wakes a status check and an alert).
 * Two different signatures: the webhook is sha256(secret + values sorted by key) (SadadWebhookSignature); the web form and its browser
 * return use the AES-128-CBC checksum with salt (SadadChecksum). They are never mixed.
 *
 * Settings come from the dashboard first, then the environment ({@see SadadConfig}). Refunds via API stay off unless enabled.
 */
class SadadGateway implements PaymentGateway
{
    /** SADAD's SDK has been seen sending this instead of our reference: never trusted as a reference. */
    public const DUMMY_REFERENCE = '1234567890';

    /** How long the status API is left alone after it failed. */
    public const STATUS_API_PAUSE_MIN = 30;

    public const STATUS_API_PAUSE_KEY = 'sadad:status_api:paused_until';

    public function __construct(private readonly SadadConfig $config) {}

    public function code(): string
    {
        return 'sadad';
    }

    public function capabilities(): array
    {
        return $this->config->capabilities();
    }

    public function config(): SadadConfig
    {
        return $this->config;
    }

    public function initiate(Payment $payment): array
    {
        $order = $payment->order;
        $fields = [
            'merchant_id' => $this->config->merchantId(),
            'ORDER_ID' => $payment->id,
            'WEBSITE' => $this->config->website(),
            'TXN_AMOUNT' => $payment->amount, // always the server's amount, never the app's
            'CUST_ID' => $payment->user_id,
            'EMAIL' => $order?->customer_email ?: 'customer@albahar.qa',
            'MOBILE_NO' => ltrim(substr((string) $order?->customer_phone, -8), '+'),
            'SADAD_WEBCHECKOUT_PAGE_LANGUAGE' => ($order?->locale ?? 'en') === 'ar' ? 'Arb' : 'Eng',
            // The customer's browser comes back here (a waiting page). Payment truth comes from the webhook, not from this.
            'CALLBACK_URL' => route('payments.sadad.return'),
            'txnDate' => now(config('platform.business_timezone'))->format('Y-m-d H:i:s'),
            'productdetail' => [[
                'order_id' => $order?->number ?? $payment->id,
                'itemname' => 'Order '.($order?->number ?? ''),
                'amount' => $payment->amount,
                'quantity' => 1,
                'type' => 'line_item',
            ]],
        ];
        $fields['checksumhash'] = SadadChecksum::generate($this->formPayload($fields), $this->formKey());

        return [
            'action' => 'redirect',
            'form' => ['action' => $this->config->checkoutUrl(), 'fields' => $fields],
            // The app opens this signed URL; it renders an auto-submitting form (no secrets exposed to the client).
            'redirect_url' => URL::temporarySignedRoute('payments.sadad.start', now()->addMinutes(30), ['payment' => $payment->id]),
        ];
    }

    /**
     * The server-to-server webhook. SADAD's webhook format (websiteRefNo, transactionNumber, txnAmount, a status of 3 = paid, 2 = declined,
     * 1 = in progress, the reason in `message`) is signed with sha256; the older Web Checkout form format (ORDERID, RESPCODE, TXNAMOUNT,
     * transaction_number) with the AES checksum. Each is verified with its own scheme.
     */
    public function verifyCallback(Request $request): GatewayResult
    {
        $data = $request->all();
        if ($this->isWebhookFormat($data)) {
            return $this->verifyWebhook($request, $data);
        }

        return $this->verifyForm($data, 'callback');
    }

    /** The customer's browser coming back from SADAD (CALLBACK_URL). Verified with the web checksum; never trusted unsigned. */
    public function verifyBrowserReturn(Request $request): GatewayResult
    {
        return $this->verifyForm($request->all(), 'browser');
    }

    public function fetchStatus(Payment $payment): ?GatewayResult
    {
        if (! ($this->capabilities()['status_api'] ?? false) || ! $this->config->configured() || $this->config->statusUrl() === '') {
            return null;
        }
        if (self::statusApiPaused()) {
            return null; // SADAD's status service failed recently: leave it alone for a while instead of failing every page and job
        }
        $body = ['merchant_id' => $this->config->merchantId(), 'ORDER_ID' => $payment->id];
        $body['checksumhash'] = SadadChecksum::generate($this->formPayload($body), $this->formKey());
        try {
            $request = Http::connectTimeout(5)->timeout(15)->acceptJson();
            if (($token = $this->config->apiToken()) !== '') {
                $request = $request->withHeaders(['Authorization' => $token]); // raw token, no "Bearer " (SADAD's convention)
            }
            $response = $request->post($this->config->statusUrl(), $body);
        } catch (Throwable $e) {
            $this->pauseStatusApi($e->getMessage());

            return null;
        }
        if (! $response->successful() || ! is_array($json = $response->json())) {
            $this->pauseStatusApi('HTTP '.$response->status());

            return null;
        }
        $row = is_array($json['data'] ?? null) ? $json['data'] : $json;
        $status = $this->statusOf($row['transactionStatus'] ?? $row['RESPCODE'] ?? $row['status'] ?? null);
        $amount = $row['txnAmount'] ?? $row['TXNAMOUNT'] ?? $row['amount'] ?? $row['transactionAmount'] ?? null;

        return new GatewayResult(true, $status, eventId: 'status:'.$payment->id.':'.$status, paymentReference: $payment->id,
            providerReference: self::transactionNumber($row['transactionNumber'] ?? $row['transaction_number'] ?? null),
            amount: is_scalar($amount) ? (string) $amount : null, message: self::message($row), raw: (array) $json, source: 'status_api',
            failureCode: $this->failureCode($status, $row), fee: self::serviceCharge($row));
    }

    /**
     * SADAD's own fee for the transaction. Only its status service sends it (`servicecharge`; the spellings below are assumed until a sandbox
     * answer confirms them), never the webhook. A plain non-negative amount, else null (then reports fall back to the dashboard rate).
     *
     * @param  array<string, mixed>  $row
     */
    public static function serviceCharge(array $row): ?string
    {
        foreach (['servicecharge', 'serviceCharge', 'service_charge', 'SERVICECHARGE'] as $k) {
            $v = $row[$k] ?? null;
            if (is_scalar($v) && is_numeric(trim((string) $v)) && (float) $v >= 0 && (float) $v < 100000) {
                return number_format((float) $v, 2, '.', '');
            }
        }

        return null;
    }

    public function refund(Refund $refund): GatewayResult
    {
        throw new DomainException('refund_not_supported', __('errors.refund_not_supported'), 422);
    }

    public static function statusApiPaused(): bool
    {
        $until = Cache::get(self::STATUS_API_PAUSE_KEY);

        return is_int($until) && $until > now()->getTimestamp();
    }

    /** SADAD's transaction number as sent (trimmed), or null. */
    public static function transactionNumber(mixed $v): ?string
    {
        $s = is_scalar($v) ? trim((string) $v) : '';

        return $s !== '' ? mb_substr($s, 0, 128) : null;
    }

    /** Good enough to MATCH a payment on: at least 8 characters (short or hand-typed numbers are never used to match). */
    public static function matchable(?string $txn): bool
    {
        return $txn !== null && strlen($txn) >= 8;
    }

    /** Our reference as echoed back: only a payment UUID counts (the SDK's dummy 1234567890 and anything else are ignored). */
    public static function reference(mixed $v): ?string
    {
        $s = is_scalar($v) ? trim((string) $v) : '';

        return $s !== self::DUMMY_REFERENCE && Str::isUuid($s) ? strtolower($s) : null;
    }

    /** @param  array<string, mixed>  $data */
    private function isWebhookFormat(array $data): bool
    {
        return isset($data['websiteRefNo']) || isset($data['transactionNumber']) || isset($data['transactionStatus']) || isset($data['txnAmount']);
    }

    /** @param  array<string, mixed>  $data */
    private function verifyWebhook(Request $request, array $data): GatewayResult
    {
        $signature = '';
        foreach (SadadWebhookSignature::FIELDS as $f) {
            if (isset($data[$f]) && is_string($data[$f]) && $signature === '') {
                $signature = $data[$f];
            }
            unset($data[$f]);
        }
        if ($signature === '' || ! $this->config->configured()) {
            return GatewayResult::invalid('missing_checksum', $data);
        }
        $raw = str_contains((string) $request->header('Content-Type'), 'json') ? $request->getContent() : null;
        if (! SadadWebhookSignature::verify($data, $this->config->secretKey(), $signature, $raw)) {
            return GatewayResult::invalid('invalid_checksum', $data);
        }

        return $this->parseWebhook($data);
    }

    /**
     * A copy we already verified and stored (payment_webhook_events.payload), read again by the reconciliation when processing it failed
     * half-way. Never used for anything that has not passed its signature check before.
     *
     * @param  array<string, mixed>  $payload
     */
    public function fromStoredPayload(array $payload): GatewayResult
    {
        $source = is_string($payload['_source'] ?? null) ? $payload['_source'] : 'callback';
        unset($payload['_source'], $payload['status_api']);

        return $this->isWebhookFormat($payload) ? $this->parseWebhook($payload) : $this->parseForm($payload, $source);
    }

    /** @param  array<string, mixed>  $data */
    private function parseWebhook(array $data): GatewayResult
    {
        $status = $this->statusOf($data['transactionStatus'] ?? $data['status'] ?? $data['txnStatus'] ?? null);
        $txn = self::transactionNumber($data['transactionNumber'] ?? null);
        $amount = $data['txnAmount'] ?? $data['amount'] ?? null;

        return new GatewayResult(true, $status,
            eventId: $txn !== null ? $txn.':'.$status : null,
            paymentReference: self::reference($data['websiteRefNo'] ?? $data['ORDER_ID'] ?? $data['orderId'] ?? null),
            providerReference: $txn,
            amount: is_scalar($amount) ? (string) $amount : null,
            message: self::message($data), raw: $data, source: 'webhook', failureCode: $this->failureCode($status, $data));
    }

    /** @param  array<string, mixed>  $data */
    private function verifyForm(array $data, string $source): GatewayResult
    {
        $checksum = (string) ($data['checksumhash'] ?? '');
        unset($data['checksumhash']);
        if ($checksum === '' || ! $this->config->configured()) {
            return GatewayResult::invalid('missing_checksum', $data);
        }
        if (! SadadChecksum::verify($this->formPayload($data), $this->formKey(), $checksum)) {
            return GatewayResult::invalid('invalid_checksum', $data);
        }

        return $this->parseForm($data, $source);
    }

    /** @param  array<string, mixed>  $data */
    private function parseForm(array $data, string $source): GatewayResult
    {
        $status = match ((string) ($data['RESPCODE'] ?? '')) {
            '1' => 'paid',
            '400', '402' => 'pending',
            '' => 'unknown',
            default => 'failed',
        };
        if ($status === 'failed' && str_contains(strtolower((string) ($data['RESPMSG'] ?? '')), 'cancel')) {
            $status = 'cancelled';
        }
        $txn = self::transactionNumber($data['transaction_number'] ?? null);

        return new GatewayResult(true, $status,
            eventId: ($txn ?? (string) ($data['ORDERID'] ?? '')).':'.($data['RESPCODE'] ?? ''),
            paymentReference: self::reference($data['ORDERID'] ?? null),
            providerReference: $txn,
            amount: isset($data['TXNAMOUNT']) && is_scalar($data['TXNAMOUNT']) ? (string) $data['TXNAMOUNT'] : null,
            message: self::message($data), raw: $data, source: $source, failureCode: $this->failureCode($status, $data));
    }

    /** SADAD status → ours. 3 paid, 2 declined, 1 in progress (wait); a text status such as "cancelled transaction" is a cancellation. */
    private function statusOf(mixed $v): string
    {
        $s = strtolower(trim(is_scalar($v) ? (string) $v : ''));

        return match (true) {
            $s === '3', $s === 'success', $s === 'paid' => 'paid',
            $s === '2', $s === 'failed', $s === 'failure', $s === 'declined', $s === 'rejected' => 'failed',
            $s === '1', $s === 'pending', $s === 'in progress', $s === 'processing' => 'pending',
            str_contains($s, 'cancel') => 'cancelled',
            default => 'unknown',
        };
    }

    /** @param  array<string, mixed>  $data */
    private function failureCode(string $status, array $data): ?string
    {
        return match ($status) {
            'cancelled' => 'cancelled_by_customer',
            'failed' => str_contains(strtolower((string) self::message($data)), 'cancel') ? 'cancelled_by_customer' : 'bank_declined',
            default => null,
        };
    }

    /** The decline reason: SADAD puts it in `message` (not errorText or statusText). Kept short and plain. */
    private static function message(array $data): ?string
    {
        foreach (['message', 'RESPMSG', 'errorText', 'statusText'] as $k) {
            if (isset($data[$k]) && is_scalar($data[$k]) && trim((string) $data[$k]) !== '') {
                return mb_substr(strip_tags(trim((string) $data[$k])), 0, 200);
            }
        }

        return null;
    }

    private function pauseStatusApi(string $why): void
    {
        Cache::put(self::STATUS_API_PAUSE_KEY, now()->addMinutes(self::STATUS_API_PAUSE_MIN)->getTimestamp(), now()->addMinutes(self::STATUS_API_PAUSE_MIN));
        app(PaymentAlerts::class)->raise('status_api_down', now()->format('Y-m-d H').':'.intdiv((int) now()->format('i'), self::STATUS_API_PAUSE_MIN),
            details: ['error' => mb_substr($why, 0, 200)]);
    }

    /** @param  array<string, mixed>  $fields */
    private function formPayload(array $fields): string
    {
        return (string) json_encode(['postData' => $fields, 'secretKey' => urlencode($this->config->secretKey())]);
    }

    private function formKey(): string
    {
        return urlencode($this->config->secretKey()).$this->config->merchantId();
    }
}

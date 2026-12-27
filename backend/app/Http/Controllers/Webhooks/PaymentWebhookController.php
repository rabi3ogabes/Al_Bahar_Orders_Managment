<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Fulfillment\Models\DeliveryProvider;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentAlerts;
use App\Domain\Payments\Services\PaymentLinks;
use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Throwable;

class PaymentWebhookController extends Controller
{
    /**
     * SADAD's server-to-server webhook (the URL registered in SADAD's merchant panel). ALWAYS answers HTTP 200 {"status":"success"}:
     * anything else makes SADAD send it again. A forged signature, an unknown payment or our own error is recorded and raised as a payment
     * alert instead (and the reconciliation finishes what was left half-done). `outcome` is for our logs and tests only.
     */
    public function sadad(Request $request, PaymentService $payments): JsonResponse
    {
        try {
            $outcome = $payments->handleCallback('sadad', $request)['status'];
        } catch (Throwable $e) {
            report($e);
            app(PaymentAlerts::class)->raise('processing_error', 'webhook:'.hash('sha256', (string) $request->getContent()), details: ['error' => class_basename($e)]);
            $outcome = 'error';
        }

        return response()->json(['status' => 'success', 'outcome' => $outcome]);
    }

    /** Signed, short-lived page that auto-posts the SADAD hosted-checkout form (opened in the app's secure browser). */
    public function sadadStart(Request $request, Payment $payment, PaymentService $payments): Response
    {
        abort_unless($request->hasValidSignature() && $payment->method === 'sadad' && $payment->status->value === 'pending', 410);
        $form = $payments->gateway('sadad')->initiate($payment)['form'];

        return response()->view('payments.sadad-redirect', ['form' => $form, 'locale' => $payment->order?->locale ?? 'en'])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Where SADAD sends the customer's browser back (CALLBACK_URL). Shows a waiting page that asks our server for the verdict for a few
     * seconds before sending the customer back to the app or the web order page. A return signed by SADAD is applied like the webhook;
     * an unsigned one never changes the payment ({@see PaymentService::handleBrowserReturn}).
     */
    public function sadadReturn(Request $request, PaymentService $payments): Response
    {
        $payment = $payments->handleBrowserReturn($request);
        $locale = $payment?->order?->locale === 'ar' ? 'ar' : 'en';
        // Paid through a payment link (maybe on another device, not signed in): back to that link's page, which shows the outcome.
        $linkBack = $payment?->order && data_get($payment->metadata, 'via') === 'pay_link' ? app(PaymentLinks::class)->returnUrl($payment->order) : null;

        return response()->view('payments.return', [
            'payment' => $payment, 'locale' => $locale, 'forceWeb' => $linkBack !== null,
            'deepLink' => $linkBack ?? ($payment ? 'albahar://payments/'.$payment->id.'/return' : 'albahar://orders'),
            'webLink' => $linkBack ?? ($payment ? '/orders/'.$payment->order_id.'?payment='.$payment->id : '/account/orders'),
            'statusUrl' => $payment ? URL::temporarySignedRoute('payments.sadad.status', now()->addMinutes(15), ['payment' => $payment->id]) : null,
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** The waiting page's question "is it decided yet?": status only, nothing personal, through a short-lived signed link. */
    public function sadadStatus(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($request->hasValidSignature() && $payment->provider === 'sadad', 403);

        return response()->json(['status' => $payment->status->value])->header('Cache-Control', 'no-store');
    }

    public function delivery(Request $request, string $provider, DeliveryService $deliveries): JsonResponse
    {
        $p = DeliveryProvider::where('code', $provider)->firstOrFail();
        $status = $deliveries->handleProviderWebhook($p, $request);

        return response()->json(['status' => $status], $status === 'invalid_signature' ? 400 : 200);
    }
}

<?php

namespace App\Http\Controllers;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentLinks;
use App\Domain\Payments\Services\PaymentService;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The page behind a payment link ({@see PaymentLinks}). Signed and short-lived; shows the order number and amount only. "Pay with SADAD" opens a
 * new card attempt for the order (a double tap opens one) and goes on to SADAD's page; SADAD brings the payer back to this page, which then
 * shows whether the payment went through.
 */
final class PayLinkController extends Controller
{
    public function show(Request $request, string $order, PaymentLinks $links): Response
    {
        $o = $this->order($request, $order);
        $locale = in_array($request->query('lang'), ['ar', 'en'], true) ? $request->query('lang') : ($o->locale === 'ar' ? 'ar' : 'en');
        app()->setLocale($locale);
        $latest = Payment::where('order_id', $o->id)->where('method', 'sadad')->latest('attempt')->first();
        $state = match (true) {
            $o->payment_status->isSettled() => 'paid',
            $links->available($o) => 'payable',
            default => 'closed',
        };

        return response()->view('payments.pay-link', [
            'order' => $o, 'state' => $state, 'locale' => $locale, 'amount' => Money::of($o->grand_total)->minus(Money::of($o->paid_total))->format(),
            'lastFailed' => $state === 'payable' && $latest !== null && $latest->status->isFinal() && data_get($latest->metadata, 'via') === 'pay_link',
            'nonce' => (string) Str::uuid(), 'otherLang' => $locale === 'ar' ? 'en' : 'ar',
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex');
    }

    public function start(Request $request, string $order, PaymentLinks $links, PaymentService $payments): RedirectResponse
    {
        $o = $this->order($request, $order);
        $nonce = (string) $request->input('k');
        if (! Str::isUuid($nonce) || ! $links->available($o)) {
            return redirect()->to($request->fullUrlWithoutQuery(['k']));
        }
        try {
            $payment = $payments->retry($o, 'link-'.$nonce);
        } catch (DomainException) {
            return redirect()->to($request->fullUrl());
        }
        if ($payment->status->isSettled()) {
            return redirect()->to($request->fullUrl());
        }
        $payment->forceFill(['metadata' => array_merge($payment->metadata ?? [], ['via' => 'pay_link'])])->save();
        try {
            $action = $payments->action($payment);
        } catch (DomainException $e) {
            report($e); // SADAD could not start (keys changed, gateway off): the page shows the order again, nothing is charged

            return redirect()->to($request->fullUrl());
        }

        return $action['redirect_url'] ? redirect()->away($action['redirect_url']) : redirect()->to($request->fullUrl());
    }

    /** The order behind a valid, unexpired link (a different language does not break the signature); anything else is "link expired". */
    private function order(Request $request, string $id): Order
    {
        abort_unless(Str::isUuid($id) && $request->hasValidSignatureWhileIgnoring(['lang']), 410);

        return Order::findOrFail($id);
    }
}

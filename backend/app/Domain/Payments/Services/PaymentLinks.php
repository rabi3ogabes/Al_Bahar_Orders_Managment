<?php

namespace App\Domain\Payments\Services;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\SadadConfig;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * A payment link for an order still waiting for its card payment: a signed web address that opens a small page (order number and amount, nothing
 * else about the customer) with a "Pay with SADAD" button. For paying from another phone or computer, or for someone paying on the customer's
 * behalf. It stops working when the order's payment window closes, and the page re-checks the order every time: once the order is paid,
 * switched to cash, cancelled or expired, it says so and offers no payment.
 */
final class PaymentLinks
{
    /** Whether the order can be paid through a link right now. */
    public function available(Order $order): bool
    {
        return $order->status === OrderStatus::PendingPayment && $order->payment_method === 'sadad'
            && ! $order->payment_status->isSettled() && $order->payment_due_at !== null && ! $order->payment_due_at->isPast()
            && app(SadadConfig::class)->usable(); // SADAD switched on with its keys: otherwise the button could only fail
    }

    /** @return array{url: string, expires_at: string}|null the signed link (null when the order cannot be paid through one) */
    public function for(Order $order): ?array
    {
        if (! $this->available($order)) {
            return null;
        }
        $expires = CarbonImmutable::parse($order->payment_due_at);

        return ['url' => URL::temporarySignedRoute('pay.link', $expires, ['order' => $order->id]), 'expires_at' => $expires->toIso8601String()];
    }

    /** Where SADAD's return sends someone who paid through a link: the same page, which then shows the outcome (valid for two hours). */
    public function returnUrl(Order $order): string
    {
        return URL::temporarySignedRoute('pay.link', now()->addHours(2), ['order' => $order->id]);
    }
}

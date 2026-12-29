<?php

namespace App\Domain\Companies\Services;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;

/**
 * Keeps each company account in step with its orders on account, wherever the order changes (a cancellation, a cancelled part, a change of
 * its items, a refund): a change of the order's status or totals, or of its on-account payment, calls CompanyLedger::syncOrder, which writes the
 * difference (nothing when they already agree). Registered once in AppServiceProvider. Every other order and payment returns at once, unread.
 */
final class CompanyLedgerSync
{
    public static function register(): void
    {
        Order::updated(function (Order $order): void {
            if ($order->company_id !== null && $order->payment_method === CompanyLedger::METHOD
                && $order->wasChanged(['status', 'grand_total', 'refunded_total', 'company_id'])) {
                app(CompanyLedger::class)->syncOrder($order);
            }
        });
        Payment::saved(function (Payment $payment): void {
            if ($payment->method !== CompanyLedger::METHOD || $payment->order_id === null
                || (! $payment->wasRecentlyCreated && ! $payment->wasChanged(['amount', 'refunded_amount', 'status']))) {
                return;
            }
            $order = Order::find($payment->order_id);
            if ($order !== null && $order->company_id !== null) {
                app(CompanyLedger::class)->syncOrder($order);
            }
        });
    }
}

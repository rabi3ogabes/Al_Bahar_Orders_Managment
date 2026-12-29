<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Checkout\Data\Quote;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\Payment;
use App\Support\Money;

/**
 * Paying with the wallet at checkout (docs/api/WALLET.md, section "Checkout"). It works with ANY payment method: the wallet pays first and the
 * method the customer chose pays the rest.
 *
 *  - Quote: with `use_wallet` the balance is applied up to the grand total (`totals.wallet_applied`, `totals.amount_due`, the `wallet` block).
 *    A balance that covers everything makes the order's payment method `wallet`: nothing is left to pay, the order is paid and confirmed at once.
 *  - Place: the wallet is debited (row lock, never below zero) and a paid payment row (method and provider `wallet`, attempt 0) records it; the
 *    order's paid_total holds it, so the card payment, the cash the driver collects or the amount at pickup is only the rest.
 */
class WalletCheckout
{
    public const METHOD = 'wallet';

    public function __construct(private readonly WalletService $wallet) {}

    /** Called by QuoteService once the grand total is known and before the chosen payment method is checked. */
    public function applyToQuote(Quote $q, User $user): void
    {
        $wanted = $q->useWallet || $q->paymentMethod === self::METHOD;
        if (! $this->wallet->enabled()) {
            if ($q->paymentMethod === self::METHOD) {
                $q->errors[] = ['code' => 'wallet_unavailable', 'message' => __('wallet.errors.unavailable')];
            }

            return;
        }
        if ($q->company !== null) {
            // A company order is paid by the company (on account, card or transfer), never from the buyer's personal wallet.
            if ($q->paymentMethod === self::METHOD) {
                $q->errors[] = ['code' => 'wallet_unavailable', 'message' => __('wallet.errors.unavailable')];
            }

            return;
        }
        $grand = $q->grandTotal();
        $balance = $this->wallet->balance($user);
        $applied = $wanted && $grand->isPositive() ? $balance->min($grand)->max(Money::zero()) : Money::zero();
        $q->walletApplied = $applied;
        $covers = $applied->isPositive() && $applied->equals($grand);
        if ($covers) {
            $q->paymentMethod = self::METHOD; // nothing is left for another method to pay
        } elseif ($q->paymentMethod === self::METHOD) {
            $q->errors[] = ['code' => 'wallet_insufficient', 'message' => __('wallet.errors.not_enough_for_order', ['balance' => $balance->format()]), 'balance' => $balance->jsonSerialize()];
        }
        $q->wallet = [
            'enabled' => true,
            'balance' => $balance->jsonSerialize(),
            'use' => $wanted && $balance->isPositive(),
            'applied' => $applied->jsonSerialize(),
            'covers_total' => $covers,
            'amount_due' => $grand->minus($applied)->jsonSerialize(),
        ];
    }

    /**
     * Called by CheckoutService inside the order transaction instead of creating the payment directly: takes the wallet part, then lets the
     * chosen method's payment be created for what is left (PaymentService::createForOrder asks for grand_total - paid_total).
     *
     * @param  callable(): Payment  $createMain
     */
    public function settle(Order $order, Quote $quote, User $customer, ?User $staff, callable $createMain): Payment
    {
        $w = $quote->walletApplied;
        if (! $w->isPositive()) {
            return $createMain();
        }
        $entry = $this->wallet->debit($customer, $w, 'order_payment', 'Order '.$order->number, 'order:'.$order->id, $staff ?? $customer, ['order_id' => $order->id]);
        $payment = Payment::create([
            'payable_type' => 'order', 'payable_id' => $order->id, 'order_id' => $order->id, 'user_id' => $order->user_id,
            'method' => self::METHOD, 'provider' => self::METHOD, 'status' => PS::Paid, 'amount' => $w->toDecimal(), 'captured_amount' => $w->toDecimal(),
            'currency' => $order->currency, 'attempt' => 0, 'idempotency_key' => 'wallet:order:'.$order->id, 'provider_reference' => 'WE-'.$entry->id,
            'paid_at' => now(), 'metadata' => ['wallet_entry_id' => $entry->id],
        ]);
        $full = $w->equals(Money::of($order->grand_total));
        $order->forceFill(['paid_total' => $w->toDecimal()] + ($full ? ['payment_status' => PS::Paid] : []))->save();
        if (! $full) {
            return $createMain();
        }
        app(OrderService::class)->history($order, null, 'payment', null, PS::Paid->value, $staff ?? $customer, null, ['payment_id' => $payment->id, 'wallet' => $w->toDecimal()]);

        return $payment;
    }

    /** What the wallet paid for this order (captured), for the order pages. */
    public static function paidFor(Order $order): Money
    {
        return Money::of((string) (Payment::where('order_id', $order->id)->where('method', self::METHOD)->sum('captured_amount') ?: '0'));
    }
}

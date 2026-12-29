<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Orders\Services\ParcelShares;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\CodSplit;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Payments\Services\RefundService;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Money going back to a customer whose order was partly paid from the wallet: the wallet part goes back FIRST (instantly, as a refund with
 * method `wallet`), and only what is left comes off the card payment or the cash still to collect (docs/api/WALLET.md, "Money going back").
 * Every method here does nothing (returns null / false) for an order without a wallet part, so the existing paths run unchanged.
 */
class WalletReturns
{
    public function __construct(private readonly RefundService $refunds, private readonly AuditLogger $audit) {}

    /** The order's wallet payment that still has money to give back, or null. */
    public function walletPayment(string $orderId, bool $lock = true): ?Payment
    {
        $q = Payment::where('order_id', $orderId)->where('method', WalletCheckout::METHOD)->whereIn('status', [PS::Paid->value, PS::PartiallyRefunded->value]);
        $p = ($lock ? $q->lockForUpdate() : $q)->first();

        return $p !== null && $p->refundableNow()->isPositive() ? $p : null;
    }

    /** What the wallet still pays for this order: captured less what went back. */
    public static function walletNet(Order $order): Money
    {
        return Payment::where('order_id', $order->id)->where('method', WalletCheckout::METHOD)->get()
            ->reduce(fn (Money $c, Payment $p) => $c->plus($p->refundableNow()), Money::zero());
    }

    /** A refund request for $amount on the order of $payment, wallet part first. Returns the card / cash refund, or the wallet one when that covered it all. */
    public function request(Payment $payment, Money $amount, string $reasonCode, ?string $reason, ?User $actor, string $key, string $method = 'original', bool $system = false): Refund
    {
        $wallet = $payment->order_id ? $this->walletPayment($payment->order_id) : null;
        if ($wallet === null || $wallet->id === $payment->id) {
            return $this->refunds->request($payment, $amount, $reasonCode, $reason, $actor, $key, $wallet?->id === $payment->id ? WalletCheckout::METHOD : $method, $system);
        }
        $back = $wallet->refundableNow()->min($amount);
        $rest = $amount->minus($back);
        $walletRefund = $back->isPositive() ? $this->refunds->request($wallet, $back, $reasonCode, $reason, $actor, $key.':wallet', WalletCheckout::METHOD, $system) : null;
        $main = $rest->isPositive() ? $this->refunds->request($payment, $rest, $reasonCode, $reason, $actor, $key, $method, $system) : null;

        return $main ?? $walletRefund;
    }

    /**
     * One part of a split order was cancelled (PaymentService::parcelCancelled) and the order has a wallet part. The part's share of everything still
     * paid or owed is worked out on the wallet part and the card / cash together; the wallet part takes it first. True = handled here.
     *
     * @param  Collection<int, OrderFulfillment>  $live
     */
    public function parcelCancelled(Order $order, OrderFulfillment $f, Collection $live, ?User $actor, string $reason): bool
    {
        $wallet = $this->walletPayment($order->id);
        if ($wallet === null) {
            return false;
        }
        $main = Payment::where('order_id', $order->id)->where('method', '!=', WalletCheckout::METHOD)->orderByDesc('attempt')->lockForUpdate()->first();
        $settled = $main !== null && $main->status->isSettled();
        $open = $main !== null && in_array($main->method, ['cod', 'pay_at_pickup'], true) && in_array($main->status, [PS::Pending, PS::Processing], true);
        if ($main !== null && ! $settled && ! $open && in_array($main->status, [PS::Pending, PS::Processing, PS::Authorized], true)) {
            return false; // an online payment still waiting for the customer: its amount was fixed when they were sent to pay (as without a wallet)
        }
        $parts = $live->reject(fn (OrderFulfillment $p) => $p->status === FS::Returned)->push($f);
        if ($open) {
            $parts = $parts->reject(fn (OrderFulfillment $p) => in_array($p->status, [FS::Delivered, FS::PickedUp], true) && $p->id !== $f->id);
        }
        $walletLeft = $wallet->refundableNow();
        $mainLeft = $settled ? $main->refundableNow() : ($open ? Money::of($main->amount)->minus(Money::of($main->captured_amount))->max(Money::zero()) : Money::zero());
        $total = $walletLeft->plus($mainLeft);
        $share = $total->isPositive() ? (ParcelShares::split($total, $parts)[$f->id] ?? Money::zero()) : Money::zero();
        if (! $share->isPositive()) {
            return true;
        }
        $back = $share->min($walletLeft);
        $rest = $share->minus($back);
        $label = 'Part '.$f->number.' cancelled'.($reason !== '' ? ': '.$reason : '');
        if ($back->isPositive()) {
            $this->refunds->request($wallet, $back, 'order_cancelled', $label, $actor, 'parcel_cancel:'.$f->id.':wallet', WalletCheckout::METHOD, system: true);
        }
        if ($rest->isPositive() && $settled) {
            $this->refunds->request($main, $rest, 'order_cancelled', $label, $actor, 'parcel_cancel:'.$f->id, system: true);
        } elseif ($rest->isPositive() && $open) {
            $cancelled = (array) ($main->metadata['cancelled_parcels'] ?? []);
            $cancelled[] = ['fulfillment_id' => $f->id, 'amount' => $rest->toDecimal(), 'at' => now()->toIso8601String()];
            $main->forceFill(['amount' => Money::of($main->amount)->minus($rest)->max(Money::zero())->toDecimal(), 'metadata' => array_merge($main->metadata ?? [], ['cancelled_parcels' => $cancelled])])->save();
        }
        if ($open) {
            $captured = Money::of($main->captured_amount);
            if ($captured->isPositive() && $captured->greaterThanOrEqual(Money::of($main->amount))) {
                app(PaymentService::class)->markPaid($main, null, $captured);
            }
            CodSplit::refresh($order);
        }
        $this->audit->log('payment.parcel_cancelled', $wallet, [], ['fulfillment' => $f->number, 'to_wallet' => $back->toDecimal(), 'rest' => $rest->toDecimal()], actor: $actor);

        return true;
    }

    /**
     * An item adjustment of an order with a wallet part: what comes back, wallet first. Null = no wallet part (the adjustment's own sums stand).
     *
     * @return array{payment: ?Payment, refund: ?array{amount: Money, needs_approval: bool}, wallet: ?array{payment: Payment, amount: Money}}|null
     */
    public function adjustment(Order $order, Money $grandBefore, Money $grandAfter, bool $orderCancelled, bool $lock): ?array
    {
        $wallet = $this->walletPayment($order->id, $lock);
        if ($wallet === null) {
            return null;
        }
        $zero = Money::zero();
        $q = Payment::where('order_id', $order->id)->where('method', '!=', WalletCheckout::METHOD)->orderByDesc('attempt');
        $main = ($lock ? $q->lockForUpdate() : $q)->first();
        $settled = $main !== null && in_array($main->status, [PS::Paid, PS::PartiallyRefunded], true);
        $walletLeft = $wallet->refundableNow();
        if ($main === null || $settled) {
            $mainLeft = $settled ? $main->refundableNow() : $zero;
            $excess = $walletLeft->plus($mainLeft)->minus($orderCancelled ? $zero : $grandAfter)->max($zero);
            $back = $excess->min($walletLeft);
            $rest = $excess->minus($back)->min($mainLeft);
        } else {
            // Nothing captured on the other method yet (cash to collect): what the order no longer costs goes back to the wallet first.
            $back = ($orderCancelled ? $grandBefore : $grandBefore->minus($grandAfter))->max($zero)->min($walletLeft);
            $rest = $zero;
        }

        return [
            'payment' => $settled ? $main : null,
            'refund' => $rest->isPositive() ? ['amount' => $rest, 'needs_approval' => true] : null,
            'wallet' => $back->isPositive() ? ['payment' => $wallet, 'amount' => $back] : null,
        ];
    }

    /** Gives back the wallet part an adjustment worked out (instant). */
    public function giveBack(?array $part, string $reasonCode, string $reason, ?User $actor, string $key): ?Refund
    {
        if ($part === null || ! $part['amount']->isPositive()) {
            return null;
        }

        return $this->refunds->request($part['payment'], $part['amount'], $reasonCode, $reason, $actor, $key, WalletCheckout::METHOD, system: true);
    }
}

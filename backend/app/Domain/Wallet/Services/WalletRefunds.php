<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Identity\Models\User;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Settings\Services\Settings;
use App\Support\DomainException;
use App\Support\Money;

/**
 * Refunds to the wallet (docs/api/WALLET.md, "Refunds"). Used by RefundService, which keeps its one workflow:
 *  - money paid FROM the wallet always goes back to the wallet, credited at once (it never left the business);
 *  - staff may send any refund of a customer's payment "to the wallet (instant)": it is credited as soon as it is approved (dual control unchanged);
 *  - automatic refunds (a cancellation, an item adjustment) go where the setting `wallet.refund_destination` says (default: the original method).
 */
class WalletRefunds
{
    public const METHOD = 'wallet';

    public function __construct(private readonly WalletService $wallet, private readonly Settings $settings) {}

    /** The refund methods staff may pick (the wallet only while it is switched on). @return list<string> */
    public static function staffMethods(): array
    {
        return ['original', 'manual_cash', 'manual_bank_transfer', ...(app(WalletService::class)->enabled() ? [self::METHOD] : [])];
    }

    /** What a staff refund form starts on: the destination setting while the wallet is on, else the original method. */
    public static function defaultMethod(): string
    {
        return app(WalletService::class)->enabled() && app(Settings::class)->get('wallet.refund_destination', 'original') === self::METHOD ? self::METHOD : 'original';
    }

    /** The refund method to use for a refund of $p asked with $method. */
    public function destination(Payment $p, string $method, bool $system): string
    {
        if ($p->method === WalletCheckout::METHOD) {
            return self::METHOD;
        }
        if ($method === self::METHOD) {
            if (! $this->wallet->enabled() || ! $this->customerOf($p)) {
                throw new DomainException('wallet_unavailable', __('wallet.errors.unavailable'), 422);
            }

            return self::METHOD;
        }
        if ($system && $method === 'original' && $this->wallet->enabled() && $this->settings->get('wallet.refund_destination', 'original') === self::METHOD && $this->customerOf($p)) {
            return self::METHOD;
        }

        return $method;
    }

    /** Is this refund credited at once, without waiting for an approver? */
    public function instant(Payment $p, Refund $r, bool $system): bool
    {
        return $r->method === self::METHOD && ($p->method === WalletCheckout::METHOD || $system);
    }

    /** Credits the refund to the customer's wallet (once: keyed by the refund) and returns the ledger reference. */
    public function credit(Refund $r, Payment $p, ?User $actor): string
    {
        $user = $this->customerOf($p) ?? throw new DomainException('wallet_unavailable', __('wallet.errors.unavailable'), 422);
        $entry = $this->wallet->credit($user, Money::of((string) $r->amount), $p->method === WalletCheckout::METHOD ? 'order_payment_reversal' : 'refund',
            'Refund '.$r->number.' ('.$r->reason_code.')', 'refund:'.$r->id, $actor, ['order_id' => $r->order_id, 'refund_id' => $r->id]);

        return 'WE-'.$entry->id;
    }

    private function customerOf(Payment $p): ?User
    {
        $user = $p->user_id ? User::find($p->user_id) : null;

        return $user !== null && $user->isCustomer() ? $user : null;
    }
}

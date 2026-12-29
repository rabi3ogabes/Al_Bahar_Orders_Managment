<?php

namespace App\Domain\Companies\Services;

use App\Domain\Checkout\Data\Quote;
use App\Domain\Checkout\Data\QuoteLine;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Support\Money;

/**
 * Checkout "for the company" (docs/api/COMPANY_ACCOUNTS.md, section "Checkout"). Three hooks, each called from ONE place:
 *  - QuoteService, once the lines are priced:   apply()          — who the order is for, the PO number, and the company prices;
 *  - QuoteService, with the payment methods:    paymentMethod()  — `on_account` when the owner allows it;
 *  - CheckoutService, once the order exists:    attach()         — the company on the order and, on account, the debit (limit checked under a lock).
 * Nothing the client sends about prices or credit is trusted: only `for_company` (a wish) and `po_number` (a label).
 */
final class CompanyCheckout
{
    public const PO_MAX = 40;

    public function __construct(
        private readonly CompanySettings $settings,
        private readonly CompanyAccess $access,
        private readonly CompanyPricing $pricing,
        private readonly CompanyLedger $ledger,
    ) {}

    /** @param  array<string, mixed>  $o  the quote options */
    public function apply(Quote $q, User $user, array $o): void
    {
        if (! filter_var($o['for_company'] ?? false, FILTER_VALIDATE_BOOL)) {
            return;
        }
        if (! $this->settings->enabled()) {
            $q->error('feature_disabled');

            return;
        }
        $member = $this->access->activeMembership($user);
        if ($member === null || $member->company === null) {
            $q->error('company_checkout_unavailable');

            return;
        }
        $q->company = $member->company;
        $po = trim(preg_replace('/\s+/u', ' ', (string) ($o['po_number'] ?? '')) ?? '');
        $q->poNumber = $po !== '' ? mb_substr($po, 0, self::PO_MAX) : null;

        $lines = $q->lines();
        $this->pricing->prime($q->company, $lines->map(fn (QuoteLine $l) => $l->variant));
        foreach ($q->plans as $plan) {
            $plan->lines = array_map(function (QuoteLine $l) use ($q) {
                $price = $q->company ? $this->pricing->price($q->company, $l->variant, $l->price) : null;
                if ($price === null) {
                    return $l;
                }
                $priced = new QuoteLine($l->key, $l->variant, $l->branch, $l->quantity, $price);
                $priced->assemblyFee = $l->assemblyFee;

                return $priced;
            }, $plan->lines);
        }
    }

    /** Adds `on_account` to the quote's payment methods (only for a company order, and only while the owner allows paying on account). */
    public function paymentMethod(Quote $q, Money $grand): void
    {
        if ($q->company === null || ! $this->settings->payOnAccount()) {
            return;
        }
        $state = $this->ledger->onAccountState($q->company, $grand);
        $q->onAccount = $state;
        $q->paymentMethods[] = ['code' => CompanyLedger::METHOD, 'available' => $state['available'], 'reason' => $state['reason'],
            'credit' => ['limit' => $state['credit_limit']->jsonSerialize(), 'available' => $state['available_credit']->jsonSerialize(), 'terms_days' => $state['terms_days']]];
        // Chosen but refused for a reason the customer can act on: say which, in plain words (the generic "not available" follows).
        if ($q->paymentMethod === CompanyLedger::METHOD && in_array($state['reason'], ['credit_limit_reached', 'account_overdue'], true)) {
            $q->error((string) $state['reason'], ['available' => $state['available_credit']->jsonSerialize()]);
        }
    }

    /** Ties the new order to the company (inside the order transaction) and, on account, writes its debit after checking the limit again. */
    public function attach(Order $order, Quote $q): void
    {
        if ($q->company === null) {
            return;
        }
        if ($order->payment_method === CompanyLedger::METHOD) {
            $this->ledger->assertCanCharge($q->company->id, Money::of($order->grand_total));
        }
        $order->forceFill(['company_id' => $q->company->id, 'company_snapshot' => $q->company->snapshot(), 'po_number' => $q->poNumber])->save();
        $this->ledger->syncOrder($order);
    }
}

<?php

namespace App\Domain\RepeatOrders\Support;

use App\Domain\Checkout\Data\AppliedDiscount;
use App\Domain\Checkout\Data\QuoteLine;
use App\Support\Money;

/**
 * Subscribe & save: a percentage off what each line still costs after deals and promotions, only on an order a repeat order places
 * (docs/api/REPEAT_ORDERS.md). It is added to each line's discount (so tax, the invoice lines and refunds follow it) and shown on the
 * order and invoice as its own promotion line ("Repeat order saving 5%").
 */
final class RepeatDiscount
{
    /** @param list<QuoteLine> $lines */
    public static function apply(array $lines, int $percent): ?AppliedDiscount
    {
        if ($percent <= 0) {
            return null;
        }
        $percent = min($percent, 50); // a safety net: the dashboard allows 0 to 30
        $total = Money::zero();
        $allocations = [];
        foreach ($lines as $line) {
            $base = $line->subtotal()->minus($line->discount);
            if (! $base->isPositive()) {
                continue;
            }
            $amount = $base->percent($percent);
            if (! $amount->isPositive()) {
                continue;
            }
            $line->discount = $line->discount->plus($amount);
            $allocations[$line->key] = $amount;
            $total = $total->plus($amount);
        }
        if (! $total->isPositive()) {
            return null;
        }

        return AppliedDiscount::forRepeat(self::labels($percent), $total, $allocations);
    }

    /** @return array<string, string> locale => the line's label */
    public static function labels(int $percent): array
    {
        return ['en' => trans('repeat_orders.discount_label', ['percent' => $percent], 'en'), 'ar' => trans('repeat_orders.discount_label', ['percent' => $percent], 'ar')];
    }
}

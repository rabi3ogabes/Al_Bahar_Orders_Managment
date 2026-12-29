<?php

namespace App\Domain\Checkout\Data;

use App\Domain\Deals\Models\Deal;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\Promotion;
use App\Support\Money;

/**
 * One discount on a quote: a promotion / coupon (`source` "promotion") or the deal prices of one deal (`source` "deal": no promotion, no coupon).
 */
final class AppliedDiscount
{
    public const PROMOTION = 'promotion';

    public const DEAL = 'deal';

    /** The subscribe & save discount of an order placed by a repeat order (no promotion, no deal: a label only, see RepeatDiscount). */
    public const REPEAT = 'repeat';

    /** @param array<string, Money> $allocations lineKey → amount */
    public function __construct(
        public readonly ?Promotion $promotion,
        public readonly ?Coupon $coupon,
        public readonly Money $amount,
        public readonly array $allocations = [],
        public readonly bool $freeDelivery = false,
        public ?Money $deliveryDiscount = null,
        public readonly ?Deal $deal = null,
        /** @var array<string, string>|null locale => label, for a discount that is neither a deal nor a promotion */
        public readonly ?array $labels = null,
    ) {
        $this->deliveryDiscount ??= Money::zero();
    }

    /**
     * The deal prices of one deal as a discount: `$amount` is what the customer saves on its units, split per line in `$allocations`.
     *
     * @param  array<string, Money>  $allocations  lineKey → amount
     */
    public static function forDeal(Deal $deal, Money $amount, array $allocations): self
    {
        return new self(null, null, $amount, $allocations, false, null, $deal);
    }

    /**
     * The subscribe & save discount of a repeat order: a label in each language and the amount split per line.
     *
     * @param  array<string, string>  $labels  locale => label
     * @param  array<string, Money>  $allocations  lineKey → amount
     */
    public static function forRepeat(array $labels, Money $amount, array $allocations): self
    {
        return new self(null, null, $amount, $allocations, false, null, null, $labels);
    }

    public function source(): string
    {
        return $this->deal !== null ? self::DEAL : ($this->promotion === null && $this->labels !== null ? self::REPEAT : self::PROMOTION);
    }

    /** The id of whatever made the discount (the deal or the promotion): what a quote hash is built from. */
    public function sourceId(): string
    {
        return (string) ($this->deal?->id ?? $this->promotion?->id ?? ($this->labels !== null ? self::REPEAT : ''));
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($this->deal?->localized('name', $locale) ?? $this->promotion?->localized('name', $locale)
            ?? ($this->labels[$locale] ?? $this->labels['en'] ?? ''));
    }

    public function toArray(): array
    {
        return [
            'source' => $this->source(),
            'promotion_id' => $this->promotion?->id,
            'deal_id' => $this->deal?->id,
            'label' => $this->label(),
            'code' => $this->coupon?->code,
            'amount' => $this->amount->plus($this->deliveryDiscount)->jsonSerialize(),
            'free_delivery' => $this->freeDelivery,
        ];
    }
}

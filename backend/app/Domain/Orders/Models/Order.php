<?php

namespace App\Domain\Orders\Models;

use App\Domain\Companies\Models\Company;
use App\Domain\Identity\Models\User;
use App\Domain\Marketing\Models\OrderCoupon;
use App\Domain\Payments\Models\Payment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /**
     * Ways of paying that are settled BEFORE the order is prepared: online by card (SADAD), and a Fawran bank transfer a person verifies
     * (docs/api/FAWRAN.md). Such an order waits in pending_payment, its branch cannot move it, and it is cancelled when the time to pay runs out.
     */
    public const PREPAID_METHODS = ['sadad', 'fawran'];

    /** The customer still has to pay before the branch may prepare the order (a prepaid method, not paid yet). */
    public function awaitsPrepayment(): bool
    {
        return in_array($this->payment_method, self::PREPAID_METHODS, true) && ! $this->payment_status->isSettled();
    }

    /** The customer's second number is for the delivery driver and the order's branch staff only: it never appears in a raw model dump or a customer payload. */
    protected $hidden = ['alternate_phone'];

    protected $casts = ['address_snapshot' => 'array', 'company_snapshot' => 'array', 'fee_breakdown' => 'array', 'tax_snapshot' => 'array', 'placed_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'payment_due_at' => 'immutable_datetime', 'status' => 'App\Domain\Orders\Enums\OrderStatus', 'payment_status' => 'App\Domain\Payments\Enums\PaymentStatus', 'loyalty_points_redeemed' => 'integer', 'adjustment_count' => 'integer'];

    /**
     * What the order's products added to its delivery fee (docs/api/CHECKOUT_FEES_V2.md section 3), as stored when it was placed (and shrunk by an
     * adjustment that took such a product away). Only entries that still cost something. Orders placed before the fee existed have none.
     *
     * @return list<array<string, mixed>>
     */
    public function deliveryExtras(): array
    {
        $lines = (array) data_get($this->fee_breakdown, 'extra_delivery.lines', []);

        return array_values(array_filter($lines, fn ($l) => is_array($l) && Money::of((string) ($l['amount'] ?? '0'))->isPositive()));
    }

    /** The part of `delivery_fee_total` that comes from products with an extra delivery fee. */
    public function extraDeliveryFee(): Money
    {
        return Money::of((string) data_get($this->fee_breakdown, 'extra_delivery.amount', '0'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The company the order was placed for (docs/api/COMPANY_ACCOUNTS.md); null for a personal order. @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_staff_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderFulfillment, $this> */
    public function fulfillments(): HasMany
    {
        return $this->hasMany(OrderFulfillment::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /** @return HasMany<OrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class);
    }

    /** @return HasMany<OrderCancellation, $this> */
    public function cancellations(): HasMany
    {
        return $this->hasMany(OrderCancellation::class);
    }

    /** @return HasOne<OrderInvoice, $this> the latest revision of the invoice */
    public function invoice(): HasOne
    {
        return $this->hasOne(OrderInvoice::class)->ofMany('revision', 'max');
    }

    /** @return HasMany<OrderInvoice, $this> every revision, oldest first */
    public function invoices(): HasMany
    {
        return $this->hasMany(OrderInvoice::class)->orderBy('revision');
    }

    /** @return HasMany<OrderRevision, $this> item adjustments made while the order was prepared, oldest first */
    public function revisions(): HasMany
    {
        return $this->hasMany(OrderRevision::class)->orderBy('number');
    }

    public function wasAdjusted(): bool
    {
        return (int) $this->adjustment_count > 0;
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<OrderCoupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(OrderCoupon::class);
    }

    public function money(string $field): Money
    {
        return Money::of($this->getAttribute($field) ?? '0', $this->currency ?? 'QAR');
    }

    /** Branches involved in this order (via fulfillments) — used for branch-scoped authorization. */
    public function branchIds(): array
    {
        return ($this->relationLoaded('fulfillments') ? $this->fulfillments : $this->fulfillments()->get(['id', 'branch_id']))->pluck('branch_id')->unique()->values()->all();
    }
}

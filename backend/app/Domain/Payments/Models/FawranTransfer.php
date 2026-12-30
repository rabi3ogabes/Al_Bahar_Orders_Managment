<?php

namespace App\Domain\Payments\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Fawran bank transfer the customer reported for one payment attempt of an order (docs/api/FAWRAN.md).
 * submitted (waiting for a person to check the bank account) → verified | rejected. Never changed after the decision.
 *
 * @property string $id
 * @property string $payment_id
 * @property string $order_id
 * @property string|null $branch_id
 * @property string|null $user_id
 * @property string $expected_amount
 * @property string $reported_amount
 * @property string $sender_name
 * @property string $sender_account_hint
 * @property string|null $sender_bank
 * @property string|null $bank_reference
 * @property CarbonImmutable|null $sent_at
 * @property string|null $receipt_disk
 * @property string|null $receipt_path
 * @property string $status
 * @property string|null $received_amount
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $reject_reason
 * @property string|null $review_note
 * @property CarbonImmutable|null $staff_alerted_at
 * @property CarbonImmutable|null $admin_alerted_at
 * @property int $lock_version
 * @property string $source
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class FawranTransfer extends Model
{
    use HasFactory, HasUuids;

    public const SUBMITTED = 'submitted';

    public const VERIFIED = 'verified';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::SUBMITTED, self::VERIFIED, self::REJECTED];

    /** Who wrote the report: the customer (app or web store), finance from the bank statement (docs/api/FAWRAN.md, "Bank statement matching"), or the
     *  branch / an admin from the order itself after checking the bank account ("Staff payment actions on the order"). */
    public const SOURCE_CUSTOMER = 'customer';

    public const SOURCE_STATEMENT = 'statement';

    public const SOURCE_STAFF = 'staff';

    /** Why staff could not confirm a transfer: the customer sees the reason (in their language) and may report again. */
    public const REJECT_REASONS = ['not_received', 'wrong_amount', 'wrong_reference', 'unreadable_receipt', 'other'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::SUBMITTED, 'lock_version' => 0, 'source' => self::SOURCE_CUSTOMER];

    /** The receipt's place on the private disk is never sent anywhere (API, Livewire state, logs). */
    protected $hidden = ['receipt_disk', 'receipt_path'];

    protected $casts = [
        'sent_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime', 'staff_alerted_at' => 'immutable_datetime',
        'admin_alerted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        'lock_version' => 'integer',
    ];

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isWaiting(): bool
    {
        return $this->status === self::SUBMITTED;
    }

    public function hasReceipt(): bool
    {
        return $this->receipt_path !== null && $this->receipt_path !== '';
    }

    public function expected(): Money
    {
        return Money::of($this->expected_amount);
    }

    public function reported(): Money
    {
        return Money::of($this->reported_amount);
    }

    /** The customer reported exactly the amount the order asks for. */
    public function amountMatches(): bool
    {
        return $this->reported()->equals($this->expected());
    }

    /** Whole minutes since the customer reported it (until a decision, then until the decision). */
    public function waitingMinutes(?CarbonImmutable $now = null): int
    {
        $end = $this->reviewed_at ?? $now ?? CarbonImmutable::now();

        return max(0, intdiv($end->getTimestamp() - ($this->created_at ?? $end)->getTimestamp(), 60));
    }
}

<?php

namespace App\Domain\Payments\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One transaction read from a bank statement (docs/api/FAWRAN.md, "Bank statement matching").
 *
 * status: debit (money out: never a candidate) | invalid (its date or amount could not be read) | duplicate (the same line was already read, in this
 * file or an earlier one: never matched) | open (a credit waiting for a person, with or without a suggestion) | confirmed (it paid a Fawran transfer:
 * used, never again) | not_customer (a person said it is not a customer payment).
 *
 * @property string $id
 * @property string $bank_statement_id
 * @property int $line_no
 * @property CarbonImmutable|null $booked_at
 * @property CarbonImmutable|null $booked_on
 * @property bool $has_time
 * @property string|null $direction
 * @property string|null $amount
 * @property string|null $balance
 * @property string|null $description
 * @property string|null $reference
 * @property string|null $sender_name
 * @property list<string>|null $raw
 * @property string|null $fingerprint
 * @property string|null $duplicate_of
 * @property string $status
 * @property string|null $problem
 * @property string|null $match_kind
 * @property string|null $fawran_transfer_id
 * @property string|null $order_id
 * @property int|null $score
 * @property string|null $confidence
 * @property list<string>|null $reasons
 * @property bool $manual
 * @property string|null $result
 * @property string|null $result_code
 * @property string|null $result_message
 * @property string|null $note
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class BankStatementLine extends Model
{
    use HasUuids;

    public const DEBIT = 'debit';

    public const INVALID = 'invalid';

    public const DUPLICATE = 'duplicate';

    public const OPEN = 'open';

    public const CONFIRMED = 'confirmed';

    public const NOT_CUSTOMER = 'not_customer';

    public const STATUSES = [self::DEBIT, self::INVALID, self::DUPLICATE, self::OPEN, self::CONFIRMED, self::NOT_CUSTOMER];

    public const KIND_TRANSFER = 'transfer';

    public const KIND_ORDER = 'order';

    public const CONFIDENCES = ['high', 'medium', 'low'];

    protected $guarded = ['id'];

    protected $attributes = ['manual' => false, 'has_time' => false];

    protected $casts = [
        'line_no' => 'integer', 'booked_at' => 'immutable_datetime', 'booked_on' => 'immutable_date', 'has_time' => 'boolean', 'raw' => 'array',
        'score' => 'integer', 'reasons' => 'array', 'manual' => 'boolean', 'decided_at' => 'immutable_datetime',
        'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<BankStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /** @return BelongsTo<FawranTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(FawranTransfer::class, 'fawran_transfer_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<BankStatementLine, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function money(): Money
    {
        return Money::of((string) ($this->amount ?? '0'));
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** A credit waiting for a person with a suggestion to confirm. */
    public function hasSuggestion(): bool
    {
        return $this->status === self::OPEN && $this->match_kind !== null;
    }
}

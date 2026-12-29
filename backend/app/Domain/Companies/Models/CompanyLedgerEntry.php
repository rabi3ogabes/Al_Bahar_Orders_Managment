<?php

namespace App\Domain\Companies\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a company account. Append-only (a database trigger refuses UPDATE and DELETE): a mistake is corrected by a new line.
 * debit = the company owes more (an order on account, an order that grew); credit = it owes less (a payment, a cancellation, a refund).
 *
 * @property string $id
 * @property string $company_id
 * @property string $type
 * @property string $direction
 * @property string $amount
 * @property string|null $order_id
 * @property string|null $method
 * @property string|null $reference
 * @property CarbonImmutable $entry_date
 * @property CarbonImmutable|null $due_date
 * @property string|null $note
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 */
class CompanyLedgerEntry extends Model
{
    use HasUuids;

    public const TYPES = ['order', 'order_change', 'cancellation', 'refund', 'payment', 'adjustment'];

    public const METHODS = ['bank_transfer', 'fawran', 'cheque', 'cash'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'decimal:2', 'entry_date' => 'immutable_date', 'due_date' => 'immutable_date', 'created_at' => 'immutable_datetime'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function money(): Money
    {
        return Money::of($this->amount);
    }

    /** The amount with its sign: positive for a debit, negative for a credit. */
    public function signed(): Money
    {
        return $this->direction === 'debit' ? $this->money() : Money::zero()->minus($this->money());
    }
}

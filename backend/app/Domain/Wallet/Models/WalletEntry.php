<?php

namespace App\Domain\Wallet\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the wallet ledger. Append-only: the database refuses an update or a delete (trigger wallet_entries_append_only). */
class WalletEntry extends Model
{
    public const UPDATED_AT = null;

    public const SOURCES = ['refund', 'order_payment', 'order_payment_reversal', 'referral_reward', 'goodwill', 'correction', 'expiry', 'fawran_overpayment'];

    protected $guarded = ['id'];

    protected $casts = ['expires_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];

    public function isCredit(): bool
    {
        return $this->direction === 'credit';
    }
}

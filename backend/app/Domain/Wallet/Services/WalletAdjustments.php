<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Models\WalletAdjustment;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Manual wallet credits and debits by staff (docs/api/WALLET.md, "Manual adjustments").
 *
 *  - Needs the permission wallet.adjust and a reason; every step is in the audit log.
 *  - Up to the amount `wallet.approval_above` (default QAR 500) it is applied at once. Above it, it waits until a SECOND admin with wallet.approve
 *    approves it (never the one who asked). 0 = every adjustment needs a second admin.
 *  - A debit can never take the wallet below zero (checked again when it is approved).
 */
class WalletAdjustments
{
    public const CREDIT_SOURCES = ['goodwill', 'correction'];

    public function __construct(private readonly WalletService $wallet, private readonly Settings $settings, private readonly AuditLogger $audit, private readonly AccessControl $access) {}

    public function threshold(): Money
    {
        return Money::of((string) ($this->settings->get('wallet.approval_above', '500.00') ?: '0'));
    }

    public function needsApproval(Money $amount): bool
    {
        $limit = $this->threshold();

        return ! $limit->isPositive() || $amount->greaterThan($limit);
    }

    public function request(User $customer, string $direction, Money $amount, string $reason, User $staff, string $source = 'goodwill', ?string $key = null): WalletAdjustment
    {
        if (! $this->access->allowsGlobally($staff, 'wallet.adjust')) {
            throw DomainException::make('forbidden', 403);
        }
        if (! $customer->isCustomer() || ! in_array($direction, ['credit', 'debit'], true) || ! $amount->isPositive() || mb_strlen(trim($reason)) < 3) {
            throw new DomainException('wallet_adjustment_invalid', __('wallet.errors.adjustment_invalid'), 422);
        }
        $source = $direction === 'debit' ? 'correction' : (in_array($source, self::CREDIT_SOURCES, true) ? $source : 'goodwill');
        if ($key !== null && ($existing = WalletAdjustment::where('idempotency_key', $key)->first())) {
            return $existing;
        }
        if ($direction === 'debit' && $amount->greaterThan($this->wallet->balance($customer))) {
            throw new DomainException('wallet_insufficient', __('wallet.errors.insufficient', ['balance' => $this->wallet->balance($customer)->format()]), 409);
        }

        try {
            return DB::transaction(function () use ($customer, $direction, $amount, $reason, $staff, $source, $key) {
                $adj = WalletAdjustment::create(['user_id' => $customer->id, 'direction' => $direction, 'source' => $source, 'amount' => $amount->toDecimal(),
                    'reason' => mb_substr(trim($reason), 0, 500), 'status' => 'pending', 'requested_by' => $staff->id, 'idempotency_key' => $key]);
                $this->audit->log('wallet.adjustment_requested', $adj, [], ['direction' => $direction, 'amount' => $adj->amount, 'source' => $source, 'reason' => $adj->reason,
                    'needs_approval' => $this->needsApproval($amount)], ['customer' => $customer->id], actor: $staff);

                return $this->needsApproval($amount) ? $adj : $this->apply($adj, $customer, $staff, null);
            });
        } catch (UniqueConstraintViolationException) {
            return WalletAdjustment::where('idempotency_key', $key)->firstOrFail();
        }
    }

    /** A second admin approves a waiting adjustment (never the one who asked for it). */
    public function approve(WalletAdjustment $adjustment, User $approver, ?string $note = null): WalletAdjustment
    {
        if (! $this->access->allowsGlobally($approver, 'wallet.approve')) {
            throw DomainException::make('forbidden', 403);
        }

        return DB::transaction(function () use ($adjustment, $approver, $note) {
            $adj = WalletAdjustment::whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            if ($adj->status !== 'pending') {
                throw new DomainException('wallet_adjustment_decided', __('wallet.errors.adjustment_decided'), 409);
            }
            if ($adj->requested_by === $approver->id) {
                throw new DomainException('wallet_self_approval', __('wallet.errors.self_approval'), 403);
            }
            $adj->decision_note = $note !== null ? mb_substr(trim($note), 0, 500) : null;

            return $this->apply($adj, User::findOrFail($adj->user_id), User::find($adj->requested_by) ?? $approver, $approver);
        });
    }

    public function reject(WalletAdjustment $adjustment, User $approver, string $note): WalletAdjustment
    {
        if (! $this->access->allowsGlobally($approver, 'wallet.approve') && ! ($adjustment->requested_by === $approver->id && $this->access->allowsGlobally($approver, 'wallet.adjust'))) {
            throw DomainException::make('forbidden', 403); // the asker may withdraw their own request
        }

        return DB::transaction(function () use ($adjustment, $approver, $note) {
            $adj = WalletAdjustment::whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            if ($adj->status !== 'pending') {
                throw new DomainException('wallet_adjustment_decided', __('wallet.errors.adjustment_decided'), 409);
            }
            $adj->update(['status' => 'rejected', 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => mb_substr(trim($note), 0, 500)]);
            $this->audit->log('wallet.adjustment_rejected', $adj, ['status' => 'pending'], ['status' => 'rejected', 'note' => $adj->decision_note], actor: $approver);

            return $adj;
        });
    }

    private function apply(WalletAdjustment $adj, User $customer, User $staff, ?User $approver): WalletAdjustment
    {
        $amount = Money::of((string) $adj->amount);
        $ref = ['reference_type' => 'wallet_adjustment', 'reference_id' => $adj->id];
        $entry = $adj->direction === 'credit'
            ? $this->wallet->credit($customer, $amount, $adj->source, $adj->reason, 'adjustment:'.$adj->id, $staff, $ref, $approver)
            : $this->wallet->debit($customer, $amount, 'correction', $adj->reason, 'adjustment:'.$adj->id, $staff, $ref, $approver);
        $adj->forceFill(['status' => 'applied', 'wallet_entry_id' => $entry->id] + ($approver ? ['decided_by' => $approver->id, 'decided_at' => now()] : []))->save();
        if ($approver) {
            $this->audit->log('wallet.adjustment_approved', $adj, ['status' => 'pending'], ['status' => 'applied', 'note' => $adj->decision_note], actor: $approver);
        }

        return $adj;
    }
}

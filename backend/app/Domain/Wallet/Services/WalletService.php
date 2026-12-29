<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Settings\Services\Settings;
use App\Domain\Wallet\Models\WalletAccount;
use App\Domain\Wallet\Models\WalletEntry;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The customer wallet, "Al Bahar wallet" (docs/api/WALLET.md). The ONE place that moves wallet money.
 *
 *  - Every movement is a line of the append-only ledger (wallet_entries) and changes the account's cached balance in the same transaction,
 *    under a row lock on the account (and a lock_version check on top), so two movements can never both read the old balance.
 *  - The balance can never go below zero: a debit larger than the balance is refused (and the database refuses it too: wallet_balance_check).
 *  - A movement with an idempotency key happens once: a retry with the same key returns the first line.
 *  - Money that belongs to the customer always comes back to the wallet, even after an admin switched the wallet off: the switch only hides the
 *    wallet and stops new payments with it (enabled()).
 *
 * Other features add money with credit(): a refund to the wallet, a referral reward, a Fawran overpayment.
 */
class WalletService
{
    /** Sources that may add money; the debits are order_payment, correction and expiry. */
    public const CREDIT_SOURCES = ['refund', 'order_payment_reversal', 'referral_reward', 'goodwill', 'correction', 'fawran_overpayment'];

    public const DEBIT_SOURCES = ['order_payment', 'correction', 'expiry'];

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('wallet.enabled', false);
    }

    /** The customer's account (made the first time it is needed). */
    public function account(User|string $user): WalletAccount
    {
        $id = $user instanceof User ? $user->id : $user;

        return WalletAccount::firstOrCreate(['user_id' => $id]);
    }

    public function balance(User|string $user): Money
    {
        $id = $user instanceof User ? $user->id : $user;

        return Money::of((string) (WalletAccount::where('user_id', $id)->value('balance') ?? '0'));
    }

    /**
     * Add money to the wallet.
     *
     * @param  array{order_id?: ?string, refund_id?: ?string, reference_type?: ?string, reference_id?: ?string}  $ref
     */
    public function credit(User $user, Money $amount, string $source, string $reason, ?string $idempotencyKey = null, ?User $actor = null, array $ref = [], ?User $approvedBy = null, bool $notify = true): WalletEntry
    {
        if (! in_array($source, self::CREDIT_SOURCES, true)) {
            throw new \InvalidArgumentException("Unknown wallet credit source [{$source}].");
        }

        return $this->post('credit', $user, $amount, $source, $reason, $idempotencyKey, $actor, $ref, $approvedBy, $notify);
    }

    /** @param  array{order_id?: ?string, refund_id?: ?string, reference_type?: ?string, reference_id?: ?string}  $ref */
    public function debit(User $user, Money $amount, string $source, string $reason, ?string $idempotencyKey = null, ?User $actor = null, array $ref = [], ?User $approvedBy = null, bool $notify = true): WalletEntry
    {
        if (! in_array($source, self::DEBIT_SOURCES, true)) {
            throw new \InvalidArgumentException("Unknown wallet debit source [{$source}].");
        }

        return $this->post('debit', $user, $amount, $source, $reason, $idempotencyKey, $actor, $ref, $approvedBy, $notify);
    }

    private function post(string $direction, User $user, Money $amount, string $source, string $reason, ?string $key, ?User $actor, array $ref, ?User $approvedBy, bool $notify): WalletEntry
    {
        if (! $amount->isPositive()) {
            throw new DomainException('wallet_amount_invalid', __('wallet.errors.amount_invalid'), 422);
        }
        $account = $this->account($user);
        $isNew = false;

        $entry = DB::transaction(function () use ($direction, $user, $amount, $source, $reason, $key, $actor, $ref, $approvedBy, $account, &$isNew) {
            $acc = WalletAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($key !== null && ($existing = WalletEntry::where('idempotency_key', $key)->first())) {
                if ($existing->user_id !== $user->id || $existing->direction !== $direction) {
                    throw DomainException::make('idempotency_key_reused', 409);
                }

                return $existing;
            }
            $before = Money::of((string) $acc->balance);
            $after = $direction === 'credit' ? $before->plus($amount) : $before->minus($amount);
            if ($after->isNegative()) {
                throw new DomainException('wallet_insufficient', __('wallet.errors.insufficient', ['balance' => $before->format($user->preferredLocale())]), 409, ['balance' => $before->jsonSerialize()]);
            }
            $days = (int) $this->settings->get('wallet.expiry_days', 0);
            $entry = WalletEntry::create([
                'wallet_account_id' => $acc->id, 'user_id' => $user->id, 'direction' => $direction, 'source' => $source,
                'amount' => $amount->toDecimal(), 'balance_after' => $after->toDecimal(),
                'order_id' => $ref['order_id'] ?? null, 'refund_id' => $ref['refund_id'] ?? null,
                'reference_type' => $ref['reference_type'] ?? null, 'reference_id' => isset($ref['reference_id']) ? (string) $ref['reference_id'] : null,
                'reason' => mb_substr(trim($reason), 0, 500), 'actor_id' => $actor?->id, 'approved_by' => $approvedBy?->id, 'idempotency_key' => $key,
                'expires_at' => $direction === 'credit' && $days > 0 ? now()->addDays($days) : null,
            ]);
            // The lock already serialises writers; the version check makes any path that forgot it fail loudly instead of losing a movement.
            $moved = WalletAccount::whereKey($acc->id)->where('lock_version', $acc->lock_version)->update([
                'balance' => $after->toDecimal(),
                $direction === 'credit' ? 'lifetime_credited' : 'lifetime_debited' => Money::of((string) ($direction === 'credit' ? $acc->lifetime_credited : $acc->lifetime_debited))->plus($amount)->toDecimal(),
                'lock_version' => $acc->lock_version + 1,
                'updated_at' => now(),
            ]);
            if ($moved !== 1) {
                throw new DomainException('wallet_busy', __('wallet.errors.busy'), 409);
            }
            $this->audit->log('wallet.'.($direction === 'credit' ? 'credited' : 'debited'), $acc, ['balance' => $before->toDecimal()], ['balance' => $after->toDecimal(), 'amount' => $amount->toDecimal()],
                ['source' => $source, 'reason' => $entry->reason, 'order_id' => $entry->order_id, 'entry_id' => $entry->id] + ($approvedBy ? ['approved_by' => $approvedBy->id] : []), actor: $actor);
            $isNew = true;

            return $entry;
        });

        // The customer hears about money added to (or taken from) the wallet by anything but their own order payment; the notification controls decide the channels.
        if ($notify && $isNew && $source !== 'order_payment') {
            $id = $entry->id;
            DB::afterCommit(fn () => rescue(fn () => $this->announce($id), report: true));
        }

        return $entry;
    }

    private function announce(int $entryId): void
    {
        $entry = WalletEntry::find($entryId);
        $user = $entry ? User::find($entry->user_id) : null;
        if (! $entry || ! $user) {
            return;
        }
        $locale = $user->preferredLocale();
        app(NotificationService::class)->notify($user, $entry->isCredit() ? 'wallet.credited' : 'wallet.debited', [
            'amount' => Money::of((string) $entry->amount)->format($locale),
            'balance' => Money::of((string) $entry->balance_after)->format($locale),
            'reason' => __('wallet.source.'.$entry->source, [], $locale),
            'deep_link' => 'albahar://wallet',
        ]);
    }

    /** Does the cached balance equal the ledger? (The consistency check: wallet:verify and the tests.) */
    public function consistent(WalletAccount $account): bool
    {
        $sum = DB::table('wallet_entries')->where('wallet_account_id', $account->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE -amount END), 0) AS net")->value('net');
        $last = WalletEntry::where('wallet_account_id', $account->id)->orderByDesc('id')->value('balance_after');

        return Money::of((string) $sum)->equals(Money::of((string) $account->fresh()->balance))
            && ($last === null || Money::of((string) $last)->equals(Money::of((string) $account->fresh()->balance)));
    }

    /**
     * The whole-ledger check (wallet:verify nightly, Finance > Customer wallets): ids of accounts whose cached balance is not the sum of their ledger.
     * Empty on a healthy system.
     *
     * @return list<string>
     */
    public function drifted(): array
    {
        return DB::table('wallet_accounts as a')
            ->whereRaw("a.balance <> COALESCE((SELECT SUM(CASE WHEN e.direction = 'credit' THEN e.amount ELSE -e.amount END) FROM wallet_entries e WHERE e.wallet_account_id = a.id), 0)")
            ->pluck('a.id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * Expire wallet credit that reached its end date (only when the expiry setting is on). Spending uses the soonest-ending credit first, so what is
     * still unspent of the expired credit is: what expired, minus everything ever taken out (payments, corrections, earlier expiries). Never more
     * than the balance.
     */
    public function expireDue(): int
    {
        if ((int) $this->settings->get('wallet.expiry_days', 0) <= 0) {
            return 0;
        }
        $n = 0;
        // Only accounts that still hold expired credit (expired credit larger than all that was ever taken out).
        $ids = WalletEntry::query()->groupBy('wallet_account_id')
            ->havingRaw("SUM(CASE WHEN direction = 'credit' AND expires_at IS NOT NULL AND expires_at <= ? THEN amount ELSE 0 END) > SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END)", [now()])
            ->limit(500)->pluck('wallet_account_id');
        foreach ($ids as $accountId) {
            $acc = WalletAccount::find($accountId);
            $user = $acc ? User::find($acc->user_id) : null;
            if (! $acc || ! $user) {
                continue;
            }
            $expired = Money::of((string) WalletEntry::where('wallet_account_id', $acc->id)->where('direction', 'credit')->whereNotNull('expires_at')->where('expires_at', '<=', now())->sum('amount'));
            $out = Money::of((string) WalletEntry::where('wallet_account_id', $acc->id)->where('direction', 'debit')->sum('amount'));
            $due = $expired->minus($out)->min(Money::of((string) $acc->balance));
            if ($due->isPositive()) {
                $this->debit($user, $due, 'expiry', 'Wallet credit expired', 'expiry:'.$acc->id.':'.BusinessTime::now()->format('Ymd'));
                $n++;
            }
        }

        return $n;
    }

    /** The customer API payload (GET /me/wallet). */
    public function summary(User $user, int $limit = 30): array
    {
        if (! $this->enabled()) {
            return ['enabled' => false];
        }
        $locale = $user->preferredLocale();
        $acc = WalletAccount::where('user_id', $user->id)->first();
        $entries = $acc ? WalletEntry::where('wallet_account_id', $acc->id)->orderByDesc('id')->limit($limit)->get() : collect();
        $days = (int) $this->settings->get('wallet.expiry_days', 0);
        $numbers = DB::table('orders')->whereIn('id', $entries->pluck('order_id')->filter()->unique()->values())->pluck('number', 'id');
        $next = $acc && $days > 0 ? WalletEntry::where('wallet_account_id', $acc->id)->where('direction', 'credit')->where('expires_at', '>', now())->orderBy('expires_at')->value('expires_at') : null;

        return [
            'enabled' => true,
            'balance' => Money::of((string) ($acc->balance ?? '0'))->jsonSerialize(),
            'lifetime_credited' => Money::of((string) ($acc->lifetime_credited ?? '0'))->jsonSerialize(),
            'expiry_days' => $days > 0 ? $days : null,
            'next_expiry_at' => $next ? BusinessTime::iso($next) : null,
            'entries' => $entries->map(fn (WalletEntry $e) => [
                'id' => $e->id,
                'direction' => $e->direction,
                'source' => $e->source,
                'title' => __('wallet.source.'.$e->source, [], $locale),
                'amount' => Money::of((string) $e->amount)->jsonSerialize(),
                'balance_after' => Money::of((string) $e->balance_after)->jsonSerialize(),
                'order_id' => $e->order_id,
                'order_number' => $e->order_id ? ($numbers[$e->order_id] ?? null) : null,
                'created_at' => BusinessTime::iso($e->created_at),
                'expires_at' => BusinessTime::iso($e->expires_at),
            ])->values()->all(),
        ];
    }
}

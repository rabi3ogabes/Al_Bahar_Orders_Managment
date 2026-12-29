<?php

namespace App\Domain\Companies\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyLedgerEntry;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A company's account (docs/api/COMPANY_ACCOUNTS.md, section "Ledger"). Append-only lines; the balance is what the company owes
 * (Σ debits − Σ credits). Each order paid on account is kept in step with what it costs now (syncOrder): placing it adds a debit, a
 * change of its items or a cancelled part adds the difference, a cancellation or a refund credits it back. Payments finance records are
 * credits; they settle the oldest orders first (by due date), and an order fully covered is marked paid. A paid order is never made unpaid.
 */
class CompanyLedger
{
    public const METHOD = 'on_account';

    public function __construct(private readonly AuditLogger $audit) {}

    /** What the company owes now (negative = the company has credit). */
    public function balance(Company $company): Money
    {
        $row = DB::table('company_ledger_entries')->where('company_id', $company->id)
            ->selectRaw("coalesce(sum(case when direction = 'debit' then amount else -amount end), 0)::numeric(14,2) as balance")->first();

        return Money::of((string) ($row->balance ?? '0'));
    }

    /**
     * Open items oldest first, after the payments and credit adjustments have settled what they can.
     *
     * @return list<array{order_id: ?string, entry_id: ?string, due: CarbonImmutable, owed: Money, left: Money}>
     */
    public function openItems(Company $company): array
    {
        $entries = CompanyLedgerEntry::query()->where('company_id', $company->id)->orderBy('entry_date')->orderBy('created_at')->get();
        $orders = [];
        $items = [];
        $pool = Money::zero();
        foreach ($entries as $e) {
            if ($e->order_id !== null && $e->type !== 'payment' && $e->type !== 'adjustment') {
                $o = $orders[$e->order_id] ?? ['order_id' => $e->order_id, 'entry_id' => null, 'due' => $e->due_date ?? $e->entry_date, 'owed' => Money::zero()];
                $o['owed'] = $o['owed']->plus($e->signed());
                if ($e->type === 'order' && $e->due_date !== null) {
                    $o['due'] = $e->due_date;
                }
                $orders[$e->order_id] = $o;
            } elseif ($e->direction === 'debit') {
                $items[] = ['order_id' => null, 'entry_id' => $e->id, 'due' => $e->entry_date, 'owed' => $e->money()];
            } else {
                $pool = $pool->plus($e->money());
            }
        }
        foreach ($orders as $o) {
            if ($o['owed']->isPositive()) {
                $items[] = $o;
            } elseif ($o['owed']->isNegative()) {
                $pool = $pool->minus($o['owed']); // an order credited more than it was charged: the rest is credit for the others
            }
        }
        usort($items, fn (array $a, array $b) => [$a['due']->format('Y-m-d'), (string) $a['order_id']] <=> [$b['due']->format('Y-m-d'), (string) $b['order_id']]);
        $out = [];
        foreach ($items as $i) {
            $paid = $pool->min($i['owed'])->max(Money::zero());
            $pool = $pool->minus($paid);
            $out[] = $i + ['left' => $i['owed']->minus($paid)];
        }

        return $out;
    }

    /** What is still owed on items whose due date has passed (in Qatar). */
    public function overdue(Company $company, ?CarbonImmutable $today = null): Money
    {
        $today ??= BusinessTime::now()->startOfDay();

        return collect($this->openItems($company))->filter(fn (array $i) => $i['left']->isPositive() && $i['due']->lessThan($today))
            ->reduce(fn (Money $c, array $i) => $c->plus($i['left']), Money::zero());
    }

    /** The oldest due date still open, or null. */
    public function oldestDue(Company $company): ?CarbonImmutable
    {
        $open = collect($this->openItems($company))->filter(fn (array $i) => $i['left']->isPositive());

        return $open->isEmpty() ? null : $open->min(fn (array $i) => $i['due']);
    }

    /**
     * Whether the company may pay this order on account, or why not: not_enabled_for_company | account_overdue | credit_limit_reached.
     *
     * @return array{available: bool, reason: ?string, credit_limit: Money, balance: Money, available_credit: Money, terms_days: int}
     */
    public function onAccountState(Company $company, Money $orderTotal): array
    {
        $limit = Money::of($company->credit_limit);
        $balance = $this->balance($company);
        $left = $limit->minus($balance)->max(Money::zero());
        $reason = match (true) {
            ! $company->isActive() || ! $company->on_account_enabled || ! $limit->isPositive() => 'not_enabled_for_company',
            $this->overdue($company)->isPositive() => 'account_overdue',
            $balance->plus($orderTotal)->greaterThan($limit) => 'credit_limit_reached',
            default => null,
        };

        return ['available' => $reason === null, 'reason' => $reason, 'credit_limit' => $limit, 'balance' => $balance, 'available_credit' => $left, 'terms_days' => $company->payment_terms_days];
    }

    /**
     * Called once per order placed on account, inside the order transaction and BEFORE the order is tied to the company (so its debit is not in the
     * balance yet): the limit and the overdue rule are checked again under a lock on the company, so two orders at the same moment can never take the
     * account over its limit together (the second waits for the first to commit, then sees its debit).
     *
     * @throws DomainException credit_limit_reached | account_overdue | payment_method_unavailable
     */
    public function assertCanCharge(string $companyId, Money $orderTotal): void
    {
        $company = Company::whereKey($companyId)->lockForUpdate()->first();
        if ($company === null) {
            throw DomainException::make('payment_method_unavailable', 422, ['method' => self::METHOD]);
        }
        $state = $this->onAccountState($company, $orderTotal);
        if (! $state['available']) {
            throw DomainException::make($state['reason'] === 'not_enabled_for_company' ? 'payment_method_unavailable' : (string) $state['reason'], 422, ['method' => self::METHOD]);
        }
    }

    /** What an order on account costs the company now: zero once cancelled, otherwise its payment's amount less what was refunded on it. */
    public function orderCharge(Order $order): Money
    {
        if ($order->status === OrderStatus::Cancelled) {
            return Money::zero();
        }
        $payment = Payment::where('order_id', $order->id)->where('method', self::METHOD)->orderByDesc('attempt')->first();
        if ($payment === null || $payment->status === PS::Cancelled) {
            return Money::zero();
        }

        return Money::of($payment->amount)->minus(Money::of((string) ($payment->refunded_amount ?? '0')))->max(Money::zero());
    }

    /**
     * Brings the account in step with the order: writes the difference between what the order costs now and what the account already holds for it.
     * Safe to call any number of times (nothing is written when they agree).
     */
    public function syncOrder(Order $order, ?User $actor = null): ?CompanyLedgerEntry
    {
        if ($order->company_id === null || $order->payment_method !== self::METHOD) {
            return null;
        }
        $held = Money::of((string) (DB::table('company_ledger_entries')->where('order_id', $order->id)->whereNotIn('type', ['payment', 'adjustment'])
            ->selectRaw("coalesce(sum(case when direction = 'debit' then amount else -amount end), 0)::numeric(14,2) as v")->value('v') ?? '0'));
        $charge = $this->orderCharge($order);
        $diff = $charge->minus($held);
        if ($diff->isZero()) {
            return null;
        }
        $first = ! CompanyLedgerEntry::where('order_id', $order->id)->exists();
        $type = match (true) {
            $first && $diff->isPositive() => 'order',
            $diff->isPositive() => 'order_change',
            $charge->isZero() && ($order->status === OrderStatus::Cancelled || $this->paymentCancelled($order)) => 'cancellation',
            $this->refunded($order) => 'refund',
            default => 'order_change',
        };
        $placed = BusinessTime::local($order->placed_at ?? now()) ?? BusinessTime::now();
        $terms = (int) (Company::whereKey($order->company_id)->value('payment_terms_days') ?? 30);

        return CompanyLedgerEntry::create([
            'company_id' => $order->company_id, 'type' => $type, 'direction' => $diff->isPositive() ? 'debit' : 'credit',
            'amount' => ($diff->isPositive() ? $diff : Money::zero()->minus($diff))->toDecimal(), 'order_id' => $order->id,
            'reference' => $order->number, 'entry_date' => BusinessTime::now()->toDateString(),
            'due_date' => $type === 'order' ? $placed->startOfDay()->addDays($terms)->toDateString() : null,
            'created_by' => $actor?->id,
        ]);
    }

    private function paymentCancelled(Order $order): bool
    {
        return Payment::where('order_id', $order->id)->where('method', self::METHOD)->orderByDesc('attempt')->first(['status'])?->status === PS::Cancelled;
    }

    private function refunded(Order $order): bool
    {
        return Money::of((string) (Payment::where('order_id', $order->id)->where('method', self::METHOD)->sum('refunded_amount') ?: '0'))->isPositive();
    }

    /**
     * Finance records money the company paid (bank transfer, Fawran, cheque or cash). It settles the oldest open orders first; an order fully
     * covered is marked paid.
     *
     * @param  array{amount: string, method: string, reference?: ?string, date: string, note?: ?string}  $data
     *
     * @throws DomainException payment_reference_used when the reference was already recorded for this company
     */
    public function recordPayment(Company $company, User $actor, array $data): CompanyLedgerEntry
    {
        $amount = Money::of($data['amount']);
        if (! $amount->isPositive() || ! in_array($data['method'], CompanyLedgerEntry::METHODS, true)) {
            throw DomainException::make('validation_failed');
        }
        try {
            return DB::transaction(function () use ($company, $actor, $data, $amount) {
                Company::whereKey($company->id)->lockForUpdate()->first(['id']);
                $entry = CompanyLedgerEntry::create([
                    'company_id' => $company->id, 'type' => 'payment', 'direction' => 'credit', 'amount' => $amount->toDecimal(), 'method' => $data['method'],
                    'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null, 'entry_date' => $data['date'],
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null, 'created_by' => $actor->id,
                ]);
                $this->audit->log('company.payment_recorded', $company, [], ['amount' => $amount->toDecimal(), 'method' => $data['method'],
                    'reference' => $entry->reference, 'date' => $data['date']], actor: $actor);
                $this->settleOrders($company);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            throw DomainException::make('payment_reference_used');
        }
    }

    /**
     * A correction by finance (an error in an earlier line, money paid back to the company…), with a note. debit = owes more, credit = owes less.
     *
     * @param  array{amount: string, direction: string, date: string, note: string}  $data
     */
    public function recordAdjustment(Company $company, User $actor, array $data): CompanyLedgerEntry
    {
        $amount = Money::of($data['amount']);
        if (! $amount->isPositive() || ! in_array($data['direction'], ['debit', 'credit'], true) || trim($data['note']) === '') {
            throw DomainException::make('validation_failed');
        }

        return DB::transaction(function () use ($company, $actor, $data, $amount) {
            Company::whereKey($company->id)->lockForUpdate()->first(['id']);
            $entry = CompanyLedgerEntry::create([
                'company_id' => $company->id, 'type' => 'adjustment', 'direction' => $data['direction'], 'amount' => $amount->toDecimal(),
                'entry_date' => $data['date'], 'note' => trim($data['note']), 'created_by' => $actor->id,
            ]);
            $this->audit->log('company.adjustment_recorded', $company, [], ['amount' => $amount->toDecimal(), 'direction' => $data['direction'], 'note' => $entry->note], actor: $actor);
            if ($data['direction'] === 'credit') {
                $this->settleOrders($company);
            }

            return $entry;
        });
    }

    /** Orders on account that the payments now cover in full are marked paid (never the other way round). */
    public function settleOrders(Company $company): void
    {
        $covered = collect($this->openItems($company))->filter(fn (array $i) => $i['order_id'] !== null && $i['left']->isZero())->pluck('order_id');
        if ($covered->isEmpty()) {
            return;
        }
        $payments = app(PaymentService::class);
        foreach (Payment::whereIn('order_id', $covered)->where('method', self::METHOD)->whereIn('status', [PS::Pending->value, PS::Processing->value])->lockForUpdate()->get() as $p) {
            $payments->markPaid($p, null, Money::of($p->amount));
        }
    }

    /**
     * Every order of the company that is still owed, with what is left on it (for the dashboard and the company area).
     *
     * @return Collection<int, array{order: Order, due: CarbonImmutable, left: Money, overdue: bool}>
     */
    public function openOrders(Company $company): Collection
    {
        $today = BusinessTime::now()->startOfDay();
        $open = collect($this->openItems($company))->filter(fn (array $i) => $i['order_id'] !== null && $i['left']->isPositive());
        $orders = Order::whereIn('id', $open->pluck('order_id'))->get()->keyBy('id');

        return $open->filter(fn (array $i) => $orders->has($i['order_id']))->map(fn (array $i) => ['order' => $orders[$i['order_id']], 'due' => $i['due'],
            'left' => $i['left'], 'overdue' => $i['due']->lessThan($today)])->values();
    }
}

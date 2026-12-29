<?php

namespace App\Domain\Companies\Services;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyLedgerEntry;
use App\Support\BusinessTime;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;

/**
 * A company's monthly statement (docs/api/COMPANY_ACCOUNTS.md, section "Statements"): the balance on the first day of the month, every line of
 * the month with the running balance, and the balance at its end. Months are Qatar calendar months, by each line's date.
 */
final class CompanyStatement
{
    public function __construct(private readonly CompanyLedger $ledger) {}

    /** "2026-12" → the first day of that month; anything else → the current month (in Qatar). */
    public static function month(?string $month): CarbonImmutable
    {
        if (is_string($month) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1, 0, 0, 0, BusinessTime::zone());
        }

        return BusinessTime::now()->startOfMonth();
    }

    /**
     * @return array{company: Company, month: string, from: string, to: string, opening: Money, closing: Money, debits: Money, credits: Money,
     *               lines: list<array{date: string, type: string, direction: string, amount: Money, balance: Money, reference: ?string, order_id: ?string, method: ?string, due_date: ?string, note: ?string}>,
     *               balance: Money, overdue: Money, credit_limit: Money}
     */
    public function build(Company $company, CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $sum = fn ($q) => Money::of((string) ($q->selectRaw("coalesce(sum(case when direction = 'debit' then amount else -amount end), 0)::numeric(14,2) as v")->value('v') ?? '0'));
        $opening = $sum(CompanyLedgerEntry::query()->where('company_id', $company->id)->where('entry_date', '<', $from->toDateString()));
        $running = $opening;
        $debits = Money::zero();
        $credits = Money::zero();
        $lines = [];
        $entries = CompanyLedgerEntry::where('company_id', $company->id)->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('entry_date')->orderBy('created_at')->get();
        foreach ($entries as $e) {
            $running = $running->plus($e->signed());
            $e->direction === 'debit' ? $debits = $debits->plus($e->money()) : $credits = $credits->plus($e->money());
            $lines[] = ['date' => $e->entry_date->toDateString(), 'type' => $e->type, 'direction' => $e->direction, 'amount' => $e->money(), 'balance' => $running,
                'reference' => $e->reference, 'order_id' => $e->order_id, 'method' => $e->method, 'due_date' => $e->due_date?->toDateString(), 'note' => $e->note];
        }

        return ['company' => $company, 'month' => $from->format('Y-m'), 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'opening' => $opening,
            'closing' => $running, 'debits' => $debits, 'credits' => $credits, 'lines' => $lines, 'balance' => $this->ledger->balance($company),
            'overdue' => $this->ledger->overdue($company), 'credit_limit' => Money::of($company->credit_limit)];
    }

    /**
     * The statement as the API gives it (money as {amount,currency,formatted}).
     *
     * @return array<string, mixed>
     */
    public function toArray(array $s, string $locale): array
    {
        $money = fn (Money $m) => ['amount' => $m->toDecimal(), 'currency' => $m->currency, 'formatted' => $m->format($locale)];

        return [
            'month' => $s['month'], 'from' => $s['from'], 'to' => $s['to'],
            'opening_balance' => $money($s['opening']), 'closing_balance' => $money($s['closing']),
            'total_debits' => $money($s['debits']), 'total_credits' => $money($s['credits']),
            'lines' => array_map(fn (array $l) => [
                'date' => $l['date'], 'type' => $l['type'], 'label' => __('companies.ledger.'.$l['type'], [], $locale), 'direction' => $l['direction'],
                'amount' => $money($l['amount']), 'balance' => $money($l['balance']), 'reference' => $l['reference'], 'order_id' => $l['order_id'],
                'method' => $l['method'], 'method_label' => $l['method'] ? __('companies.method.'.$l['method'], [], $locale) : null,
                'due_date' => $l['due_date'], 'note' => $l['note'],
            ], $s['lines']),
        ];
    }

    public function pdf(Company $company, CarbonImmutable $month, string $locale): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('documents.company-statement', ['s' => $this->build($company, $month), 'locale' => $locale, 'brand' => [
            'name_en' => config('platform.brand.name_en'), 'name_ar' => config('platform.brand.name_ar')]])
            ->setPaper('a4')->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    public static function filename(Company $company, string $month): string
    {
        return 'statement-'.preg_replace('/[^A-Za-z0-9]+/', '-', $company->cr_number).'-'.$month.'.pdf';
    }
}

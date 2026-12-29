<?php

namespace App\Livewire\Admin\Sales;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Services\CompanyLedger;
use App\Domain\Companies\Services\CompanySettings;
use App\Livewire\Admin\Concerns\WithAdminTable;
use App\Support\BusinessTime;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Company accounts (docs/api/COMPANY_ACCOUNTS.md): applications waiting for a decision, approved companies with what they owe, and closed
 * applications. A row opens the application or the company on its own page.
 */
class CompanyIndex extends Component
{
    use WithAdminTable;

    public const TABS = ['review', 'companies', 'closed'];

    #[Url(except: 'review')]
    public string $tab = 'review';

    /** Companies: '' | active | suspended | overdue */
    #[Url(except: '')]
    public string $filterStatus = '';

    public function mount(): void
    {
        abort_unless($this->can('companies.view'), 403);
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'review';
        }
        if (! in_array($this->filterStatus, ['', 'active', 'suspended', 'overdue'], true)) {
            $this->filterStatus = '';
        }
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function render(CompanyLedger $ledger, CompanySettings $settings)
    {
        $s = trim($this->search);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
        $match = fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'ilike', $like)->orWhere('name_ar', 'ilike', $like)->orWhere('cr_number', 'ilike', $like)->orWhere('contact_phone', 'ilike', $like));

        if ($this->tab === 'companies') {
            $rows = Company::query()->withCount(['members' => fn ($q) => $q->whereNull('removed_at')])
                ->when($s !== '', $match)
                ->when(in_array($this->filterStatus, ['active', 'suspended'], true), fn ($q) => $q->where('status', $this->filterStatus))
                ->when($this->filterStatus === 'overdue', fn ($q) => $q->whereIn('id', $this->overdueIds($ledger)))
                ->orderBy('name_en')->paginate($this->perPage);
            $money = collect($rows->items())->mapWithKeys(fn (Company $c) => [$c->id => ['balance' => $ledger->balance($c), 'overdue' => $ledger->overdue($c)]])->all();
        } else {
            $statuses = $this->tab === 'review' ? CompanyApplication::OPEN : ['declined'];
            $rows = CompanyApplication::query()->with('user:id,name,phone')->whereIn('status', $statuses)->when($s !== '', $match)
                ->orderBy($this->tab === 'review' ? 'submitted_at' : 'reviewed_at', $this->tab === 'review' ? 'asc' : 'desc')->paginate($this->perPage);
            $money = [];
        }

        return view('livewire.admin.sales.companies', [
            'rows' => $rows,
            'money' => $money,
            'counts' => ['review' => CompanyApplication::whereIn('status', CompanyApplication::OPEN)->count(), 'companies' => Company::count()],
            'enabled' => $settings->enabled(),
            'onAccount' => $settings->payOnAccount(),
        ])->title(__('nav.companies'));
    }

    /**
     * Companies with something past due. The database narrows it to companies that owe money and have a line older than today; the ledger then
     * settles each one oldest first (the same rule as the account page), so the filter and the page never disagree.
     *
     * @return list<string>
     */
    private function overdueIds(CompanyLedger $ledger): array
    {
        $today = BusinessTime::now()->toDateString();

        return Company::query()
            ->whereRaw("(select coalesce(sum(case when direction = 'debit' then amount else -amount end), 0) from company_ledger_entries e where e.company_id = companies.id) > 0")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('company_ledger_entries as d')->whereColumn('d.company_id', 'companies.id')->where('d.direction', 'debit')
                ->whereRaw('coalesce(d.due_date, d.entry_date) < ?', [$today]))
            ->limit(2000)->get()
            ->filter(fn (Company $c) => $ledger->overdue($c)->isPositive())->pluck('id')->values()->all();
    }
}

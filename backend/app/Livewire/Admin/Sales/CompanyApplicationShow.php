<?php

namespace App\Livewire\Admin\Sales;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Services\CompanyApplicationService;
use App\Domain\Companies\Services\CompanyDocumentStore;
use App\Domain\Companies\Services\CompanySettings;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One company application (docs/api/COMPANY_ACCOUNTS.md): what the customer sent, their CR document behind a short signed link, and the three
 * decisions. Approving sets the company's first terms; asking for changes and declining need a reason the customer reads. Each is audited and
 * tells the customer through the notification rules.
 */
class CompanyApplicationShow extends Component
{
    use InteractsWithAdmin;

    #[Locked]
    public string $applicationId;

    /** approve | changes | decline */
    public ?string $dialog = null;

    public bool $showDialog = false;

    public string $discountPercent = '0';

    public string $creditLimit = '0';

    public string $termsDays = '30';

    public bool $onAccount = false;

    public string $reason = '';

    public function mount(CompanyApplication $application, CompanySettings $settings): void
    {
        abort_unless($this->can('companies.view'), 403);
        $this->applicationId = $application->id;
        $this->termsDays = (string) $settings->defaultTermsDays();
    }

    private function application(): CompanyApplication
    {
        return CompanyApplication::with(['user:id,name,phone,email', 'reviewer:id,name', 'company:id,name_en'])->findOrFail($this->applicationId);
    }

    public function open(string $dialog): void
    {
        abort_unless($this->can('companies.manage') && in_array($dialog, ['approve', 'changes', 'decline'], true), 403);
        $this->dialog = $dialog;
        $this->reset('reason');
        $this->resetValidation();
        $this->showDialog = true;
    }

    public function confirm(CompanyApplicationService $service): void
    {
        abort_unless($this->can('companies.manage'), 403);
        $a = $this->application();
        $staff = auth()->user();
        if ($this->dialog === 'approve') {
            $this->validate([
                'discountPercent' => ['required', 'numeric', 'min:0', 'max:'.Company::MAX_PERCENT, 'regex:/^\d+(\.\d{1,2})?$/'],
                'creditLimit' => ['required', 'numeric', 'min:0', 'max:10000000', 'regex:/^\d+(\.\d{1,2})?$/'],
                'termsDays' => ['required', 'in:7,15,30'],
                'onAccount' => ['boolean'],
            ], [], ['discountPercent' => __('company_admin.discount'), 'creditLimit' => __('company_admin.credit_limit'), 'termsDays' => __('company_admin.terms')]);
            $company = $this->attempt(fn () => $service->approve($a, $staff, ['discount_percent' => $this->discountPercent, 'credit_limit' => $this->creditLimit,
                'payment_terms_days' => (int) $this->termsDays, 'on_account_enabled' => $this->onAccount]), __('company_admin.approved_toast'));
            if ($company instanceof Company) {
                $this->showDialog = false;
                $this->redirectRoute('admin.companies.show', $company, navigate: true);
            }

            return;
        }
        $this->validate(['reason' => 'required|string|min:5|max:1000'], [], ['reason' => __('company_admin.reason')]);
        $ok = $this->dialog === 'changes'
            ? $this->attempt(fn () => $service->requestChanges($a, $staff, trim($this->reason)), __('company_admin.changes_toast'))
            : $this->attempt(fn () => $service->decline($a, $staff, trim($this->reason)), __('company_admin.declined_toast'));
        if ($ok) {
            $this->showDialog = false;
        }
    }

    public function render(CompanyDocumentStore $documents)
    {
        $a = $this->application();

        return view('livewire.admin.sales.company-application', [
            'a' => $a,
            'documentUrl' => $documents->url($a),
            'canManage' => $this->can('companies.manage'),
            'terms' => Company::TERMS,
        ])->title($a->name_en);
    }
}

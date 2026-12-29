<?php

namespace App\Livewire\Admin\Sales;

use App\Domain\Catalog\Contracts\ProductSearch;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyLedgerEntry;
use App\Domain\Companies\Models\CompanyPriceRule;
use App\Domain\Companies\Models\CompanyProductPrice;
use App\Domain\Companies\Services\CompanyAdminService;
use App\Domain\Companies\Services\CompanyLedger;
use App\Domain\Companies\Services\CompanyMemberService;
use App\Domain\Companies\Services\CompanySettings;
use App\Domain\Companies\Services\CompanyStatement;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\BusinessTime;
use App\Support\Money;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One company (docs/api/COMPANY_ACCOUNTS.md). Overview: terms, what it owes and the orders still open. Prices: its percentage per category and
 * fixed prices per product. Members: who orders for it. Account: the monthly statement, and the payments and adjustments finance records.
 *
 * Seeing the page needs companies.view; changing terms, prices or members needs companies.manage; recording money needs companies.credit.
 */
class CompanyShow extends Component
{
    use InteractsWithAdmin;

    public const TABS = ['overview', 'prices', 'members', 'account'];

    #[Locked]
    public string $companyId;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    #[Url(except: '')]
    public string $month = '';

    /** terms | rule | fixed | payment | adjustment */
    public ?string $dialog = null;

    public bool $showDialog = false;

    public string $discountPercent = '0';

    public string $creditLimit = '0';

    public string $termsDays = '30';

    public bool $onAccount = false;

    public string $status = 'active';

    public string $ruleCategory = '';

    public string $rulePercent = '';

    public string $productSearch = '';

    public string $fixedProduct = '';

    public string $fixedVariant = '';

    public string $fixedPrice = '';

    public string $amount = '';

    public string $method = 'bank_transfer';

    public string $reference = '';

    public string $date = '';

    public string $note = '';

    public string $direction = 'credit';

    public function mount(Company $company): void
    {
        abort_unless($this->can('companies.view'), 403);
        $this->companyId = $company->id;
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'overview';
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) !== 1) {
            $this->month = BusinessTime::now()->format('Y-m');
        }
    }

    private function company(): Company
    {
        return Company::with(['owner:id,name,phone', 'application:id,submitted_at'])->findOrFail($this->companyId);
    }

    public function open(string $dialog): void
    {
        $perm = in_array($dialog, ['payment', 'adjustment'], true) ? 'companies.credit' : 'companies.manage';
        abort_unless(in_array($dialog, ['terms', 'rule', 'fixed', 'payment', 'adjustment'], true) && $this->can($perm), 403);
        $c = $this->company();
        $this->reset('ruleCategory', 'rulePercent', 'productSearch', 'fixedProduct', 'fixedVariant', 'fixedPrice', 'amount', 'reference', 'note');
        $this->method = 'bank_transfer';
        $this->direction = 'credit';
        $this->date = BusinessTime::now()->toDateString();
        if ($dialog === 'terms') {
            $this->discountPercent = (string) $c->discount_percent;
            $this->creditLimit = (string) $c->credit_limit;
            $this->termsDays = (string) $c->payment_terms_days;
            $this->onAccount = (bool) $c->on_account_enabled;
            $this->status = (string) $c->status;
        }
        $this->resetValidation();
        $this->dialog = $dialog;
        $this->showDialog = true;
    }

    public function editRule(string $categoryId): void
    {
        $this->open('rule');
        $this->ruleCategory = $categoryId;
        $this->rulePercent = (string) (CompanyPriceRule::where('company_id', $this->companyId)->where('category_id', $categoryId)->value('percent') ?? '');
    }

    public function pickProduct(string $productId): void
    {
        abort_unless($this->can('companies.manage'), 403);
        $this->fixedProduct = Product::whereKey($productId)->exists() ? $productId : '';
        $this->fixedVariant = '';
    }

    public function confirm(CompanyAdminService $admin, CompanyLedger $ledger): void
    {
        $c = $this->company();
        $staff = auth()->user();
        $money = ['required', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/'];
        $ok = match ($this->dialog) {
            'terms' => $this->guard('companies.manage') && $this->validated([
                'discountPercent' => ['required', 'numeric', 'min:0', 'max:'.Company::MAX_PERCENT, 'regex:/^\d+(\.\d{1,2})?$/'],
                'creditLimit' => [...$money, 'min:0', 'max:10000000'], 'termsDays' => ['required', 'in:7,15,30'], 'onAccount' => ['boolean'],
                'status' => ['required', 'in:'.implode(',', Company::STATUSES)],
            ]) && $this->attempt(fn () => $admin->updateTerms($c, $staff, ['discount_percent' => $this->discountPercent, 'credit_limit' => $this->creditLimit,
                'payment_terms_days' => (int) $this->termsDays, 'on_account_enabled' => $this->onAccount, 'status' => $this->status]), __('company_admin.saved')),
            'rule' => $this->guard('companies.manage') && $this->validated([
                'ruleCategory' => ['required', 'uuid', 'exists:categories,id'],
                'rulePercent' => ['required', 'numeric', 'gt:0', 'max:'.Company::MAX_PERCENT, 'regex:/^\d+(\.\d{1,2})?$/'],
            ]) && $this->attempt(fn () => $admin->setCategoryPercent($c, $staff, $this->ruleCategory, $this->rulePercent), __('company_admin.saved')),
            'fixed' => $this->guard('companies.manage') && $this->validated([
                'fixedProduct' => ['required', 'uuid', 'exists:products,id'], 'fixedVariant' => ['nullable', 'uuid'],
                'fixedPrice' => [...$money, 'gt:0', 'max:1000000'],
            ]) && $this->attempt(fn () => $admin->setFixedPrice($c, $staff, $this->fixedProduct, $this->fixedVariant ?: null, $this->fixedPrice), __('company_admin.saved')),
            'payment' => $this->guard('companies.credit') && $this->validated([
                'amount' => [...$money, 'gt:0', 'max:10000000'], 'method' => ['required', 'in:'.implode(',', CompanyLedgerEntry::METHODS)],
                'reference' => ['required', 'string', 'min:3', 'max:80'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessTime::now()->toDateString()], 'note' => ['nullable', 'string', 'max:500'],
            ]) && $this->attempt(fn () => $ledger->recordPayment($c, $staff, ['amount' => $this->amount, 'method' => $this->method, 'reference' => trim($this->reference),
                'date' => $this->date, 'note' => trim($this->note) ?: null]), __('company_admin.payment_toast')),
            'adjustment' => $this->guard('companies.credit') && $this->validated([
                'amount' => [...$money, 'gt:0', 'max:10000000'], 'direction' => ['required', 'in:debit,credit'],
                'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessTime::now()->toDateString()], 'note' => ['required', 'string', 'min:5', 'max:500'],
            ]) && $this->attempt(fn () => $ledger->recordAdjustment($c, $staff, ['amount' => $this->amount, 'direction' => $this->direction, 'date' => $this->date,
                'note' => trim($this->note)]), __('company_admin.adjustment_toast')),
            default => false,
        };
        if ($ok) {
            $this->showDialog = false;
        }
    }

    public function removeRule(string $categoryId, CompanyAdminService $admin): void
    {
        $this->guard('companies.manage');
        $this->attempt(fn () => $admin->setCategoryPercent($this->company(), auth()->user(), $categoryId, null), __('company_admin.removed'));
    }

    public function removeFixed(string $id, CompanyAdminService $admin): void
    {
        $this->guard('companies.manage');
        $row = CompanyProductPrice::where('company_id', $this->companyId)->findOrFail($id);
        $this->attempt(fn () => $admin->setFixedPrice($this->company(), auth()->user(), $row->product_id, $row->product_variant_id, null), __('company_admin.removed'));
    }

    public function removeMember(string $memberId, CompanyMemberService $members): void
    {
        $this->guard('companies.manage');
        $this->attempt(fn () => $members->remove($this->company(), auth()->user(), $memberId), __('company_admin.member_removed'));
    }

    private function guard(string $permission): bool
    {
        abort_unless($this->can($permission), 403);

        return true;
    }

    /** @param  array<string, mixed>  $rules */
    private function validated(array $rules): bool
    {
        $this->validate($rules, [], collect(array_keys($rules))->mapWithKeys(fn ($k) => [$k => __('company_admin.field.'.$k)])->all());

        return true;
    }

    public function render(CompanyLedger $ledger, CompanyStatement $statements, CompanyMemberService $members, CompanySettings $settings, ProductSearch $search)
    {
        $c = $this->company();
        $locale = app()->getLocale();
        $data = ['c' => $c, 'enabled' => $settings->enabled(), 'payOnAccount' => $settings->payOnAccount(),
            'canManage' => $this->can('companies.manage'), 'canCredit' => $this->can('companies.credit'),
            'balance' => $ledger->balance($c), 'overdue' => $ledger->overdue($c), 'oldestDue' => $ledger->oldestDue($c)];
        $data['available'] = Money::of((string) $c->credit_limit)->minus($data['balance'])->max(Money::zero());

        if ($this->tab === 'overview') {
            $data['openOrders'] = $ledger->openOrders($c);
        } elseif ($this->tab === 'prices') {
            $data['rules'] = CompanyPriceRule::with('category.translations')->where('company_id', $c->id)->get()->sortBy(fn ($r) => $r->category?->trans('name', $locale));
            $data['fixed'] = CompanyProductPrice::with(['product.translations', 'variant'])->where('company_id', $c->id)->latest()->get();
            $data['categories'] = $this->dialog === 'rule' && $this->showDialog
                ? Category::with('translations')->orderBy('path')->orderBy('sort_order')->limit(500)->get() : collect();
            $term = trim($this->productSearch);
            $data['found'] = $this->dialog === 'fixed' && mb_strlen($term) >= 2
                ? $search->apply(Product::query()->with('translations'), $term)->limit(8)->get() : collect();
            $data['picked'] = $this->fixedProduct !== '' ? Product::with(['translations', 'variants'])->find($this->fixedProduct) : null;
        } elseif ($this->tab === 'members') {
            $data['members'] = $members->members($c);
            $data['invitations'] = $members->pendingInvitations($c);
        } else {
            $data['statement'] = $statements->build($c, CompanyStatement::month($this->month));
        }

        return view('livewire.admin.sales.company-show', $data)->title($c->name($locale));
    }
}

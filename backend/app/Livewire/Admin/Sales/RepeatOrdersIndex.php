<?php

namespace App\Livewire\Admin\Sales;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Services\RepeatOrderAdmin;
use App\Domain\RepeatOrders\Services\RepeatOrderSettings;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\DomainException;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Sales > Repeat orders: the plans customers set up (filters for status, branch, rhythm and customer, kept in the URL), the outcomes of the last 30
 * days, the "Next 7 days" stock plan per branch and, for a customer who calls, pause / switch on / skip / cancel. `orders.view` opens it and the
 * lists follow the branches of the person's role; a change needs `orders.edit` for the plan's branch (RepeatOrderAdmin::act checks again).
 */
class RepeatOrdersIndex extends Component
{
    use InteractsWithAdmin;
    use WithPagination;

    #[Url(except: 'plans')]
    public string $tab = 'plans';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $branch = '';

    #[Url(as: 'every', except: '')]
    public string $frequency = '';

    #[Url(except: '')]
    public string $search = '';

    /** The plan whose history is open in the side window ('' = closed). */
    public string $historyId = '';

    public bool $showHistory = false;

    public function mount(): void
    {
        abort_unless($this->canGlobally('orders.view') || ! app(RepeatOrderAdmin::class)->scope(auth()->user())->isEmpty(), 403);
        $this->tab = in_array($this->tab, ['plans', 'next'], true) ? $this->tab : 'plans';
        if ($this->branch !== '' && ! Str::isUuid($this->branch)) {
            $this->branch = '';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'branch', 'frequency', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function setStatus(string $status): void
    {
        $this->status = in_array($status, ['', RepeatOrder::ACTIVE, RepeatOrder::PAUSED, RepeatOrder::CANCELLED, 'attention'], true) ? $status : '';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('status', 'branch', 'frequency', 'search');
        $this->resetPage();
    }

    public function act(string $id, string $action): void
    {
        if (! in_array($action, ['pause', 'resume', 'skip', 'cancel'], true)) {
            return;
        }
        $this->attempt(fn () => app(RepeatOrderAdmin::class)->act(auth()->user(), $id, $action), __('repeat_orders.admin.toast_'.$action));
    }

    public function openHistory(string $id): void
    {
        $this->historyId = $id;
        $this->showHistory = true;
    }

    private function history(): ?array
    {
        if (! $this->showHistory || $this->historyId === '') {
            return null;
        }
        try {
            $plan = app(RepeatOrderAdmin::class)->find(auth()->user(), $this->historyId);
        } catch (DomainException) {
            return null;
        }

        return ['plan' => $plan, 'runs' => app(RepeatOrderAdmin::class)->runs($plan)];
    }

    public function render()
    {
        $user = auth()->user();
        $admin = app(RepeatOrderAdmin::class);
        $scope = $admin->scope($user);
        $filters = ['status' => $this->status, 'branch' => $this->branch, 'frequency' => $this->frequency, 'search' => $this->search];

        return view('livewire.admin.sales.repeat-orders', [
            'enabled' => app(RepeatOrderSettings::class)->enabled(),
            'discount' => app(RepeatOrderSettings::class)->discountPercent(),
            'stats' => $admin->stats($user),
            'outcomes' => $admin->outcomes($user),
            'rows' => $this->tab === 'plans' ? $admin->page($user, $filters) : null,
            'next' => $this->tab === 'next' ? $admin->nextDays($user, 7, $this->branch) : null,
            'branches' => Branch::query()->listed([$this->branch])->when(! $scope->all, fn ($q) => $q->whereIn('id', $scope->branchIds))->orderBy('sort_order')->get(['id', 'code', 'name_en', 'name_ar', 'status']),
            'history' => $this->history(),
            'canEdit' => $this->canGlobally('orders.edit') || ! app(AccessControl::class)->scope($user, 'orders.edit')->isEmpty(),
            'filtered' => $this->status !== '' || $this->branch !== '' || $this->frequency !== '' || $this->search !== '',
        ])->title(__('repeat_orders.admin.title'));
    }
}

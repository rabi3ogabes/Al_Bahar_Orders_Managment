<?php

namespace App\Livewire\Admin\Branches;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Services\BranchHoursService;
use App\Domain\Identity\Services\AccessControl;
use App\Livewire\Admin\Concerns\WithAdminTable;
use App\Livewire\Admin\Concerns\WithRecordEditor;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

class BranchIndex extends Component
{
    use WithAdminTable, WithRecordEditor;

    /** The list shows the active branches; this switch adds the disabled ones (so one can be opened and switched back on). In the address as ?disabled=1. */
    #[Url(as: 'disabled', except: false)]
    public bool $showDisabled = false;

    public function mount(): void
    {
        abort_unless($this->can('branches.view'), 403);
    }

    /** The branch the full page would open for this person (branch-scoped staff only open their own branches). */
    protected function editable(string $id): bool
    {
        return Str::isUuid($id) && Branch::whereKey($id)->exists() && app(AccessControl::class)->allows(auth()->user(), 'branches.view', $id);
    }

    protected function creatable(): bool
    {
        return app(AccessControl::class)->allowsGlobally(auth()->user(), 'branches.create');
    }

    public function updatedShowDisabled(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $scope = $this->branchScope('branches.view');
        $q = Branch::query()->withCount(['employeeAssignments' => fn ($q) => $q->where('is_active', true)])->with('hours', 'holidays')
            ->when($this->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name_en', 'ilike', "%{$s}%")->orWhere('name_ar', 'like', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%")->orWhere('area', 'ilike', "%{$s}%")))
            ->when(! $this->showDisabled, fn ($q) => $q->listed())
            ->orderBy('sort_order')->orderBy('name_en');
        $scope->apply($q->getQuery(), 'id');
        $disabled = Branch::query()->disabled();
        $scope->apply($disabled->getQuery(), 'id');

        return view('livewire.admin.branches.index', [
            'branches' => $q->paginate($this->perPage),
            'disabledCount' => $disabled->count(),
            'canCreate' => app(AccessControl::class)->allowsGlobally(auth()->user(), 'branches.create'),
            'hours' => app(BranchHoursService::class),
            'editing' => $this->editing(),
            'editBranch' => ($id = $this->editing()) ? Branch::find($id) : null,
        ])->title(__('nav.branches'));
    }
}

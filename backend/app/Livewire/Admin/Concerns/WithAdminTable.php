<?php

namespace App\Livewire\Admin\Concerns;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Services\BranchLists;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Identity\Support\BranchScope;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Admin list screens: URL-synced search/branch filter/sort, pagination reset, and server-derived branch scope
 * (the ?branch filter can only narrow it, never widen it).
 */
trait WithAdminTable
{
    use InteractsWithAdmin, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $branch = '';

    #[Url(except: '')]
    public string $sort = '';

    /** Server-chosen page size: locked so a tampered request cannot ask for an unbounded page. */
    #[Locked]
    public int $perPage = 20;

    public function updated($property): void
    {
        if (in_array($property, ['search', 'branch', 'sort', 'perPage'], true) || str_starts_with($property, 'filter')) {
            $this->resetPage();
        }
    }

    protected function branchScope(string $permission): BranchScope
    {
        return app(AccessControl::class)->scope(auth()->user(), $permission)->narrow($this->branch ?: null);
    }

    /**
     * Branches the user may filter by for a permission (for branch filter dropdowns): the active ones, plus the disabled ones in `$keep` (still holding
     * work, see BranchLists) and the one the filter is already set to (an old link), so the dropdown never claims "all branches" while it filters.
     *
     * @param  iterable<int, string>  $keep
     */
    protected function scopedBranches(string $permission, iterable $keep = [])
    {
        $scope = app(AccessControl::class)->scope(auth()->user(), $permission);

        return Branch::query()->listed([...$keep, $this->branch])->when(! $scope->all, fn ($q) => $q->whereIn('id', $scope->branchIds))->orderBy('sort_order')->get(['id', 'code', 'name_en', 'name_ar', 'status']);
    }

    /** The branch filter of the order, delivery and pickup pages: also a disabled branch that still has open orders (they are handled there). */
    protected function orderBranches(string $permission)
    {
        return $this->scopedBranches($permission, app(BranchLists::class)->withOpenOrders());
    }

    /** Branches the user may pick for something NEW (a purchase order, a stock count, an adjustment, a transfer): active branches only. */
    protected function pickableBranches(string $permission)
    {
        $scope = app(AccessControl::class)->scope(auth()->user(), $permission);

        return Branch::query()->listed()->when(! $scope->all, fn ($q) => $q->whereIn('id', $scope->branchIds))->orderBy('sort_order')->get(['id', 'code', 'name_en', 'name_ar', 'status']);
    }
}

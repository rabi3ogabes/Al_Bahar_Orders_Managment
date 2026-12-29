<?php

namespace App\Livewire\Admin\Ratings;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Ratings\Models\OrderRating;
use App\Domain\Ratings\Services\RatingService;
use App\Domain\Ratings\Services\RatingStats;
use App\Domain\Ratings\Support\RatingSettings;
use App\Livewire\Admin\Concerns\WithAdminTable;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Insights > Ratings (docs/api/RATINGS.md section 5): how customers rated their orders and drivers (averages, spread, the most chosen words,
 * per branch and per driver) and the "Needs attention" follow-ups of low ratings, which the branch closes after contacting the customer.
 * Branch staff see only their branches (permission ratings.view; ratings.edit to follow up and moderate).
 */
class RatingIndex extends Component
{
    use WithAdminTable;

    public const TABS = ['all', 'follow_up'];

    public const PERIODS = ['7', '30', '90', '365'];

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(except: '30')]
    public string $period = '30';

    #[Url(except: '')]
    public string $driver = '';

    #[Url(except: '')]
    public string $stars = '';

    public bool $showResolve = false;

    #[Locked]
    public ?string $resolvingId = null;

    public string $note = '';

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function askResolve(string $id): void
    {
        $rating = $this->rating($id, 'ratings.edit');
        $this->resolvingId = $rating->id;
        $this->note = '';
        $this->resetValidation();
        $this->showResolve = true;
    }

    public function resolve(RatingService $ratings): void
    {
        $rating = $this->rating((string) $this->resolvingId, 'ratings.edit');
        $this->validate(['note' => 'required|string|min:3|max:1000'], [], ['note' => __('ratings.admin.note')]);
        if ($this->attempt(fn () => $ratings->resolve(auth()->user(), $rating, $this->note), __('ratings.admin.resolved'))) {
            $this->showResolve = false;
            $this->resolvingId = null;
            $this->note = '';
        }
    }

    public function apologize(string $id, RatingService $ratings): void
    {
        $rating = $this->rating($id, 'ratings.edit');
        // true = sent; false = already sent before, or the customer's notification settings let nothing through; null = refused (already toasted)
        $sent = $this->attempt(fn () => $ratings->apologize($rating, auth()->user()));
        if ($sent === true) {
            $this->toast(__('ratings.admin.apology_sent'));
        } elseif ($sent === false) {
            $this->toast(__('ratings.admin.apology_not_sent'), 'error');
        }
    }

    public function toggleComment(string $id, RatingService $ratings): void
    {
        $rating = $this->rating($id, 'ratings.edit');
        $this->attempt(fn () => $ratings->hideComment(auth()->user(), $rating, ! $rating->comment_hidden), $rating->comment_hidden ? __('ratings.admin.comment_shown') : __('ratings.admin.comment_hidden'));
    }

    /** A rating the viewer may act on: in one of his branches, for this permission. */
    private function rating(string $id, string $permission): OrderRating
    {
        $rating = OrderRating::findOrFail($id);
        abort_unless($rating->branch_id !== null && $this->can($permission, $rating->branch_id), 403);

        return $rating;
    }

    /** @return Builder<OrderRating> */
    private function scoped(bool $withFilters = true): Builder
    {
        $q = OrderRating::query();
        $this->branchScope('ratings.view')->apply($q->getQuery(), 'order_ratings.branch_id');
        if ($withFilters) {
            $days = in_array($this->period, self::PERIODS, true) ? (int) $this->period : 30;
            $q->where('order_ratings.created_at', '>=', CarbonImmutable::now()->subDays($days)->startOfDay())
                ->when($this->driver !== '', fn ($w) => $w->where('driver_id', $this->driver))
                ->when($this->stars === 'low', fn ($w) => $w->where('needs_attention', true))
                ->when(in_array($this->stars, ['1', '2', '3', '4', '5'], true), fn ($w) => $w->where('rating', (int) $this->stars));
        }

        return $q;
    }

    public function render(RatingStats $stats, RatingSettings $settings)
    {
        abort_unless($this->can('ratings.view'), 403);
        $base = $this->scoped();
        $s = trim($this->search);
        $list = ($this->tab === 'follow_up' ? $this->scoped(false)->where('needs_attention', true) : clone $base)
            ->with(['order:id,number', 'customer:id,name,phone', 'driver:id,name', 'branch:id,code,name_en,name_ar', 'resolver:id,name'])
            ->when($s !== '', fn ($q) => $q->whereHas('order', fn ($o) => $o->where('number', 'ilike', '%'.addcslashes($s, '%_\\').'%')))
            ->when($this->tab === 'follow_up', fn ($q) => $q->orderByRaw("case when follow_up_status = 'open' then 0 else 1 end"))
            ->orderByDesc('created_at')->paginate($this->perPage);
        $summary = $stats->summary($base, $settings->lowThreshold());
        $branchRows = $stats->byBranch($base);
        $driverRows = $stats->byDriver($base);
        $names = User::query()->whereIn('id', array_column($driverRows, 'driver_id'))->pluck('name', 'id');
        $branchNames = Branch::query()->whereIn('id', array_column($branchRows, 'branch_id'))->get(['id', 'code', 'name_en', 'name_ar'])->keyBy('id');
        $drivers = User::query()->whereIn('id', $this->scoped(false)->whereNotNull('driver_id')->distinct()->select('driver_id'))->orderBy('name')->get(['id', 'name']);

        return view('livewire.admin.ratings.ratings', [
            'rows' => $list,
            'summary' => $summary,
            'openCount' => $this->scoped(false)->where('follow_up_status', OrderRating::OPEN)->count(),
            'branchRows' => $branchRows, 'branchNames' => $branchNames,
            'driverRows' => $driverRows, 'driverNames' => $names,
            'branches' => $this->scopedBranches('ratings.view'),
            'drivers' => $drivers,
            'canEdit' => $this->can('ratings.edit'),
            'enabled' => $settings->enabled(),
            'tz' => BusinessTime::zone(),
        ])->title(__('ratings.admin.title'));
    }
}

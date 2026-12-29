<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Identity\Support\BranchScope;
use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\RepeatOrders\Models\RepeatOrderRun;
use App\Support\BusinessTime;
use App\Support\DomainException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The team's side of repeat orders (dashboard: Sales > Repeat orders): the list with filters, the "Next 7 days" plan with what each branch
 * needs in stock, and pause / resume / cancel for a customer who asked by phone. `orders.view` opens it and every list is limited to the
 * branches of the person's role (a plan belongs to its pickup branch, or to the branch that served its last delivery); changing a plan
 * needs `orders.edit` for that branch.
 */
class RepeatOrderAdmin
{
    public function __construct(private readonly AccessControl $access, private readonly RepeatOrderService $plans, private readonly RepeatOrderNotifier $notifier) {}

    public function scope(User $user): BranchScope
    {
        return $this->access->scope($user, 'orders.view');
    }

    /**
     * @param  array{status?: string, search?: string, branch?: string, frequency?: int|string}  $filters
     * @return Builder<RepeatOrder>
     */
    public function query(User $user, array $filters): Builder
    {
        $scope = $this->scope($user);
        $q = RepeatOrder::query()->with(['user:id,name,phone', 'branch:id,code,name_en,name_ar,status', 'items'])
            ->when(! $scope->all, fn ($q) => $scope->branchIds === [] ? $q->whereRaw('1 = 0') : $q->whereIn('branch_id', $scope->branchIds));
        $status = $filters['status'] ?? '';
        if (in_array($status, [RepeatOrder::ACTIVE, RepeatOrder::PAUSED, RepeatOrder::CANCELLED], true)) {
            $q->where('status', $status);
        } elseif ($status === 'attention') {
            $q->where(fn ($w) => $w->where('paused_reason', 'failures')->orWhere(fn ($a) => $a->where('status', RepeatOrder::ACTIVE)->whereNotNull('last_failure_reason')));
        }
        if (($filters['branch'] ?? '') !== '' && $scope->contains($filters['branch'])) {
            $q->where('branch_id', $filters['branch']);
        }
        if (in_array((int) ($filters['frequency'] ?? 0), RepeatOrder::FREQUENCIES, true)) {
            $q->where('frequency_weeks', (int) $filters['frequency']);
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 80), '%_\\').'%';
            $q->whereHas('user', fn ($u) => $u->where('name', 'ilike', $like)->orWhere('phone', 'ilike', $like));
        }

        return $q->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")->orderBy('next_date')->orderBy('id');
    }

    public function page(User $user, array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->query($user, $filters)->paginate($perPage);
    }

    /** @return array{active: int, paused: int, attention: int, next7: int} */
    public function stats(User $user): array
    {
        $base = fn () => $this->query($user, []);
        $until = BusinessTime::now()->addDays(6)->toDateString();

        return [
            'active' => $base()->where('status', RepeatOrder::ACTIVE)->count(),
            'paused' => $base()->where('status', RepeatOrder::PAUSED)->count(),
            'attention' => $this->query($user, ['status' => 'attention'])->count(),
            'next7' => $base()->where('status', RepeatOrder::ACTIVE)->whereDate('next_date', '<=', $until)->count(),
        ];
    }

    /**
     * The next 7 days: every date an active plan will be placed on, and per branch what it needs (product, units, plans), for stock planning.
     * A weekly plan counts on each of its dates. Prices are not shown: they are today's on the day.
     *
     * @return array{days: list<array{date: string, plans: int}>, branches: list<array{branch: ?array, plans: int, lines: list<array{variant_id: string, sku: string, name: string, units: int, plans: int}>}>}
     */
    public function nextDays(User $user, int $days = 7, string $branch = ''): array
    {
        $today = BusinessTime::now()->startOfDay();
        $end = $today->addDays($days - 1)->toDateString();
        $plans = $this->query($user, ['status' => RepeatOrder::ACTIVE, 'branch' => $branch])->whereDate('next_date', '<=', $end)
            ->with(['items.variant.product.translations', 'branch'])->limit(2000)->get();
        $perDay = [];
        for ($d = 0; $d < $days; $d++) {
            $perDay[$today->addDays($d)->toDateString()] = 0;
        }
        $byBranch = [];
        foreach ($plans as $plan) {
            $dates = [];
            for ($date = $plan->next_date->toDateString(); $date <= $end; $date = $plan->dateAfter($date)) {
                if ($date >= $today->toDateString()) {
                    $dates[] = $date;
                }
            }
            if ($dates === []) {
                continue;
            }
            foreach ($dates as $date) {
                $perDay[$date] = ($perDay[$date] ?? 0) + 1;
            }
            $key = $plan->branch_id ?? '';
            $byBranch[$key] ??= ['branch' => $plan->branch ? ['id' => $plan->branch->id, 'code' => $plan->branch->code, 'name' => $plan->branch->localized('name')] : null, 'plans' => 0, 'lines' => []];
            $byBranch[$key]['plans'] += count($dates);
            foreach ($plan->items as $item) {
                $v = $item->variant;
                if (! $v) {
                    continue;
                }
                $line = $byBranch[$key]['lines'][$v->id] ?? ['variant_id' => $v->id, 'sku' => (string) $v->sku, 'name' => (string) $v->product?->trans('name'), 'units' => 0, 'plans' => 0];
                $line['units'] += $item->quantity * count($dates);
                $line['plans'] += count($dates);
                $byBranch[$key]['lines'][$v->id] = $line;
            }
        }
        $branches = array_values(array_map(function ($b) {
            $lines = array_values($b['lines']);
            usort($lines, fn ($x, $y) => $y['units'] <=> $x['units']);

            return ['branch' => $b['branch'], 'plans' => $b['plans'], 'lines' => $lines];
        }, $byBranch));
        usort($branches, fn ($x, $y) => $y['plans'] <=> $x['plans']);

        return ['days' => array_map(fn ($d, $n) => ['date' => $d, 'plans' => $n], array_keys($perDay), $perDay), 'branches' => $branches];
    }

    /** A plan the person may see (same scope as the list), or 404. */
    public function find(User $user, string $id): RepeatOrder
    {
        $plan = $this->query($user, [])->whereKey($id)->first();
        if (! $plan) {
            throw new DomainException('repeat_order_not_found', __('repeat_orders.err.not_found'), 404);
        }

        return $plan;
    }

    /** @return list<array<string, mixed>> */
    public function runs(RepeatOrder $plan): array
    {
        return $this->plans->history($plan);
    }

    public function act(User $staff, string $id, string $action): RepeatOrder
    {
        $plan = $this->find($staff, $id);
        if (! $this->access->allows($staff, 'orders.edit', $plan->branch_id) || ($plan->branch_id === null && ! $this->access->allowsGlobally($staff, 'orders.edit'))) {
            throw new DomainException('forbidden', __('repeat_orders.admin.err_forbidden'), 403);
        }
        $customer = $plan->user;
        if (! $customer) {
            throw new DomainException('repeat_order_not_found', __('repeat_orders.err.not_found'), 404);
        }
        $result = match ($action) {
            'pause' => $this->plans->pause($customer, $plan, 'staff', $staff),
            'resume' => $this->plans->resume($customer, $plan, $staff),
            'skip' => $this->plans->skipNext($customer, $plan, $staff),
            'cancel' => $this->plans->cancel($customer, $plan, $staff),
            default => throw new DomainException('invalid_action', __('repeat_orders.admin.err_action'), 422),
        };
        if ($action === 'cancel') {
            rescue(fn () => $this->notifier->cancelledByStaff($result), report: true);
        } elseif ($action === 'pause') {
            rescue(fn () => $this->notifier->paused($result, 'staff'), report: true);
        }

        return $result;
    }

    /** How the plans did over the last 30 days (placed, partly placed, skipped by the customer, failed). */
    public function outcomes(User $user, int $days = 30): array
    {
        $ids = $this->query($user, [])->reorder()->select('repeat_orders.id');
        $rows = RepeatOrderRun::whereIn('repeat_order_id', $ids)->where('run_date', '>=', CarbonImmutable::now(BusinessTime::zone())->subDays($days)->toDateString())
            ->whereIn('status', RepeatOrderRun::FINAL)->groupBy('status')->select('status', DB::raw('count(*) as n'))->pluck('n', 'status');

        return ['placed' => (int) ($rows[RepeatOrderRun::PLACED] ?? 0), 'partial' => (int) ($rows[RepeatOrderRun::PARTIAL] ?? 0),
            'skipped' => (int) ($rows[RepeatOrderRun::SKIPPED] ?? 0), 'failed' => (int) ($rows[RepeatOrderRun::FAILED] ?? 0)];
    }
}

<?php

namespace App\Domain\Branches\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Operations\Services\LiveBoard;
use Illuminate\Support\Facades\DB;

/**
 * Which disabled branches a list must still show (the owner's rule: a disabled branch is not shown on any page).
 *
 *  - Every list of branches people look at or pick (filters, pickers, per-branch cards and boards, branch switchers, report rows, the apps' branch lists)
 *    shows the ACTIVE branches only, through {@see Branch::scopeListed()}.
 *  - A disabled branch that still holds something somebody must finish stays where that work is handled, marked "Disabled branch". This class finds
 *    them: the ids it returns are the `$keep` of {@see Branch::scopeListed()}. Each answer is one small query, and none at all while every branch is active.
 *  - The branch of an existing record (an order, a payment, a log line, a price change) is looked up as before and never filtered.
 */
final class BranchLists
{
    /** @return list<string> the ids of the disabled branches */
    public function disabledIds(): array
    {
        return Branch::query()->disabled()->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Disabled branches with cash still to deal with: an open cash shift, cash a collector has not handed in, hand-ins not banked yet, or a variance
     * nobody has reviewed. They stay on the cash page until that is done.
     *
     * @return list<string>
     */
    public function withCashToHandle(): array
    {
        $disabled = $this->disabledIds();
        if ($disabled === []) {
            return [];
        }

        return DB::table('cash_shifts')->select('branch_id')->whereIn('branch_id', $disabled)->where(fn ($w) => $w->where('status', 'open')->orWhere('variance_status', 'open'))
            ->union(DB::table('cash_collections')->select('branch_id')->whereIn('branch_id', $disabled)->where('tender', 'cash')
                ->whereIn('status', ['collected', 'partial'])->where('amount_collected', '>', 0)->whereNull('handed_in_at'))
            ->union(DB::table('cash_handovers')->select('branch_id')->whereIn('branch_id', $disabled)->where(fn ($w) => $w->whereNull('deposited_at')->orWhere('variance_status', 'open')))
            ->pluck('branch_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /**
     * Disabled branches with open order parts (anything that is not finished, cancelled or returned, {@see LiveBoard::OPEN}). They stay on the order,
     * delivery and pickup pages, the live board and the staff app until those orders are done.
     *
     * @return list<string>
     */
    public function withOpenOrders(): array
    {
        $disabled = $this->disabledIds();
        if ($disabled === []) {
            return [];
        }

        return DB::table('order_fulfillments')->whereIn('branch_id', $disabled)->whereIn('status', LiveBoard::OPEN)
            ->distinct()->pluck('branch_id')->map(fn ($id) => (string) $id)->values()->all();
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Services\FawranPresenter;
use App\Domain\Payments\Services\FawranReceiptStore;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Payments\Services\FawranSettings;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fawran transfers for the staff app (docs/api/FAWRAN.md): the reports customers sent, oldest first, and the two decisions. Permission
 * `payments.verify_transfer`, scoped to the person's branches (admins see all). A transfer outside the scope is "not found", never "forbidden".
 */
class FawranTransferController extends ApiController
{
    public function __construct(private readonly FawranService $fawran, private readonly FawranPresenter $presenter) {}

    /**
     * One page of transfers in one status. `meta.counts` gives every status for the same scope (the tabs), and the two alert settings let the app
     * colour the waiting time the way the dashboard does (amber after staff_alert_minutes, red after admin_alert_minutes).
     */
    public function index(Request $request, FawranSettings $settings): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(FawranTransfer::STATUSES)], 'branch_id' => 'nullable|uuid']);
        $status = $data['status'] ?? FawranTransfer::SUBMITTED;
        $scope = $this->scope(FawranService::PERMISSION, $data['branch_id'] ?? null);
        $q = FawranTransfer::query()->with(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])->where('status', $status)
            // Waiting: the oldest report first (it has waited longest). Decided: the latest decision first.
            ->when($status === FawranTransfer::SUBMITTED, fn ($x) => $x->orderBy('created_at')->orderBy('id'), fn ($x) => $x->orderByDesc('reviewed_at')->orderByDesc('id'));
        $scope->apply($q->getQuery(), 'branch_id');
        $page = $q->paginate($this->perPage($request, 50));
        $countQuery = FawranTransfer::query()->selectRaw('status, count(*) as n')->groupBy('status');
        $scope->apply($countQuery->getQuery(), 'branch_id');
        $counts = array_fill_keys(FawranTransfer::STATUSES, 0);
        foreach ($countQuery->toBase()->get() as $row) {
            $counts[$row->status] = (int) $row->n;
        }

        return response()->json(['data' => $this->presenter->rows($page->getCollection()),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
                'counts' => $counts, 'staff_alert_minutes' => $settings->staffAlertMinutes(), 'admin_alert_minutes' => $settings->adminAlertMinutes()]])
            ->header('Cache-Control', 'no-store');
    }

    public function show(string $transfer): JsonResponse
    {
        $t = $this->find($transfer);
        $earlier = FawranTransfer::query()->with(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])->where('order_id', $t->order_id)
            ->whereKeyNot($t->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        // The earlier reports are for context (what was said before and how it was decided); their receipts are not offered again.
        $earlierRows = array_map(fn (array $row) => array_diff_key($row, ['receipt_url' => true]), $this->presenter->rows($earlier));

        return response()->json(['data' => $this->presenter->rows(collect([$t]))[0] + ['earlier_reports' => $earlierRows]])
            ->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, string $transfer): JsonResponse
    {
        $t = $this->find($transfer);
        $data = $request->validate([
            'received_amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'note' => 'nullable|string|max:500',
            'confirm_checked_bank' => 'accepted',
        ], ['confirm_checked_bank.accepted' => __('fawran.confirm_required')], ['received_amount' => __('fawran.field.received_amount'), 'note' => __('fawran.field.note')]);
        $done = $this->fawran->verify($t, $this->user(), (string) $data['received_amount'], $data['note'] ?? null);

        return response()->json(['data' => $this->presenter->rows(collect([$done->load(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])]))[0]]);
    }

    public function reject(Request $request, string $transfer): JsonResponse
    {
        $t = $this->find($transfer);
        $data = $request->validate([
            'reason' => ['required', Rule::in(FawranTransfer::REJECT_REASONS)],
            'note' => 'nullable|string|max:500|required_if:reason,other',
        ], ['note.required_if' => __('fawran.note_required')], ['reason' => __('fawran.field.reason'), 'note' => __('fawran.field.note')]);
        $done = $this->fawran->reject($t, $this->user(), $data['reason'], $data['note'] ?? null);

        return response()->json(['data' => $this->presenter->rows(collect([$done->load(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])]))[0]]);
    }

    /** The receipt image: the target of the short-lived signed link in `receipt_url` (the signature AND the permission are checked). */
    public function receipt(string $transfer, FawranReceiptStore $receipts): Response
    {
        return $receipts->response($this->find($transfer));
    }

    private function find(string $id): FawranTransfer
    {
        abort_unless(Str::isUuid($id), 404);
        $t = FawranTransfer::query()->with(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])->find($id);
        abort_unless($t !== null && $this->fawran->mayDecide($this->user(), $t), 404);

        return $t;
    }
}

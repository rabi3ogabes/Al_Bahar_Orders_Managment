<?php

namespace App\Livewire\Admin\Finance;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Services\FawranPresenter;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Payments\Services\FawranSettings;
use App\Domain\Payments\Services\OrderPaymentPresenter;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Concerns\WithAdminTable;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Fawran transfers (docs/api/FAWRAN.md): the reports customers sent after paying by Fawran, oldest first. A person who may verify transfers at the
 * order's branch checks the bank account and verifies (the order is paid and goes to the branch) or rejects with a reason (the customer may report
 * again or pay another way). The timer turns amber after the branch alert time and red after the admin alert time. The Settings tab holds where
 * the money goes and the time limits, with a live preview of what the customer sees.
 */
class FawranTransferIndex extends Component
{
    use WithAdminTable;

    public const TABS = ['waiting', 'awaiting', 'verified', 'rejected', 'settings'];

    #[Url(except: 'waiting')]
    public string $tab = 'waiting';

    /** A transfer to bring to the top and highlight (from a notification or the order page). */
    #[Url(as: 'transfer', except: '')]
    public string $focus = '';

    /** Open a decision at once for the focused transfer (the Verify / Reject buttons of the order page): verify | reject. */
    #[Url(except: '')]
    public string $act = '';

    public bool $showVerify = false;

    public bool $showReject = false;

    #[Locked]
    public ?string $target = null;

    public string $received = '';

    public bool $confirmChecked = false;

    public string $note = '';

    public string $reason = 'not_received';

    /** @var array<string, mixed> the settings form */
    public array $s = [];

    public function mount(FawranSettings $settings): void
    {
        abort_unless($this->mayVerify() || $this->canGlobally('settings.view'), 403);
        if (! in_array($this->tab, self::TABS, true) || ($this->tab === 'settings' && ! $this->canGlobally('settings.view'))) {
            $this->tab = $this->mayVerify() ? 'waiting' : 'settings';
        }
        if ($this->tab !== 'settings' && ! $this->mayVerify()) {
            $this->tab = 'settings';
        }
        $this->fillSettings($settings);
        if ($this->mayVerify() && $this->focus !== '' && in_array($this->act, ['verify', 'reject'], true)) {
            $t = Str::isUuid($this->focus) ? FawranTransfer::query()->find($this->focus) : null;
            if ($t !== null && $t->isWaiting() && app(FawranService::class)->mayDecide(auth()->user(), $t)) {
                $this->act === 'verify' ? $this->askVerify($t->id) : $this->askReject($t->id);
            }
        }
        $this->act = '';
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, self::TABS, true) || ($this->tab === 'settings' ? ! $this->canGlobally('settings.view') : ! $this->mayVerify())) {
            $this->tab = $this->mayVerify() ? 'waiting' : 'settings';
        }
        $this->resetPage();
    }

    // ── Decisions ───────────────────────────────────────────────────────────────────────────────────────────────────

    public function askVerify(string $id): void
    {
        $t = $this->transfer($id);
        $this->target = $t->id;
        $this->received = $t->expected()->toDecimal();
        $this->confirmChecked = false;
        $this->note = '';
        $this->resetValidation();
        $this->showVerify = true;
    }

    public function verify(FawranService $fawran): void
    {
        $t = $this->transfer((string) $this->target);
        $this->validate([
            'received' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'confirmChecked' => 'accepted',
            'note' => 'nullable|string|max:500',
        ], ['confirmChecked.accepted' => __('fawran.confirm_required')], ['received' => __('fawran.field.received_amount'), 'note' => __('fawran.field.note')]);
        $done = $this->attempt(fn () => $fawran->verify($t, auth()->user(), $this->received, $this->note !== '' ? $this->note : null));
        if ($done instanceof FawranTransfer) {
            $over = Money::of($this->received)->minus($t->expected());
            $this->toast($over->isPositive() ? __('fawran.overpaid_toast', ['amount' => $over->format()]) : __('fawran.verified_toast'));
            $this->showVerify = false;
        }
    }

    public function askReject(string $id): void
    {
        $this->target = $this->transfer($id)->id;
        $this->reason = 'not_received';
        $this->note = '';
        $this->resetValidation();
        $this->showReject = true;
    }

    public function reject(FawranService $fawran): void
    {
        $t = $this->transfer((string) $this->target);
        $this->validate([
            'reason' => 'required|in:'.implode(',', FawranTransfer::REJECT_REASONS),
            'note' => 'nullable|string|max:500|required_if:reason,other',
        ], ['note.required_if' => __('fawran.note_required')], ['reason' => __('fawran.field.reason'), 'note' => __('fawran.field.note')]);
        $done = $this->attempt(fn () => $fawran->reject($t, auth()->user(), $this->reason, $this->note !== '' ? $this->note : null), __('fawran.rejected_toast'));
        if ($done instanceof FawranTransfer) {
            $this->showReject = false;
        }
    }

    // ── Settings ────────────────────────────────────────────────────────────────────────────────────────────────────

    public function saveSettings(Settings $store, FawranSettings $settings): void
    {
        abort_unless($this->canGlobally('settings.edit'), 403);
        $limits = FawranSettings::LIMITS;
        $this->validate([
            's.enabled' => 'boolean',
            's.account_type' => ['required', 'in:'.implode(',', FawranSettings::TYPES)],
            's.alias' => ['nullable', 'string', 'max:60', function ($attr, $v, $fail) {
                if (trim((string) $v) !== '' && FawranSettings::normalizeAlias((string) $v) === null) {
                    $fail(__('fawran.invalid_alias'));
                }
            }],
            's.cr_number' => ['nullable', 'string', 'max:40', $this->registrationRule('CR')],
            's.er_number' => ['nullable', 'string', 'max:40', $this->registrationRule('ER')],
            's.cl_number' => ['nullable', 'string', 'max:40', $this->registrationRule('CL')],
            's.alias_mobile' => ['nullable', 'string', 'max:20', function ($attr, $v, $fail) {
                if (trim((string) $v) !== '' && FawranSettings::normalizeMobile((string) $v) === null) {
                    $fail(__('fawran.invalid_mobile'));
                }
            }],
            's.iban' => ['nullable', 'string', 'max:40', function ($attr, $v, $fail) {
                $iban = FawranSettings::normalizeIban((string) $v);
                if ($iban !== '' && ! FawranSettings::validIban($iban)) {
                    $fail(__('fawran.invalid_iban'));
                }
            }],
            's.account_name' => 'nullable|string|max:120',
            's.bank_name' => 'nullable|string|max:60',
            's.report_window_minutes' => "required|integer|min:{$limits['report_window_minutes'][0]}|max:{$limits['report_window_minutes'][1]}",
            's.require_receipt' => 'boolean',
            's.retry_window_hours' => "required|integer|min:{$limits['retry_window_hours'][0]}|max:{$limits['retry_window_hours'][1]}",
            's.staff_alert_minutes' => "required|integer|min:{$limits['staff_alert_minutes'][0]}|max:{$limits['staff_alert_minutes'][1]}",
            's.admin_alert_minutes' => "required|integer|min:{$limits['admin_alert_minutes'][0]}|max:{$limits['admin_alert_minutes'][1]}|gte:s.staff_alert_minutes",
            's.min_order' => 'nullable|numeric|min:0|max:1000000',
            's.max_order' => 'nullable|numeric|min:1|max:1000000',
        ], ['s.admin_alert_minutes.gte' => __('fawran.admin_after_staff')], collect(FawranSettings::KEYS)->keys()->mapWithKeys(fn ($k) => ['s.'.$k => __('fawran.'.$k)])->all());
        if (($this->s['min_order'] ?? '') !== '' && ($this->s['max_order'] ?? '') !== '' && (float) $this->s['max_order'] <= (float) $this->s['min_order']) {
            $this->addError('s.max_order', __('fawran.max_above_min'));

            return;
        }
        $type = (string) $this->s['account_type'];
        $mobile = trim((string) ($this->s['alias_mobile'] ?? '')) !== '' ? FawranSettings::normalizeMobile((string) $this->s['alias_mobile']) : null;
        $iban = FawranSettings::normalizeIban((string) ($this->s['iban'] ?? ''));
        $alias = FawranSettings::normalizeAlias((string) ($this->s['alias'] ?? ''));
        $cr = FawranSettings::normalizeRegistration((string) ($this->s['cr_number'] ?? ''), 'CR');
        $er = FawranSettings::normalizeRegistration((string) ($this->s['er_number'] ?? ''), 'ER');
        $cl = FawranSettings::normalizeRegistration((string) ($this->s['cl_number'] ?? ''), 'CL');
        $name = trim((string) ($this->s['account_name'] ?? ''));
        // Only the ways of the chosen type count: a corporate account cannot be reached by the mobile number kept from before.
        $ways = FawranSettings::describe($type, ['mobile' => $mobile, 'alias' => $alias, 'iban' => $iban !== '' ? $iban : null, 'cr' => $cr, 'er' => $er, 'cl' => $cl]);
        if (! empty($this->s['enabled']) && ($name === '' || $ways === [])) {
            $this->addError('s.enabled', __('fawran.not_configured'));

            return;
        }

        $new = [
            'enabled' => (bool) ($this->s['enabled'] ?? false), 'account_type' => $type, 'alias_mobile' => $mobile, 'alias' => $alias,
            'iban' => $iban !== '' ? $iban : null, 'cr_number' => $cr, 'er_number' => $er, 'cl_number' => $cl,
            'account_name' => $name !== '' ? $name : null, 'bank_name' => trim((string) ($this->s['bank_name'] ?? '')) ?: null,
            'report_window_minutes' => (int) $this->s['report_window_minutes'], 'require_receipt' => (bool) ($this->s['require_receipt'] ?? true),
            'retry_window_hours' => (int) $this->s['retry_window_hours'], 'staff_alert_minutes' => (int) $this->s['staff_alert_minutes'],
            'admin_alert_minutes' => (int) $this->s['admin_alert_minutes'],
            'min_order' => ($this->s['min_order'] ?? '') !== '' ? Money::of(number_format((float) $this->s['min_order'], 2, '.', ''))->toDecimal() : null,
            'max_order' => ($this->s['max_order'] ?? '') !== '' ? Money::of(number_format((float) $this->s['max_order'], 2, '.', ''))->toDecimal() : null,
        ];
        DB::transaction(function () use ($new, $store, $settings) {
            foreach ($new as $key => $value) {
                $current = $settings->get($key);
                $same = is_bool($value) ? filter_var($current, FILTER_VALIDATE_BOOL) === $value && $current !== null : (string) $current === (string) $value;
                if (! $same) {
                    $store->set(FawranSettings::PREFIX.$key, $value);
                }
            }
        });
        $this->fillSettings($settings);
        $this->toast(__('fawran.saved'));
    }

    // ── View ────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function render(FawranService $fawran, FawranPresenter $presenter, FawranSettings $settings, OrderPaymentPresenter $payments)
    {
        $mayVerify = $this->mayVerify();
        $rows = [];
        $page = null;
        $counts = ['waiting' => 0, 'late' => 0, 'verified_today' => 0, 'awaiting' => 0];
        if ($mayVerify) {
            $scope = $this->branchScope(FawranService::PERMISSION);
            $base = fn () => tap(FawranTransfer::query(), fn ($q) => $scope->apply($q->getQuery(), 'branch_id'));
            $counts = [
                'waiting' => $base()->where('status', FawranTransfer::SUBMITTED)->count(),
                'late' => $base()->where('status', FawranTransfer::SUBMITTED)->where('created_at', '<=', now()->subMinutes($settings->staffAlertMinutes()))->count(),
                'verified_today' => $base()->where('status', FawranTransfer::VERIFIED)->where('reviewed_at', '>=', BusinessTime::local(now())?->startOfDay()->utc())->count(),
            ];
            // Fawran orders with no transfer reported yet (docs/api/FAWRAN.md, "Staff payment actions on the order"): confirm or switch from the order.
            $awaitingQuery = $payments->awaitingQuery(auth()->user(), $this->branch ?: null);
            $counts['awaiting'] = (clone $awaitingQuery)->count();
            if ($this->tab === 'awaiting') {
                $page = $awaitingQuery->with('fulfillments:id,order_id,branch_id,number')->paginate($this->perPage);
                /** @var Collection<int, Order> $orders */
                $orders = $page->getCollection();
                $rows = $payments->awaitingRows($orders);
            } elseif ($this->tab !== 'settings') {
                $status = ['waiting' => FawranTransfer::SUBMITTED, 'verified' => FawranTransfer::VERIFIED, 'rejected' => FawranTransfer::REJECTED][$this->tab];
                $q = $base()->with(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])->where('status', $status)
                    ->when($this->focus !== '' && Str::isUuid($this->focus), fn ($x) => $x->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$this->focus]))
                    ->when($status === FawranTransfer::SUBMITTED, fn ($x) => $x->orderBy('created_at')->orderBy('id'), fn ($x) => $x->orderByDesc('reviewed_at')->orderByDesc('id'));
                $page = $q->paginate($this->perPage);
                $rows = $presenter->rows($page->getCollection(), dashboard: true);
            }
        }

        return view('livewire.admin.finance.fawran-transfers', [
            'rows' => $rows,
            'page' => $page,
            'counts' => $counts,
            'mayVerify' => $mayVerify,
            'canSeeSettings' => $this->canGlobally('settings.view'),
            'canEditSettings' => $this->canGlobally('settings.edit'),
            'branches' => $mayVerify ? $this->scopedBranches(FawranService::PERMISSION) : collect(),
            'staffMinutes' => $settings->staffAlertMinutes(),
            'adminMinutes' => $settings->adminAlertMinutes(),
            'retryHours' => $settings->retryWindowHours(),
            'targetRow' => $this->target !== null && ($this->showVerify || $this->showReject) ? $this->targetRow($presenter) : null,
            'preview' => $this->preview(),
        ])->title(__('fawran.title'));
    }

    /** What the customer would see with the settings as typed (before saving). */
    private function preview(): array
    {
        $iban = FawranSettings::normalizeIban((string) ($this->s['iban'] ?? ''));

        return [
            'on' => ! empty($this->s['enabled']),
            'ways' => FawranSettings::describe((string) ($this->s['account_type'] ?? FawranSettings::INDIVIDUAL), [
                'mobile' => FawranSettings::normalizeMobile((string) ($this->s['alias_mobile'] ?? '')),
                'alias' => FawranSettings::normalizeAlias((string) ($this->s['alias'] ?? '')),
                'iban' => $iban !== '' && FawranSettings::validIban($iban) ? $iban : null,
                'cr' => FawranSettings::normalizeRegistration((string) ($this->s['cr_number'] ?? ''), 'CR'),
                'er' => FawranSettings::normalizeRegistration((string) ($this->s['er_number'] ?? ''), 'ER'),
                'cl' => FawranSettings::normalizeRegistration((string) ($this->s['cl_number'] ?? ''), 'CL'),
            ]),
            'name' => trim((string) ($this->s['account_name'] ?? '')),
            'bank' => trim((string) ($this->s['bank_name'] ?? '')),
            'minutes' => (int) ($this->s['report_window_minutes'] ?? 30),
            'receipt' => ! empty($this->s['require_receipt']),
        ];
    }

    private function targetRow(FawranPresenter $presenter): ?array
    {
        $t = FawranTransfer::query()->with(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])->find($this->target);

        return $t !== null && app(FawranService::class)->mayDecide(auth()->user(), $t) ? $presenter->row($t, null, dashboard: true) : null;
    }

    private function fillSettings(FawranSettings $settings): void
    {
        $mobile = $settings->aliasMobile();
        $this->s = [
            'enabled' => $settings->switchedOn(),
            'account_type' => $settings->accountType(),
            'alias' => $settings->alias() ?? (string) $settings->get('alias'),
            'cr_number' => $settings->crNumber() ?? (string) $settings->get('cr_number'),
            'er_number' => $settings->erNumber() ?? (string) $settings->get('er_number'),
            'cl_number' => $settings->clNumber() ?? (string) $settings->get('cl_number'),
            'alias_mobile' => $mobile !== null ? FawranSettings::displayMobile($mobile) : (string) $settings->get('alias_mobile'),
            'iban' => ($iban = $settings->iban()) !== null ? FawranSettings::groupIban($iban) : (string) $settings->get('iban'),
            'account_name' => (string) $settings->accountName(),
            'bank_name' => (string) $settings->bankName(),
            'report_window_minutes' => $settings->reportWindowMinutes(),
            'require_receipt' => $settings->requireReceipt(),
            'retry_window_hours' => $settings->retryWindowHours(),
            'staff_alert_minutes' => $settings->staffAlertMinutes(),
            'admin_alert_minutes' => $settings->adminAlertMinutes(),
            'min_order' => $settings->minOrder()?->toDecimal() ?? '',
            'max_order' => $settings->maxOrder()?->toDecimal() ?? '',
        ];
    }

    /** A CR, ER or CL number that is typed must be one (the number only; the bank app's own prefix is dropped). */
    private function registrationRule(string $prefix): \Closure
    {
        return function ($attr, $v, $fail) use ($prefix) {
            if (trim((string) $v) !== '' && FawranSettings::normalizeRegistration((string) $v, $prefix) === null) {
                $fail(__('fawran.invalid_registration'));
            }
        };
    }

    private function mayVerify(): bool
    {
        return $this->can(FawranService::PERMISSION);
    }

    /** A transfer this person may decide (404 otherwise, so a guessed id learns nothing). */
    private function transfer(string $id): FawranTransfer
    {
        abort_unless(Str::isUuid($id), 404);
        $t = FawranTransfer::query()->find($id);
        abort_unless($t !== null && app(FawranService::class)->mayDecide(auth()->user(), $t), 404);

        return $t;
    }
}

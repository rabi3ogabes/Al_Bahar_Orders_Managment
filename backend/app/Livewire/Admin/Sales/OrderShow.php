<?php

namespace App\Livewire\Admin\Sales;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Models\DeliveryProvider;
use App\Domain\Fulfillment\Models\DriverProfile;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Fulfillment\Services\DriverLed;
use App\Domain\Fulfillment\Services\DriverPosition;
use App\Domain\Fulfillment\Services\Eta\EtaService;
use App\Domain\Fulfillment\Services\PickupService;
use App\Domain\Fulfillment\Services\RouteHistory;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Orders\Enums\FulfillmentStatus as FS;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderCancellation;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Orders\Models\ReturnRequest;
use App\Domain\Orders\Models\SubstitutionRequest;
use App\Domain\Orders\Services\OrderAdjustmentService;
use App\Domain\Orders\Services\OrderService;
use App\Domain\Orders\Support\ParcelAccess;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\FawranPresenter;
use App\Domain\Payments\Services\FawranService;
use App\Domain\Payments\Services\OrderPaymentPresenter;
use App\Domain\Payments\Services\PaymentLinks;
use App\Domain\Payments\Services\StaffPaymentChange;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\BusinessTime;
use App\Support\Geo;
use App\Support\MapConfig;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Order workspace: customer, lines, per-branch fulfillments with only the valid next steps (state machine + permission),
 * payments, full timeline, internal notes, invoice, cancellation decisions, partial/full cancel and return requests.
 */
class OrderShow extends Component
{
    use InteractsWithAdmin {
        attempt as private runAttempt;
    }

    #[Locked]
    public string $orderId;

    /** Compact mode inside a side window (list → record view): same data and actions, no page chrome, no route map. */
    #[Locked]
    public bool $drawer = false;

    public string $note = '';

    /** Dialog state: cancel_order | cancel_fulfillment | return_fulfillment | delivery | decide_cancellation | pickup_manual */
    public ?string $dialog = null;

    /** Open a payment action at once (the buttons of Finance → Fawran transfers → Awaiting payment): confirm | method. Read once on load. */
    #[Url(as: 'pay', except: '')]
    public string $pay = '';

    #[Locked]
    public ?string $target = null;

    public array $form = [];

    public bool $showDialog = false;

    /** Steps a staff member may take directly from this screen; other transitions belong to pickup/delivery flows. */
    private const DIRECT = [FS::Accepted, FS::Preparing, FS::Ready];

    public function mount(Order $order, bool $drawer = false): void
    {
        abort_unless(self::viewableBy(auth()->user(), $order), 403);
        $this->orderId = $order->id;
        $this->drawer = $drawer;
        $ask = $this->pay;
        $this->pay = '';
        if (! $drawer && ($act = $this->payActions($order)) !== null) {
            if ($ask === 'confirm' && $act['confirm']['allowed']) {
                $this->open('fawran_confirm');
            } elseif ($ask === 'method' && $act['canChange']) {
                $this->open('payment_method');
            }
        }
    }

    /** The page's own gate, shared with the side windows: orders.view at any branch the order touches. */
    public static function viewableBy(?User $user, Order $order): bool
    {
        $acl = app(AccessControl::class);

        return $user !== null && collect($order->branchIds())->contains(fn ($b) => $acl->allows($user, 'orders.view', $b));
    }

    /** A successful action inside a side window tells the list behind it to refresh its row. */
    protected function attempt(callable $action, ?string $success = null): mixed
    {
        $result = $this->runAttempt($action, $success);
        if ($result !== null && $this->drawer) {
            $this->dispatch('record-changed');
        }

        return $result;
    }

    private function order(): Order
    {
        return Order::findOrFail($this->orderId);
    }

    private function fulfillment(string $id): OrderFulfillment
    {
        return OrderFulfillment::where('order_id', $this->orderId)->findOrFail($id);
    }

    public function advance(string $fulfillmentId, string $to, OrderService $svc): void
    {
        $f = $this->fulfillment($fulfillmentId);
        $target = FS::tryFrom($to);
        abort_unless($target && in_array($target, self::DIRECT, true), 422);
        $this->authorizeBranch(OrderService::permissionFor($target), $f->branch_id); // accepted / preparing / ready: the order desk (orders.edit)
        $this->attempt(fn () => $svc->transition($f, $target, auth()->user()), __('sales_admin.moved_to', ['status' => __('status.'.$target->value)]));
    }

    public function markPickupReady(string $fulfillmentId, PickupService $pickup): void
    {
        $f = $this->fulfillment($fulfillmentId);
        $this->authorizeBranch('pickup.edit', $f->branch_id);
        $this->attempt(fn () => $pickup->markReady($f, auth()->user()), __('sales_admin.pickup_ready_done'));
    }

    public function open(string $dialog, ?string $target = null): void
    {
        abort_unless(in_array($dialog, ['cancel_order', 'cancel_fulfillment', 'return_fulfillment', 'delivery', 'decide_cancellation', 'pickup_manual', 'fawran_confirm', 'payment_method'], true), 422);
        if (in_array($dialog, ['fawran_confirm', 'payment_method'], true)) {
            abort_unless($this->payActions($this->order()) !== null, 403);
        }
        $this->resetValidation();
        $this->dialog = $dialog;
        $this->target = $target;
        $o = $dialog === 'pickup_manual' ? $this->order() : null;
        $this->form = match ($dialog) {
            'delivery' => ['mode' => 'internal', 'provider_id' => '', 'driver_id' => '', 'scheduled_for' => ''],
            'decide_cancellation' => ['note' => ''],
            'pickup_manual' => ['phone_last4' => '', 'reason' => '', 'collector' => (string) $o?->customer_name, 'tender' => 'cash',
                'amount' => Money::of($o?->grand_total)->minus(Money::of($o?->paid_total))->toDecimal(), 'receipt' => ''],
            // The amount that arrived starts at what is due: the person checks it against the bank account and corrects it if it differs.
            'fawran_confirm' => ['amount' => Money::of($this->order()->grand_total)->minus(Money::of((string) ($this->order()->paid_total ?? '0')))->max(Money::zero())->toDecimal(),
                'reference' => '', 'note' => '', 'checked' => false],
            'payment_method' => ['method' => collect(app(StaffPaymentChange::class)->options($this->order()))->firstWhere('available', true)['method'] ?? '', 'note' => ''],
            default => ['reason_code' => 'customer_request', 'reason' => ''],
        };
        $this->showDialog = true;
    }

    public function confirmDialog(OrderService $orders, DeliveryService $deliveries, PickupService $pickup): void
    {
        match ($this->dialog) {
            'cancel_order' => $this->cancelOrder($orders),
            'cancel_fulfillment', 'return_fulfillment' => $this->closeFulfillment($orders),
            'delivery' => $this->arrangeDelivery($deliveries),
            'pickup_manual' => $this->handOverWithoutPass($pickup),
            'fawran_confirm' => $this->confirmFawranPayment(),
            'payment_method' => $this->changePaymentMethod(),
            default => abort(422),
        };
    }

    /**
     * The team's payment actions on this order (docs/api/FAWRAN.md, "Staff payment actions on the order"), for a person who verifies Fawran payments at
     * the order's branch: confirm a Fawran payment after checking the bank account, and change the way of paying (Fawran <-> cash). Null otherwise.
     *
     * @return array<string, mixed>|null
     */
    private function payActions(Order $o): ?array
    {
        $branch = $o->fulfillments()->orderBy('number')->value('branch_id');
        if (! app(FawranService::class)->scope(auth()->user())->contains($branch)) {
            return null;
        }
        $detail = app(OrderPaymentPresenter::class)->detail($o);
        $blocker = app(StaffPaymentChange::class)->blocker($o);

        return [
            'confirm' => $detail['fawran']['confirm'],
            'waitingTransferId' => $detail['fawran']['waiting_transfer_id'],
            'options' => $detail['change_to'],
            // The change button shows while the method could still change (it explains in the window why an option is not offered).
            'canChange' => $blocker === null && $detail['change_to'] !== [],
            'due' => $detail['amount_due'],
        ];
    }

    private function confirmFawranPayment(): void
    {
        $o = $this->order();
        abort_unless($this->payActions($o) !== null, 403);
        $this->validate([
            'form.amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'form.checked' => 'accepted',
            'form.reference' => 'nullable|string|max:64',
            'form.note' => 'nullable|string|max:500',
        ], ['form.checked.accepted' => __('fawran.confirm_required')],
            ['form.amount' => __('fawran.field.received_amount'), 'form.reference' => __('fawran.col_reference'), 'form.note' => __('fawran.field.note')]);
        $done = $this->attempt(fn () => app(FawranService::class)->confirmOnOrder($o, auth()->user(), (string) $this->form['amount'],
            ['bank_reference' => $this->form['reference'] ?: null, 'sent_at' => CarbonImmutable::now()], $this->form['note'] ?: null),
            __('payment_change.ui.confirmed', ['number' => $o->number]));
        if ($done !== null) {
            $this->showDialog = false;
        }
    }

    private function changePaymentMethod(): void
    {
        $o = $this->order();
        abort_unless($this->payActions($o) !== null, 403);
        $this->validate(['form.method' => ['required', Rule::in(StaffPaymentChange::METHODS)], 'form.note' => 'nullable|string|max:300'],
            ['form.method.required' => __('payment_change.ui.choose_method')], ['form.note' => __('payment_change.ui.note')]);
        $done = $this->attempt(fn () => app(StaffPaymentChange::class)->change($o, auth()->user(), $this->form['method'], $this->form['note'] ?: null),
            __('payment_change.ui.changed', ['method' => __('status.'.$this->form['method'])]));
        if ($done !== null) {
            $this->showDialog = false;
        }
    }

    /** A new pass for a part ready for pickup (the old one stops working, the customer is told): the way out of an expired or lost pass. */
    public function reissuePass(string $fulfillmentId, PickupService $pickup): void
    {
        $f = $this->fulfillment($fulfillmentId);
        $this->authorizeBranch('pickup.edit', $f->branch_id);
        $this->attempt(fn () => $pickup->reissue($f, auth()->user(), 'dashboard'), __('ops_integrity.ui.pass_reissued'));
    }

    /** A manager hands the goods over without the pass: the order's number (this page) and the last 4 digits of the customer's phone stand in for it. */
    private function handOverWithoutPass(PickupService $pickup): void
    {
        $f = $this->fulfillment((string) $this->target);
        $this->authorizeBranch('pickup.approve', $f->branch_id);
        $order = $this->order();
        $needsPayment = $order->payment_method === 'pay_at_pickup' && ! $order->payment_status->isSettled();
        $data = $this->validate([
            'form.phone_last4' => 'required|digits:4',
            'form.reason' => 'required|string|min:3|max:500',
            'form.collector' => 'required|string|min:2|max:120',
            'form.tender' => $needsPayment ? 'required|in:cash,card_terminal' : 'nullable',
            'form.amount' => $needsPayment ? 'required|numeric|min:0' : 'nullable',
            'form.receipt' => 'nullable|string|max:120',
        ], [], ['form.phone_last4' => __('ops_integrity.ui.manual_phone'), 'form.reason' => __('ops_integrity.ui.manual_reason'), 'form.collector' => __('ops_integrity.ui.manual_collected_by'),
            'form.amount' => __('sales_admin.amount_received')])['form'];
        $collection = $needsPayment ? ['tender' => $data['tender'], 'amount' => (string) $data['amount'], 'receipt_reference' => $data['receipt'] ?: null] : null;
        $done = $this->attempt(fn () => $pickup->handoverByDetails($order->number, $data['phone_last4'], auth()->user(), $f->branch_id, $data['reason'], [], trim($data['collector']), $collection),
            __('ops_integrity.ui.manual_done'));
        if ($done !== null) {
            $this->showDialog = false;
        }
    }

    private function reasonRules(): array
    {
        return $this->validate([
            'form.reason_code' => 'required|in:customer_request,out_of_stock,payment_issue,fraud_suspected,duplicate_order,damaged,customer_no_show,other',
            'form.reason' => 'required|string|min:3|max:500',
        ], [], ['form.reason' => __('admin.reason'), 'form.reason_code' => __('admin.reason')])['form'];
    }

    private function cancelOrder(OrderService $orders): void
    {
        $data = $this->reasonRules();
        $order = $this->order()->load('fulfillments');
        foreach ($order->fulfillments as $f) {
            $this->authorizeBranch('orders.approve', $f->branch_id);
        }
        if ($this->attempt(fn () => $orders->cancelOrder($order, auth()->user(), $data['reason_code'], $data['reason']), __('sales_admin.order_cancelled'))) {
            $this->showDialog = false;
        }
    }

    private function closeFulfillment(OrderService $orders): void
    {
        $data = $this->reasonRules();
        $f = $this->fulfillment((string) $this->target);
        $to = $this->dialog === 'cancel_fulfillment' ? FS::Cancelled : FS::Returned;
        $this->authorizeBranch(OrderService::permissionFor($to), $f->branch_id); // cancelling a part and marking it returned (stock goes back) are manager decisions
        $msg = $to === FS::Cancelled ? __('sales_admin.fulfillment_cancelled') : __('sales_admin.fulfillment_returned');
        if ($this->attempt(fn () => $orders->transition($f, $to, auth()->user(), $data['reason_code'], ['reason' => $data['reason']]), $msg)) {
            $this->showDialog = false;
        }
    }

    private function arrangeDelivery(DeliveryService $deliveries): void
    {
        $f = $this->fulfillment((string) $this->target);
        $this->authorizeBranch('deliveries.create', $f->branch_id);
        $data = $this->validate([
            'form.mode' => 'required|in:internal,provider',
            'form.provider_id' => 'required_if:form.mode,provider|nullable|uuid|exists:delivery_providers,id',
            'form.driver_id' => 'nullable|uuid|exists:users,id',
            'form.scheduled_for' => 'nullable|date|after:now',
        ], [], ['form.provider_id' => __('sales_admin.provider'), 'form.driver_id' => __('sales_admin.driver'), 'form.scheduled_for' => __('sales_admin.scheduled_for')])['form'];
        $u = auth()->user();
        $ok = $this->attempt(function () use ($deliveries, $f, $data, $u) {
            $d = $deliveries->create($f, $u, $data['mode'], $data['provider_id'] ?: null, $data['scheduled_for'] ?: null);
            if ($data['mode'] === 'internal' && $data['driver_id']) {
                $deliveries->assignDriver($d, User::findOrFail($data['driver_id']), $u);
            }

            return $d;
        }, __('sales_admin.delivery_created'));
        if ($ok) {
            $this->showDialog = false;
        }
    }

    public function decideCancellation(string $cancellationId, bool $approve, OrderService $orders): void
    {
        $c = OrderCancellation::where('order_id', $this->orderId)->findOrFail($cancellationId);
        foreach ($this->order()->branchIds() as $b) {
            $this->authorizeBranch('orders.approve', $b);
        }
        $note = trim((string) ($this->form['note'] ?? '')) ?: null;
        if ($this->attempt(fn () => $orders->decideCancellation($c, auth()->user(), $approve, $note), $approve ? __('sales_admin.cancellation_approved') : __('sales_admin.cancellation_rejected'))) {
            $this->form = [];
        }
    }

    /** Notes are a write: read-only roles (auditor) can read them but not add them. */
    private function canNote(Order $order): bool
    {
        return collect($order->branchIds())->contains(fn ($b) => $this->can('orders.edit', $b));
    }

    /** The payment link made by the "Payment link" button (shown to copy; null until asked for). Never stored: a new one each time. */
    public ?string $payLink = null;

    /** Makes a payment link for an order still waiting for its card payment, to send to the customer (see PaymentLinks). */
    public function makePayLink(PaymentLinks $links): void
    {
        abort_unless($this->can('payments.view'), 403);
        $order = $this->order();
        $link = $links->for($order);
        if ($link === null) {
            $this->payLink = null;
            $this->toast(__('sales_admin.pay_link_unavailable'), 'error');

            return;
        }
        $this->payLink = $link['url'];
        app(AuditLogger::class)->log('order.payment_link_created', $order, [], ['expires_at' => $link['expires_at']], actor: auth()->user());
    }

    public function addNote(OrderService $orders): void
    {
        abort_unless($this->canNote($this->order()), 403);
        $this->validate(['note' => 'required|string|min:2|max:2000'], [], ['note' => __('admin.notes')]);
        if ($this->attempt(fn () => $orders->addNote($this->order(), auth()->user(), trim($this->note)), __('sales_admin.note_added'))) {
            $this->reset('note');
        }
    }

    #[On('driver-changed')]
    public function driverChanged(): void {}

    /** The "Adjust items" window changed the order (or found it already changed): show what it is now, and tell the list behind a side window. */
    #[On('order-adjusted')]
    public function adjusted(): void
    {
        if ($this->drawer) {
            $this->dispatch('record-changed');
        }
    }

    public function render(OrderAdjustmentService $adjustments)
    {
        $o = Order::with(['placedBy:id,name', 'items', 'fulfillments.branch', 'fulfillments.items', 'fulfillments.pickup', 'fulfillments.deliveries.driver:id,name', 'fulfillments.deliveries.provider:id,name',
            'notes.author:id,name', 'cancellations.requester:id,name', 'coupons', 'user:id,name,phone,email,status',
            'revisions.lines', 'revisions.branch:id,name_en,name_ar', 'revisions.actor:id,name', 'revisions.refund:id,number,status,amount'])->findOrFail($this->orderId);
        $u = auth()->user();
        $acl = app(AccessControl::class);
        $at = fn (string $perm, string $branch) => $acl->allows($u, $perm, $branch);

        // Questions about the WHOLE order (can it be cancelled, may I decide a cancellation) are answered from every parcel. What the page then shows is
        // narrowed to the viewer's own branches: another branch's parcels, lines, item changes, notes and timeline are never sent to the browser.
        $parcelCount = $o->fulfillments->count();
        $partlyHandedOver = app(OrderService::class)->partlyHandedOver($o);
        $cancellable = $o->fulfillments->contains(fn ($f) => $f->status->canTransitionTo(FS::Cancelled))
            && $o->fulfillments->every(fn ($f) => $at('orders.approve', $f->branch_id)) && ! $partlyHandedOver;
        $canDecideAll = $o->fulfillments->every(fn ($f) => $at('orders.approve', $f->branch_id));
        $scope = ParcelAccess::scope($u);
        ParcelAccess::narrow($o, $scope);

        $actions = [];
        foreach ($o->fulfillments as $f) {
            $next = collect($f->status->allowedNext());
            $a = [];
            $led = app(DriverLed::class)->isLed($f);
            $mayMove = ! $led || app(DriverLed::class)->isAdmin($u); // a driver-led part is moved by its driver (or an administrator)
            if ($mayMove && $at('orders.edit', $f->branch_id) && $o->status->value !== 'pending_payment') {
                foreach (self::DIRECT as $step) {
                    if ($next->contains($step) && ! ($step === FS::Ready && $f->type === 'pickup')) {
                        $a[] = ['action' => 'transition', 'to' => $step->value];
                    }
                }
            }
            if ($f->type === 'pickup' && $next->contains(FS::PickupReady) && $at('pickup.edit', $f->branch_id) && $o->status->value !== 'pending_payment') {
                $a[] = ['action' => 'pickup_ready'];
            }
            $active = $f->activeDelivery();
            if ($mayMove && $f->type === 'delivery' && $f->status === FS::Ready && (! $active || ! $active->status->isActive()) && $at('deliveries.create', $f->branch_id)) {
                $a[] = ['action' => 'delivery'];
            }
            $actions[$f->id] = [
                'adjust' => $at('orders.edit', $f->branch_id) && $adjustments->blockedReason($f, $o) === null,
                'steps' => $a,
                'cancel' => $next->contains(FS::Cancelled) && ! app(OrderService::class)->goodsAreOut($f) && $at('orders.approve', $f->branch_id) && $parcelCount > 1,
                'return' => in_array($f->status, [FS::Delivered, FS::PickedUp], true) && $at(OrderService::permissionFor(FS::Returned), $f->branch_id),
                'delivery' => $active,
                'driver_led' => $led,
                'scan' => $f->type === 'pickup' && in_array($f->pickup?->status, ['ready', 'partially_collected'], true) && $at('pickup.approve', $f->branch_id),
                // A part waiting at the counter: a new pass (pickup.edit) when the customer's expired or was lost, and a manager's hand-over without the pass (pickup.approve).
                'reissue' => $f->type === 'pickup' && $f->status === FS::PickupReady && in_array($f->pickup?->status, ['ready', 'partially_collected'], true) && $at('pickup.edit', $f->branch_id),
                'manual' => $f->type === 'pickup' && $f->status === FS::PickupReady && in_array($f->pickup?->status, ['ready', 'partially_collected'], true) && $at('pickup.approve', $f->branch_id)
                    && ! $o->status->isTerminal() && $o->status->value !== 'pending_payment',
            ];
        }
        // Goods that already left the branch cannot be cancelled with the order: the manager cancels the parts still at the branch one by one, or records a return.
        $pendingCancellation = $o->cancellations->firstWhere('status', 'requested');

        $people = User::whereIn('id', $o->history->pluck('actor_id')->filter()->unique())->pluck('name', 'id');
        $timeline = $o->history->reverse()->values()->map(fn ($h) => [
            'label' => $this->historyLabel($h->kind, $h->to_status, $o->fulfillments->firstWhere('id', $h->order_fulfillment_id)?->branch?->code, $h->metadata),
            'at' => BusinessTime::display($h->created_at),
            'by' => $h->actor_id ? ($people[$h->actor_id] ?? null) : ($h->actor_type === 'system' ? __('sales_admin.system') : null),
            'reason' => isset($h->metadata['on_behalf_of']) ? __('neworder_admin.on_behalf') : ($h->reason ? self::reasonLabel($h->reason) : null),
            'internal' => ! $h->is_customer_visible,
            'state' => in_array($h->to_status, ['cancelled', 'failed', 'expired', 'rejected'], true) ? 'failed' : 'done',
        ])->all();

        $routeCards = [];
        foreach ($this->drawer ? [] : $o->fulfillments as $f) {
            if ($actions[$f->id]['delivery'] && ($card = $this->routeCard($actions[$f->id]['delivery'], $o, $f))) {
                $routeCards[$f->id] = $card;
            }
        }

        $drivers = $actions && collect($actions)->contains(fn ($a) => collect($a['steps'])->contains('action', 'delivery'))
            ? User::whereIn('id', BranchEmployee::whereIn('branch_id', $o->fulfillments->pluck('branch_id'))->where('is_active', true)->where('is_delivery_driver', true)->select('user_id'))->where('status', 'active')->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('livewire.admin.sales.order-show', [
            'o' => $o,
            'actions' => $actions,
            'cancellable' => $cancellable && ! $o->status->isTerminal(),
            'partlyHandedOver' => $partlyHandedOver && ! $o->status->isTerminal(),
            'pendingCancellation' => $pendingCancellation,
            'canDecide' => $pendingCancellation && $canDecideAll,
            'payments' => Payment::where('order_id', $o->id)->with(['refunds', 'collections.collector:id,name'])->orderByDesc('attempt')->get(),
            'returns' => ReturnRequest::where('order_id', $o->id)->when(! $scope->all, fn ($q) => $q->whereIn('branch_id', $scope->branchIds))->latest()->get(),
            // Replacements the customer was asked about and has not answered: shown as "Waiting for the customer" with a live clock.
            'substitutionWaits' => SubstitutionRequest::where('order_id', $o->id)->where('status', SubstitutionRequest::WAITING)->when(! $scope->all, fn ($q) => $q->whereIn('branch_id', $scope->branchIds))
                ->with(['original', 'replacement'])->orderBy('deadline_at')->get(),
            'timeline' => $timeline,
            'drivers' => $drivers,
            'routeCards' => $routeCards,
            'mapConfig' => $routeCards ? MapConfig::payload() : null,
            'providers' => DeliveryProvider::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canNote' => $this->canNote($o),
            'canPayments' => $this->can('payments.view'),
            'payLinkAvailable' => $this->can('payments.view') && app(PaymentLinks::class)->available($o),
            'fawran' => $this->fawranPanel($o),
            'payActions' => $this->payActions($o),
            'canCustomer' => $o->user_id && $this->can('customers.view'),
        ])->title($o->number);
    }

    /**
     * The Fawran transfer panel of a Fawran order: the latest report (and the earlier ones), whether this person may verify it, and the time the
     * customer has to report. Null for any other order.
     *
     * @return array<string, mixed>|null
     */
    private function fawranPanel(Order $o): ?array
    {
        if ($o->payment_method !== FawranService::METHOD) {
            return null;
        }
        $fawran = app(FawranService::class);
        $all = FawranTransfer::query()->with(['order', 'branch', 'payment:id,attempt', 'reviewer:id,name'])->where('order_id', $o->id)->orderByDesc('created_at')->get();
        $rows = app(FawranPresenter::class)->rows($all, dashboard: true);
        $latest = $all->first();

        return [
            'state' => $fawran->state($o, $latest),
            'latest' => $rows[0] ?? null,
            'earlier' => array_slice($rows, 1),
            'mayDecide' => $latest !== null && $latest->isWaiting() && $fawran->mayDecide(auth()->user(), $latest),
            'dueAt' => $o->payment_due_at,
        ];
    }

    /**
     * What the compact route map of a delivery shows: the recorded path with its stops, the branch it left from, the customer's pin, the
     * driver's last position while the order is on the road and the arrival estimate. Null when nothing was recorded yet.
     *
     * @return array<string, mixed>|null
     */
    private function routeCard(Delivery $d, Order $o, OrderFulfillment $f): ?array
    {
        $route = app(RouteHistory::class)->forDelivery($d->id, 250);
        $onRoad = in_array($d->status->value, ['picked_up', 'out_for_delivery'], true);
        $position = $onRoad && $d->driver_id ? DriverPosition::of(DriverProfile::find($d->driver_id)) : null;
        if ($route['points'] === [] && $position === null) {
            return null;
        }
        $to = $o->address_snapshot ?? [];
        $destination = Geo::validPoint($to['latitude'] ?? null, $to['longitude'] ?? null) ? ['lat' => (float) $to['latitude'], 'lng' => (float) $to['longitude']] : null;
        $branch = $f->branch;
        $eta = $position && $destination ? app(EtaService::class)->between($d->id, $position['lat'], $position['lng'], $destination['lat'], $destination['lng']) : null;

        return [
            'routes' => [['points' => $route['points'], 'stops' => $route['stops']]],
            'destination' => $destination,
            'origin' => $branch && Geo::validPoint($branch->latitude, $branch->longitude) ? ['lat' => (float) $branch->latitude, 'lng' => (float) $branch->longitude, 'name' => $branch->localized('name')] : null,
            'driver' => $position ? $position + ['name' => DriverPosition::firstName($d->driver?->name)] : null,
            'eta' => $eta ? ['minutes' => $eta['minutes']] : null,
            'summary' => $route['distance_m'] > 0 ? ['km' => round($route['distance_m'] / 1000, 1), 'min' => max(1, (int) round(($route['duration_s'] ?? 0) / 60)), 'stops' => count($route['stops'])] : null,
            'fingerprint' => $d->status->value.'|'.$route['raw_count'].'|'.($position['at'] ?? ''),
        ];
    }

    /** Machine reason codes (placed, payment_received, out_of_stock…) → translated label; free text passes through. */
    public static function reasonLabel(string $reason): string
    {
        foreach (['sales_admin.hr_', 'sales_admin.rc_', 'sales_admin.fail_', 'finance_admin.rrc_'] as $prefix) {
            if (preg_match('/^[a-z_]+$/', $reason) && Lang::has($prefix.$reason)) {
                return __($prefix.$reason);
            }
        }

        return preg_match('/^[a-z_]+$/', $reason) ? Str::headline($reason) : $reason;
    }

    /** @param  array<string, mixed>|null  $meta */
    private function historyLabel(string $kind, string $to, ?string $branch, ?array $meta = null): string
    {
        $status = Lang::has('status.'.$to) ? __('status.'.$to) : Str::headline($to);

        return match ($kind) {
            'driver' => __('driver_led.history', ['from' => $meta['from'] ?? '—', 'to' => $meta['to'] ?? '—']),
            'items_changed' => __('sales_admin.hist_items_changed', ['branch' => $branch ?? '—', 'n' => $meta['revision'] ?? '']),
            'payment' => __('sales_admin.hist_payment', ['status' => $status]),
            'fulfillment' => __('sales_admin.hist_fulfillment', ['branch' => $branch ?? '—', 'status' => $status]),
            'return' => __('sales_admin.hist_return', ['status' => $status]),
            default => __('sales_admin.hist_order', ['status' => $status]),
        };
    }
}

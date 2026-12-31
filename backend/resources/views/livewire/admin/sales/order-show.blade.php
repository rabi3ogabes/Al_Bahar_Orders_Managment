@php
    $addr = $o->address_snapshot ?? [];
    $stepMeta = [
        'accepted' => ['check', __('sales_admin.act_accept')],
        'preparing' => ['package', __('sales_admin.act_prepare')],
        'ready' => ['boxes', __('sales_admin.act_ready')],
    ];
@endphp
<div @class(['mx-auto max-w-7xl' => ! $drawer])>
    @if (! $drawer)
    <a href="{{ route('admin.orders.index') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm text-ink-500 hover:text-brass-600"><x-icon name="chevron-left" class="size-4 rtl-flip" />{{ __('nav.orders') }}</a>

    <div class="mb-8 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <p class="eyebrow mb-2">{{ __('admin.order') }}</p>
            <h1 class="font-mono text-2xl font-semibold tracking-tight text-ink-900 sm:text-3xl dark:text-ivory" dir="ltr">{{ $o->number }}</h1>
            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink-500">
                <x-admin.status :value="$o->status->value" />
                <x-admin.status :value="$o->payment_status->value" />
                <span class="badge-neutral">{{ __('status.'.$o->payment_method) }}</span>
                <x-admin.repeat-badge :order="$o" />
                <span class="tabular-nums">{{ __('sales_admin.placed_at', ['at' => \App\Support\BusinessTime::display($o->placed_at)]) }}</span>
            </div>
            @if ($o->placed_by_staff_id)
                <p class="mt-2 inline-flex items-center gap-1.5 text-sm text-ink-600 dark:text-sand-200"><x-icon name="user" class="size-4 text-brass-600" />{{ __('neworder_admin.placed_by', ['staff' => $o->placedBy?->name ?? '—']) }}</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.orders.invoice', $o) }}" class="btn-secondary" target="_blank" rel="noopener"><x-icon name="printer" class="size-4" />{{ __('sales_admin.invoice_pdf') }}</a>
            @if ($cancellable)
                <button type="button" wire:click="open('cancel_order')" class="btn-ghost text-ruby-soft"><x-icon name="ban" class="size-4" />{{ __('sales_admin.cancel_order') }}</button>
            @endif
        </div>
    </div>
    @else
    {{-- Side window: the order number is the window title and the status badges sit in the window's top bar (partials/order-peek); this strip carries the two order-level actions. --}}
    <div class="mb-5 space-y-3">
        @if ($o->placed_by_staff_id)
            <p class="inline-flex items-center gap-1.5 text-sm text-ink-600 dark:text-sand-200"><x-icon name="user" class="size-4 text-brass-600" />{{ __('neworder_admin.placed_by', ['staff' => $o->placedBy?->name ?? '—']) }}</p>
        @endif
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.orders.invoice', $o) }}" class="btn-secondary min-h-11" target="_blank" rel="noopener"><x-icon name="printer" class="size-4" />{{ __('sales_admin.invoice_pdf') }}</a>
            @if ($cancellable)
                <button type="button" wire:click="open('cancel_order')" class="btn-ghost min-h-11 text-ruby-soft"><x-icon name="ban" class="size-4" />{{ __('sales_admin.cancel_order') }}</button>
            @endif
        </div>
    </div>
    @endif

    <x-admin.journey-touches :order="$o" />

    @if ($partlyHandedOver)
        <p class="mb-5 flex items-start gap-2 text-xs text-ink-500"><x-icon name="info" class="mt-px size-3.5 shrink-0" />{{ __('ops_integrity.ui.partly_handed_over') }}</p>
    @endif

    @if ($pendingCancellation)
        <div class="card mb-6 border-amber-soft/30 bg-amber-soft/5 p-5 sm:p-6">
            <div class="flex flex-col gap-4 md:flex-row md:items-start">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-soft/15 text-amber-soft"><x-icon name="alert" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-display text-xl font-semibold">{{ __('sales_admin.cancellation_requested_title') }}</h2>
                    <p class="mt-1 text-sm text-ink-600 dark:text-sand-200">{{ __('sales_admin.cancellation_requested_by', ['name' => $pendingCancellation->requester?->name ?? '—', 'at' => \App\Support\BusinessTime::display($pendingCancellation->created_at)]) }}</p>
                    <p class="mt-2 text-sm"><span class="badge-warning">{{ \Illuminate\Support\Str::headline($pendingCancellation->reason_code) }}</span> @if ($pendingCancellation->reason)<span class="ms-1 text-ink-700 dark:text-sand-100">“{{ $pendingCancellation->reason }}”</span>@endif</p>
                    @if ($canDecide)
                        <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                            <input wire:model="form.note" class="input flex-1" placeholder="{{ __('sales_admin.decision_note_ph') }}" aria-label="{{ __('admin.notes') }}">
                            <div class="flex gap-2">
                                <button type="button" wire:click="decideCancellation('{{ $pendingCancellation->id }}', false)" class="btn-secondary min-h-11">{{ __('sales_admin.keep_order') }}</button>
                                <button type="button" wire:click="decideCancellation('{{ $pendingCancellation->id }}', true)" wire:confirm="{{ __('sales_admin.confirm_approve_cancellation') }}" class="btn-danger min-h-11">{{ __('sales_admin.approve_cancellation') }}</button>
                            </div>
                        </div>
                    @else
                        <p class="mt-3 text-xs text-ink-500">{{ __('sales_admin.cancellation_needs_approver') }}</p>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Page: two columns. Side window: one column in reading order (display: contents + order-*), because lg: follows the screen, not the window. --}}
    <div @class(['grid gap-6 lg:grid-cols-3 [&>*]:min-w-0' => ! $drawer, 'flex flex-col gap-5 [&>*]:min-w-0' => $drawer])>
        <div @class(['min-w-0 space-y-6 lg:col-span-2' => ! $drawer, 'contents' => $drawer])>
            {{-- Fulfillments --}}
            @foreach ($o->fulfillments as $f)
                @php $act = $actions[$f->id]; $d = $act['delivery']; @endphp
                <section class="card overflow-hidden {{ $drawer ? 'order-1' : '' }}" wire:key="f-{{ $f->id }}">
                    <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="grid size-9 place-items-center rounded-xl bg-sand-100 text-ink-600 dark:bg-ink-800 dark:text-sand-200"><x-icon :name="$f->type === 'pickup' ? 'store' : 'truck'" class="size-4" /></span>
                                <div class="min-w-0">
                                    <h2 class="truncate font-display text-xl font-semibold">{{ $f->branch->localized('name') }}</h2>
                                    <p class="text-xs text-ink-500"><span class="font-mono" dir="ltr">{{ $f->number }}</span> · {{ __('sales_admin.type_'.$f->type) }}@if ($f->slot_date) · {{ \App\Support\BusinessTime::display($f->slot_date, 'd M') }}@endif</p>
                                </div>
                            </div>
                        </div>
                        <x-admin.status :value="$f->status->value" class="self-start" />
                    </div>
                    @if ($drawer)
                        {{-- Narrow window: one readable row per line instead of a five-column table. --}}
                        <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                            @foreach ($f->items->sortBy(fn ($i) => $i->bundle_id ?? '') as $it)
                                <li @class(['flex items-start gap-3 px-5 py-3.5', 'opacity-60' => $it->quantity === 0]) wire:key="it-{{ $it->id }}">
                                    <div class="min-w-0 flex-1">
                                        <span @class(['block font-medium text-ink-900 dark:text-ivory', 'line-through' => $it->quantity === 0])>{{ $it->name() }}</span>
                                        <span class="flex flex-wrap items-center gap-x-2 text-xs text-ink-500"><span class="font-mono" dir="ltr">{{ $it->sku }}</span>@if ($it->variantName())<span>· {{ $it->variantName() }}</span>@endif @include('livewire.admin.sales.partials.order-line-badges', ['it' => $it])
                                            @if ($it->quantity_cancelled)<span class="text-ruby-soft">· {{ __('sales_admin.n_cancelled', ['n' => $it->quantity_cancelled]) }}</span>@endif
                                            @if ($it->quantity_returned)<span class="text-amber-soft">· {{ __('sales_admin.n_returned', ['n' => $it->quantity_returned]) }}</span>@endif
                                        </span>
                                        <span class="mt-0.5 block text-xs text-ink-500 tabular-nums"><span dir="ltr">{{ $it->quantity }} ×</span> <x-admin.money :value="$it->unit_final_price" />@if ($it->quantity_handed_over)<span class="text-emerald-soft"> · {{ __('sales_admin.handed_over') }} {{ $it->quantity_handed_over }}</span>@endif</span>
                                    </div>
                                    <x-admin.money :value="$it->line_total" class="shrink-0 font-medium" />
                                </li>
                            @endforeach
                        </ul>
                    @else
                    <div class="table-wrap border-t border-sand-100 dark:border-ink-800">
                        <table class="table">
                            <thead><tr><th>{{ __('sales_admin.item') }}</th><th class="!text-end">{{ __('admin.quantity') }}</th><th class="!text-end">{{ __('sales_admin.handed_over') }}</th><th class="!text-end">{{ __('sales_admin.unit_price') }}</th><th class="!text-end">{{ __('admin.total') }}</th></tr></thead>
                            <tbody>
                            @foreach ($f->items->sortBy(fn ($i) => $i->bundle_id ?? '') as $it)
                                <tr @class(['opacity-60' => $it->quantity === 0]) wire:key="it-{{ $it->id }}">
                                    <td class="max-w-[18rem]">
                                        <span @class(['block truncate font-medium text-ink-900 dark:text-ivory', 'line-through' => $it->quantity === 0])>{{ $it->name() }}</span>
                                        <span class="flex flex-wrap items-center gap-x-2 text-xs text-ink-500"><span class="font-mono" dir="ltr">{{ $it->sku }}</span>@if ($it->variantName())<span>· {{ $it->variantName() }}</span>@endif @include('livewire.admin.sales.partials.order-line-badges', ['it' => $it])
                                            @if ($it->quantity_cancelled)<span class="text-ruby-soft">· {{ __('sales_admin.n_cancelled', ['n' => $it->quantity_cancelled]) }}</span>@endif
                                            @if ($it->quantity_returned)<span class="text-amber-soft">· {{ __('sales_admin.n_returned', ['n' => $it->quantity_returned]) }}</span>@endif
                                        </span>
                                    </td>
                                    <td class="text-end tabular-nums">{{ $it->quantity }}</td>
                                    <td class="text-end tabular-nums {{ $it->quantity_handed_over ? 'text-emerald-soft' : 'text-ink-400' }}">{{ $it->quantity_handed_over ?: '—' }}</td>
                                    <td class="text-end"><x-admin.money :value="$it->unit_final_price" /></td>
                                    <td class="text-end font-medium"><x-admin.money :value="$it->line_total" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif

                    <x-admin.sales.part-print :part="$f" />

                    @if ($d)
                        <div class="flex flex-wrap items-center gap-3 border-t border-sand-100 bg-sand-50/50 px-5 py-3 text-sm sm:px-6 dark:border-ink-800 dark:bg-ink-800/30">
                            <x-icon name="truck" class="size-4 text-brass-500" />
                            <span class="font-mono text-xs" dir="ltr">{{ $d->tracking_number }}</span>
                            <x-admin.status :value="$d->status->value" />
                            <span class="text-ink-500">{{ $d->mode === 'provider' ? ($d->provider?->name ?? __('sales_admin.provider')) : ($d->driver?->name ?? __('sales_admin.unassigned')) }}</span>
                            @if ($d->scheduled_for)<span class="text-xs text-ink-500 tabular-nums">{{ \App\Support\BusinessTime::display($d->scheduled_for) }}</span>@endif
                            @if ($this->can('deliveries.view', $f->branch_id))<a href="{{ route('admin.deliveries.index', ['search' => $d->tracking_number]) }}" wire:navigate class="ms-auto text-xs font-medium text-brass-600 hover:underline">{{ __('sales_admin.open_dispatch') }}</a>@endif
                        </div>
                    @endif
                    {{-- New times after a failed delivery, and the driver's answer for the paid assembly (docs/guides/DELIVERY_FOLLOW_UPS.md). --}}
                    @if ($d && $f->type === 'delivery')<livewire:admin.sales.delivery-follow-up :fulfillment-id="$f->id" :drawer="$drawer" :key="'fu-'.$f->id.'-'.$d->status->value" />@endif
                    @if ($d && in_array($d->status->value, ['delivered', 'failed'], true))
                        <div class="border-t border-sand-100 p-5 sm:px-6 dark:border-ink-800"><x-admin.sales.delivery-proof :delivery="$d" /></div>
                    @endif
                    @if (isset($routeCards[$f->id]))
                        @php $rc = $routeCards[$f->id]; @endphp
                        <div class="border-t border-sand-100 dark:border-ink-800">
                            <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 sm:px-6">
                                <h3 class="flex items-center gap-2 text-sm font-semibold"><x-icon name="map-pin" class="size-4 text-brass-500" />{{ __('maps.route_title') }}</h3>
                                @if ($rc['summary'])<p class="text-xs text-ink-500 tabular-nums">{{ __('maps.route_summary', ['km' => $rc['summary']['km'], 'min' => $rc['summary']['min']]) }}@if ($rc['summary']['stops']) · {{ trans_choice('maps.route_stops', $rc['summary']['stops'], ['n' => $rc['summary']['stops']]) }}@endif</p>@endif
                            </div>
                            {{-- The element is keyed by the delivery's state, so a changed route replaces it (and its map) instead of morphing a stale one. --}}
                            <div wire:key="rc-{{ $d->id }}-{{ md5($rc['fingerprint']) }}" wire:ignore data-route="{{ json_encode($rc + ['config' => $mapConfig]) }}"
                                 x-data="{ ctl: null, destroy() { this.ctl?.destroy(); } }" x-init="ctl = await window.mountRouteCard($el, JSON.parse($el.dataset.route))"
                                 class="h-64 w-full bg-sand-100 dark:bg-ink-800 sm:h-72"></div>
                        </div>
                    @endif
                    @if ($f->type === 'pickup' && $f->pickup && in_array($f->pickup->status, ['ready', 'partially_collected'], true))
                        @php $passExpired = $f->pickup->token_expires_at?->isPast() ?? false; @endphp
                        <div @class(['flex flex-wrap items-center gap-3 border-t border-sand-100 px-5 py-3 text-sm sm:px-6 dark:border-ink-800', 'bg-sky-soft/5' => ! $passExpired, 'bg-amber-soft/5' => $passExpired])>
                            <x-icon name="qr" class="size-4 {{ $passExpired ? 'text-amber-soft' : 'text-sky-soft' }}" />
                            @if ($passExpired)
                                <span class="font-medium">{{ __('ops_integrity.ui.pass_expired') }}</span><span class="text-xs text-ink-500 tabular-nums">{{ \App\Support\BusinessTime::display($f->pickup->token_expires_at) }}</span>
                            @else
                                <span>{{ __('sales_admin.pass_active_until', ['at' => \App\Support\BusinessTime::display($f->pickup->token_expires_at)]) }}</span>
                            @endif
                            <span class="ms-auto flex flex-wrap items-center gap-2">
                                @if ($act['reissue'])<button type="button" wire:click="reissuePass('{{ $f->id }}')" wire:confirm="{{ __('ops_integrity.ui.reissue_confirm') }}" wire:loading.attr="disabled" wire:target="reissuePass" class="btn-secondary btn-sm min-h-11"><x-icon name="refresh" class="size-4" />{{ __('ops_integrity.ui.reissue_pass') }}</button>@endif
                                @if ($act['manual'])<button type="button" wire:click="open('pickup_manual', '{{ $f->id }}')" class="btn-ghost btn-sm min-h-11"><x-icon name="user" class="size-4" />{{ __('ops_integrity.ui.manual_handover') }}</button>@endif
                                @if ($act['scan'])<a href="{{ route('admin.pickup.scan', ['branch' => $f->branch_id]) }}" wire:navigate class="text-xs font-medium text-brass-600 hover:underline">{{ __('sales_admin.open_scanner') }}</a>@endif
                            </span>
                        </div>
                    @endif

                    @if ($d && $f->type === 'delivery')
                        <div class="flex flex-wrap items-center gap-3 border-t border-sand-100 px-5 py-3 sm:px-6 dark:border-ink-800">
                            @if ($act['driver_led'])
                                <span class="badge-brass">{{ __('driver_led.badge') }}</span>
                                <span class="text-xs text-ink-500">{{ __('driver_led.card_note') }}</span>
                            @endif
                            <span class="text-sm text-ink-600 dark:text-ink-300"><x-icon name="user" class="me-1 inline size-3.5" /><span dir="auto">{{ $d->driver?->name ?? __('sales_admin.unassigned') }}</span></span>
                            <div class="ms-auto"><livewire:admin.sales.change-driver :delivery-id="$d->id" :key="'cd-'.$d->id.'-'.$d->status->value.'-'.$d->driver_id" /></div>
                        </div>
                    @endif

                    @if ($act['steps'] || $act['cancel'] || $act['return'] || $act['adjust'])
                        <div class="flex flex-col gap-2 border-t border-sand-100 p-4 sm:flex-row sm:flex-wrap sm:items-center sm:px-6 dark:border-ink-800">
                            @if ($act['cancel'])<button type="button" wire:click="open('cancel_fulfillment', '{{ $f->id }}')" @class(['btn-ghost min-h-11 text-ruby-soft', 'sm:me-auto' => ! $act['adjust']])><x-icon name="x" class="size-4" />{{ __('sales_admin.cancel_branch_part') }}</button>@endif
                            @if ($act['return'])<button type="button" wire:click="open('return_fulfillment', '{{ $f->id }}')" class="btn-ghost min-h-11 sm:me-auto"><x-icon name="refund" class="size-4" />{{ __('sales_admin.mark_returned') }}</button>@endif
                            @if ($act['adjust'])<div class="sm:me-auto"><livewire:admin.sales.order-adjust :fulfillment-id="$f->id" :drawer="$drawer" :key="'adj-'.$f->id" /></div>@endif
                            @foreach ($act['steps'] as $s)
                                @if ($s['action'] === 'transition')
                                    <button type="button" wire:click="advance('{{ $f->id }}', '{{ $s['to'] }}')" wire:loading.attr="disabled" wire:target="advance" class="{{ $loop->last ? 'btn-primary' : 'btn-secondary' }} min-h-11"><x-icon :name="$stepMeta[$s['to']][0]" class="size-4" />{{ $stepMeta[$s['to']][1] }}</button>
                                @elseif ($s['action'] === 'pickup_ready')
                                    <button type="button" wire:click="markPickupReady('{{ $f->id }}')" wire:loading.attr="disabled" wire:target="markPickupReady" class="btn-primary min-h-11"><x-icon name="qr" class="size-4" />{{ __('sales_admin.act_pickup_ready') }}</button>
                                @elseif ($s['action'] === 'delivery')
                                    <button type="button" wire:click="open('delivery', '{{ $f->id }}')" class="btn-primary min-h-11"><x-icon name="truck" class="size-4" />{{ __('sales_admin.act_arrange_delivery') }}</button>
                                @endif
                            @endforeach
                        </div>
                    @elseif ($o->status->value === 'pending_payment' && ! $f->status->isTerminal())
                        <p class="border-t border-sand-100 px-5 py-3 text-xs text-ink-500 sm:px-6 dark:border-ink-800"><x-icon name="clock" class="me-1 inline size-3.5" />{{ __('sales_admin.awaiting_payment_hint') }}</p>
                    @endif
                </section>
            @endforeach

            {{-- Item changes: what the branch changed while preparing, why, what it did to the money and the customer --}}
            @if ($substitutionWaits->isNotEmpty())
                <div class="mb-4 rounded-2xl border border-amber-300/60 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10" data-testid="waiting-for-customer">
                    <div class="flex flex-wrap items-center gap-2"><x-admin.waiting-customer :deadline="$substitutionWaits->first()->deadline_at" /><span class="text-sm font-medium">{{ trans_choice('substitutions.waiting_n', $substitutionWaits->count(), ['count' => $substitutionWaits->count()]) }}</span></div>
                    <ul class="mt-2 space-y-1 text-sm">@foreach ($substitutionWaits as $w)<li dir="auto">{{ $w->original?->name() }} → {{ $w->replacement?->name() }}</li>@endforeach</ul>
                    <p class="mt-2 text-xs text-ink-500">{{ __('substitutions.keep_preparing') }}</p>
                </div>
            @endif
            @if ($o->revisions->isNotEmpty())
                @include('livewire.admin.sales.partials.order-revisions', ['o' => $o, 'drawer' => $drawer])
            @endif

            {{-- Payments --}}
            <section class="card overflow-hidden {{ $drawer ? 'order-4' : '' }}">
                <div class="flex items-center justify-between p-5 sm:p-6">
                    <h2 class="font-display text-xl font-semibold">{{ __('nav.payments') }}</h2>
                </div>
                @if ($fawran)
                    {{-- A Fawran bank transfer order: what the customer reported and the decision (docs/api/FAWRAN.md). --}}
                    <div class="border-t border-sand-100 px-5 py-4 sm:px-6 dark:border-ink-800">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-ink-900 dark:text-ivory"><x-icon name="wallet" class="me-1 inline size-4" />{{ __('fawran.order_panel') }}</p>
                            <span class="{{ ['verified' => 'badge-success', 'awaiting_verification' => 'badge-warning', 'rejected' => 'badge-danger', 'expired' => 'badge'][$fawran['state']] ?? 'badge-info' }}">{{ __('fawran.state.'.$fawran['state']) }}</span>
                        </div>
                        @if ($fawran['latest'])
                            @php $fl = $fawran['latest']; @endphp
                            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4">
                                <div><dt class="text-xs text-ink-500">{{ __('fawran.expected') }}</dt><dd class="font-semibold"><x-admin.money :value="$fl['expected_amount']['amount']" /></dd></div>
                                <div><dt class="text-xs text-ink-500">{{ __('fawran.reported') }}</dt><dd><x-admin.money :value="$fl['reported_amount']['amount']" /> <span class="{{ $fl['amount_matches'] ? 'badge-success' : 'badge-warning' }}">{{ $fl['amount_matches'] ? __('fawran.amount_match') : __('fawran.amount_mismatch') }}</span></dd></div>
                                <div><dt class="text-xs text-ink-500">{{ __('fawran.col_sender') }}</dt><dd>{{ $fl['sender_name'] }} <span class="text-ink-500" dir="ltr">•••• {{ $fl['sender_account_hint'] }}</span></dd></div>
                                <div><dt class="text-xs text-ink-500">{{ __('fawran.col_reference') }}</dt><dd class="truncate font-mono text-xs" dir="ltr">{{ $fl['bank_reference'] ?? '—' }}</dd></div>
                            </dl>
                            @if ($fl['duplicate_reference'])<p class="mt-2 text-xs text-ruby-soft"><x-icon name="alert" class="me-1 inline size-3.5" />{{ __('fawran.duplicate_reference', ['number' => $fl['duplicate_reference']['order_number'], 'status' => __('fawran.status.'.$fl['duplicate_reference']['status'])]) }}</p>@endif
                            @if ($fl['status'] !== 'submitted')
                                <p class="mt-2 text-xs text-ink-500">{{ __($fl['status'] === 'verified' ? 'fawran.verified_by' : 'fawran.rejected_by', ['name' => $fl['reviewed_by']['name'] ?? '—']) }} · {{ \App\Support\BusinessTime::display($fl['reviewed_at']) }}@if ($fl['reject_reason_label']) · {{ $fl['reject_reason_label'] }}@endif @if ($fl['received_amount']) · {{ __('fawran.received', ['amount' => $fl['received_amount']['formatted']]) }}@endif</p>
                                @if ($fl['review_note'])<p class="mt-1 text-xs text-ink-600 dark:text-sand-200">{{ $fl['review_note'] }}</p>@endif
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                @if ($fl['receipt_url'])<a href="{{ $fl['receipt_url'] }}" target="_blank" rel="noopener" class="btn-secondary btn-sm"><x-icon name="image" class="size-4" />{{ __('fawran.open_receipt') }}</a>@endif
                                @if ($fawran['mayDecide'])
                                    <a href="{{ route('admin.fawran.index', ['transfer' => $fl['id'], 'act' => 'verify']) }}" wire:navigate class="btn-primary btn-sm">{{ __('fawran.verify') }}</a>
                                    <a href="{{ route('admin.fawran.index', ['transfer' => $fl['id'], 'act' => 'reject']) }}" wire:navigate class="btn-secondary btn-sm">{{ __('fawran.reject') }}</a>
                                @endif
                            </div>
                            @if ($fawran['earlier'])
                                <details class="mt-3 text-xs text-ink-500">
                                    <summary class="cursor-pointer">{{ __('fawran.earlier_reports') }} ({{ count($fawran['earlier']) }})</summary>
                                    <ul class="mt-2 space-y-1">@foreach ($fawran['earlier'] as $e)
                                        <li>{{ \App\Support\BusinessTime::display($e['submitted_at']) }} · <x-admin.money :value="$e['reported_amount']['amount']" /> · {{ __('fawran.status.'.$e['status']) }}@if ($e['reject_reason_label']) · {{ $e['reject_reason_label'] }}@endif</li>
                                    @endforeach</ul>
                                </details>
                            @endif
                        @elseif ($fawran['state'] === 'expired')
                            <p class="mt-2 text-xs text-ink-500">{{ __('fawran.order_panel_expired') }}</p>
                        @else
                            <p class="mt-2 text-xs text-ink-500">{{ __('fawran.order_panel_none', ['time' => \App\Support\BusinessTime::display($fawran['dueAt'])]) }}</p>
                        @endif
                    </div>
                @endif
                @if ($payActions && ($payActions['confirm']['allowed'] || $payActions['canChange'] || $payActions['waitingTransferId']))
                    {{-- The team's payment actions (docs/api/FAWRAN.md, "Staff payment actions on the order"): confirm a Fawran payment found in the bank
                         account, or change the way of paying while nothing is paid. --}}
                    <div class="border-t border-sand-100 px-5 py-4 sm:px-6 dark:border-ink-800">
                        <p class="text-sm font-semibold text-ink-900 dark:text-ivory"><x-icon name="wallet" class="me-1 inline size-4" />{{ __('payment_change.ui.title') }}</p>
                        <p class="mt-0.5 text-xs text-ink-500">{{ __('payment_change.ui.hint') }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($payActions['confirm']['allowed'])
                                <button type="button" wire:click="open('fawran_confirm')" wire:loading.attr="disabled" class="btn-primary btn-sm min-h-11"><x-icon name="check" class="size-4" />{{ __('payment_change.ui.confirm_btn') }}</button>
                            @elseif ($payActions['waitingTransferId'])
                                <a href="{{ route('admin.fawran.index', ['transfer' => $payActions['waitingTransferId'], 'act' => 'verify']) }}" wire:navigate class="btn-primary btn-sm min-h-11"><x-icon name="check" class="size-4" />{{ __('payment_change.ui.open_report') }}</a>
                            @endif
                            @if ($payActions['canChange'])
                                <button type="button" wire:click="open('payment_method')" wire:loading.attr="disabled" class="btn-secondary btn-sm min-h-11"><x-icon name="refresh" class="size-4" />{{ __('payment_change.ui.change_btn') }}</button>
                            @endif
                        </div>
                        @if ($payActions['waitingTransferId'])<p class="mt-2 text-xs text-amber-700 dark:text-amber-300"><x-icon name="clock" class="me-1 inline size-3.5" />{{ __('payment_change.ui.report_waiting') }}</p>@endif
                    </div>
                @endif
                @if ($payLinkAvailable)
                    {{-- The order still waits for its card payment: a link the customer (or someone for them) can pay from, on any device. --}}
                    <div class="border-t border-sand-100 px-5 py-4 sm:px-6 dark:border-ink-800" x-data="{ copied: false }">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-ink-900 dark:text-ivory">{{ __('sales_admin.pay_link_title') }}</p>
                                <p class="mt-0.5 text-xs text-ink-500">{{ __('sales_admin.pay_link_hint', ['time' => \App\Support\BusinessTime::display($o->payment_due_at)]) }}</p>
                            </div>
                            @if (! $payLink)
                                <button type="button" wire:click="makePayLink" wire:loading.attr="disabled" wire:target="makePayLink" class="btn-secondary min-h-11 shrink-0"><x-icon name="link" class="size-4" />{{ __('sales_admin.pay_link_make') }}</button>
                            @endif
                        </div>
                        @if ($payLink)
                            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                                <input type="text" readonly dir="ltr" value="{{ $payLink }}" class="input min-w-0 flex-1 font-mono text-xs" aria-label="{{ __('sales_admin.pay_link_title') }}" @focus="$event.target.select()">
                                <button type="button" class="btn-brass min-h-11 shrink-0" @click="navigator.clipboard.writeText(@js($payLink)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                    <x-icon name="copy" class="size-4" /><span x-text="copied ? @js(__('sales_admin.pay_link_copied')) : @js(__('sales_admin.pay_link_copy'))"></span>
                                </button>
                            </div>
                        @endif
                    </div>
                @endif
                @if ($payments->isEmpty())
                    <p class="border-t border-sand-100 px-6 py-8 text-center text-sm text-ink-500 dark:border-ink-800">{{ __('sales_admin.no_payments') }}</p>
                @else
                    <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                        @foreach ($payments as $p)
                            <li class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:px-6" wire:key="p-{{ $p->id }}">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium">{{ __('status.'.$p->method) }}</span>
                                        <x-admin.status :value="$p->status->value" />
                                        <span class="text-xs text-ink-500">{{ __('sales_admin.attempt_n', ['n' => $p->attempt]) }}</span>
                                        @if (! empty($p->metadata['late_capture']))<span class="badge-danger">{{ __('finance_admin.flag_late_capture') }}</span>@endif
                                        @if (! empty($p->metadata['switched_from_card']))<span class="badge-neutral">{{ __('sales_admin.switched_from_card') }}</span>@endif
                                        @if (! empty($p->metadata['paid_after_cod']))<span class="badge-danger">{{ __('payment_alerts.code.paid_after_cod') }}</span>@endif
                                        @if (data_get($p->metadata, 'via') === 'pay_link')<span class="badge-neutral">{{ __('sales_admin.via_pay_link') }}</span>@endif
                                    </div>
                                    <p class="mt-1 text-xs text-ink-500">
                                        {{ __('sales_admin.captured') }} <x-admin.money :value="$p->captured_amount" />
                                        @if ((float) $p->refunded_amount > 0) · {{ __('sales_admin.refunded') }} <x-admin.money :value="$p->refunded_amount" />@endif
                                        @foreach ($p->collections as $c) · {{ __('sales_admin.collected_by', ['name' => $c->collector?->name ?? '—']) }} ({{ __('status.'.$c->status) }})@endforeach
                                        @if (($fee = \App\Domain\Partners\Services\PartnerReport::reportedFee($p->metadata)) !== null) · {{ __('sales_admin.sadad_fee_reported') }} <x-admin.money :value="$fee" />@endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <x-admin.money :value="$p->amount" class="font-semibold" />
                                    @if ($canPayments)<a href="{{ $drawer ? route('admin.payments.index', ['view' => $p->id]) : route('admin.payments.show', $p) }}" wire:navigate class="btn-ghost btn-sm max-md:min-h-11" aria-label="{{ __('admin.details') }}"><x-icon name="chevron-right" class="size-4 rtl-flip" /></a>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Returns --}}
            @if ($returns->isNotEmpty())
                <section class="card overflow-hidden {{ $drawer ? 'order-5' : '' }}">
                    <div class="p-5 sm:p-6"><h2 class="font-display text-xl font-semibold">{{ __('nav.returns') }}</h2></div>
                    <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                        @foreach ($returns as $rr)
                            <li class="flex items-center gap-3 px-5 py-3.5 sm:px-6" wire:key="rr-{{ $rr->id }}">
                                <span class="font-mono text-sm" dir="ltr">{{ $rr->number }}</span>
                                <x-admin.status :value="$rr->status" />
                                <span class="truncate text-sm text-ink-500">{{ __('sales_admin.reason_'.$rr->reason_code) }}</span>
                                <a href="{{ $drawer ? route('admin.returns.index', ['view' => $rr->id]) : route('admin.returns.index', ['search' => $rr->number]) }}" wire:navigate class="ms-auto text-xs font-medium text-brass-600 hover:underline">{{ __('sales_admin.review_return') }}</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Internal notes --}}
            <section class="card card-pad {{ $drawer ? 'order-7' : '' }}">
                <h2 class="mb-4 font-display text-xl font-semibold">{{ __('sales_admin.internal_notes') }}</h2>
                @if ($canNote)
                <form wire:submit="addNote" class="flex flex-col gap-2 sm:flex-row sm:items-start">
                    <div class="flex-1">
                        <textarea wire:model="note" rows="2" class="input" placeholder="{{ __('sales_admin.note_ph') }}" aria-label="{{ __('sales_admin.internal_notes') }}"></textarea>
                        @error('note')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="addNote"><x-icon name="message" class="size-4" />{{ __('sales_admin.add_note') }}</button>
                </form>
                @endif
                @if ($o->notes->isNotEmpty())
                    <ul class="mt-5 space-y-3">
                        @foreach ($o->notes->sortByDesc('created_at') as $n)
                            <li class="rounded-xl bg-sand-50 p-3.5 dark:bg-ink-800/60" wire:key="n-{{ $n->id }}">
                                <p class="whitespace-pre-line text-sm text-ink-800 dark:text-sand-100">{{ $n->body }}</p>
                                <p class="mt-1.5 text-xs text-ink-500">{{ $n->author?->name }} · <span class="tabular-nums">{{ \App\Support\BusinessTime::display($n->created_at) }}</span></p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside @class(['min-w-0 space-y-6' => ! $drawer, 'contents' => $drawer])>
            <section class="card card-pad {{ $drawer ? 'order-2' : '' }}">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <h2 class="font-display text-xl font-semibold">{{ __('admin.customer') }}</h2>
                    @if ($canCustomer)<a href="{{ $drawer ? route('admin.customers.index', ['view' => $o->user_id]) : route('admin.customers.show', $o->user_id) }}" wire:navigate class="text-xs font-medium text-brass-600 hover:underline">{{ __('sales_admin.view_profile') }}</a>@endif
                </div>
                <p class="font-medium text-ink-900 dark:text-ivory">{{ $o->customer_name }}</p>
                <div class="mt-2 space-y-1.5 text-sm text-ink-600 dark:text-sand-200">
                    @if ($o->customer_phone)<a href="tel:{{ $o->customer_phone }}" class="flex items-center gap-2 hover:text-brass-600"><x-icon name="phone" class="size-4 text-ink-400" /><span dir="ltr">{{ $o->customer_phone }}</span></a>@endif
                    {{-- The customer's second number, for the driver; staff with order access see it next to the main one. --}}
                    @if ($o->alternate_phone && \App\Support\AlternatePhone::enabled())<a href="tel:{{ $o->alternate_phone }}" class="flex items-center gap-2 hover:text-brass-600"><x-icon name="phone" class="size-4 text-ink-400" /><span dir="ltr">{{ $o->alternate_phone }}</span><span class="text-xs text-ink-500">· {{ __('sales_admin.alt_phone') }}</span></a>@endif
                    @if ($o->customer_email)<p class="flex items-center gap-2"><x-icon name="mail" class="size-4 shrink-0 text-ink-400" /><span class="truncate">{{ $o->customer_email }}</span></p>@endif
                    @if ($addr)
                        <div class="flex items-start gap-2"><x-icon name="map-pin" class="mt-0.5 size-4 shrink-0 text-ink-400" />
                            <span class="min-w-0">
                                {{-- The blue plate as a plate, then the rest of the address; an address saved without a plate keeps the old line. --}}
                                @if (\App\Support\BluePlate::of($addr))
                                    <x-admin.blue-plate :address="$addr" class="mb-1" />
                                    @if (! empty($addr['unit_number']) || ! empty($addr['area']))<span class="block">{{ collect([! empty($addr['unit_number']) ? __('blue_plate.unit').' '.$addr['unit_number'] : null, $addr['area'] ?? null])->filter()->implode(', ') }}</span>@endif
                                @else
                                    {{ collect([__('sales_admin.zone_n', ['n' => $addr['zone_number'] ?? '—']), __('sales_admin.street_n', ['n' => $addr['street_number'] ?? '—']), __('sales_admin.building_n', ['n' => $addr['building_number'] ?? '—']), $addr['unit_number'] ?? null, $addr['area'] ?? null])->filter()->implode(', ') }}
                                @endif
                                @if (! empty($addr['landmark']))<span class="block text-xs text-ink-500">{{ $addr['landmark'] }}</span>@endif
                            </span></div>
                    @endif
                </div>
                @if ($o->customer_notes)<p class="mt-4 rounded-xl bg-brass-50 p-3 text-sm text-brass-700 dark:bg-brass-500/10 dark:text-brass-300"><x-icon name="message" class="me-1 inline size-3.5" />{{ $o->customer_notes }}</p>@endif
            </section>

            <section class="card card-pad {{ $drawer ? 'order-3' : '' }}">
                <h2 class="mb-4 font-display text-xl font-semibold">{{ __('sales_admin.summary') }}</h2>
                <dl class="space-y-2 text-sm">
                    @foreach ([['subtotal', 'subtotal'], ['discount', 'discount_total'], ['delivery_fee', 'delivery_fee_total'], ['assembly', 'assembly_fee_total'], ['service_fee', 'service_fee_total'], ['loyalty', 'loyalty_discount'], ['tax', 'tax_total']] as [$k, $field])
                        @if ($k === 'subtotal' || (float) $o->{$field} > 0)
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">{{ __('sales_admin.sum_'.$k) }}</dt><dd>@if (in_array($k, ['discount', 'loyalty'], true))−@endif<x-admin.money :value="$o->{$field}" /></dd></div>
                        @endif
                        @if ($k === 'delivery_fee' && ! $o->extraDeliveryFee()->isZero())<div class="flex justify-between gap-4 ps-3 text-xs"><dt class="text-ink-500">{{ __('sales_admin.sum_extra_delivery') }}</dt><dd class="text-ink-500"><x-admin.money :value="$o->extraDeliveryFee()->toDecimal()" /></dd></div>@endif
                    @endforeach
                    @foreach ($o->coupons as $c)<div class="flex justify-between gap-4 text-xs"><dt class="text-ink-500">{{ app()->getLocale() === 'ar' ? $c->label_ar : $c->label_en }} @if ($c->code)<span class="font-mono" dir="ltr">({{ $c->code }})</span>@endif</dt><dd>−<x-admin.money :value="$c->discount_amount" /></dd></div>@endforeach
                    <div class="flex justify-between gap-4 border-t border-sand-100 pt-3 text-base font-semibold dark:border-ink-800"><dt>{{ __('admin.total') }}</dt><dd><x-admin.money :value="$o->grand_total" /></dd></div>
                    @if ($o->revisions->isNotEmpty())<div class="flex justify-between gap-4 text-xs"><dt class="text-ink-500">{{ __('adjust_admin.was_total') }}</dt><dd class="text-ink-500 line-through"><x-admin.money :value="$o->revisions->first()->before['grand_total'] ?? $o->grand_total" /></dd></div>@endif
                    <div class="flex justify-between gap-4"><dt class="text-ink-500">{{ __('sales_admin.sum_paid') }}</dt><dd class="text-emerald-soft"><x-admin.money :value="$o->paid_total" /></dd></div>
                    @if ((float) $o->refunded_total > 0)<div class="flex justify-between gap-4"><dt class="text-ink-500">{{ __('sales_admin.refunded') }}</dt><dd class="text-ruby-soft"><x-admin.money :value="$o->refunded_total" /></dd></div>@endif
                </dl>
            </section>

            <section class="card card-pad {{ $drawer ? 'order-6' : '' }}">
                <h2 class="mb-5 font-display text-xl font-semibold">{{ __('sales_admin.timeline') }}</h2>
                @if ($timeline)
                    <ol class="relative space-y-4">
                        @foreach ($timeline as $h)
                            <li class="relative flex gap-3">
                                @if (! $loop->last)<span class="absolute top-6 bottom-[-1rem] start-[0.6875rem] w-px bg-sand-200 dark:bg-ink-700" aria-hidden="true"></span>@endif
                                <span class="relative z-10 mt-0.5 grid size-6 shrink-0 place-items-center rounded-full {{ $h['state'] === 'failed' ? 'bg-ruby-soft/15 text-ruby-soft' : ($loop->first ? 'bg-brass-500 text-ink-950' : 'bg-sand-100 text-ink-500 dark:bg-ink-800') }}"><span class="size-1.5 rounded-full bg-current"></span></span>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-ink-900 dark:text-ivory">{{ $h['label'] }} @if ($h['internal'])<span class="badge-neutral ms-1 !text-[0.65rem]">{{ __('sales_admin.internal') }}</span>@endif</p>
                                    @if ($h['reason'])<p class="text-xs text-ink-600 dark:text-sand-200">{{ $h['reason'] }}</p>@endif
                                    <p class="text-xs text-ink-500 tabular-nums">{{ $h['at'] }}@if ($h['by']) · {{ $h['by'] }}@endif</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="text-sm text-ink-500">{{ __('sales_admin.no_history') }}</p>
                @endif
            </section>
        </aside>
    </div>

    {{-- Decisions (cancel, return) are centred modals; the delivery form is a side window on the page and a modal when it opens over an order window. --}}
    <x-admin.dialog wire:model="showDialog" :variant="$drawer || $dialog !== 'delivery' ? 'modal' : 'drawer'" max-width="max-w-lg" :title="match ($dialog) { 'fawran_confirm' => __('payment_change.ui.q_confirm', ['number' => $o->number]), 'payment_method' => __('payment_change.ui.q_change', ['number' => $o->number]), 'cancel_order' => __('drawer_sales.q_cancel_order'), 'cancel_fulfillment' => __('drawer_sales.q_cancel_part'), 'return_fulfillment' => __('drawer_sales.q_return_part'), 'delivery' => __('sales_admin.act_arrange_delivery'), 'pickup_manual' => __('ops_integrity.ui.manual_handover'), default => '' }"
                    :description="match ($dialog) { 'fawran_confirm' => __('payment_change.ui.confirm_hint'), 'payment_method' => __('payment_change.ui.change_hint'), 'cancel_order' => __('sales_admin.cancel_order_hint'), 'cancel_fulfillment' => __('ops_integrity.ui.cancel_part_hint'), 'return_fulfillment' => __('sales_admin.return_fulfillment_hint'), 'delivery' => __('sales_admin.arrange_delivery_hint'), 'pickup_manual' => __('ops_integrity.ui.manual_hint'), default => null }">
        <form wire:submit="confirmDialog" class="space-y-5">
            @if ($dialog === 'delivery')
                <div class="grid grid-cols-2 gap-2" role="radiogroup">
                    @foreach (['internal' => ['user', __('sales_admin.mode_internal')], 'provider' => ['truck', __('sales_admin.mode_provider')]] as $m => [$icon, $label])
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2.5 text-sm transition {{ ($form['mode'] ?? '') === $m ? 'border-brass-500 bg-brass-50 dark:bg-brass-500/10' : 'border-sand-200 dark:border-ink-700' }}">
                            <input type="radio" wire:model.live="form.mode" value="{{ $m }}" class="sr-only"><x-icon :name="$icon" class="size-4 text-brass-600" />{{ $label }}
                        </label>
                    @endforeach
                </div>
                @if (($form['mode'] ?? '') === 'provider')
                    <x-admin.field :label="__('sales_admin.provider')" for="form.provider_id" required>
                        <select id="form.provider_id" wire:model="form.provider_id" class="input"><option value="">—</option>@foreach ($providers as $pv)<option value="{{ $pv->id }}">{{ $pv->name }}</option>@endforeach</select>
                    </x-admin.field>
                    @if ($providers->isEmpty())<p class="text-xs text-ink-500">{{ __('sales_admin.no_providers') }}</p>@endif
                @else
                    <x-admin.field :label="__('sales_admin.driver')" for="form.driver_id" :hint="__('sales_admin.driver_optional')">
                        <select id="form.driver_id" wire:model="form.driver_id" class="input"><option value="">{{ __('sales_admin.assign_later') }}</option>@foreach ($drivers as $dr)<option value="{{ $dr->id }}">{{ $dr->name }}</option>@endforeach</select>
                    </x-admin.field>
                @endif
                <x-admin.field :label="__('sales_admin.scheduled_for')" for="form.scheduled_for"><input id="form.scheduled_for" type="datetime-local" wire:model="form.scheduled_for" class="input"></x-admin.field>
            @elseif ($dialog === 'fawran_confirm' && $payActions)
                <p class="rounded-xl bg-sand-50 p-3 text-sm dark:bg-ink-800">{{ __('payment_change.ui.amount_due', ['amount' => $payActions['due']['formatted']]) }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-admin.field :label="__('payment_change.ui.amount_received')" for="form.amount" required>
                        <input id="form.amount" wire:model="form.amount" type="text" inputmode="decimal" autocomplete="off" dir="ltr" class="input tabular-nums" autofocus>
                    </x-admin.field>
                    <x-admin.field :label="__('payment_change.ui.reference')" for="form.reference"><input id="form.reference" wire:model="form.reference" type="text" maxlength="64" autocomplete="off" dir="ltr" class="input font-mono"></x-admin.field>
                </div>
                <x-admin.field :label="__('payment_change.ui.note')" for="form.note"><textarea id="form.note" wire:model="form.note" rows="2" maxlength="500" class="input"></textarea></x-admin.field>
                <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-xl border border-sand-200 p-3 text-sm dark:border-ink-700">
                    <input type="checkbox" wire:model="form.checked" class="mt-0.5 size-5 rounded">
                    <span>{{ __('payment_change.ui.checked') }}</span>
                </label>
                @error('form.checked')<p class="text-xs text-ruby-soft">{{ $message }}</p>@enderror
            @elseif ($dialog === 'payment_method' && $payActions)
                <p class="text-xs text-ink-500">{{ __('payment_change.ui.current', ['method' => __('status.'.$o->payment_method)]) }}</p>
                @php $started = $o->fulfillments->contains(fn ($f) => ! in_array($f->status->value, ['pending', 'cancelled'], true)); @endphp
                <div class="space-y-2" role="radiogroup" aria-label="{{ __('payment_change.ui.change_btn') }}">
                    @foreach ($payActions['options'] as $opt)
                        <label @class(['flex min-h-11 items-start gap-3 rounded-xl border p-3 text-sm transition', 'cursor-pointer' => $opt['available'], 'cursor-not-allowed opacity-60' => ! $opt['available'],
                            'border-brass-500 bg-brass-50 dark:bg-brass-500/10' => ($form['method'] ?? '') === $opt['method'], 'border-sand-200 dark:border-ink-700' => ($form['method'] ?? '') !== $opt['method']])>
                            <input type="radio" wire:model.live="form.method" value="{{ $opt['method'] }}" class="mt-0.5 size-5" @disabled(! $opt['available'])>
                            <span class="min-w-0">
                                <span class="block font-semibold">{{ $opt['label'] }}</span>
                                @if (! $opt['available'])
                                    <span class="block text-xs text-ink-500">{{ $opt['reason_label'] }}</span>
                                @elseif ($opt['method'] === 'fawran')
                                    <span class="block text-xs text-ink-500">{{ $started ? __('payment_change.ui.to_fawran_started') : __('payment_change.ui.to_fawran_waits', ['hours' => app(\App\Domain\Payments\Services\FawranSettings::class)->retryWindowHours()]) }}</span>
                                @else
                                    <span class="block text-xs text-ink-500">{{ __('payment_change.ui.to_cash') }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
                @unless (collect($payActions['options'])->contains('available', true))
                    {{-- Nothing can be chosen now: say so plainly; the window then only offers to go back. --}}
                    <p class="rounded-xl bg-sand-100 p-3 text-sm text-ink-600 dark:bg-ink-800 dark:text-ink-300"><x-icon name="info" class="me-1 inline size-4" />{{ __('payment_change.ui.none_available') }}</p>
                @endunless
                @error('form.method')<p class="text-xs text-ruby-soft">{{ $message }}</p>@enderror
                @if (collect($payActions['options'])->contains('available', true))
                    <x-admin.field :label="__('payment_change.ui.note')" for="form.note"><textarea id="form.note" wire:model="form.note" rows="2" maxlength="300" class="input" placeholder="{{ __('payment_change.ui.note_ph') }}"></textarea></x-admin.field>
                @endif
            @elseif ($dialog === 'pickup_manual')
                <x-admin.field :label="__('ops_integrity.ui.manual_phone')" for="form.phone_last4" required>
                    <input id="form.phone_last4" wire:model="form.phone_last4" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" dir="ltr" class="input tabular-nums tracking-widest" autofocus>
                </x-admin.field>
                <x-admin.field :label="__('ops_integrity.ui.manual_collected_by')" for="form.collector" required><input id="form.collector" wire:model="form.collector" type="text" class="input"></x-admin.field>
                <x-admin.field :label="__('ops_integrity.ui.manual_reason')" for="form.reason" required><textarea id="form.reason" wire:model="form.reason" rows="2" class="input" placeholder="{{ __('ops_integrity.ui.manual_reason_ph') }}"></textarea></x-admin.field>
                @if ($o->payment_method === 'pay_at_pickup' && ! $o->payment_status->isSettled())
                    <div class="grid grid-cols-2 gap-3">
                        <x-admin.field :label="__('sales_admin.tender')" for="form.tender"><select id="form.tender" wire:model="form.tender" class="input"><option value="cash">{{ __('sales_admin.tender_cash') }}</option><option value="card_terminal">{{ __('sales_admin.tender_card') }}</option></select></x-admin.field>
                        <x-admin.field :label="__('sales_admin.amount_received')" for="form.amount" required><input id="form.amount" wire:model="form.amount" type="number" step="0.01" min="0" inputmode="decimal" dir="ltr" class="input tabular-nums"></x-admin.field>
                    </div>
                @endif
            @elseif ($dialog)
                <x-admin.field :label="__('sales_admin.reason_code')" for="form.reason_code" required>
                    <select id="form.reason_code" wire:model="form.reason_code" class="input">
                        @foreach (['customer_request', 'out_of_stock', 'payment_issue', 'fraud_suspected', 'duplicate_order', 'damaged', 'customer_no_show', 'other'] as $rc)<option value="{{ $rc }}">{{ __('sales_admin.rc_'.$rc) }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('admin.details')" for="form.reason" required><textarea id="form.reason" wire:model="form.reason" rows="3" class="input" placeholder="{{ __('sales_admin.reason_ph') }}" autofocus></textarea></x-admin.field>
                @if ($dialog === 'cancel_order' && $o->payment_status->isSettled())<p class="rounded-xl bg-sky-soft/5 p-3 text-xs text-sky-soft dark:text-sky-300"><x-icon name="info" class="me-1 inline size-3.5" />{{ __('sales_admin.cancel_refund_notice') }}</p>@endif
            @endif
            @php
                $verb = match ($dialog) { 'fawran_confirm' => __('payment_change.ui.confirm_btn'), 'payment_method' => ($form['method'] ?? '') !== '' ? __('payment_change.ui.change_to', ['method' => __('status.'.$form['method'])]) : __('payment_change.ui.change_btn'), 'cancel_order' => __('sales_admin.cancel_order'), 'cancel_fulfillment' => __('sales_admin.cancel_branch_part'), 'return_fulfillment' => __('sales_admin.mark_returned'), 'delivery' => __('sales_admin.act_arrange_delivery'), 'pickup_manual' => __('ops_integrity.ui.manual_handover'), default => __('admin.confirm') };
                $verbClass = in_array($dialog, ['cancel_order', 'cancel_fulfillment'], true) ? 'btn-danger' : 'btn-primary';
                $noChoice = $dialog === 'payment_method' && ! collect($payActions['options'] ?? [])->contains('available', true);
            @endphp
            {{-- The last row of the arrange-delivery form (a side window) is pinned to the bottom; a decision modal's row is not (resources/css/app.css excludes [role=alertdialog]). --}}
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.back') }}</button>
                @unless ($noChoice)
                    <button class="{{ $verbClass }} min-h-11" wire:loading.attr="disabled" wire:target="confirmDialog">{{ $verb }}</button>
                @endunless
            </div>
        </form>
    </x-admin.dialog>
</div>

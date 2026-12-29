@php
    $chip = 'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-medium transition';
    $chipOn = 'border-ink-900 bg-ink-900 text-ivory dark:border-brass-500 dark:bg-brass-500 dark:text-ink-950';
    $chipOff = 'border-sand-300 bg-white hover:border-brass-400 dark:border-ink-600 dark:bg-ink-800';
    $statusTone = fn (string $s) => match ($s) { 'active' => 'badge-success', 'paused' => 'badge-warning', default => 'badge-neutral' };
    $day = fn ($d) => $d ? \Carbon\CarbonImmutable::parse($d)->locale(app()->getLocale())->translatedFormat('D j M') : '—';
@endphp
<div>
    <x-admin.page-header :title="__('repeat_orders.admin.title')" :eyebrow="__('nav.sales')" :description="__('repeat_orders.admin.subtitle')" />

    @unless ($enabled)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="status">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            <p class="flex-1">{{ __('repeat_orders.admin.off_banner') }}</p>
            @if ($this->canGlobally('settings.edit'))<a href="{{ route('admin.settings.index', ['tab' => 'repeat_orders']) }}" wire:navigate class="btn-secondary btn-sm shrink-0">{{ __('nav.settings') }}</a>@endif
        </div>
    @endunless

    <section aria-label="{{ __('repeat_orders.admin.title') }}" class="mb-4 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-admin.kpi :label="__('repeat_orders.admin.kpi_active')" :value="number_format($stats['active'])" icon="refresh" tone="brass" />
        <x-admin.kpi :label="__('repeat_orders.admin.kpi_next7')" :value="number_format($stats['next7'])" icon="calendar" />
        <x-admin.kpi :label="__('repeat_orders.admin.kpi_paused')" :value="number_format($stats['paused'])" icon="clock" />
        <x-admin.kpi :label="__('repeat_orders.admin.kpi_attention')" :value="number_format($stats['attention'])" icon="bell-ring" />
    </section>
    <p class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-500">
        <span class="font-medium text-ink-700 dark:text-sand-200">{{ __('repeat_orders.admin.last_30') }}</span>
        @foreach (['placed' => 'badge-success', 'partial' => 'badge-info', 'skipped' => 'badge-neutral', 'failed' => 'badge-danger'] as $k => $tone)
            <span class="inline-flex items-center gap-1.5"><span class="{{ $tone }}">{{ number_format($outcomes[$k]) }}</span>{{ __('repeat_orders.admin.out_'.$k) }}</span>
        @endforeach
        @if ($discount > 0)<span class="badge-brass">{{ __('repeat_orders.discount_label', ['percent' => $discount]) }}</span>@endif
    </p>

    <x-admin.tabs :tabs="['plans' => ['refresh', __('repeat_orders.admin.tab_plans')], 'next' => ['calendar', __('repeat_orders.admin.tab_next')]]" :current="$tab" />

    @if ($tab === 'plans')
        <div class="card">
            <x-admin.toolbar>
                <x-admin.search :placeholder="__('repeat_orders.admin.search')" />
                <div class="flex w-full items-center gap-2 overflow-x-auto [scrollbar-width:none] sm:w-auto" role="radiogroup" aria-label="{{ __('repeat_orders.admin.col_status') }}">
                    @foreach (['' => __('repeat_orders.admin.filter_all'), 'active' => __('repeat_orders.status.active'), 'paused' => __('repeat_orders.status.paused'), 'attention' => __('repeat_orders.admin.filter_attention'), 'cancelled' => __('repeat_orders.status.cancelled')] as $k => $label)
                        <button type="button" role="radio" aria-checked="{{ $status === $k ? 'true' : 'false' }}" wire:click="setStatus('{{ $k }}')" class="{{ $chip }} {{ $status === $k ? $chipOn : $chipOff }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="flex w-full items-center gap-2 sm:contents">
                    @if ($branches->count() > 1)
                        <select wire:model.live="branch" class="input min-w-0 flex-1 sm:w-44 sm:flex-none" aria-label="{{ __('repeat_orders.admin.col_branch') }}">
                            <option value="">{{ __('repeat_orders.admin.all_branches') }}</option>
                            @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->localized('name') }}</option>@endforeach
                        </select>
                    @endif
                    <select wire:model.live="frequency" class="input min-w-0 flex-1 sm:w-40 sm:flex-none" aria-label="{{ __('repeat_orders.admin.col_rhythm') }}">
                        <option value="">{{ __('repeat_orders.admin.all_frequencies') }}</option>
                        @foreach (\App\Domain\RepeatOrders\Models\RepeatOrder::FREQUENCIES as $w)<option value="{{ $w }}">{{ trans_choice('repeat_orders.every_weeks', $w, ['count' => $w]) }}</option>@endforeach
                    </select>
                </div>
            </x-admin.toolbar>

            <div class="relative" wire:loading.class="opacity-60" wire:target="search,setStatus,branch,frequency,clearFilters,act,gotoPage,previousPage,nextPage">
                @if ($rows->isEmpty())
                    <x-admin.empty :title="$filtered ? __('repeat_orders.admin.empty_filtered') : __('repeat_orders.admin.empty_title')" :description="$filtered ? null : __('repeat_orders.admin.empty_body')" icon="refresh">
                        @if ($filtered)<button type="button" wire:click="clearFilters" class="btn-secondary btn-sm min-h-11">{{ __('org_admin.clear_filters') }}</button>@endif
                    </x-admin.empty>
                @else
                    <div class="table-wrap hidden md:block">
                        <table class="table">
                            <thead><tr>
                                <th scope="col">{{ __('repeat_orders.admin.col_customer') }}</th>
                                <th scope="col">{{ __('repeat_orders.admin.col_items') }}</th>
                                <th scope="col">{{ __('repeat_orders.admin.col_rhythm') }}</th>
                                <th scope="col">{{ __('repeat_orders.admin.col_next') }}</th>
                                <th scope="col">{{ __('repeat_orders.admin.col_fulfillment') }}</th>
                                <th scope="col" class="!text-end">{{ __('repeat_orders.admin.col_estimate') }}</th>
                                <th scope="col">{{ __('repeat_orders.admin.col_status') }}</th>
                                <th scope="col"><span class="sr-only">{{ __('admin.actions') }}</span></th>
                            </tr></thead>
                            <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="ro-{{ $row->id }}">
                                    <td class="max-w-[15rem]">
                                        @if ($row->user)<a href="{{ route('admin.customers.show', $row->user) }}" wire:navigate class="block truncate font-medium text-ink-900 hover:text-brass-600 dark:text-ivory">{{ $row->user->name }}</a>
                                        <span class="block text-xs text-ink-500" dir="ltr">{{ $row->user->phone }}</span>@endif
                                    </td>
                                    <td class="whitespace-nowrap">{{ trans_choice('repeat_orders.admin.items_count', (int) $row->items->sum('quantity'), ['count' => (int) $row->items->sum('quantity')]) }}</td>
                                    <td class="whitespace-nowrap">{{ trans_choice('repeat_orders.every_weeks', $row->frequency_weeks, ['count' => $row->frequency_weeks]) }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $row->isCancelled() ? '—' : $day($row->next_date) }}</td>
                                    <td class="max-w-[12rem]">
                                        <span class="block">{{ __('repeat_orders.admin.'.$row->fulfillment_type) }} · {{ __('repeat_orders.method.'.$row->payment_method) }}</span>
                                        <span class="block truncate text-xs text-ink-500">@if ($row->branch)<span class="font-mono" dir="ltr">{{ $row->branch->code }}</span> · {{ $row->branch->localized('name') }}@else{{ __('repeat_orders.admin.no_branch') }}@endif</span>
                                    </td>
                                    <td class="whitespace-nowrap text-end">@if ($row->last_estimated_total !== null)<x-admin.money :value="$row->last_estimated_total" />@else<span class="text-ink-300">—</span>@endif</td>
                                    <td class="max-w-[14rem]">
                                        <span class="{{ $statusTone($row->status) }}">{{ __('repeat_orders.status.'.$row->status) }}</span>
                                        @if ($row->paused_reason === 'failures' || ($row->isActive() && $row->last_failure_reason))
                                            <span class="mt-1 block text-xs text-amber-700 dark:text-amber-300">{{ __('repeat_orders.reason.'.($row->last_failure_reason ?? 'cannot_place')) }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-end">@include('livewire.admin.sales.repeat-order-actions')</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <ul class="divide-y divide-sand-100 dark:divide-ink-800 md:hidden" aria-label="{{ __('repeat_orders.admin.title') }}">
                        @foreach ($rows as $row)
                            <li wire:key="rom-{{ $row->id }}" class="space-y-3 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink-900 dark:text-ivory">{{ $row->user?->name }}</p>
                                        <p class="text-xs text-ink-500" dir="ltr">{{ $row->user?->phone }}</p>
                                    </div>
                                    <span class="{{ $statusTone($row->status) }}">{{ __('repeat_orders.status.'.$row->status) }}</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-500">
                                    <span>{{ trans_choice('repeat_orders.every_weeks', $row->frequency_weeks, ['count' => $row->frequency_weeks]) }}</span>
                                    @unless ($row->isCancelled())<span class="inline-flex items-center gap-1"><x-icon name="calendar" class="size-3.5" />{{ $day($row->next_date) }}</span>@endunless
                                    <span>{{ trans_choice('repeat_orders.admin.items_count', (int) $row->items->sum('quantity'), ['count' => (int) $row->items->sum('quantity')]) }}</span>
                                    <span>{{ __('repeat_orders.admin.'.$row->fulfillment_type) }}</span>
                                    @if ($row->last_estimated_total !== null)<x-admin.money :value="$row->last_estimated_total" />@endif
                                </div>
                                <div class="flex justify-end">@include('livewire.admin.sales.repeat-order-actions')</div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($rows->hasPages())<div class="border-t border-sand-100 p-4 dark:border-ink-800">{{ $rows->links('components.admin.pagination') }}</div>@endif
                @endif
            </div>
        </div>
    @else
        <div class="space-y-4" wire:loading.class="opacity-60" wire:target="branch">
            <div class="card card-pad">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-display text-lg font-semibold">{{ __('repeat_orders.admin.next_title') }}</h2>
                        <p class="mt-1 max-w-2xl text-sm text-ink-500">{{ __('repeat_orders.admin.next_body') }}</p>
                    </div>
                    @if ($branches->count() > 1)
                        <select wire:model.live="branch" class="input w-full sm:w-52" aria-label="{{ __('repeat_orders.admin.col_branch') }}">
                            <option value="">{{ __('repeat_orders.admin.all_branches') }}</option>
                            @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->localized('name') }}</option>@endforeach
                        </select>
                    @endif
                </div>
                <ol class="mt-4 grid grid-cols-7 gap-1.5 sm:gap-2" aria-label="{{ __('repeat_orders.admin.next_title') }}">
                    @foreach ($next['days'] as $d)
                        <li class="rounded-xl border px-1 py-2 text-center {{ $d['plans'] > 0 ? 'border-brass-300 bg-brass-50 dark:border-brass-500/40 dark:bg-brass-500/10' : 'border-sand-200 dark:border-ink-700' }}">
                            <span class="block text-[0.7rem] text-ink-500">{{ \Carbon\CarbonImmutable::parse($d['date'])->locale(app()->getLocale())->translatedFormat('D') }}</span>
                            <span class="block text-xs tabular-nums text-ink-500">{{ \Carbon\CarbonImmutable::parse($d['date'])->format('j') }}</span>
                            <span class="mt-1 block font-display text-lg font-semibold tabular-nums">{{ $d['plans'] }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
            @forelse ($next['branches'] as $b)
                <section class="card" wire:key="nb-{{ $b['branch']['id'] ?? 'none' }}">
                    <header class="flex items-center justify-between gap-3 border-b border-sand-100 px-5 py-4 dark:border-ink-800">
                        <h3 class="font-medium">@if ($b['branch'])<span class="font-mono text-xs text-ink-500" dir="ltr">{{ $b['branch']['code'] }}</span> {{ $b['branch']['name'] }}@else{{ __('repeat_orders.admin.no_branch') }}@endif</h3>
                        <span class="badge-brass">{{ trans_choice('repeat_orders.admin.next_orders', $b['plans'], ['count' => $b['plans']]) }}</span>
                    </header>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr>
                                <th scope="col">{{ __('repeat_orders.admin.col_product') }}</th>
                                <th scope="col">{{ __('repeat_orders.admin.col_sku') }}</th>
                                <th scope="col" class="!text-end">{{ __('repeat_orders.admin.col_units') }}</th>
                                <th scope="col" class="!text-end">{{ __('repeat_orders.admin.col_plans') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach ($b['lines'] as $line)
                                <tr wire:key="nl-{{ $b['branch']['id'] ?? 'none' }}-{{ $line['variant_id'] }}">
                                    <td class="max-w-[18rem] truncate">{{ $line['name'] }}</td>
                                    <td class="font-mono text-xs" dir="ltr">{{ $line['sku'] }}</td>
                                    <td class="text-end font-semibold tabular-nums">{{ number_format($line['units']) }}</td>
                                    <td class="text-end tabular-nums text-ink-500">{{ number_format($line['plans']) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <div class="card"><x-admin.empty :title="__('repeat_orders.admin.next_empty')" icon="calendar" /></div>
            @endforelse
        </div>
    @endif

    <x-admin.dialog wire:model.live="showHistory" :title="__('repeat_orders.admin.history_title')" max-width="max-w-lg">
        @if ($history)
            <div class="space-y-4">
                <div class="rounded-xl bg-sand-50 p-4 text-sm dark:bg-ink-800/60">
                    <p class="font-medium">{{ $history['plan']->user?->name }}</p>
                    <p class="mt-1 text-ink-500">{{ trans_choice('repeat_orders.every_weeks', $history['plan']->frequency_weeks, ['count' => $history['plan']->frequency_weeks]) }} · {{ __('repeat_orders.window.'.$history['plan']->slot_window) }} · {{ __('repeat_orders.method.'.$history['plan']->payment_method) }}</p>
                    <ul class="mt-3 space-y-1">
                        @foreach ($history['plan']->items as $item)
                            <li class="flex justify-between gap-3"><span class="truncate">{{ $item->variant?->product?->trans('name') }} @if ($item->variant?->sku)<span class="font-mono text-xs text-ink-400" dir="ltr">{{ $item->variant->sku }}</span>@endif</span><span class="tabular-nums">× {{ $item->quantity }}</span></li>
                        @endforeach
                    </ul>
                </div>
                @forelse ($history['runs'] as $run)
                    <div class="flex items-start justify-between gap-3 border-b border-sand-100 pb-3 text-sm last:border-0 dark:border-ink-800">
                        <div class="min-w-0">
                            <p class="font-medium tabular-nums">{{ $day($run['date']) }}</p>
                            @if ($run['reason_label'])<p class="text-xs text-ink-500">{{ $run['reason_label'] }}</p>@endif
                            @if ($run['missing'] !== [])<p class="text-xs text-amber-700 dark:text-amber-300">{{ __('repeat_orders.admin.missing', ['items' => implode(', ', array_column($run['missing'], 'name'))]) }}</p>@endif
                            @if ($run['order'])<a href="{{ route('admin.orders.show', $run['order']['id']) }}" wire:navigate class="text-xs font-medium text-brass-600 hover:underline" dir="ltr">{{ $run['order']['number'] }}</a>@endif
                        </div>
                        <div class="shrink-0 text-end">
                            <span class="{{ in_array($run['status'], ['placed', 'partial'], true) ? 'badge-success' : ($run['status'] === 'failed' ? 'badge-danger' : 'badge-neutral') }}">{{ $run['status_label'] }}</span>
                            @if ($run['total'])<p class="mt-1 text-xs"><x-admin.money :value="$run['total']['amount']" /></p>@endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-ink-500">{{ __('repeat_orders.admin.history_empty') }}</p>
                @endforelse
            </div>
        @endif
    </x-admin.dialog>
</div>

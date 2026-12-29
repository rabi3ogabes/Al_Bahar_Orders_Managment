@php
    $s = $statement;
    $step = $mappingStep !== null ? 2 : 3;
    $against = \App\Livewire\Admin\Finance\BankStatementShow::AGAINST;
    $confTone = ['high' => 'badge-success', 'medium' => 'badge-warning', 'low' => 'badge-neutral'];
@endphp
<div>
    {{-- Header: the file name stays left to right in Arabic too. --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <nav class="eyebrow mb-2 flex flex-wrap items-center gap-1.5" aria-label="{{ __('bank_statement.all_statements') }}">
                <a href="{{ route('admin.fawran.index') }}" wire:navigate class="hover:text-brass-700">{{ __('bank_statement.back') }}</a>
                <x-icon name="chevron-right" class="size-3 rtl:rotate-180" />
                <a href="{{ route('admin.fawran.statements') }}" wire:navigate class="hover:text-brass-700">{{ __('bank_statement.title') }}</a>
            </nav>
            <h1 class="truncate font-display text-2xl font-semibold tracking-tight text-ink-900 sm:text-3xl dark:text-ivory" title="{{ $s->original_name }}"><bdi dir="ltr">{{ $s->original_name }}</bdi></h1>
            <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-500">
                <span class="font-medium text-ink-700 dark:text-sand-200">{{ $s->bank_name }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ __('bank_statement.uploaded_by', ['name' => $s->uploader?->name ?? '—', 'date' => \App\Support\BusinessTime::display($s->created_at)]) }}</span>
                @if ($s->period_from)
                    <span aria-hidden="true">·</span>
                    <span dir="ltr" class="tabular-nums">{{ __('bank_statement.period', ['from' => $s->period_from->format('d/m/Y'), 'to' => $s->period_to?->format('d/m/Y')]) }}</span>
                @endif
                <span aria-hidden="true">·</span>
                <span dir="ltr" class="font-mono text-xs uppercase">{{ $s->format }}@if ($s->encoding) · {{ $s->encoding }}@endif @if ($s->delimiter) · “{{ $s->delimiter === 'tab' ? 'TAB' : $s->delimiter }}”@endif</span>
            </p>
        </div>
        @if ($results !== null)
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <button type="button" wire:click="rematch" class="btn-secondary" wire:loading.attr="disabled" wire:target="rematch"><x-icon name="refresh" class="size-4" />{{ __('bank_statement.match_again') }}</button>
                @unless ($locked)
                    <button type="button" wire:click="editColumns" wire:confirm="{{ __('bank_statement.remap_confirm') }}" class="btn-secondary"><x-icon name="sliders" class="size-4" />{{ __('bank_statement.change_columns') }}</button>
                @endunless
                <button type="button" wire:click="download" class="btn-secondary"><x-icon name="download" class="size-4" />{{ __('bank_statement.download') }}</button>
            </div>
        @endif
    </div>

    {{-- Steps --}}
    <ol class="mb-6 grid grid-cols-3 gap-2 text-xs sm:text-sm">
        @foreach ([1 => 'upload', 2 => 'columns', 3 => 'confirm'] as $n => $key)
            <li @class(['flex items-center gap-2 rounded-xl border px-3 py-2', 'border-brass-300 bg-brass-50/70 text-ink-900 dark:border-brass-500/40 dark:bg-brass-500/10 dark:text-ivory' => $n === $step,
                'border-sand-200/70 text-ink-500 dark:border-ink-700' => $n !== $step]) @if ($n === $step) aria-current="step" @endif>
                <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs font-semibold', 'bg-emerald-soft/15 text-emerald-soft' => $n < $step,
                    'bg-brass-500 text-ink-950' => $n === $step, 'bg-sand-100 text-ink-500 dark:bg-ink-800' => $n > $step])>
                    @if ($n < $step)<x-icon name="check" class="size-3.5" />@else<span class="tabular-nums">{{ $n }}</span>@endif
                </span>
                <span class="min-w-0 truncate font-medium">{{ __('bank_statement.step.'.$key) }}</span>
            </li>
        @endforeach
    </ol>

    @if ($mappingStep !== null)
        {{-- ── Step 2: the columns ───────────────────────────────────────────────────────────────────── --}}
        <form wire:submit="findMatches" class="space-y-6">
            <div class="card card-pad space-y-6">
                <div>
                    <h2 class="font-display text-xl font-semibold">{{ __('bank_statement.mapping_title') }}</h2>
                    <p class="mt-1 max-w-3xl text-sm text-ink-500">{{ __('bank_statement.mapping_hint') }}</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 [&>*]:min-w-0">
                    <x-admin.field :label="__('bank_statement.header_row_label')" for="bs-header">
                        <select id="bs-header" wire:model.live="headerRow" class="input">
                            <option value="0" @selected($headerRow === 0)>{{ __('bank_statement.header_row_none') }}</option>
                            @foreach ($mappingStep['headerOptions'] as $row => $label)
                                <option value="{{ $row }}" @selected($headerRow === $row)>{{ __('bank_statement.header_row_option', ['row' => $row]) }} — {{ $label }}</option>
                            @endforeach
                        </select>
                    </x-admin.field>
                    <x-admin.field :label="__('bank_statement.date_order_label')" for="bs-order">
                        <select id="bs-order" wire:model.live="dateOrder" class="input">
                            @foreach (['dmy', 'mdy'] as $o)<option value="{{ $o }}" @selected($dateOrder === $o)>{{ __('bank_statement.date_order.'.$o) }}</option>@endforeach
                        </select>
                    </x-admin.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 [&>*]:min-w-0">
                    @foreach (\App\Domain\Payments\Statements\StatementColumns::FIELDS as $f)
                        @php $needed = $f === 'date' || ($f === 'credit' && ($map['amount'] ?? '') === '') || ($f === 'amount' && ($map['credit'] ?? '') === ''); @endphp
                        <div wire:key="map-{{ $f }}">
                            <label for="bs-map-{{ $f }}" class="field-label flex items-center gap-2">
                                {{ __('bank_statement.field.'.$f) }}
                                @if ($needed)<span class="badge-brass !px-1.5 !py-0 text-[0.65rem]">{{ __('bank_statement.required') }}</span>@endif
                            </label>
                            <select id="bs-map-{{ $f }}" wire:model.live="map.{{ $f }}" @class(['input', '!border-brass-300' => ($map[$f] ?? '') !== ''])>
                                <option value="">{{ __('bank_statement.column_none') }}</option>
                                @foreach ($mappingStep['columns'] as $c)
                                    <option value="{{ $c['index'] }}" @selected(($map[$f] ?? '') === (string) $c['index'])>{{ $c['letter'] }} · {{ $c['name'] !== '' ? $c['name'] : __('bank_statement.column_letter', ['letter' => $c['letter']]) }}@if (isset($mappingStep['sample'][$c['index']])) — {{ $mappingStep['sample'][$c['index']] }}@endif</option>
                                @endforeach
                            </select>
                            <p class="field-hint">{{ __('bank_statement.field_examples.'.$f) }}</p>
                        </div>
                    @endforeach
                </div>
                <x-admin.toggle wire:model="remember" :checked="$remember" :label="__('bank_statement.remember_label', ['bank' => $s->bank_name])" :hint="__('bank_statement.bank_hint')" />
            </div>

            <div class="card overflow-hidden">
                <div class="p-5 sm:p-6">
                    <h2 class="font-display text-lg font-semibold">{{ __('bank_statement.preview_title') }}</h2>
                    <p class="mt-1 text-sm text-ink-500">{{ __('bank_statement.preview_hint') }}</p>
                </div>
                @if ($mappingStep['preview'] === [])
                    <x-admin.empty :title="__('bank_statement.preview_empty')" :description="__('bank_statement.mapping_hint')" icon="sliders" class="!py-10" />
                @else
                    <div class="table-wrap" wire:loading.class="opacity-60" wire:target="headerRow,map,dateOrder">
                        <table class="table">
                            <thead><tr>
                                <th class="w-16">{{ __('bank_statement.col.line') }}</th>
                                <th>{{ __('bank_statement.field.date') }}</th>
                                <th class="!text-end">{{ __('bank_statement.col.amount') }}</th>
                                <th>{{ __('bank_statement.field.description') }}</th>
                                <th>{{ __('bank_statement.field.reference') }}</th>
                                <th>{{ __('bank_statement.field.sender') }}</th>
                                <th class="!text-end">{{ __('bank_statement.field.balance') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach ($mappingStep['preview'] as $p)
                                <tr wire:key="pv-{{ $p['row'] }}">
                                    <td class="tabular-nums text-ink-500">{{ $p['row'] }}</td>
                                    <td class="whitespace-nowrap">
                                        @if ($p['date'])
                                            <span dir="ltr" class="tabular-nums">{{ \Carbon\CarbonImmutable::parse($p['date'])->format('d/m/Y') }}@if ($p['time']) {{ substr($p['time'], 0, 5) }}@endif</span>
                                        @else
                                            <span class="badge-danger">{{ __('bank_statement.problem.date') }}</span>
                                            <span class="block text-xs text-ink-500" dir="ltr">{{ $p['raw_date'] }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-end">
                                        @if ($p['amount'] !== null)
                                            <span @class(['font-medium', 'text-emerald-soft' => $p['direction'] === 'credit', 'text-ink-500' => $p['direction'] === 'debit'])>
                                                <span aria-hidden="true">{{ $p['direction'] === 'debit' ? '−' : '+' }}</span><x-admin.money :value="$p['amount']" />
                                            </span>
                                            <span class="block text-xs text-ink-500">{{ __('bank_statement.direction.'.$p['direction']) }}</span>
                                        @else
                                            <span class="badge-danger">{{ __('bank_statement.problem.amount') }}</span>
                                            <span class="block text-xs text-ink-500" dir="ltr">{{ $p['raw_amount'] }}</span>
                                        @endif
                                    </td>
                                    <td class="max-w-[18rem]"><span class="block truncate text-sm" dir="auto" title="{{ $p['description'] }}">{{ $p['description'] ?? '—' }}</span></td>
                                    <td class="max-w-[10rem]"><span class="block truncate font-mono text-xs" dir="ltr">{{ $p['reference'] ?? '—' }}</span></td>
                                    <td class="max-w-[10rem]"><span class="block truncate text-sm" dir="auto">{{ $p['sender'] ?? '—' }}</span></td>
                                    <td class="whitespace-nowrap text-end text-ink-500">@if ($p['balance'] !== null)<x-admin.money :value="$p['balance']" />@else — @endif</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <div class="flex flex-col-reverse gap-3 border-t border-sand-100 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5 dark:border-ink-800">
                    <p class="text-xs text-ink-500">{{ __('bank_statement.safety_1') }} {{ __('bank_statement.safety_2') }}</p>
                    <button class="btn-primary min-h-11 shrink-0" @disabled(! $mappingStep['usable']) wire:loading.attr="disabled" wire:target="findMatches">
                        <span wire:loading.remove wire:target="findMatches"><x-icon name="sparkles" class="inline size-4" /> {{ __('bank_statement.find_matches') }}</span>
                        <span wire:loading wire:target="findMatches">{{ __('bank_statement.finding') }}</span>
                    </button>
                </div>
            </div>
        </form>
    @else
        {{-- ── Step 3: the suggestions ──────────────────────────────────────────────────────────────── --}}
        <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4 [&>*]:min-w-0">
            <x-admin.stat :label="__('bank_statement.stat_credits')" :value="number_format($s->credits_count)" icon="wallet" :hint="__('bank_statement.col_lines').': '.number_format($s->lines_count)" />
            <x-admin.stat :label="__('bank_statement.stat_suggested')" :value="number_format($results['tabCounts']['suggested'])" icon="sparkles" tone="brass" />
            <x-admin.stat :label="__('bank_statement.stat_confirmed')" :value="number_format($s->confirmed_count)" icon="check" :hint="__('bank_statement.stat_confirmed_hint', ['amount' => \App\Support\Money::of((string) $s->confirmed_total)->format()])" />
            <x-admin.stat :label="__('bank_statement.stat_unmatched')" :value="number_format($s->unmatched_count)" icon="search"
                          :hint="__('bank_statement.stat_other_hint', ['duplicates' => $s->duplicates_count, 'unreadable' => $s->invalid_count, 'aside' => $s->ignored_count])" />
        </div>

        @if ($run)
            <div class="card mb-6 overflow-hidden" role="status">
                <div class="flex items-start justify-between gap-4 p-5">
                    <div class="min-w-0">
                        <h2 class="font-display text-lg font-semibold">{{ __('bank_statement.run.title') }}</h2>
                        <p class="mt-1 flex flex-wrap gap-2 text-sm">
                            @if ($run['confirmed'])<span class="badge-success"><x-icon name="check" class="size-3.5" />{{ __('bank_statement.run.confirmed', ['count' => count($run['confirmed'])]) }}</span>@endif
                            @if ($run['refused'])<span class="badge-danger"><x-icon name="x" class="size-3.5" />{{ __('bank_statement.run.refused', ['count' => count($run['refused'])]) }}</span>@endif
                            @if ($run['skipped'])<span class="badge-neutral">{{ __('bank_statement.run.skipped', ['count' => count($run['skipped'])]) }}</span>@endif
                        </p>
                    </div>
                    <button type="button" wire:click="dismissRun" class="btn-ghost btn-sm" aria-label="{{ __('bank_statement.run.dismiss') }}"><x-icon name="x" class="size-4" /></button>
                </div>
                @if ($run['refused'] || $run['skipped'])
                    <ul class="divide-y divide-sand-100 border-t border-sand-100 text-sm dark:divide-ink-800 dark:border-ink-800">
                        @foreach ($run['refused'] as $no => $why)
                            <li class="flex gap-3 px-5 py-2.5"><span class="w-20 shrink-0 tabular-nums text-ink-500">{{ __('bank_statement.run.line', ['line' => $no]) }}</span><span class="text-ruby-soft">{{ $why }}</span></li>
                        @endforeach
                        @foreach ($run['skipped'] as $no => $why)
                            <li class="flex gap-3 px-5 py-2.5"><span class="w-20 shrink-0 tabular-nums text-ink-500">{{ __('bank_statement.run.line', ['line' => $no]) }}</span><span class="text-ink-500">{{ $why }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        @php
            $tabs = [
                'suggested' => ['sparkles', __('bank_statement.tab.suggested'), $results['tabCounts']['suggested'] ?: null],
                'unmatched' => ['search', __('bank_statement.tab.unmatched'), $results['tabCounts']['unmatched'] ?: null],
                'confirmed' => ['check', __('bank_statement.tab.confirmed'), $results['tabCounts']['confirmed'] ?: null],
                'excluded' => ['filter', __('bank_statement.tab.excluded'), $results['tabCounts']['excluded'] ?: null],
            ];
            $lines = $results['lines'];
            $pageIds = $results['selectableOnPage'];
        @endphp
        <x-admin.tabs :tabs="$tabs" :current="$tab" />

        <div class="card overflow-hidden">
            <x-admin.toolbar>
                <div class="relative w-full sm:max-w-xs">
                    <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                    <input type="search" wire:model.live.debounce.400ms="search" class="input ps-9" placeholder="{{ __('bank_statement.search_placeholder') }}" aria-label="{{ __('bank_statement.search_placeholder') }}">
                </div>
                @if ($tab === 'suggested')
                    <select wire:model.live="confidence" class="input w-auto" aria-label="{{ __('bank_statement.col.confidence') }}">
                        <option value="">{{ __('bank_statement.all_confidences') }}</option>
                        @foreach (\App\Domain\Payments\Models\BankStatementLine::CONFIDENCES as $c)<option value="{{ $c }}">{{ __('bank_statement.confidence.'.$c) }}</option>@endforeach
                    </select>
                @endif
            </x-admin.toolbar>

            @if ($lines->isEmpty())
                <x-admin.empty :title="__('bank_statement.empty.'.$tab)" :description="__('bank_statement.empty.'.$tab.'_hint')" :icon="$tab === 'unmatched' ? 'check' : 'file-text'" />
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr>
                            @if ($tab === 'suggested')
                                <th class="w-10">
                                    @if ($pageIds !== [])
                                        <input type="checkbox" class="checkbox" aria-label="{{ __('bank_statement.select_high') }}"
                                               x-data="{ ids: @js($pageIds) }" :checked="ids.every(i => $wire.selected.includes(i))"
                                               @change="$wire.set('selected', $event.target.checked ? [...new Set([...$wire.selected, ...ids])] : $wire.selected.filter(i => ! ids.includes(i)))">
                                    @endif
                                </th>
                            @endif
                            <th class="w-14">{{ __('bank_statement.col.line') }}</th>
                            <th>{{ __('bank_statement.col.statement') }}</th>
                            <th class="!text-end">{{ __('bank_statement.col.amount') }}</th>
                            @if ($tab === 'suggested')
                                <th>{{ __('bank_statement.col.match') }}</th>
                                <th>{{ __('bank_statement.col.confidence') }}</th>
                            @elseif ($tab === 'confirmed')
                                <th>{{ __('bank_statement.col.order') }}</th>
                                <th>{{ __('bank_statement.col.decided') }}</th>
                            @elseif ($tab === 'excluded')
                                <th>{{ __('bank_statement.col.status') }}</th>
                                <th>{{ __('bank_statement.col.details') }}</th>
                            @endif
                            @if (in_array($tab, ['unmatched', 'excluded'], true))<th class="!text-end">{{ __('admin.actions') }}</th>@endif
                        </tr></thead>
                        <tbody>
                        @foreach ($lines as $l)
                            <tr wire:key="ln-{{ $l->id }}" @class(['bg-brass-50/50 dark:bg-brass-500/5' => $tab === 'suggested' && in_array($l->id, $selected, true)])>
                                @if ($tab === 'suggested')
                                    <td><input type="checkbox" class="checkbox" value="{{ $l->id }}" wire:model.live="selected" @checked(in_array($l->id, $selected, true)) aria-label="{{ __('bank_statement.select_line', ['line' => $l->line_no]) }}"></td>
                                @endif
                                <td class="tabular-nums text-ink-500">{{ $l->line_no }}</td>
                                <td class="min-w-[14rem] max-w-[22rem]">
                                    <span class="block text-xs text-ink-500" dir="ltr">
                                        <span class="tabular-nums">{{ $l->booked_on?->format('d/m/Y') ?? '—' }}@if ($l->has_time && $l->booked_at) {{ \App\Support\BusinessTime::local($l->booked_at)?->format('H:i') }}@endif</span>
                                        @if ($l->reference) · <span class="font-mono">{{ $l->reference }}</span>@endif
                                    </span>
                                    <span class="block truncate text-sm" dir="auto" title="{{ $l->description }}">{{ $l->description ?? '—' }}</span>
                                    @if ($l->sender_name)<span class="block truncate text-xs text-ink-500" dir="auto">{{ $l->sender_name }}</span>@endif
                                    @if ($l->isOpen() && $l->result === 'refused' && $l->result_message)
                                        <span class="mt-1 flex items-start gap-1 text-xs text-ruby-soft"><x-icon name="alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('bank_statement.last_refusal', ['message' => $l->result_message]) }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-end">
                                    @if ($l->amount !== null)
                                        <span @class(['font-semibold', 'text-ink-500' => $l->direction === 'debit'])><x-admin.money :value="$l->amount" /></span>
                                        @if ($l->direction === 'debit')<span class="block text-xs text-ink-500">{{ __('bank_statement.direction.debit') }}</span>@endif
                                    @else — @endif
                                </td>

                                @if ($tab === 'suggested')
                                    <td class="min-w-[15rem]">
                                        @if ($l->order)
                                            <a href="{{ route('admin.orders.show', $l->order->id) }}" wire:navigate class="font-mono text-sm font-medium hover:text-brass-600" dir="ltr">{{ $l->order->number }}</a>
                                            <span class="text-sm text-ink-600 dark:text-ink-300">· {{ $l->order->customer_name }}</span>
                                            <span class="block text-xs text-ink-500">{{ __('bank_statement.expected', ['amount' => \App\Support\Money::of((string) $l->order->grand_total)->minus(\App\Support\Money::of((string) $l->order->paid_total))->format()]) }}</span>
                                            @if ($l->match_kind === 'order')
                                                <span class="badge-brass mt-1">{{ __('bank_statement.kind.order') }}</span>
                                            @elseif ($l->transfer)
                                                <span class="block text-xs text-ink-500">{{ __('bank_statement.kind.transfer') }} · <span dir="auto">{{ $l->transfer->sender_name }}</span>@if ($l->transfer->bank_reference) · <span class="font-mono" dir="ltr">{{ $l->transfer->bank_reference }}</span>@endif</span>
                                            @endif
                                        @endif
                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            @foreach ($l->reasons ?? [] as $r)
                                                <span class="{{ in_array($r, $against, true) ? 'badge-warning' : ($r === 'amount_more' ? 'badge-info' : 'badge-neutral') }} !px-2 text-[0.7rem]">
                                                    <x-icon :name="in_array($r, $against, true) ? 'alert' : 'check'" class="size-3" />{{ __('bank_statement.reasons.'.$r) }}
                                                </span>
                                            @endforeach
                                            @if ($l->manual)<span class="badge-info !px-2 text-[0.7rem]"><x-icon name="link" class="size-3" />{{ __('bank_statement.link') }}</span>@endif
                                        </div>
                                        <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                                            <button type="button" wire:click="unlink('{{ $l->id }}')" class="font-medium text-ink-500 underline-offset-2 hover:text-ruby-soft hover:underline">{{ __('bank_statement.not_this') }}</button>
                                            <button type="button" wire:click="askLink('{{ $l->id }}')" class="font-medium text-ink-500 underline-offset-2 hover:text-brass-700 hover:underline">{{ __('bank_statement.link_other') }}</button>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span class="{{ $confTone[$l->confidence] ?? 'badge-neutral' }}">{{ __('bank_statement.confidence.'.$l->confidence) }}</span>
                                        <span class="block text-xs text-ink-500 tabular-nums">{{ __('bank_statement.score', ['score' => $l->score]) }}</span>
                                    </td>
                                @elseif ($tab === 'unmatched')
                                    <td class="whitespace-nowrap text-end">
                                        <div class="flex flex-wrap justify-end gap-1">
                                            <button type="button" wire:click="askLink('{{ $l->id }}')" class="btn-secondary btn-sm"><x-icon name="link" class="size-3.5" />{{ __('bank_statement.link') }}</button>
                                            <button type="button" wire:click="askAside('{{ $l->id }}')" class="btn-ghost btn-sm">{{ __('bank_statement.set_aside') }}</button>
                                        </div>
                                    </td>
                                @elseif ($tab === 'confirmed')
                                    <td class="min-w-[12rem]">
                                        @if ($l->order)
                                            <a href="{{ route('admin.orders.show', $l->order->id) }}" wire:navigate class="font-mono text-sm font-medium hover:text-brass-600" dir="ltr">{{ $l->order->number }}</a>
                                            <span class="block text-xs text-ink-500">{{ $l->order->customer_name }}</span>
                                        @endif
                                        @if ($l->transfer?->source === 'statement')<span class="badge-brass mt-1">{{ __('bank_statement.from_statement') }}</span>@endif
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span class="badge-success"><x-icon name="check" class="size-3.5" />{{ __('bank_statement.result.confirmed') }}</span>
                                        <span class="block text-xs text-ink-500">{{ $l->decider?->name ?? '—' }} · {{ \App\Support\BusinessTime::display($l->decided_at) }}</span>
                                    </td>
                                @else
                                    <td class="whitespace-nowrap">
                                        <span class="{{ ['debit' => 'badge-neutral', 'invalid' => 'badge-danger', 'duplicate' => 'badge-warning', 'not_customer' => 'badge-info'][$l->status] ?? 'badge-neutral' }}">{{ __('bank_statement.line_status.'.$l->status) }}</span>
                                    </td>
                                    <td class="min-w-[12rem] text-xs text-ink-500">
                                        @if ($l->status === 'invalid')
                                            {{ __('bank_statement.problem.'.($l->problem ?? 'amount')) }}
                                            @if ($l->raw)<span class="mt-0.5 block truncate font-mono" dir="ltr" title="{{ __('bank_statement.raw_cells') }}">{{ implode(' | ', array_slice($l->raw, 0, 6)) }}</span>@endif
                                        @elseif ($l->status === 'duplicate' && $l->original)
                                            @if ($l->original->bank_statement_id === $s->id)
                                                {{ __('bank_statement.duplicate_here', ['line' => $l->original->line_no]) }}
                                            @else
                                                {{ __('bank_statement.duplicate_of', ['line' => $l->original->line_no, 'file' => $l->original->statement?->original_name, 'date' => \App\Support\BusinessTime::display($l->original->statement?->created_at)]) }}
                                            @endif
                                        @elseif ($l->status === 'not_customer')
                                            @if ($l->note)<span class="block text-ink-700 dark:text-sand-200" dir="auto">{{ $l->note }}</span>@endif
                                            <span class="block">{{ $l->decider?->name ?? '—' }} · {{ \App\Support\BusinessTime::display($l->decided_at) }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-end">
                                        @if ($l->status === 'not_customer')
                                            <button type="button" wire:click="reopen('{{ $l->id }}')" class="btn-ghost btn-sm"><x-icon name="refresh" class="size-3.5" />{{ __('bank_statement.reopen') }}</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($lines->hasPages())<div class="border-t border-sand-100 px-4 py-3 dark:border-ink-800">{{ $lines->links('components.admin.pagination') }}</div>@endif
            @endif
        </div>

        {{-- The bar to confirm what is ticked: always in reach. --}}
        @if ($tab === 'suggested' && $results['tabCounts']['suggested'] > 0)
            <div class="sticky bottom-4 z-20 mt-6">
                <div class="card flex flex-col gap-3 p-4 shadow-xl sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm">
                        @if ($selectedSummary['count'] > 0)
                            <span class="font-medium">{{ __('bank_statement.selected', ['count' => $selectedSummary['count'], 'amount' => $selectedSummary['total']->format()]) }}</span>
                        @else
                            <span class="text-ink-500">{{ __('bank_statement.nothing_selected') }}</span>
                        @endif
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" wire:click="selectHigh" class="btn-ghost btn-sm">{{ __('bank_statement.select_high') }}</button>
                        @if ($selectedSummary['count'] > 0)<button type="button" wire:click="clearSelection" class="btn-ghost btn-sm">{{ __('bank_statement.clear_selection') }}</button>@endif
                        <button type="button" wire:click="askConfirm" class="btn-primary min-h-11" @disabled($selectedSummary['count'] === 0)><x-icon name="check" class="size-4" />{{ __('bank_statement.confirm_selected') }}</button>
                    </div>
                </div>
            </div>
        @endif
    @endif

    {{-- Confirm what is ticked --}}
    <x-admin.dialog wire:model="showConfirm" variant="modal" :title="$confirmSummary ? __('bank_statement.confirm_title', ['count' => $confirmSummary['count']]) : __('bank_statement.confirm_selected')" :description="__('bank_statement.confirm_hint')">
        @if ($confirmSummary)
            <form wire:submit="confirmSelected" class="space-y-4">
                <dl class="rounded-xl bg-sand-50 p-4 text-sm dark:bg-ink-800/60">
                    <dt class="text-xs text-ink-500">{{ __('bank_statement.confirm_total') }}</dt>
                    <dd class="mt-1 font-display text-2xl font-semibold"><x-admin.money :value="$confirmSummary['total']->toDecimal()" /></dd>
                </dl>
                @if ($confirmSummary['records'] > 0)
                    <p class="flex items-start gap-2 text-sm text-ink-600 dark:text-ink-300"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-sky-soft" />{{ __('bank_statement.confirm_records', ['count' => $confirmSummary['records']]) }}</p>
                @endif
                @if ($confirmSummary['not_high'] > 0)
                    <p class="flex items-start gap-2 text-sm text-amber-soft"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" />{{ __('bank_statement.confirm_not_high', ['count' => $confirmSummary['not_high']]) }}</p>
                @endif
                <x-admin.toggle wire:model="confirmChecked" :label="__('bank_statement.confirm_checked')" />
                @error('confirmChecked')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-4 sm:flex-row sm:justify-end dark:border-ink-800">
                    <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                    <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="confirmSelected">
                        <span wire:loading.remove wire:target="confirmSelected">{{ __('bank_statement.confirm_button') }}</span>
                        <span wire:loading wire:target="confirmSelected">{{ __('bank_statement.confirming') }}</span>
                    </button>
                </div>
            </form>
        @endif
    </x-admin.dialog>

    {{-- Link a line to an order --}}
    <x-admin.dialog wire:model="showLink" :title="$linkLine ? __('bank_statement.link_title', ['line' => $linkLine->line_no]) : __('bank_statement.link')" :description="__('bank_statement.link_hint')">
        @if ($linkLine)
            <div class="space-y-5">
                <div class="rounded-xl bg-sand-50 p-4 text-sm dark:bg-ink-800/60">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="text-xs text-ink-500 tabular-nums" dir="ltr">{{ $linkLine->booked_on?->format('d/m/Y') }}@if ($linkLine->reference) · <span class="font-mono">{{ $linkLine->reference }}</span>@endif</span>
                        <span class="font-semibold"><x-admin.money :value="$linkLine->amount" /></span>
                    </div>
                    <p class="mt-1 text-sm" dir="auto">{{ $linkLine->description }}</p>
                </div>
                <x-admin.field :label="__('bank_statement.link_search')" for="bs-order-term" :hint="__('bank_statement.link_type')">
                    <input id="bs-order-term" type="search" inputmode="numeric" wire:model.live.debounce.300ms="orderTerm" class="input font-mono" dir="ltr" placeholder="AB100024" autocomplete="off">
                </x-admin.field>
                @if (strlen(preg_replace('/\D+/', '', \App\Domain\Payments\Statements\StatementText::westernDigits($orderTerm)) ?? '') >= 3)
                    @if ($linkOrders->isEmpty())
                        <p class="text-sm text-ink-500">{{ __('bank_statement.link_none') }}</p>
                    @else
                        <ul class="divide-y divide-sand-100 rounded-xl border border-sand-200/70 dark:divide-ink-800 dark:border-ink-700">
                            @foreach ($linkOrders as $o)
                                @php
                                    $reported = in_array($o->id, $linkReported, true);
                                    $state = $reported ? 'reported' : ($o->payment_status->isSettled() ? 'paid' : ($o->status === \App\Domain\Orders\Enums\OrderStatus::PendingPayment ? 'waiting' : 'closed'));
                                @endphp
                                <li class="flex items-center justify-between gap-3 p-3" wire:key="lo-{{ $o->id }}">
                                    <div class="min-w-0">
                                        <span class="font-mono text-sm font-medium" dir="ltr">{{ $o->number }}</span>
                                        <span class="block truncate text-xs text-ink-500">{{ $o->customer_name }} · <x-admin.money :value="(string) $o->grand_total" /></span>
                                        <span class="{{ in_array($state, ['waiting', 'reported'], true) ? 'badge-warning' : ($state === 'paid' ? 'badge-success' : 'badge-neutral') }} mt-1">{{ __('bank_statement.order_state.'.$state) }}</span>
                                    </div>
                                    @if (in_array($state, ['waiting', 'reported'], true))
                                        <button type="button" wire:click="link('{{ $o->number }}')" class="btn-primary btn-sm shrink-0" wire:loading.attr="disabled" wire:target="link">{{ __('bank_statement.link_choose') }}</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>
        @endif
    </x-admin.dialog>

    {{-- Not a customer payment --}}
    <x-admin.dialog wire:model="showAside" :title="__('bank_statement.aside_title')" :description="__('bank_statement.aside_hint')">
        @if ($asideLine)
            <form wire:submit="setAside" class="space-y-5">
                <div class="rounded-xl bg-sand-50 p-4 text-sm dark:bg-ink-800/60">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="text-xs text-ink-500 tabular-nums" dir="ltr">{{ $asideLine->booked_on?->format('d/m/Y') }}@if ($asideLine->reference) · <span class="font-mono">{{ $asideLine->reference }}</span>@endif</span>
                        <span class="font-semibold"><x-admin.money :value="$asideLine->amount" /></span>
                    </div>
                    <p class="mt-1 text-sm" dir="auto">{{ $asideLine->description }}</p>
                </div>
                <x-admin.field :label="__('bank_statement.aside_note')" for="bs-aside-note" error="asideNote">
                    <textarea id="bs-aside-note" wire:model="asideNote" rows="2" maxlength="300" class="input"></textarea>
                </x-admin.field>
                <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                    <button type="button" class="btn-secondary min-h-11" @click="requestClose()">{{ __('admin.cancel') }}</button>
                    <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="setAside">{{ __('bank_statement.aside_button') }}</button>
                </div>
            </form>
        @endif
    </x-admin.dialog>
</div>

@use('App\Domain\Ratings\Models\OrderRating')
@use('App\Support\BusinessTime')
@php
    $stars = fn (?float $v) => $v === null ? '—' : number_format($v, 1);
    $tabs = ['all' => ['star', __('ratings.admin.tab_all')], 'follow_up' => ['alert', __('ratings.admin.tab_follow_up'), $openCount ?: null]];
    $maxSpread = max(1, ...array_values($summary['distribution']));
@endphp
<div>
    <x-admin.page-header :title="__('ratings.admin.title')" :eyebrow="__('nav.insights')" :description="__('ratings.admin.hint')" />

    @unless ($enabled)
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="status">{{ __('ratings.admin.off_notice') }}</div>
    @endunless

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-rating-kpis>
        <x-admin.kpi :label="__('ratings.admin.kpi_order')" :note="trans_choice('ratings.admin.n_ratings', $summary['count'], ['n' => $summary['count']])" :value="$stars($summary['average'])" icon="star" tone="brass" />
        <x-admin.kpi :label="__('ratings.admin.kpi_driver')" :note="trans_choice('ratings.admin.n_ratings', $summary['driver_count'], ['n' => $summary['driver_count']])" :value="$stars($summary['driver_average'])" icon="truck" />
        <x-admin.kpi :label="__('ratings.admin.kpi_low')" :note="__('ratings.admin.kpi_low_note', ['n' => $summary['threshold']])" :value="$summary['low_share'] === null ? '—' : $summary['low_share'].'%'" icon="alert" />
        <x-admin.kpi :label="__('ratings.admin.kpi_open')" :note="__('ratings.admin.kpi_open_note')" :value="$openCount" icon="phone" />
    </div>

    <x-admin.tabs :tabs="$tabs" :current="$tab" />

    <div class="card">
        <x-admin.toolbar>
            <x-admin.search :placeholder="__('ratings.admin.search')" />
            <select wire:model.live="period" class="input sm:w-40" aria-label="{{ __('ratings.admin.period') }}">
                @foreach (\App\Livewire\Admin\Ratings\RatingIndex::PERIODS as $p)<option value="{{ $p }}">{{ __('ratings.admin.last_days', ['n' => $p]) }}</option>@endforeach
            </select>
            @if ($branches->count() > 1)
                <select wire:model.live="branch" class="input sm:w-48" aria-label="{{ __('admin.branch') }}">
                    <option value="">{{ __('admin.all_my_branches') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->localized('name') }}</option>@endforeach
                </select>
            @endif
            @if ($drivers->isNotEmpty())
                <select wire:model.live="driver" class="input sm:w-48" aria-label="{{ __('ratings.admin.driver') }}">
                    <option value="">{{ __('ratings.admin.all_drivers') }}</option>
                    @foreach ($drivers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                </select>
            @endif
            <select wire:model.live="stars" class="input sm:w-40" aria-label="{{ __('ratings.admin.stars') }}">
                <option value="">{{ __('ratings.admin.all_stars') }}</option>
                <option value="low">{{ __('ratings.admin.low_only') }}</option>
                @foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ trans_choice('ratings.admin.n_stars', $n, ['n' => $n]) }}</option>@endforeach
            </select>
        </x-admin.toolbar>

        @if ($tab === 'all')
            <div class="grid gap-6 border-b border-sand-100 p-4 sm:p-6 lg:grid-cols-3 dark:border-ink-800">
                <section aria-labelledby="r-spread">
                    <h2 id="r-spread" class="mb-3 text-sm font-semibold">{{ __('ratings.admin.spread') }}</h2>
                    <ul class="space-y-1.5" data-rating-spread>
                        @foreach ($summary['distribution'] as $s => $n)
                            <li class="flex items-center gap-2 text-xs">
                                <span class="w-8 tabular-nums" dir="ltr">{{ $s }}★</span>
                                <span class="h-2 flex-1 overflow-hidden rounded-full bg-sand-100 dark:bg-ink-800"><span class="block h-full rounded-full {{ $s <= $summary['threshold'] ? 'bg-ruby-soft' : 'bg-brass-500' }}" style="width: {{ round(100 * $n / $maxSpread) }}%"></span></span>
                                <span class="w-10 text-end tabular-nums">{{ $n }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
                <section aria-labelledby="r-tags">
                    <h2 id="r-tags" class="mb-3 text-sm font-semibold">{{ __('ratings.admin.top_tags') }}</h2>
                    <div class="flex flex-wrap gap-1.5">
                        @forelse ($summary['tags'] as $tag => $n)
                            <span class="badge-neutral">{{ __('ratings.tags.'.$tag) }} · {{ $n }}</span>
                        @empty
                            <p class="text-xs text-ink-500">{{ __('ratings.admin.no_tags') }}</p>
                        @endforelse
                    </div>
                    @if ($summary['driver_tags'] !== [])
                        <h3 class="mb-2 mt-4 text-xs font-semibold text-ink-500">{{ __('ratings.admin.driver_tags') }}</h3>
                        <div class="flex flex-wrap gap-1.5">@foreach ($summary['driver_tags'] as $tag => $n)<span class="badge-neutral">{{ __('ratings.driver_tags.'.$tag) }} · {{ $n }}</span>@endforeach</div>
                    @endif
                </section>
                <section aria-labelledby="r-branches">
                    <h2 id="r-branches" class="mb-3 text-sm font-semibold">{{ __('ratings.admin.by_branch') }}</h2>
                    <ul class="divide-y divide-sand-100 text-sm dark:divide-ink-800" data-rating-branches>
                        @forelse ($branchRows as $b)
                            <li class="flex items-center justify-between gap-2 py-1.5">
                                <span class="truncate">{{ $branchNames[$b['branch_id']]?->localized('name') ?? '—' }}</span>
                                <span class="whitespace-nowrap text-xs text-ink-500"><b class="text-ink-900 dark:text-ivory" dir="ltr">{{ $stars($b['average']) }}★</b> · {{ trans_choice('ratings.admin.n_ratings', $b['n'], ['n' => $b['n']]) }}@if ($b['driver_average'] !== null) · {{ __('ratings.admin.drivers_avg', ['n' => $stars($b['driver_average'])]) }}@endif</span>
                            </li>
                        @empty
                            <li class="py-1.5 text-xs text-ink-500">{{ __('ratings.admin.no_ratings_yet') }}</li>
                        @endforelse
                    </ul>
                    @if ($driverRows !== [])
                        <h3 class="mb-2 mt-4 text-xs font-semibold text-ink-500">{{ __('ratings.admin.by_driver') }}</h3>
                        <ul class="divide-y divide-sand-100 text-sm dark:divide-ink-800" data-rating-drivers>
                            @foreach (array_slice($driverRows, 0, 8) as $d)
                                <li class="flex items-center justify-between gap-2 py-1.5"><span class="truncate">{{ $driverNames[$d['driver_id']] ?? '—' }}</span><span class="whitespace-nowrap text-xs text-ink-500"><b class="text-ink-900 dark:text-ivory" dir="ltr">{{ $stars($d['average']) }}★</b> · {{ trans_choice('ratings.admin.n_ratings', $d['n'], ['n' => $d['n']]) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        @endif

        @if ($rows->isEmpty())
            <x-admin.empty :title="$tab === 'follow_up' ? __('ratings.admin.no_follow_ups') : __('ratings.admin.empty')" :description="$tab === 'follow_up' ? __('ratings.admin.no_follow_ups_hint') : __('ratings.admin.empty_hint')" icon="star" />
        @else
            <ul class="divide-y divide-sand-100 dark:divide-ink-800" data-rating-list>
                @foreach ($rows as $r)
                    <li wire:key="rating-{{ $r->id }}" class="grid gap-3 p-4 sm:p-5 lg:grid-cols-[1fr_auto]">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <a href="{{ route('admin.orders.show', $r->order_id) }}" wire:navigate class="font-mono font-semibold hover:text-brass-600" dir="ltr">{{ $r->order?->number }}</a>
                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $r->rating <= $summary['threshold'] ? 'bg-ruby-soft/10 text-ruby-soft dark:text-red-300' : 'bg-brass-50 text-brass-600 dark:bg-brass-500/15 dark:text-brass-300' }}" aria-label="{{ trans_choice('ratings.admin.n_stars', $r->rating, ['n' => $r->rating]) }}" dir="ltr">{{ str_repeat('★', $r->rating) }}<span class="opacity-30">{{ str_repeat('★', 5 - $r->rating) }}</span></span>
                                @if ($r->driver_rating)<span class="text-xs text-ink-500">{{ __('ratings.admin.driver_n', ['name' => $r->driver?->name ?? '—', 'n' => $r->driver_rating]) }}</span>@endif
                                @if ($r->follow_up_status === OrderRating::OPEN)<span class="badge-danger">{{ __('ratings.admin.needs_attention') }}</span>@elseif ($r->follow_up_status === OrderRating::RESOLVED)<span class="badge-success">{{ __('ratings.admin.handled') }}</span>@endif
                                @if ($r->apology_sent_at)<span class="badge-neutral">{{ __('ratings.admin.apology_badge') }}</span>@endif
                            </div>
                            <p class="mt-1 text-xs text-ink-500">{{ $r->customer?->name ?? '—' }}@if ($r->customer?->phone) · <span dir="ltr">{{ $r->customer->phone }}</span>@endif · {{ $r->branch?->localized('name') }} · {{ __('ratings.admin.type_'.$r->fulfillment_type) }} · {{ BusinessTime::display($r->created_at, 'd M Y, H:i') }}</p>
                            @if ($r->tags || $r->driver_tags)
                                <div class="mt-2 flex flex-wrap gap-1">
                                    @foreach ($r->tags ?? [] as $t)<span class="badge-neutral text-[0.7rem]">{{ __('ratings.tags.'.$t) }}</span>@endforeach
                                    @foreach ($r->driver_tags ?? [] as $t)<span class="badge-neutral text-[0.7rem]"><x-icon name="truck" class="size-3" />{{ __('ratings.driver_tags.'.$t) }}</span>@endforeach
                                </div>
                            @endif
                            @if ($r->comment || $r->driver_comment)
                                <div class="mt-2 space-y-1 text-sm {{ $r->comment_hidden ? 'opacity-50' : '' }}">
                                    @if ($r->comment)<p class="whitespace-pre-line break-words">“{{ $r->comment }}”</p>@endif
                                    @if ($r->driver_comment)<p class="whitespace-pre-line break-words text-ink-600 dark:text-ink-300"><x-icon name="truck" class="inline size-3.5" /> “{{ $r->driver_comment }}”</p>@endif
                                    @if ($r->comment_hidden)<p class="text-xs text-ink-500">{{ __('ratings.admin.hidden_note') }}</p>@endif
                                </div>
                            @endif
                            @if ($r->follow_up_status === OrderRating::RESOLVED)
                                <p class="mt-2 rounded-xl bg-emerald-50 px-3 py-2 text-xs text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200">{{ __('ratings.admin.resolved_by', ['name' => $r->resolver?->name ?? '—', 'date' => BusinessTime::display($r->resolved_at, 'd M, H:i')]) }}: {{ $r->resolution_note }}</p>
                            @endif
                        </div>
                        @if ($canEdit)
                            <div class="flex flex-wrap items-start gap-1 lg:justify-end">
                                @if ($r->follow_up_status === OrderRating::OPEN)
                                    <button type="button" wire:click="askResolve('{{ $r->id }}')" class="btn-primary btn-sm min-h-11"><x-icon name="check" class="size-4" />{{ __('ratings.admin.contacted') }}</button>
                                @endif
                                @if ($r->needs_attention && ! $r->apology_sent_at)
                                    <button type="button" wire:click="apologize('{{ $r->id }}')" wire:loading.attr="disabled" wire:target="apologize('{{ $r->id }}')" class="btn-ghost btn-sm min-h-11"><x-icon name="send" class="size-4" />{{ __('ratings.admin.send_apology') }}</button>
                                @endif
                                @if ($r->comment || $r->driver_comment)
                                    <button type="button" wire:click="toggleComment('{{ $r->id }}')" class="btn-ghost btn-sm min-h-11"><x-icon name="{{ $r->comment_hidden ? 'eye' : 'ban' }}" class="size-4" />{{ $r->comment_hidden ? __('ratings.admin.show_comment') : __('ratings.admin.hide_comment') }}</button>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($rows->hasPages())<div class="border-t border-sand-100 p-4 dark:border-ink-800">{{ $rows->links('components.admin.pagination') }}</div>@endif
    </div>

    <x-admin.dialog wire:model="showResolve" variant="modal" :title="__('ratings.admin.resolve_title')" :description="__('ratings.admin.resolve_hint')" max-width="max-w-lg">
        <form wire:submit="resolve" class="space-y-4">
            <x-admin.field :label="__('ratings.admin.note')" for="rating-note" error="note" required>
                <textarea id="rating-note" wire:model="note" class="input min-h-28" maxlength="1000" placeholder="{{ __('ratings.admin.note_placeholder') }}"></textarea>
            </x-admin.field>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" class="btn-secondary" data-cancel @click="requestClose()">{{ __('admin.cancel') }}</button>
                <button class="btn-primary" wire:loading.attr="disabled" wire:target="resolve"><x-icon name="check" class="size-4" />{{ __('ratings.admin.mark_handled') }}</button>
            </div>
        </form>
    </x-admin.dialog>
</div>

@php
    $byId = $categories->keyBy('id');
    $depth = function ($c) use ($byId) { $d = 0; while ($c && $c->parent_id && $d < 6) { $c = $byId->get($c->parent_id); $d++; } return $d; };
    $ordered = collect();
    $walk = function ($parentId) use (&$walk, $categories, &$ordered) { foreach ($categories->where('parent_id', $parentId) as $c) { $ordered->push($c); $walk($c->id); } };
    $walk(null);
@endphp
<div>
    <x-admin.page-header :title="__('reminders.admin.title')" :eyebrow="__('nav.marketing')" :description="__('reminders.admin.subtitle')" />

    @unless ($enabled)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="status">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            <p class="flex-1">{{ __('reminders.admin.off_banner') }}</p>
            @if ($this->canGlobally('settings.edit'))<a href="{{ route('admin.settings.index', ['tab' => 'running_low']) }}" wire:navigate class="btn-secondary btn-sm shrink-0">{{ __('nav.settings') }}</a>@endif
        </div>
    @endunless

    <p class="mb-2 text-xs font-medium text-ink-500">{{ __('reminders.admin.last_30') }}</p>
    <section class="mb-6 grid gap-3 sm:grid-cols-3 sm:gap-4">
        <x-admin.kpi :label="__('reminders.admin.kpi_sent')" :value="number_format($stats['sent'])" icon="bell-ring" tone="brass" />
        <x-admin.kpi :label="__('reminders.admin.kpi_opened')" :value="number_format($stats['opened'])" icon="search" :hint="__('reminders.admin.rate', ['rate' => $stats['open_rate']])" />
        <x-admin.kpi :label="__('reminders.admin.kpi_reordered')" :value="number_format($stats['reordered'])" icon="cart" :hint="__('reminders.admin.rate', ['rate' => $stats['reorder_rate']])" />
    </section>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-1">
            <header class="border-b border-sand-100 px-5 py-4 dark:border-ink-800"><h2 class="font-medium">{{ __('reminders.admin.top_title') }}</h2></header>
            @forelse ($stats['top'] as $t)
                <div class="flex items-center justify-between gap-3 border-b border-sand-100 px-5 py-3 text-sm last:border-0 dark:border-ink-800">
                    <span class="truncate">{{ $t['name'] }}</span>
                    <span class="shrink-0 text-xs tabular-nums text-ink-500">{{ trans_choice('reminders.admin.times', $t['count'], ['count' => $t['count']]) }}</span>
                </div>
            @empty
                <p class="px-5 py-6 text-sm text-ink-500">{{ __('reminders.admin.top_empty') }}</p>
            @endforelse
        </section>

        <section class="card lg:col-span-2">
            <header class="border-b border-sand-100 px-5 py-4 dark:border-ink-800">
                <h2 class="font-medium">{{ __('reminders.admin.intervals_title') }}</h2>
                <p class="mt-1 text-sm text-ink-500">{{ __('reminders.admin.intervals_body') }}</p>
            </header>
            <div class="grid gap-0 md:grid-cols-2 md:divide-x md:divide-sand-100 rtl:md:divide-x-reverse dark:md:divide-ink-800">
                <div>
                    <h3 class="px-5 pt-4 text-xs font-semibold uppercase tracking-wide text-ink-500">{{ __('reminders.admin.categories_title') }}</h3>
                    <ul class="max-h-[28rem] overflow-y-auto p-2">
                        @foreach ($ordered as $c)
                            <li wire:key="rc-{{ $c->id }}" class="flex items-center justify-between gap-3 rounded-xl px-3 py-2 hover:bg-sand-50 dark:hover:bg-ink-800/50">
                                <span class="min-w-0 truncate text-sm" style="padding-inline-start: {{ $depth($c) * 0.9 }}rem">{{ $c->trans('name') ?? $c->slug }}</span>
                                <form wire:submit="saveCategory('{{ $c->id }}')" class="flex shrink-0 items-center gap-1.5">
                                    <label class="sr-only" for="cd-{{ $c->id }}">{{ __('reminders.admin.col_days') }}</label>
                                    <input id="cd-{{ $c->id }}" wire:model="categoryDays.{{ $c->id }}" type="text" inputmode="numeric" dir="ltr" placeholder="—" class="input h-10 w-20 text-center tabular-nums" @disabled(! $canEdit)>
                                    @if ($canEdit)<button class="btn-ghost btn-sm min-h-10 px-2" aria-label="{{ __('reminders.admin.save') }}"><x-icon name="check" class="size-4" /></button>@endif
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <h3 class="px-5 pt-4 text-xs font-semibold uppercase tracking-wide text-ink-500">{{ __('reminders.admin.products_title') }}</h3>
                    <div class="px-4 pt-3"><x-admin.search :placeholder="__('reminders.admin.product_search')" /></div>
                    <ul class="max-h-[26rem] overflow-y-auto p-2" wire:loading.class="opacity-60" wire:target="search">
                        @forelse ($products as $p)
                            @php $eff = $effective[$p->id] ?? null; @endphp
                            <li wire:key="rp-{{ $p->id }}" class="flex items-center justify-between gap-3 rounded-xl px-3 py-2 hover:bg-sand-50 dark:hover:bg-ink-800/50">
                                <div class="min-w-0">
                                    <p class="truncate text-sm">{{ $p->trans('name') }}</p>
                                    <p class="text-xs text-ink-500"><span class="font-mono" dir="ltr">{{ $p->sku }}</span> ·
                                        @if ($eff){{ __('reminders.admin.basis_'.$eff['basis']) }}: {{ __('reminders.admin.days', ['days' => $eff['days']]) }}@else{{ __('reminders.admin.basis_none') }}@endif</p>
                                </div>
                                <form wire:submit="saveProduct('{{ $p->id }}')" class="flex shrink-0 items-center gap-1.5">
                                    <label class="sr-only" for="pd-{{ $p->id }}">{{ __('reminders.admin.col_days') }}</label>
                                    <input id="pd-{{ $p->id }}" wire:model="productDays.{{ $p->id }}" type="text" inputmode="numeric" dir="ltr" placeholder="—" class="input h-10 w-20 text-center tabular-nums" @disabled(! $canEdit)>
                                    @if ($canEdit)<button class="btn-ghost btn-sm min-h-10 px-2" aria-label="{{ __('reminders.admin.save') }}"><x-icon name="check" class="size-4" /></button>@endif
                                </form>
                            </li>
                        @empty
                            <li class="px-3 py-6 text-sm text-ink-500">{{ __('reminders.admin.empty_products') }}</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </section>
    </div>
</div>

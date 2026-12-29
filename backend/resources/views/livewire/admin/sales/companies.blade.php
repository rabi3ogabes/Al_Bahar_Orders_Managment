@php
    $tabs = [
        'review' => ['clock', __('company_admin.tab_review'), $counts['review'] ?: null],
        'companies' => ['building', __('company_admin.tab_companies'), $counts['companies'] ?: null],
        'closed' => ['x', __('company_admin.tab_closed')],
    ];
    $locale = app()->getLocale();
@endphp
<div>
    <x-admin.page-header :title="__('nav.companies')" :eyebrow="__('nav.sales')" :description="__('company_admin.hint')" />

    @if (! $enabled)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-300/50 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="status">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" /><p>{{ __('company_admin.off_banner') }}</p>
        </div>
    @endif

    <x-admin.tabs :tabs="$tabs" :current="$tab" />

    <div class="card">
        <x-admin.toolbar>
            <x-admin.search :placeholder="__('company_admin.search')" />
            @if ($tab === 'companies')
                <select wire:model.live="filterStatus" class="input pe-10 rtl:[background-position:left_0.5rem_center] sm:max-w-xs" aria-label="{{ __('company_admin.status') }}">
                    @foreach (['' => 'filter_all', 'active' => 'filter_active', 'suspended' => 'filter_suspended', 'overdue' => 'filter_overdue'] as $v => $label)
                        <option value="{{ $v }}">{{ __('company_admin.'.$label) }}</option>
                    @endforeach
                </select>
            @endif
            <x-slot:meta>{{ trans_choice('company_admin.count', $rows->total(), ['count' => $rows->total()]) }}</x-slot:meta>
        </x-admin.toolbar>

        @if ($rows->isEmpty())
            <x-admin.empty :title="__('company_admin.empty_'.$tab)" :description="__('company_admin.empty_hint')" icon="building" />
        @elseif ($tab === 'companies')
            <ul class="divide-y divide-sand-100 dark:divide-ink-800">
                @foreach ($rows as $c)
                    @php $m = $money[$c->id]; @endphp
                    <li wire:key="co-{{ $c->id }}">
                        <a href="{{ route('admin.companies.show', $c) }}" wire:navigate class="flex flex-col gap-3 p-4 transition hover:bg-sand-50/70 sm:px-6 lg:flex-row lg:items-center dark:hover:bg-ink-800/40">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-ink-900 dark:text-ivory">{{ $c->name($locale) }}</span>
                                    <x-admin.status :value="$c->status" />
                                    @if ($m['overdue']->isPositive())<span class="badge-danger"><x-icon name="alert" class="size-3" />{{ __('company_admin.overdue') }}</span>@endif
                                </div>
                                <p class="mt-1 text-xs text-ink-500">
                                    <span dir="ltr" class="font-mono">{{ $c->cr_number }}</span> · {{ trans_choice('company_admin.members_n', $c->members_count, ['count' => $c->members_count]) }}
                                    · {{ __('company_admin.terms_days', ['days' => $c->payment_terms_days]) }}
                                    @if ((float) $c->discount_percent > 0) · {{ rtrim(rtrim((string) $c->discount_percent, '0'), '.') }}%@endif
                                </p>
                            </div>
                            <dl class="grid grid-cols-3 gap-4 text-sm lg:w-[26rem]">
                                <div><dt class="text-xs text-ink-500">{{ __('company_admin.owes') }}</dt><dd class="font-semibold"><x-admin.money :value="$m['balance']->max(\App\Support\Money::zero())->toDecimal()" /></dd></div>
                                <div><dt class="text-xs text-ink-500">{{ __('company_admin.overdue') }}</dt><dd @class(['font-semibold', 'text-ruby-soft' => $m['overdue']->isPositive()])><x-admin.money :value="$m['overdue']->toDecimal()" /></dd></div>
                                <div><dt class="text-xs text-ink-500">{{ __('company_admin.credit_limit') }}</dt><dd><x-admin.money :value="$c->credit_limit" /></dd></div>
                            </dl>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <ul class="divide-y divide-sand-100 dark:divide-ink-800">
                @foreach ($rows as $a)
                    <li wire:key="ap-{{ $a->id }}">
                        <a href="{{ route('admin.companies.application', $a) }}" wire:navigate class="flex flex-col gap-2 p-4 transition hover:bg-sand-50/70 sm:px-6 lg:flex-row lg:items-center dark:hover:bg-ink-800/40">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-ink-900 dark:text-ivory">{{ $locale === 'ar' && $a->name_ar ? $a->name_ar : $a->name_en }}</span>
                                    <x-admin.status :value="$a->status" />
                                    @if ($a->hasDocument())<span class="badge-neutral"><x-icon name="file-text" class="size-3" />{{ __('company_admin.document') }}</span>@endif
                                </div>
                                <p class="mt-1 text-xs text-ink-500">
                                    <span dir="ltr" class="font-mono">{{ $a->cr_number }}</span> · {{ $a->contact_name }} · <span dir="ltr">{{ $a->contact_phone }}</span>
                                    · {{ __('companies.spend.'.$a->monthly_spend) }}
                                </p>
                            </div>
                            <span class="text-xs text-ink-500">{{ __('company_admin.submitted', ['at' => \App\Support\BusinessTime::display($a->submitted_at)]) }}</span>
                            <x-icon name="chevron-right" class="hidden size-4 text-ink-400 rtl-flip lg:block" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($rows->hasPages())<div class="border-t border-sand-100 p-4 dark:border-ink-800">{{ $rows->links('components.admin.pagination') }}</div>@endif
    </div>
</div>

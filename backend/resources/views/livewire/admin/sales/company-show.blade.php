@php
    $locale = app()->getLocale();
    $tabs = [
        'overview' => ['building', __('company_admin.tab_overview')],
        'prices' => ['tag', __('company_admin.tab_prices')],
        'members' => ['users', __('company_admin.tab_members')],
        'account' => ['receipt', __('company_admin.tab_account')],
    ];
    $pct = fn ($v) => rtrim(rtrim((string) $v, '0'), '.').'%';
@endphp
<div class="mx-auto max-w-6xl">
    <a href="{{ route('admin.companies.index', ['tab' => 'companies']) }}" wire:navigate class="mb-4 inline-flex min-h-11 items-center gap-1.5 text-sm text-ink-500 hover:text-brass-600"><x-icon name="chevron-left" class="size-4 rtl-flip" />{{ __('company_admin.back') }}</a>

    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <p class="eyebrow mb-2">{{ __('company_admin.company') }} · <span dir="ltr" class="font-mono">{{ $c->cr_number }}</span></p>
            <h1 class="font-display text-3xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ $c->name($locale) }}</h1>
            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink-500">
                <x-admin.status :value="$c->status" />
                <span>{{ $c->contact_name }} · <span dir="ltr">{{ $c->contact_phone }}</span></span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canCredit)
                <button type="button" wire:click="open('adjustment')" class="btn-secondary min-h-11"><x-icon name="sliders" class="size-4" />{{ __('company_admin.record_adjustment') }}</button>
                <button type="button" wire:click="open('payment')" class="btn-primary min-h-11"><x-icon name="cash" class="size-4" />{{ __('company_admin.record_payment') }}</button>
            @endif
        </div>
    </div>

    @if (! $enabled)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-300/50 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="status"><x-icon name="info" class="mt-0.5 size-4 shrink-0" /><p>{{ __('company_admin.off_banner') }}</p></div>
    @elseif ($c->on_account_enabled && ! $payOnAccount)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-sand-200 bg-sand-50 p-4 text-sm text-ink-700 dark:border-ink-700 dark:bg-ink-900 dark:text-sand-200" role="status"><x-icon name="info" class="mt-0.5 size-4 shrink-0" /><p>{{ __('company_admin.on_account_off') }}</p></div>
    @endif

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-4"><p class="text-xs text-ink-500">{{ __('company_admin.owes') }}</p><p class="mt-1 text-xl font-semibold"><x-admin.money :value="$balance->toDecimal()" /></p></div>
        <div @class(['card p-4', 'border-ruby-soft/40' => $overdue->isPositive()])><p class="text-xs text-ink-500">{{ __('company_admin.overdue') }}</p><p @class(['mt-1 text-xl font-semibold', 'text-ruby-soft' => $overdue->isPositive()])><x-admin.money :value="$overdue->toDecimal()" /></p>@if ($oldestDue)<p class="mt-0.5 text-xs text-ink-500">{{ __('company_admin.oldest_due') }}: {{ \App\Support\BusinessTime::display($oldestDue, 'd M Y') }}</p>@endif</div>
        <div class="card p-4"><p class="text-xs text-ink-500">{{ __('company_admin.credit_limit') }}</p><p class="mt-1 text-xl font-semibold"><x-admin.money :value="$c->credit_limit" /></p></div>
        <div class="card p-4"><p class="text-xs text-ink-500">{{ __('company_admin.available') }}</p><p class="mt-1 text-xl font-semibold"><x-admin.money :value="$available->toDecimal()" /></p></div>
    </div>

    <x-admin.tabs :tabs="$tabs" :current="$tab" />

    @if ($tab === 'overview')
        <div class="grid gap-6 lg:grid-cols-3 [&>*]:min-w-0">
            <section class="card p-5 sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-display text-xl font-semibold">{{ __('company_admin.terms_title') }}</h2>
                    @if ($canManage)<button type="button" wire:click="open('terms')" class="btn-ghost btn-sm min-h-11"><x-icon name="edit" class="size-4" />{{ __('company_admin.edit_terms') }}</button>@endif
                </div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ __('company_admin.discount') }}</dt><dd class="tabular-nums" dir="ltr">{{ $pct($c->discount_percent) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ __('company_admin.terms') }}</dt><dd>{{ __('company_admin.terms_days', ['days' => $c->payment_terms_days]) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ __('company_admin.on_account') }}</dt><dd>{{ $c->on_account_enabled ? __('company_admin.on_account_on') : __('company_admin.on_account_off_short') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ __('company_admin.email') }}</dt><dd class="break-all" dir="ltr">{{ $c->contact_email }}</dd></div>
                    @if ($c->application_id)<div class="pt-2"><a href="{{ route('admin.companies.application', $c->application_id) }}" wire:navigate class="text-sm text-brass-700 hover:underline dark:text-brass-300">{{ __('company_admin.application') }}</a></div>@endif
                </dl>
            </section>
            <section class="card overflow-hidden lg:col-span-2">
                <div class="p-5 sm:p-6"><h2 class="font-display text-xl font-semibold">{{ __('company_admin.open_orders') }}</h2></div>
                @if ($openOrders->isEmpty())
                    <p class="border-t border-sand-100 px-6 py-8 text-center text-sm text-ink-500 dark:border-ink-800">{{ __('company_admin.open_orders_empty') }}</p>
                @else
                    <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                        @foreach ($openOrders as $o)
                            <li class="flex flex-wrap items-center gap-3 px-5 py-3.5 sm:px-6" wire:key="oo-{{ $o['order']->id }}">
                                <a href="{{ route('admin.orders.show', $o['order']) }}" wire:navigate class="font-mono text-sm hover:text-brass-600" dir="ltr">{{ $o['order']->number }}</a>
                                @if ($o['order']->po_number)<span class="badge-neutral" dir="ltr">PO {{ $o['order']->po_number }}</span>@endif
                                <span @class(['text-xs', 'text-ruby-soft font-medium' => $o['overdue'], 'text-ink-500' => ! $o['overdue']])>{{ __('company_admin.due', ['date' => \App\Support\BusinessTime::display($o['due'], 'd M Y')]) }}</span>
                                <x-admin.money :value="$o['left']->toDecimal()" class="ms-auto font-semibold" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @elseif ($tab === 'prices')
        <div class="grid gap-6 lg:grid-cols-2 [&>*]:min-w-0">
            <section class="card overflow-hidden">
                <div class="flex items-start justify-between gap-3 p-5 sm:p-6">
                    <div><h2 class="font-display text-xl font-semibold">{{ __('company_admin.rules') }}</h2><p class="mt-1 text-sm text-ink-500">{{ __('company_admin.rules_hint') }}</p></div>
                    @if ($canManage)<button type="button" wire:click="open('rule')" class="btn-secondary btn-sm min-h-11 shrink-0"><x-icon name="plus" class="size-4" />{{ __('company_admin.add_rule') }}</button>@endif
                </div>
                @if ($rules->isEmpty())
                    <p class="border-t border-sand-100 px-6 py-8 text-center text-sm text-ink-500 dark:border-ink-800">{{ __('company_admin.rules_empty') }}</p>
                @else
                    <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                        @foreach ($rules as $r)
                            <li class="flex items-center gap-3 px-5 py-3 sm:px-6" wire:key="ru-{{ $r->id }}">
                                <span class="min-w-0 flex-1 truncate">{{ $r->category?->trans('name', $locale) }}</span>
                                <span class="tabular-nums font-semibold" dir="ltr">{{ $pct($r->percent) }}</span>
                                @if ($canManage)
                                    <button type="button" wire:click="editRule('{{ $r->category_id }}')" class="btn-ghost btn-sm min-h-11" aria-label="{{ __('company_admin.edit_terms') }}"><x-icon name="edit" class="size-4" /></button>
                                    <button type="button" wire:click="removeRule('{{ $r->category_id }}')" wire:confirm="{{ __('company_admin.remove') }}?" class="btn-ghost btn-sm min-h-11 text-ruby-soft" aria-label="{{ __('company_admin.remove') }}"><x-icon name="trash" class="size-4" /></button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="card overflow-hidden">
                <div class="flex items-start justify-between gap-3 p-5 sm:p-6">
                    <div><h2 class="font-display text-xl font-semibold">{{ __('company_admin.fixed') }}</h2><p class="mt-1 text-sm text-ink-500">{{ __('company_admin.fixed_hint') }}</p></div>
                    @if ($canManage)<button type="button" wire:click="open('fixed')" class="btn-secondary btn-sm min-h-11 shrink-0"><x-icon name="plus" class="size-4" />{{ __('company_admin.add_fixed') }}</button>@endif
                </div>
                @if ($fixed->isEmpty())
                    <p class="border-t border-sand-100 px-6 py-8 text-center text-sm text-ink-500 dark:border-ink-800">{{ __('company_admin.fixed_empty') }}</p>
                @else
                    <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                        @foreach ($fixed as $f)
                            <li class="flex items-center gap-3 px-5 py-3 sm:px-6" wire:key="fx-{{ $f->id }}">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate">{{ $f->product?->trans('name', $locale) }}</p>
                                    <p class="text-xs text-ink-500">{{ $f->variant ? $f->variant->displayName($locale) : __('company_admin.all_variants') }} · {{ __('company_admin.normal_price', ['price' => \App\Support\Money::of((string) ($f->variant?->price ?? $f->product?->price ?? '0'))->format()]) }}</p>
                                </div>
                                <x-admin.money :value="$f->price" class="font-semibold" />
                                @if ($canManage)<button type="button" wire:click="removeFixed('{{ $f->id }}')" wire:confirm="{{ __('company_admin.remove') }}?" class="btn-ghost btn-sm min-h-11 text-ruby-soft" aria-label="{{ __('company_admin.remove') }}"><x-icon name="trash" class="size-4" /></button>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @elseif ($tab === 'members')
        <section class="card overflow-hidden">
            <div class="p-5 sm:p-6"><h2 class="font-display text-xl font-semibold">{{ __('company_admin.members') }}</h2></div>
            <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                @foreach ($members as $m)
                    <li class="flex flex-wrap items-center gap-3 px-5 py-3.5 sm:px-6" wire:key="mb-{{ $m->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $m->user?->name }} @if ($m->is_owner)<span class="badge-success ms-1">{{ __('company_admin.owner') }}</span>@endif</p>
                            <p class="text-xs text-ink-500"><span dir="ltr">{{ $m->user?->phone }}</span> · {{ __('companies.role.'.$m->role) }} · {{ __('company_admin.joined', ['at' => \App\Support\BusinessTime::display($m->created_at, 'd M Y')]) }}</p>
                        </div>
                        @if ($canManage && ! $m->is_owner)
                            <button type="button" wire:click="removeMember('{{ $m->id }}')" wire:confirm="{{ __('company_admin.confirm_remove_member') }}" class="btn-ghost btn-sm min-h-11 text-ruby-soft">{{ __('company_admin.remove_member') }}</button>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($invitations->isNotEmpty())
                <div class="border-t border-sand-100 p-5 sm:px-6 dark:border-ink-800"><h3 class="text-sm font-semibold">{{ __('company_admin.invitations') }}</h3></div>
                <ul class="divide-y divide-sand-100 dark:divide-ink-800">
                    @foreach ($invitations as $i)
                        <li class="flex items-center gap-3 px-5 py-3 text-sm sm:px-6" wire:key="iv-{{ $i->id }}">
                            <span dir="ltr" class="font-mono">{{ \App\Support\Phone::mask($i->phone) }}</span>
                            <span class="text-ink-500">{{ __('companies.role.'.$i->role) }} · {{ __('company_admin.invited', ['at' => \App\Support\BusinessTime::display($i->created_at, 'd M Y')]) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @else
        <section class="card overflow-hidden">
            <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
                <div><h2 class="font-display text-xl font-semibold">{{ __('company_admin.statement') }}</h2></div>
                <div class="flex flex-wrap items-end gap-2">
                    <label class="text-xs text-ink-500">{{ __('company_admin.month') }}<input type="month" wire:model.live="month" class="input mt-1 min-h-11" dir="ltr" max="{{ \App\Support\BusinessTime::now()->format('Y-m') }}"></label>
                    <a href="{{ route('admin.companies.statement', ['company' => $c, 'month' => $month, 'lang' => $locale]) }}" class="btn-secondary min-h-11"><x-icon name="download" class="size-4" />{{ __('company_admin.download_pdf') }}</a>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-4 border-t border-sand-100 p-5 text-sm sm:grid-cols-4 sm:px-6 dark:border-ink-800">
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.opening') }}</dt><dd class="font-semibold"><x-admin.money :value="$statement['opening']->toDecimal()" /></dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.debits') }}</dt><dd class="font-semibold"><x-admin.money :value="$statement['debits']->toDecimal()" /></dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.credits') }}</dt><dd class="font-semibold"><x-admin.money :value="$statement['credits']->toDecimal()" /></dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.closing') }}</dt><dd class="font-semibold"><x-admin.money :value="$statement['closing']->toDecimal()" /></dd></div>
            </dl>
            @if (empty($statement['lines']))
                <p class="border-t border-sand-100 px-6 py-8 text-center text-sm text-ink-500 dark:border-ink-800">{{ __('company_admin.statement_empty') }}</p>
            @else
                <div class="overflow-x-auto border-t border-sand-100 dark:border-ink-800">
                    <table class="w-full min-w-[40rem] text-sm">
                        <thead class="bg-sand-50/60 text-xs text-ink-500 dark:bg-ink-900/60"><tr>
                            <th class="px-5 py-2.5 text-start font-medium sm:px-6">{{ __('company_admin.field.date') }}</th>
                            <th class="px-3 py-2.5 text-start font-medium">{{ __('company_admin.details') }}</th>
                            <th class="px-3 py-2.5 text-end font-medium">{{ __('company_admin.debits') }}</th>
                            <th class="px-3 py-2.5 text-end font-medium">{{ __('company_admin.credits') }}</th>
                            <th class="px-5 py-2.5 text-end font-medium sm:px-6">{{ __('company_admin.running') }}</th>
                        </tr></thead>
                        <tbody class="divide-y divide-sand-100 dark:divide-ink-800">
                            @foreach ($statement['lines'] as $i => $l)
                                <tr wire:key="ln-{{ $i }}">
                                    <td class="whitespace-nowrap px-5 py-2.5 tabular-nums sm:px-6" dir="ltr">{{ \Carbon\CarbonImmutable::parse($l['date'])->format('d/m/Y') }}</td>
                                    <td class="px-3 py-2.5">
                                        {{ __('companies.ledger.'.$l['type']) }}@if ($l['reference']) · <span dir="ltr" class="font-mono text-xs">{{ $l['reference'] }}</span>@endif
                                        @if ($l['method'])<span class="text-xs text-ink-500"> · {{ __('companies.method.'.$l['method']) }}</span>@endif
                                        @if ($l['note'])<span class="block text-xs text-ink-500">{{ $l['note'] }}</span>@endif
                                    </td>
                                    <td class="px-3 py-2.5 text-end">@if ($l['direction'] === 'debit')<x-admin.money :value="$l['amount']->toDecimal()" />@endif</td>
                                    <td class="px-3 py-2.5 text-end">@if ($l['direction'] === 'credit')<x-admin.money :value="$l['amount']->toDecimal()" />@endif</td>
                                    <td class="px-5 py-2.5 text-end font-medium sm:px-6"><x-admin.money :value="$l['balance']->toDecimal()" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    <x-admin.dialog wire:model="showDialog" :variant="in_array($dialog, ['payment', 'adjustment', 'fixed', 'terms'], true) ? 'drawer' : 'modal'"
        :title="match ($dialog) { 'terms' => __('company_admin.terms_title'), 'rule' => __('company_admin.add_rule'), 'fixed' => __('company_admin.add_fixed'), 'payment' => __('company_admin.payment_title'), 'adjustment' => __('company_admin.adjustment_title'), default => '' }"
        :description="match ($dialog) { 'terms' => __('company_admin.terms_hint'), 'rule' => __('company_admin.rules_hint'), 'fixed' => __('company_admin.fixed_hint'), 'payment' => __('company_admin.payment_hint'), 'adjustment' => __('company_admin.adjustment_hint'), default => null }">
        <form wire:submit="confirm" class="space-y-5">
            @if ($dialog === 'terms')
                <x-admin.field :label="__('company_admin.discount')" for="discountPercent" required>
                    <div class="relative sm:max-w-xs" dir="ltr"><input id="discountPercent" wire:model="discountPercent" class="input pe-12 tabular-nums" inputmode="decimal" dir="ltr"><span class="pointer-events-none absolute top-1/2 end-3.5 -translate-y-1/2 text-xs text-ink-400">%</span></div>
                </x-admin.field>
                <x-admin.field :label="__('company_admin.credit_limit')" for="creditLimit" required>
                    <div class="relative sm:max-w-xs" dir="ltr"><span class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-xs text-ink-400">QAR</span><input id="creditLimit" wire:model="creditLimit" class="input ps-12 tabular-nums" inputmode="decimal" dir="ltr"></div>
                </x-admin.field>
                <x-admin.field :label="__('company_admin.terms')" for="termsDays" required>
                    <select id="termsDays" wire:model="termsDays" class="input pe-10 rtl:[background-position:left_0.5rem_center] sm:max-w-xs">@foreach (\App\Domain\Companies\Models\Company::TERMS as $d)<option value="{{ $d }}">{{ __('company_admin.terms_days', ['days' => $d]) }}</option>@endforeach</select>
                </x-admin.field>
                <x-admin.field :label="__('company_admin.status')" for="status" required>
                    <select id="status" wire:model="status" class="input pe-10 rtl:[background-position:left_0.5rem_center] sm:max-w-xs">@foreach (\App\Domain\Companies\Models\Company::STATUSES as $s)<option value="{{ $s }}">{{ __('status.'.$s) }}</option>@endforeach</select>
                </x-admin.field>
                <label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" wire:model="onAccount" class="checkbox">{{ __('company_admin.on_account_allow') }}</label>
            @elseif ($dialog === 'rule')
                <x-admin.field :label="__('company_admin.category')" for="ruleCategory" required>
                    <select id="ruleCategory" wire:model="ruleCategory" class="input pe-10 rtl:[background-position:left_0.5rem_center]">
                        <option value="">—</option>
                        @foreach ($categories ?? [] as $cat)<option value="{{ $cat->id }}">{{ str_repeat('— ', (int) $cat->depth) }}{{ $cat->trans('name', $locale) }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('company_admin.percent')" for="rulePercent" required>
                    <div class="relative sm:max-w-xs" dir="ltr"><input id="rulePercent" wire:model="rulePercent" class="input pe-12 tabular-nums" inputmode="decimal" dir="ltr"><span class="pointer-events-none absolute top-1/2 end-3.5 -translate-y-1/2 text-xs text-ink-400">%</span></div>
                </x-admin.field>
            @elseif ($dialog === 'fixed')
                @if (! ($picked ?? null))
                    <x-admin.field :label="__('company_admin.product')" for="productSearch" required>
                        <input id="productSearch" type="search" wire:model.live.debounce.350ms="productSearch" class="input" placeholder="{{ __('company_admin.product_search') }}" autocomplete="off">
                    </x-admin.field>
                    @error('fixedProduct')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    @if (($found ?? collect())->isNotEmpty())
                        <ul class="divide-y divide-sand-100 rounded-xl border border-sand-200 dark:divide-ink-800 dark:border-ink-700">
                            @foreach ($found as $p)
                                <li><button type="button" wire:click="pickProduct('{{ $p->id }}')" class="flex min-h-11 w-full items-center gap-3 px-3 py-2 text-start text-sm hover:bg-sand-50 dark:hover:bg-ink-800"><span class="min-w-0 flex-1 truncate">{{ $p->trans('name', $locale) }}</span><span class="font-mono text-xs text-ink-500" dir="ltr">{{ $p->sku }}</span></button></li>
                            @endforeach
                        </ul>
                    @endif
                @else
                    <div class="rounded-xl border border-sand-200 p-3 text-sm dark:border-ink-700">
                        <p class="font-medium">{{ $picked->trans('name', $locale) }}</p>
                        <p class="text-xs text-ink-500">{{ __('company_admin.normal_price', ['price' => \App\Support\Money::of((string) $picked->price)->format()]) }}@if ($picked->cost_price !== null) · {{ __('company_admin.cost_price', ['price' => \App\Support\Money::ofMinor(\App\Domain\Companies\Services\CompanyPricing::ceilMinor((string) $picked->cost_price))->format()]) }}@endif</p>
                        <button type="button" wire:click="$set('fixedProduct', '')" class="mt-1 text-xs text-brass-700 hover:underline dark:text-brass-300">{{ __('company_admin.change_product') }}</button>
                    </div>
                    @if ($picked->variants->count() > 1)
                        <x-admin.field :label="__('company_admin.variant')" for="fixedVariant">
                            <select id="fixedVariant" wire:model="fixedVariant" class="input pe-10 rtl:[background-position:left_0.5rem_center]">
                                <option value="">{{ __('company_admin.all_variants') }}</option>
                                @foreach ($picked->variants as $v)<option value="{{ $v->id }}">{{ $v->displayName($locale) }}</option>@endforeach
                            </select>
                        </x-admin.field>
                    @endif
                    <x-admin.field :label="__('company_admin.price')" for="fixedPrice" required>
                        <div class="relative sm:max-w-xs" dir="ltr"><span class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-xs text-ink-400">QAR</span><input id="fixedPrice" wire:model="fixedPrice" class="input ps-12 tabular-nums" inputmode="decimal" dir="ltr"></div>
                    </x-admin.field>
                @endif
            @elseif ($dialog === 'payment' || $dialog === 'adjustment')
                <x-admin.field :label="__('company_admin.field.amount')" for="amount" required>
                    <div class="relative sm:max-w-xs" dir="ltr"><span class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-xs text-ink-400">QAR</span><input id="amount" wire:model="amount" class="input ps-12 tabular-nums" inputmode="decimal" dir="ltr"></div>
                </x-admin.field>
                @if ($dialog === 'payment')
                    <x-admin.field :label="__('company_admin.field.method')" for="method" required>
                        <select id="method" wire:model="method" class="input pe-10 rtl:[background-position:left_0.5rem_center] sm:max-w-xs">@foreach (\App\Domain\Companies\Models\CompanyLedgerEntry::METHODS as $m)<option value="{{ $m }}">{{ __('companies.method.'.$m) }}</option>@endforeach</select>
                    </x-admin.field>
                    <x-admin.field :label="__('company_admin.field.reference')" for="reference" required><input id="reference" wire:model="reference" class="input font-mono sm:max-w-md" dir="ltr" autocomplete="off" maxlength="80"></x-admin.field>
                @else
                    <x-admin.field :label="__('company_admin.field.direction')" for="direction" required>
                        <select id="direction" wire:model="direction" class="input pe-10 rtl:[background-position:left_0.5rem_center]"><option value="credit">{{ __('company_admin.direction_credit') }}</option><option value="debit">{{ __('company_admin.direction_debit') }}</option></select>
                    </x-admin.field>
                @endif
                <x-admin.field :label="__('company_admin.field.date')" for="date" required><input id="date" type="date" wire:model="date" class="input sm:max-w-xs" dir="ltr" max="{{ \App\Support\BusinessTime::now()->toDateString() }}"></x-admin.field>
                <x-admin.field :label="__('company_admin.field.note')" for="note" :required="$dialog === 'adjustment'"><textarea id="note" wire:model="note" rows="3" class="input" maxlength="500"></textarea></x-admin.field>
            @endif
            <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="confirm">{{ __('admin.save') }}</button>
            </div>
        </form>
    </x-admin.dialog>
</div>

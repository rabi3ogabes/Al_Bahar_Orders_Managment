<div>
    <x-admin.page-header :title="__('wallet.admin.title')" :eyebrow="__('nav.finance')" :description="__('wallet.admin.hint')" />

    @unless ($enabled)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-brass-200 bg-brass-50 p-4 text-sm text-ink-700 dark:border-brass-500/30 dark:bg-brass-500/10 dark:text-sand-100" role="status">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0 text-brass-600" />
            <span>{{ __('wallet.admin.off') }}</span>
        </div>
    @endunless

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4 [&>*]:min-w-0">
        <x-admin.stat :label="__('wallet.admin.liability')" :value="$liability->format()" icon="wallet" tone="brass" :hint="__('wallet.admin.liability_hint')" />
        <x-admin.stat :label="__('wallet.admin.holders')" :value="number_format($holders)" icon="users" />
        <x-admin.stat :label="__('wallet.admin.credited')" :value="$credited->format()" icon="plus" />
        <x-admin.stat :label="__('wallet.admin.debited')" :value="$debited->format()" icon="minus" />
    </div>

    <p @class(['mb-6 flex items-center gap-2 text-xs', 'text-emerald-soft' => $drift === 0, 'text-ruby-soft' => $drift > 0]) data-testid="wallet-check">
        <x-icon :name="$drift === 0 ? 'check' : 'alert'" class="size-3.5" />{{ $drift === 0 ? __('wallet.admin.consistent') : __('wallet.admin.inconsistent', ['n' => $drift]) }}
    </p>

    <div class="mb-6 grid gap-6 lg:grid-cols-3 [&>*]:min-w-0">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="flex flex-wrap items-end justify-between gap-3 p-5 sm:p-6">
                <h2 class="font-display text-xl font-semibold">{{ __('wallet.admin.by_source') }}</h2>
                <div class="flex flex-wrap items-end gap-2">
                    <label class="text-xs text-ink-500">{{ __('wallet.admin.from') }}<input type="date" wire:model.live="from" value="{{ $fromValue }}" class="input mt-1 w-auto" dir="ltr"></label>
                    <label class="text-xs text-ink-500">{{ __('wallet.admin.to') }}<input type="date" wire:model.live="to" value="{{ $toValue }}" class="input mt-1 w-auto" dir="ltr"></label>
                </div>
            </div>
            @if ($bySource->isEmpty())
                <x-admin.empty :title="__('wallet.admin.none')" :description="__('wallet.admin.none_hint')" icon="wallet" class="border-t border-sand-100 dark:border-ink-800" />
            @else
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>{{ __('wallet.admin.col_source') }}</th><th class="!text-end">{{ __('wallet.admin.col_credits') }}</th><th class="!text-end">{{ __('wallet.admin.col_debits') }}</th><th class="!text-end">{{ __('wallet.admin.col_count') }}</th></tr></thead>
                    <tbody>@foreach ($bySource as $row)
                        <tr wire:key="src-{{ $row->source }}">
                            <td class="font-medium">{{ __('wallet.source.'.$row->source) }}</td>
                            <td class="text-end"><x-admin.money :value="$row->credits" /></td>
                            <td class="text-end"><x-admin.money :value="$row->debits" /></td>
                            <td class="text-end tabular-nums">{{ number_format($row->n) }}</td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </div>

        <div class="card overflow-hidden">
            <div class="p-5 sm:p-6">
                <h2 class="font-display text-xl font-semibold">{{ __('wallet.admin.pending') }}</h2>
                <p class="mt-1 text-xs text-ink-500">{{ $threshold->isPositive() ? __('wallet.admin.adjust_hint', ['amount' => $threshold->format()]) : __('wallet.admin.adjust_hint_all') }}</p>
            </div>
            @if ($pending->isEmpty())
                <p class="border-t border-sand-100 px-5 py-6 text-sm text-ink-500 dark:border-ink-800 sm:px-6">{{ __('wallet.admin.pending_none') }}</p>
            @else
                <ul class="divide-y divide-sand-100 border-t border-sand-100 dark:divide-ink-800 dark:border-ink-800">
                    @foreach ($pending as $a)
                        <li class="space-y-2 px-5 py-4 sm:px-6" wire:key="wa-{{ $a->id }}">
                            <div class="flex items-center justify-between gap-3">
                                <a href="{{ route('admin.customers.show', $a->user_id) }}?tab=wallet" wire:navigate class="min-w-0 truncate font-medium hover:text-brass-600">{{ $a->user?->name }}</a>
                                <span @class(['shrink-0 font-medium tabular-nums', 'text-emerald-soft' => $a->direction === 'credit', 'text-ruby-soft' => $a->direction === 'debit']) dir="ltr">{{ $a->direction === 'credit' ? '+' : '−' }}{{ \App\Support\Money::of($a->amount)->format() }}</span>
                            </div>
                            <p class="text-sm text-ink-600 dark:text-sand-200">{{ $a->reason }}</p>
                            <p class="text-xs text-ink-500">{{ __('wallet.admin.requested_by', ['name' => $a->requester?->name ?? '—']) }} · {{ \App\Support\BusinessTime::display($a->created_at) }}</p>
                            @if ($canApprove)
                                <div class="flex gap-2">
                                    <button type="button" wire:click="approve('{{ $a->id }}')" wire:loading.attr="disabled" class="btn-primary btn-sm"><x-icon name="check" class="size-3.5" />{{ __('wallet.admin.approve') }}</button>
                                    <button type="button" wire:click="askReject('{{ $a->id }}')" class="btn-secondary btn-sm">{{ __('wallet.admin.reject') }}</button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="p-5 sm:p-6"><h2 class="font-display text-xl font-semibold">{{ __('wallet.admin.recent') }}</h2></div>
        @if ($entries->isEmpty())
            <x-admin.empty :title="__('wallet.admin.none')" :description="__('wallet.admin.none_hint')" icon="wallet" class="border-t border-sand-100 dark:border-ink-800" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>{{ __('admin.date') }}</th><th>{{ __('wallet.admin.col_customer') }}</th><th>{{ __('wallet.admin.col_source') }}</th><th>{{ __('wallet.admin.col_order') }}</th><th>{{ __('wallet.admin.col_by') }}</th><th class="!text-end">{{ __('wallet.admin.col_amount') }}</th><th class="!text-end">{{ __('wallet.admin.col_balance') }}</th></tr></thead>
                <tbody>@foreach ($entries as $e)
                    <tr wire:key="we-{{ $e->id }}">
                        <td class="text-xs tabular-nums text-ink-500">{{ \App\Support\BusinessTime::display($e->created_at) }}</td>
                        <td><a href="{{ route('admin.customers.show', $e->user_id) }}?tab=wallet" wire:navigate class="hover:text-brass-600">{{ $names[$e->user_id] ?? '—' }}</a></td>
                        <td><span class="badge-neutral">{{ __('wallet.source.'.$e->source) }}</span><span class="mt-0.5 block max-w-[16rem] truncate text-xs text-ink-500" title="{{ $e->reason }}">{{ $e->reason }}</span></td>
                        <td>@if ($e->order_id && isset($orders[$e->order_id]))<a href="{{ route('admin.orders.show', $e->order_id) }}" wire:navigate class="font-mono text-sm hover:text-brass-600" dir="ltr">{{ $orders[$e->order_id] }}</a>@else — @endif</td>
                        <td class="text-sm text-ink-500">{{ $e->actor_id ? ($names[$e->actor_id] ?? '—') : '—' }}</td>
                        <td @class(['text-end font-medium tabular-nums', 'text-emerald-soft' => $e->direction === 'credit', 'text-ruby-soft' => $e->direction === 'debit']) dir="ltr">{{ $e->direction === 'credit' ? '+' : '−' }}{{ \App\Support\Money::of($e->amount)->format() }}</td>
                        <td class="text-end"><x-admin.money :value="$e->balance_after" /></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            @if ($entries->hasPages())<div class="border-t border-sand-100 p-4 dark:border-ink-800">{{ $entries->links('components.admin.pagination') }}</div>@endif
        @endif
    </div>

    <x-admin.dialog wire:model="showReject" :title="__('wallet.admin.reject_title')">
        <form wire:submit="reject" class="space-y-5">
            <x-admin.field :label="__('wallet.admin.reject_note')" for="wa-note" error="note" required><textarea id="wa-note" wire:model="note" rows="3" class="input"></textarea></x-admin.field>
            <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                <button class="btn-danger min-h-11">{{ __('wallet.admin.reject') }}</button>
            </div>
        </form>
    </x-admin.dialog>
</div>

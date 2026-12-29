<div @class(['grid gap-6 [&>*]:min-w-0', 'lg:grid-cols-3' => ! $drawer, 'flex flex-col' => $drawer])>
    <div @class(['card overflow-hidden', 'lg:col-span-2' => ! $drawer, 'order-2' => $drawer])>
        <div class="flex flex-wrap items-end justify-between gap-3 p-5 sm:p-6">
            <div>
                <p class="text-xs text-ink-500">{{ __('wallet.admin.balance') }}</p>
                <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-ink-900 dark:text-ivory" dir="ltr" data-testid="wallet-balance">{{ \App\Support\Money::of($account->balance)->format() }}</p>
                <p class="mt-1 text-xs text-ink-500">{{ __('wallet.admin.lifetime', ['amount' => \App\Support\Money::of($account->lifetime_credited)->format()]) }}</p>
            </div>
            @unless ($enabled)<span class="badge-neutral">{{ __('wallet.admin.off') }}</span>@endunless
        </div>
        <h2 class="border-t border-sand-100 px-5 pt-5 font-display text-lg font-semibold dark:border-ink-800 sm:px-6">{{ __('wallet.admin.ledger') }}</h2>
        @if ($ledger->isEmpty())
            <p class="px-5 py-6 text-sm text-ink-500 sm:px-6">{{ __('wallet.admin.ledger_empty') }}</p>
        @else
            <div class="table-wrap mt-3"><table class="table">
                <thead><tr><th>{{ __('admin.date') }}</th><th>{{ __('wallet.admin.col_source') }}</th><th>{{ __('admin.reason') }}</th><th class="!text-end">{{ __('wallet.admin.col_amount') }}</th><th class="!text-end">{{ __('wallet.admin.col_balance') }}</th></tr></thead>
                <tbody>@foreach ($ledger as $e)
                    <tr wire:key="cwe-{{ $e->id }}">
                        <td class="text-xs tabular-nums text-ink-500">{{ \App\Support\BusinessTime::display($e->created_at) }}@if ($e->expires_at)<span class="block">{{ __('wallet.admin.expires', ['date' => \App\Support\BusinessTime::display($e->expires_at, 'd M Y')]) }}</span>@endif</td>
                        <td><span class="badge-neutral">{{ __('wallet.source.'.$e->source) }}</span></td>
                        <td class="max-w-[16rem] truncate text-sm" title="{{ $e->reason }}">{{ $e->reason }}</td>
                        <td @class(['text-end font-medium tabular-nums', 'text-emerald-soft' => $e->direction === 'credit', 'text-ruby-soft' => $e->direction === 'debit']) dir="ltr">{{ $e->direction === 'credit' ? '+' : '−' }}{{ \App\Support\Money::of($e->amount)->format() }}</td>
                        <td class="text-end"><x-admin.money :value="$e->balance_after" /></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            @if (! $drawer && $ledger->hasPages())<div class="border-t border-sand-100 p-4 dark:border-ink-800">{{ $ledger->links('components.admin.pagination') }}</div>@endif
        @endif
    </div>

    <div @class(['space-y-6', 'order-1' => $drawer])>
        @if ($pending->isNotEmpty())
            <div class="card card-pad space-y-3">
                <h2 class="font-display text-lg font-semibold">{{ __('wallet.admin.pending') }}</h2>
                @foreach ($pending as $a)
                    <div class="rounded-xl border border-sand-200 p-3 text-sm dark:border-ink-700" wire:key="cwa-{{ $a->id }}">
                        <p class="flex justify-between gap-2"><span>{{ $a->reason }}</span><span @class(['shrink-0 font-medium tabular-nums', 'text-emerald-soft' => $a->direction === 'credit', 'text-ruby-soft' => $a->direction === 'debit']) dir="ltr">{{ $a->direction === 'credit' ? '+' : '−' }}{{ \App\Support\Money::of($a->amount)->format() }}</span></p>
                        <p class="mt-1 text-xs text-ink-500">{{ __('wallet.admin.requested_by', ['name' => $a->requester?->name ?? '—']) }}</p>
                        @if ($canApprove && $a->requested_by !== $me)
                            <button type="button" wire:click="approve('{{ $a->id }}')" wire:loading.attr="disabled" class="btn-primary btn-sm mt-2"><x-icon name="check" class="size-3.5" />{{ __('wallet.admin.approve') }}</button>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
        @if ($canAdjust)
            <form wire:submit="submit" class="card card-pad space-y-4">
                <div>
                    <h2 class="font-display text-xl font-semibold">{{ __('wallet.admin.adjust') }}</h2>
                    <p class="mt-1 text-xs text-ink-500">{{ $threshold->isPositive() ? __('wallet.admin.adjust_hint', ['amount' => $threshold->format()]) : __('wallet.admin.adjust_hint_all') }}</p>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['credit' => __('wallet.admin.credit'), 'debit' => __('wallet.admin.debit')] as $k => $label)
                        <label class="flex cursor-pointer items-center justify-center rounded-xl border py-2 text-sm font-medium {{ $form['direction'] === $k ? 'border-brass-500 bg-brass-50 dark:bg-brass-500/10' : 'border-sand-200 dark:border-ink-700' }}"><input type="radio" wire:model.live="form.direction" value="{{ $k }}" class="sr-only">{{ $label }}</label>
                    @endforeach
                </div>
                @if ($form['direction'] === 'credit')
                    <x-admin.field :label="__('wallet.admin.kind')" for="form.source">
                        <select id="form.source" wire:model="form.source" class="input">@foreach (['goodwill', 'correction'] as $s)<option value="{{ $s }}">{{ __('wallet.admin.kind_'.$s) }}</option>@endforeach</select>
                    </x-admin.field>
                @endif
                <x-admin.field :label="__('wallet.admin.amount')" for="form.amount" error="form.amount" required>
                    <div class="relative" dir="ltr"><span class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-xs text-ink-400">QAR</span><input id="form.amount" wire:model="form.amount" inputmode="decimal" class="input ps-12 tabular-nums"></div>
                </x-admin.field>
                <x-admin.field :label="__('wallet.admin.reason')" for="form.reason" error="form.reason" required><textarea id="form.reason" wire:model="form.reason" rows="2" class="input"></textarea></x-admin.field>
                <button class="btn-primary w-full" wire:loading.attr="disabled" wire:target="submit"><x-icon name="check" class="size-4" />{{ __('wallet.admin.submit') }}</button>
            </form>
        @endif
    </div>
</div>

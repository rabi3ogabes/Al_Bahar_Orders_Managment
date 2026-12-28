<div>
    <x-admin.page-header :title="__('payment_alerts.title')" :eyebrow="__('nav.finance')" :description="__('payment_alerts.hint')" />

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3 [&>*]:min-w-0">
        <x-admin.stat :label="__('payment_alerts.sev_critical')" :value="number_format($open['critical'] ?? 0)" icon="alert" />
        <x-admin.stat :label="__('payment_alerts.sev_warning')" :value="number_format($open['warning'] ?? 0)" icon="clock" tone="brass" />
        <x-admin.stat :label="__('payment_alerts.sev_info')" :value="number_format($open['info'] ?? 0)" icon="check" />
    </div>

    <div class="card">
        <x-admin.toolbar>
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('payment_alerts.filter_state') }}">
                @foreach (['open', 'resolved', 'all'] as $s)
                    <button type="button" wire:click="$set('state', '{{ $s }}')" class="btn-sm {{ $state === $s ? 'btn-primary' : 'btn-secondary' }}" aria-pressed="{{ $state === $s ? 'true' : 'false' }}">{{ __('payment_alerts.state_'.$s) }}</button>
                @endforeach
            </div>
            <select wire:model.live="severity" class="input w-auto" aria-label="{{ __('payment_alerts.filter_severity') }}">
                <option value="">{{ __('payment_alerts.all_severities') }}</option>
                @foreach (\App\Domain\Payments\Models\PaymentAlert::SEVERITIES as $sv)<option value="{{ $sv }}">{{ __('payment_alerts.sev_'.$sv) }}</option>@endforeach
            </select>
        </x-admin.toolbar>

        @if ($alerts->isEmpty())
            <x-admin.empty :title="$state === 'open' ? __('payment_alerts.empty_open') : __('payment_alerts.empty')" :description="__('payment_alerts.empty_hint')" icon="check" />
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr>
                    <th>{{ __('payment_alerts.col_alert') }}</th><th>{{ __('payment_alerts.col_order') }}</th><th>{{ __('finance_admin.d_reference') }}</th>
                    <th class="!text-end">{{ __('finance_admin.amount') }}</th><th>{{ __('payment_alerts.col_seen') }}</th><th class="!text-end">{{ __('admin.actions') }}</th>
                </tr></thead>
                <tbody>@foreach ($alerts as $a)
                    <tr wire:key="pa-{{ $a->id }}">
                        <td class="min-w-[16rem]">
                            <span class="{{ $a->severity === 'critical' ? 'badge-danger' : ($a->severity === 'warning' ? 'badge-warning' : 'badge') }}">{{ __('payment_alerts.sev_'.$a->severity) }}</span>
                            <span class="ms-1 font-medium">{{ __('payment_alerts.code.'.$a->code) }}</span>
                            @php($detailKey = 'payment_alerts.action_detail.'.$a->code.'.'.data_get($a->details, 'action'))
                            <span class="mt-1 block text-xs text-ink-500">{{ \Illuminate\Support\Facades\Lang::has($detailKey) ? __($detailKey) : __('payment_alerts.action.'.$a->code) }}</span>
                            @if ($a->resolved_at)<span class="mt-1 block max-w-[22rem] truncate text-xs text-emerald-soft" title="{{ $a->resolution }}"><x-icon name="check" class="me-0.5 inline size-3" />{{ $a->resolution }}</span>@endif
                        </td>
                        <td>
                            @if ($a->payment)
                                <a href="{{ route('admin.payment-alerts.index', ['view' => $a->payment->id]) }}" wire:click.prevent="openView('{{ $a->payment->id }}')" class="font-mono text-sm font-medium hover:text-brass-600" dir="ltr">{{ $a->order?->number ?? \Illuminate\Support\Str::limit($a->payment->id, 8, '') }}</a>
                                <span class="block text-xs"><x-admin.status :value="$a->payment->status->value" /></span>
                            @else
                                <span class="text-sm text-ink-500">{{ __('payment_alerts.no_payment') }}</span>
                            @endif
                        </td>
                        <td class="max-w-[11rem] truncate font-mono text-xs" dir="ltr">{{ $a->provider_reference ?? '—' }}</td>
                        <td class="text-end">@if ($a->amount !== null)<x-admin.money :value="$a->amount" />@else — @endif</td>
                        <td class="text-xs tabular-nums text-ink-500">{{ \App\Support\BusinessTime::display($a->last_seen_at) }}@if ($a->occurrences > 1)<span class="block">{{ __('payment_alerts.times', ['n' => $a->occurrences]) }}</span>@endif</td>
                        <td class="text-end">@if ($canResolve && ! $a->resolved_at)<button type="button" wire:click="askResolve('{{ $a->id }}')" class="btn-secondary btn-sm">{{ __('finance_admin.resolve') }}</button>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>

    @include('livewire.admin.finance.partials.payment-window')

    <x-admin.dialog wire:model="showResolve" :title="__('payment_alerts.resolve_title')" :description="__('payment_alerts.resolve_hint')">
        <form wire:submit="resolve" class="space-y-5">
            <x-admin.field :label="__('finance_admin.resolution')" for="pa-note" error="note" required><textarea id="pa-note" wire:model="note" rows="3" class="input" placeholder="{{ __('payment_alerts.resolution_ph') }}"></textarea></x-admin.field>
            <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                <button class="btn-primary min-h-11">{{ __('finance_admin.mark_resolved') }}</button>
            </div>
        </form>
    </x-admin.dialog>
</div>

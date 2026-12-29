@php
    $st = $s['status'];
    $statusText = match (true) {
        ! $enabled => __('cod_trust.admin.status_off'),
        $st['mode'] === 'block' => __('cod_trust.admin.status_blocked'),
        $st['mode'] === 'allow' => __('cod_trust.admin.status_allowed'),
        $st['restricted'] => __('cod_trust.admin.status_paused', ['n' => $st['counted'], 'max' => $st['threshold'], 'days' => $st['window_days']]),
        default => __('cod_trust.admin.status_ok'),
    };
@endphp
<div @class(['grid gap-6 [&>*]:min-w-0', 'lg:grid-cols-3' => ! $drawer, 'flex flex-col' => $drawer])>
    <div @class(['card card-pad space-y-5', 'lg:col-span-2' => ! $drawer])>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-display text-xl font-semibold">{{ __('cod_trust.admin.title') }}</h2>
                <p class="mt-1 text-xs text-ink-500">{{ __('cod_trust.admin.counted', ['n' => $st['counted'], 'max' => $st['threshold'], 'days' => $st['window_days']]) }}</p>
            </div>
            <span @class(['badge-danger' => $st['restricted'], 'badge-success' => ! $st['restricted'] && $enabled, 'badge-neutral' => ! $enabled]) data-testid="cod-status">{{ $statusText }}</span>
        </div>
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach ([['orders', $s['orders']], ['completed', $s['completed']], ['refused', $s['refused']], ['unreachable', $s['unreachable']], ['no_shows', $s['no_shows']]] as [$k, $n])
                <div class="rounded-xl bg-sand-50 p-3 dark:bg-ink-800/50"><dt class="text-xs text-ink-500">{{ __('cod_trust.admin.'.$k) }}</dt><dd class="mt-1 font-display text-xl font-semibold tabular-nums">{{ number_format($n) }}</dd></div>
            @endforeach
        </dl>
        <div>
            <h3 class="mb-2 text-sm font-medium">{{ __('cod_trust.admin.recent') }}</h3>
            @if ($s['recent']->isEmpty())
                <p class="flex items-center gap-2 text-sm text-emerald-soft"><x-icon name="check" class="size-4" />{{ __('cod_trust.admin.none') }}</p>
            @else
                <ul class="divide-y divide-sand-100 text-sm dark:divide-ink-800">
                    @foreach ($s['recent'] as $e)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="te-{{ $e->id }}">
                            <span>{{ __('cod_trust.admin.kind.'.$e->kind) }} @if ($e->payment_method)<span class="text-xs text-ink-500">· {{ __('status.'.$e->payment_method) }}</span>@endif</span>
                            <span class="text-xs tabular-nums text-ink-500">{{ \App\Support\BusinessTime::display($e->occurred_at) }}@if ($e->order_id) · <a href="{{ route('admin.orders.show', $e->order_id) }}" wire:navigate class="hover:text-brass-600">{{ __('admin.order') }}</a>@endif</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="space-y-4">
        @if ($canEdit)
            <form wire:submit="save" class="card card-pad space-y-4">
                <h2 class="font-display text-xl font-semibold">{{ __('cod_trust.admin.override') }}</h2>
                <div class="space-y-2" role="radiogroup">
                    @foreach (\App\Domain\Trust\Models\CustomerTrustOverride::MODES as $m)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm {{ $mode === $m ? 'border-brass-500 bg-brass-50 dark:bg-brass-500/10' : 'border-sand-200 dark:border-ink-700' }}">
                            <input type="radio" wire:model.live="mode" value="{{ $m }}" class="radio">{{ __('cod_trust.admin.mode_'.$m) }}
                        </label>
                    @endforeach
                </div>
                <x-admin.field :label="__('cod_trust.admin.reason')" for="trust-reason" error="reason" required><textarea id="trust-reason" wire:model="reason" rows="2" class="input"></textarea></x-admin.field>
                <button class="btn-primary w-full" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" class="size-4" />{{ __('cod_trust.admin.save') }}</button>
            </form>
        @endif
        @if ($s['override'])
            <p class="text-xs text-ink-500">{{ __('cod_trust.admin.mode_'.$s['override']->cod_mode) }}: “{{ $s['override']->reason }}” — {{ __('cod_trust.admin.set_by', ['name' => $s['override']->setter?->name ?? '—', 'date' => \App\Support\BusinessTime::display($s['override']->updated_at, 'd M Y')]) }}</p>
        @endif
    </div>
</div>

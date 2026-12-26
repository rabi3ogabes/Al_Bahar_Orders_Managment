<div class="mb-6 space-y-6">
    <section class="card flex items-start gap-4 p-5 sm:p-6">
        <div class="min-w-0 flex-1">
            <h2 class="font-display text-xl font-semibold">{{ __('driver_led.switch_title') }}</h2>
            <p class="mt-1 text-sm leading-relaxed text-ink-500">{{ __('driver_led.switch_hint') }}</p>
        </div>
        <x-admin.switch :on="$on" :label="__('driver_led.switch_title')" :disabled="! $canEdit" wire:click="toggleDriverLed" wire:loading.attr="disabled" wire:target="toggleDriverLed" />
    </section>

    <section class="card overflow-hidden">
        <div class="border-b border-sand-100 p-5 sm:p-6 dark:border-ink-800">
            <h2 class="font-display text-xl font-semibold">{{ __('driver_led.pool_title') }}</h2>
            <p class="mt-1 text-sm text-ink-500">{{ __('driver_led.pool_hint') }}</p>
        </div>
        <ul class="divide-y divide-sand-100 dark:divide-ink-800">
            @forelse ($drivers as $d)
                <li wire:key="pool-{{ $d['id'] }}" class="flex items-center gap-3 px-5 py-3 sm:px-6">
                    <span class="size-2.5 shrink-0 rounded-full {{ $d['on_duty'] ? 'bg-emerald-soft' : 'bg-sand-300 dark:bg-ink-600' }}" aria-hidden="true"></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-ink-800 dark:text-sand-100" dir="auto">{{ $d['name'] }}</p>
                        <p class="text-xs text-ink-500">{{ $d['branch'] }} · {{ __($d['on_duty'] ? 'driver_led.on_duty' : 'driver_led.off_duty') }} · {{ trans_choice('driver_led.open_orders', $d['open'], ['count' => $d['open']]) }}</p>
                    </div>
                    <x-admin.switch :on="$d['direct']" :label="__('driver_led.pool_toggle', ['name' => $d['name'], 'branch' => $d['branch']])" :disabled="! $d['can']"
                                    wire:click="togglePool('{{ $d['id'] }}')" wire:loading.attr="disabled" />
                </li>
            @empty
                <li class="px-5 py-6 text-sm text-ink-500 sm:px-6">{{ __('driver_led.pool_empty') }}</li>
            @endforelse
        </ul>
    </section>
</div>

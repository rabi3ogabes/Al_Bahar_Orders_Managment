<div>
    @if ($allowed && $trigger)
        <button type="button" wire:click="open" class="btn-secondary btn-sm min-h-11"><x-icon name="user" class="size-4" />{{ $delivery->driver_id ? __('driver_led.change') : __('driver_led.assign_verb') }}</button>
    @endif
    @if ($allowed)
        <x-admin.dialog variant="modal" wire:model="showDialog" max-width="max-w-md"
                        :title="$delivery->driver_id ? __('driver_led.change_title', ['number' => $delivery->fulfillment->order->number]) : __('driver_led.choose_title', ['number' => $delivery->fulfillment->order->number])">
            <form wire:submit="confirm" class="space-y-4">
                @if ($handover && $delivery->driver_id)
                    <p class="rounded-xl bg-amber-50 p-3 text-sm text-ink-800 dark:bg-amber-500/10 dark:text-sand-100" role="alert"><x-icon name="alert" class="me-1 inline size-4 text-amber-soft" />{{ __('driver_led.handover_warning', ['name' => (string) $delivery->driver?->name]) }}</p>
                @elseif ($delivery->driver_id)
                    <p class="text-sm text-ink-600 dark:text-ink-300">{{ __('driver_led.current') }}: <span dir="auto" class="font-medium">{{ $delivery->driver?->name }}</span>. {{ __('driver_led.change_hint') }}</p>
                @endif
                <fieldset class="max-h-72 space-y-2 overflow-y-auto">
                    <legend class="sr-only">{{ __('sales_admin.driver') }}</legend>
                    @forelse ($drivers as $dr)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-sand-200 px-3 py-2 has-[:checked]:border-brass-500 has-[:checked]:bg-brass-400/10 dark:border-ink-700" wire:key="cd-{{ $dr['id'] }}">
                            <input type="radio" wire:model="driverId" value="{{ $dr['id'] }}" name="driver-{{ $delivery->id }}">
                            <span class="size-2.5 shrink-0 rounded-full {{ $dr['on_duty'] ? 'bg-emerald-soft' : 'bg-sand-300 dark:bg-ink-600' }}" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium" dir="auto">{{ $dr['name'] }}</span>
                                <span class="block text-xs text-ink-500">{{ __($dr['on_duty'] ? 'driver_led.on_duty' : 'driver_led.off_duty') }} · {{ trans_choice('driver_led.open_orders', $dr['open_jobs'], ['count' => $dr['open_jobs']]) }}@if ($dr['direct']) · {{ __('driver_led.in_pool') }}@endif</span>
                            </span>
                        </label>
                    @empty
                        <p class="text-sm text-ink-500">{{ __('sales_admin.no_drivers') }}</p>
                    @endforelse
                </fieldset>
                @error('driverId')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.back') }}</button>
                    <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="confirm">{{ $delivery->driver_id ? __('driver_led.change_verb') : __('driver_led.assign_verb') }}</button>
                </div>
            </form>
        </x-admin.dialog>
    @endif
</div>

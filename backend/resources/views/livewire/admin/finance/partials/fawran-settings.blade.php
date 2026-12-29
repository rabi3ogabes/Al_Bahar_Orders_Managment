{{-- Fawran settings (payments.fawran.*): where the money goes and the time limits, with what the customer sees. --}}
<div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
    <form wire:submit="saveSettings" class="card card-pad space-y-6">
        <div>
            <h2 class="font-display text-lg font-semibold">{{ __('fawran.settings_title') }}</h2>
            <p class="mt-1 text-sm text-ink-500">{{ __('fawran.settings_hint') }}</p>
            @unless ($canEditSettings)<p class="mt-3 rounded-xl bg-sand-50 px-4 py-3 text-sm text-ink-600 dark:bg-ink-800/60 dark:text-sand-200">{{ __('fawran.view_only') }}</p>@endunless
        </div>

        <fieldset @disabled(! $canEditSettings) class="space-y-6">
            <div>
                <x-admin.toggle wire:model.live="s.enabled" :label="__('fawran.enabled')" :hint="__('fawran.enabled_hint')" />
                @error('s.enabled')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field :label="__('fawran.account_name')" for="fw-s-name" error="s.account_name" :hint="__('fawran.account_name_hint')">
                    <input id="fw-s-name" type="text" wire:model.live.debounce.400ms="s.account_name" maxlength="120" class="input">
                </x-admin.field>
                <x-admin.field :label="__('fawran.bank_name')" for="fw-s-bank" error="s.bank_name">
                    <input id="fw-s-bank" type="text" wire:model.live.debounce.400ms="s.bank_name" maxlength="60" class="input">
                </x-admin.field>
                <x-admin.field :label="__('fawran.alias_mobile')" for="fw-s-mobile" error="s.alias_mobile" :hint="__('fawran.alias_mobile_hint')">
                    <input id="fw-s-mobile" type="tel" inputmode="tel" wire:model.live.debounce.400ms="s.alias_mobile" maxlength="20" class="input tabular-nums" dir="ltr" placeholder="+974 5555 1234">
                </x-admin.field>
                <x-admin.field :label="__('fawran.iban')" for="fw-s-iban" error="s.iban" :hint="__('fawran.iban_hint')">
                    <input id="fw-s-iban" type="text" wire:model.live.debounce.400ms="s.iban" maxlength="40" class="input font-mono uppercase" dir="ltr" placeholder="QA00 XXXX 0000 0000 0000 0000 0000 0">
                </x-admin.field>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field :label="__('fawran.report_window_minutes')" for="fw-s-window" error="s.report_window_minutes" :hint="__('fawran.report_window_minutes_hint')" required>
                    <input id="fw-s-window" type="number" min="5" max="1440" wire:model.live.debounce.400ms="s.report_window_minutes" class="input tabular-nums" dir="ltr">
                </x-admin.field>
                <x-admin.field :label="__('fawran.retry_window_hours')" for="fw-s-retry" error="s.retry_window_hours" required>
                    <input id="fw-s-retry" type="number" min="1" max="168" wire:model="s.retry_window_hours" class="input tabular-nums" dir="ltr">
                </x-admin.field>
                <x-admin.field :label="__('fawran.staff_alert_minutes')" for="fw-s-staff" error="s.staff_alert_minutes" required>
                    <input id="fw-s-staff" type="number" min="5" max="1440" wire:model="s.staff_alert_minutes" class="input tabular-nums" dir="ltr">
                </x-admin.field>
                <x-admin.field :label="__('fawran.admin_alert_minutes')" for="fw-s-admin" error="s.admin_alert_minutes" required>
                    <input id="fw-s-admin" type="number" min="10" max="4320" wire:model="s.admin_alert_minutes" class="input tabular-nums" dir="ltr">
                </x-admin.field>
                <x-admin.field :label="__('fawran.min_order')" for="fw-s-min" error="s.min_order" :hint="__('fawran.limits_hint')">
                    <input id="fw-s-min" type="text" inputmode="decimal" wire:model="s.min_order" class="input tabular-nums" dir="ltr">
                </x-admin.field>
                <x-admin.field :label="__('fawran.max_order')" for="fw-s-max" error="s.max_order" :hint="__('fawran.limits_hint')">
                    <input id="fw-s-max" type="text" inputmode="decimal" wire:model="s.max_order" class="input tabular-nums" dir="ltr">
                </x-admin.field>
            </div>

            <x-admin.toggle wire:model.live="s.require_receipt" :label="__('fawran.require_receipt')" />
        </fieldset>

        @if ($canEditSettings)
            <div class="flex justify-end border-t border-sand-100 pt-5 dark:border-ink-800">
                <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="saveSettings">{{ __('fawran.save') }}</button>
            </div>
        @endif
    </form>

    <aside class="card card-pad h-fit space-y-4" aria-label="{{ __('fawran.preview') }}">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-ink-500">{{ __('fawran.preview') }}</h2>
        @unless ($preview['on'])<p class="badge-warning">{{ __('fawran.preview_off') }}</p>@endunless
        <div class="space-y-3 rounded-2xl border border-sand-200 bg-sand-50 p-4 text-sm dark:border-ink-700 dark:bg-ink-800/60">
            <p class="font-medium">{{ __('fawran.preview_intro', ['amount' => \App\Support\Money::of('39.00')->format()]) }}</p>
            @if ($preview['mobile'])
                <div><span class="block text-xs text-ink-500">{{ __('fawran.preview_to_mobile') }}</span><span class="font-mono text-base font-semibold tabular-nums" dir="ltr">{{ $preview['mobile'] }}</span></div>
            @endif
            @if ($preview['iban'])
                <div><span class="block text-xs text-ink-500">{{ __('fawran.preview_to_iban') }}</span><span class="font-mono text-sm font-semibold break-all" dir="ltr">{{ $preview['iban'] }}</span></div>
            @endif
            @if ($preview['name'] !== '')
                <div><span class="block text-xs text-ink-500">{{ __('fawran.preview_name') }}</span><span class="font-semibold">{{ $preview['name'] }}</span></div>
            @endif
            @if ($preview['bank'] !== '')
                <div><span class="block text-xs text-ink-500">{{ __('fawran.preview_bank') }}</span><span>{{ $preview['bank'] }}</span></div>
            @endif
            <p class="text-xs text-ink-500">{{ __('fawran.preview_reference', ['number' => 'AB100024']) }}</p>
            <p class="text-xs text-ink-500">{{ __('fawran.preview_window', ['minutes' => $preview['minutes']]) }}</p>
        </div>
    </aside>
</div>

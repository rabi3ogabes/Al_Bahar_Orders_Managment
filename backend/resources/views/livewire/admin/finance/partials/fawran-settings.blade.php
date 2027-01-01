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
            </div>

            {{-- Where the customer finds the account in the bank app: the type (the bank app's tab), then the ways of that type (any one is enough). --}}
            @php($fwType = ($s['account_type'] ?? 'individual') === 'corporate' ? 'corporate' : 'individual')
            <fieldset>
                <legend class="field-label">{{ __('fawran.account_type') }}</legend>
                <p class="field-hint">{{ __('fawran.account_type_hint') }}</p>
                @error('s.account_type')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <div class="mt-2 grid gap-2 sm:grid-cols-2" role="radiogroup">
                    @foreach (\App\Domain\Payments\Services\FawranSettings::TYPES as $type)
                        <label class="block cursor-pointer" wire:key="fw-type-{{ $type }}">
                            <input type="radio" name="fw-account-type" value="{{ $type }}" wire:model.live="s.account_type" class="peer sr-only">
                            <span class="block h-full min-h-11 rounded-xl border border-sand-200 p-3 transition peer-checked:border-brass-500 peer-checked:bg-brass-50 peer-focus-visible:outline-2 peer-focus-visible:outline-brass-500 dark:border-ink-700 dark:peer-checked:bg-brass-500/10">
                                <span class="block text-sm font-medium">{{ __('fawran.type_'.$type) }}</span>
                                <span class="mt-0.5 block text-xs text-ink-500">{{ __('fawran.type_'.$type.'_hint') }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div>
                <h3 class="field-label">{{ __('fawran.ways_title') }}</h3>
                <div class="mt-2 grid gap-4 sm:grid-cols-2" wire:key="fw-ways-{{ $fwType }}">
                    @if ($fwType === 'individual')
                        <x-admin.field :label="__('fawran.alias_mobile')" for="fw-s-mobile" error="s.alias_mobile" :hint="__('fawran.alias_mobile_hint')">
                            <input id="fw-s-mobile" type="tel" inputmode="tel" wire:model.live.debounce.400ms="s.alias_mobile" maxlength="20" class="input tabular-nums" dir="ltr" placeholder="+974 5555 1234" autocomplete="off">
                        </x-admin.field>
                        <x-admin.field :label="__('fawran.alias')" for="fw-s-alias" error="s.alias" :hint="__('fawran.alias_hint')">
                            <input id="fw-s-alias" type="text" wire:model.live.debounce.400ms="s.alias" maxlength="60" class="input" dir="ltr" autocomplete="off" autocapitalize="off" spellcheck="false">
                        </x-admin.field>
                        <x-admin.field :label="__('fawran.iban')" for="fw-s-iban" error="s.iban" :hint="__('fawran.iban_hint')">
                            <input id="fw-s-iban" type="text" wire:model.live.debounce.400ms="s.iban" maxlength="40" class="input font-mono uppercase" dir="ltr" placeholder="QA00 XXXX 0000 0000 0000 0000 0000 0" autocomplete="off" spellcheck="false">
                        </x-admin.field>
                    @else
                        <x-admin.field :label="__('fawran.cr_number')" for="fw-s-cr" error="s.cr_number" :hint="__('fawran.cr_number_hint')">
                            <input id="fw-s-cr" type="text" wire:model.live.debounce.400ms="s.cr_number" maxlength="40" class="input tabular-nums uppercase" dir="ltr" autocomplete="off" spellcheck="false">
                        </x-admin.field>
                        <x-admin.field :label="__('fawran.er_number')" for="fw-s-er" error="s.er_number" :hint="__('fawran.er_number_hint')">
                            <input id="fw-s-er" type="text" wire:model.live.debounce.400ms="s.er_number" maxlength="40" class="input tabular-nums uppercase" dir="ltr" autocomplete="off" spellcheck="false">
                        </x-admin.field>
                        <x-admin.field :label="__('fawran.iban')" for="fw-s-iban" error="s.iban" :hint="__('fawran.iban_hint')">
                            <input id="fw-s-iban" type="text" wire:model.live.debounce.400ms="s.iban" maxlength="40" class="input font-mono uppercase" dir="ltr" placeholder="QA00 XXXX 0000 0000 0000 0000 0000 0" autocomplete="off" spellcheck="false">
                        </x-admin.field>
                        <x-admin.field :label="__('fawran.cl_number')" for="fw-s-cl" error="s.cl_number" :hint="__('fawran.cl_number_hint')">
                            <input id="fw-s-cl" type="text" wire:model.live.debounce.400ms="s.cl_number" maxlength="40" class="input tabular-nums uppercase" dir="ltr" autocomplete="off" spellcheck="false">
                        </x-admin.field>
                    @endif
                </div>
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
            @if ($preview['ways'] !== [])
                {{-- The steps once when every way shares them (an individual account: one field in the bank app), else under each way. --}}
                @php($fwSameSteps = count(array_unique(array_map(fn ($w) => implode('|', $w['steps']), $preview['ways']))) === 1)
                <div class="space-y-2.5">
                    @if (count($preview['ways']) > 1)<span class="block text-xs text-ink-500">{{ __('fawran.preview_any') }}</span>@endif
                    @foreach ($preview['ways'] as $way)
                        <div wire:key="fw-prev-{{ $way['type'] }}">
                            <span class="block text-xs text-ink-500">{{ $way['label'] }}</span>
                            <span class="block font-mono font-semibold tabular-nums break-all {{ $way['type'] === 'iban' ? 'text-sm' : 'text-base' }}" dir="ltr">{{ $way['value'] }}</span>
                            @unless ($fwSameSteps)
                                <span class="mt-0.5 block text-[11px] text-ink-500">{{ __('fawran.preview_steps') }}: <bdi>{{ implode(' › ', $way['steps']) }}</bdi></span>
                            @endunless
                        </div>
                    @endforeach
                    @if ($fwSameSteps)
                        <p class="text-[11px] text-ink-500">{{ __('fawran.preview_steps') }}: <bdi>{{ implode(' › ', $preview['ways'][0]['steps']) }}</bdi></p>
                    @endif
                </div>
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

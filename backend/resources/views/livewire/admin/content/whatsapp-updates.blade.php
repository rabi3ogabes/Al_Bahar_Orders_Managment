@php
    $chip = [
        'ready' => 'bg-emerald-soft/10 text-emerald-soft ring-emerald-soft/30 dark:text-emerald-300',
        'template_missing' => 'bg-amber-soft/10 text-amber-soft ring-amber-soft/30 dark:text-amber-300',
        'provider_missing' => 'bg-ruby-soft/10 text-ruby-soft ring-ruby-soft/30 dark:text-ruby-300',
        'switched_off' => 'bg-sand-100 text-ink-500 ring-sand-300 dark:bg-ink-800 dark:text-sand-300 dark:ring-ink-600',
        'rules_off' => 'bg-sand-100 text-ink-500 ring-sand-300 dark:bg-ink-800 dark:text-sand-300 dark:ring-ink-600',
    ];
    $icon = ['ready' => 'check', 'template_missing' => 'alert', 'provider_missing' => 'alert', 'switched_off' => 'minus', 'rules_off' => 'minus'];
    $providerName = $provider ? __('whatsapp_updates_admin.providers.'.$provider) : null;
@endphp
<div>
    <x-admin.page-header :title="__('whatsapp_updates_admin.title')" :eyebrow="__('nav.content')" :description="__('whatsapp_updates_admin.hint')">
        <x-slot:actions>
            <a href="{{ $rulesUrl }}" class="btn-secondary" wire:navigate><x-icon name="sliders" class="size-4" />{{ __('nav.notification_rules') }}</a>
        </x-slot:actions>
    </x-admin.page-header>

    @unless ($canEdit)
        <p class="mb-6 rounded-2xl border border-amber-soft/30 bg-amber-soft/5 p-4 text-sm font-medium text-amber-soft dark:text-amber-300" role="note">{{ __('whatsapp_updates_admin.view_only') }}</p>
    @endunless

    {{-- The main switch, the connection and the readiness, side by side on large screens. --}}
    <div class="mb-6 grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <section class="card card-pad" aria-labelledby="wa-switch-h">
            <div class="flex items-start gap-4">
                <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-[#25D366]/10 text-[#128C7E]" aria-hidden="true"><x-icon name="whatsapp" class="size-6" /></span>
                <div class="min-w-0 flex-1">
                    <h2 id="wa-switch-h" class="font-display text-xl font-semibold">{{ __('whatsapp_updates_admin.switch_title') }}</h2>
                    <p class="mt-1 text-sm text-ink-600 dark:text-sand-300">{{ $enabled ? __('whatsapp_updates_admin.switch_on') : __('whatsapp_updates_admin.switch_off') }}</p>
                    @if ($enabled && ! $provider)
                        <p class="mt-2 text-sm font-medium text-amber-soft dark:text-amber-300" role="status">{{ __('whatsapp_updates_admin.not_ready_banner') }}</p>
                    @endif
                </div>
                <x-admin.switch :on="$enabled" :label="__('whatsapp_updates_admin.switch_label')" :disabled="! $canEdit" wire:click="toggleEnabled" wire:loading.attr="disabled" wire:target="toggleEnabled" />
            </div>
            <div class="mt-5 grid gap-3 border-t border-sand-100 pt-5 sm:grid-cols-2 dark:border-ink-800">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-ink-900 dark:text-ivory">{{ __('whatsapp_updates_admin.fallback_title') }}</p>
                        <p class="mt-0.5 text-sm text-ink-500">{{ __('whatsapp_updates_admin.fallback_hint') }}</p>
                    </div>
                    <x-admin.switch :on="$fallback" :label="__('whatsapp_updates_admin.fallback_label')" :disabled="! $canEdit" wire:click="toggleFallback" wire:loading.attr="disabled" wire:target="toggleFallback" />
                </div>
                <form wire:submit="saveQuiet" class="min-w-0">
                    <p class="font-semibold text-ink-900 dark:text-ivory">{{ __('whatsapp_updates_admin.quiet_title') }}</p>
                    <p class="mt-0.5 text-sm text-ink-500">{{ __('whatsapp_updates_admin.quiet_hint') }}</p>
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <label class="min-w-0">
                            <span class="field-label">{{ __('whatsapp_updates_admin.quiet_from') }}</span>
                            <input type="time" wire:model="quietFrom" class="input w-32 tabular-nums" dir="ltr" @disabled(! $canEdit)>
                        </label>
                        <label class="min-w-0">
                            <span class="field-label">{{ __('whatsapp_updates_admin.quiet_to') }}</span>
                            <input type="time" wire:model="quietTo" class="input w-32 tabular-nums" dir="ltr" @disabled(! $canEdit)>
                        </label>
                        @if ($canEdit)
                            <button class="btn-secondary min-h-11" wire:loading.attr="disabled" wire:target="saveQuiet">{{ __('whatsapp_updates_admin.quiet_save') }}</button>
                        @endif
                    </div>
                    @error('quiet')<p class="mt-1 text-sm text-ruby-soft" role="alert">{{ $message }}</p>@enderror
                </form>
            </div>
        </section>

        <section class="card card-pad" aria-labelledby="wa-provider-h">
            <h2 id="wa-provider-h" class="font-display text-xl font-semibold">{{ __('whatsapp_updates_admin.provider_title') }}</h2>
            @if ($provider)
                <p class="mt-2 flex items-center gap-2 text-sm font-medium text-emerald-soft dark:text-emerald-300"><x-icon name="check" class="size-4" />{{ __('whatsapp_updates_admin.provider_on', ['provider' => $providerName]) }}</p>
                <p class="mt-1 text-sm text-ink-500">{{ $needsTemplates ? __('whatsapp_updates_admin.provider_templates') : __('whatsapp_updates_admin.provider_free_text') }}</p>
            @else
                <p class="mt-2 flex items-center gap-2 text-sm font-medium text-ruby-soft dark:text-ruby-300"><x-icon name="alert" class="size-4" />{{ __('whatsapp_updates_admin.provider_none') }}</p>
            @endif
            @if ($providersUrl)
                <a href="{{ $providersUrl }}" wire:navigate class="mt-3 inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-brass-700 underline underline-offset-2 dark:text-brass-300">{{ __('whatsapp_updates_admin.provider_link') }}</a>
            @endif
            <div class="mt-4 border-t border-sand-100 pt-4 dark:border-ink-800">
                <p class="text-sm font-semibold text-ink-900 dark:text-ivory" aria-live="polite">{{ __('whatsapp_updates_admin.ready_count', ['ready' => $readyCount, 'total' => count($events)]) }}</p>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-sand-100 dark:bg-ink-800" aria-hidden="true">
                    <div class="h-full rounded-full bg-emerald-soft transition-all" style="width: {{ count($events) ? round($readyCount / count($events) * 100) : 0 }}%"></div>
                </div>
                <p class="mt-4 text-sm font-semibold text-ink-900 dark:text-ivory">{{ __('whatsapp_updates_admin.privacy_title') }}</p>
                <p class="mt-0.5 text-sm text-ink-500">{{ __('whatsapp_updates_admin.privacy_body') }}</p>
            </div>
        </section>
    </div>

    {{-- Every update: its template, its status, how many went out. --}}
    <section class="card mb-6 overflow-hidden" aria-labelledby="wa-events-h">
        <div class="px-5 pt-5 sm:px-6">
            <h2 id="wa-events-h" class="font-display text-xl font-semibold">{{ __('whatsapp_updates_admin.events_title') }}</h2>
            <p class="mt-1 text-sm text-ink-500">{{ __('whatsapp_updates_admin.events_hint') }}</p>
        </div>
        <ul class="mt-4 divide-y divide-sand-100 dark:divide-ink-800" role="list">
            @foreach ($events as $e)
                <li class="flex flex-col gap-3 px-5 py-4 sm:px-6 lg:grid lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_11rem_6rem_auto] lg:items-center lg:gap-4" wire:key="wa-{{ $e['key'] }}">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 font-semibold text-ink-900 dark:text-ivory">
                            {{ $e['name'] }}
                            @if ($e['urgent'])
                                <span class="rounded-full bg-sky-soft/10 px-2 py-0.5 text-xs font-semibold text-sky-soft ring-1 ring-sky-soft/30 dark:text-sky-300" title="{{ __('whatsapp_updates_admin.urgent_hint') }}">{{ __('whatsapp_updates_admin.urgent') }}</span>
                            @endif
                        </p>
                        <p class="mt-0.5 font-mono text-xs text-ink-400" dir="ltr">{{ $e['key'] }}</p>
                    </div>
                    <div class="min-w-0 text-sm">
                        <span class="sr-only lg:hidden">{{ __('whatsapp_updates_admin.col_template') }}:</span>
                        @if ($e['template']['name'] !== '')
                            <p class="truncate font-mono text-ink-800 dark:text-sand-100" dir="ltr">{{ $e['template']['name'] }}@if ($e['template']['name_ar'] !== '') <span class="text-ink-400">/</span> {{ $e['template']['name_ar'] }}@endif</p>
                            <p class="mt-0.5 text-xs text-ink-500" dir="ltr">{{ __('whatsapp_updates_admin.langs', ['en' => $e['template']['language_en'], 'ar' => $e['template']['language_ar']]) }} · {{ trans_choice('whatsapp_updates_admin.var_count', count($e['template']['variables']), ['count' => count($e['template']['variables'])]) }}</p>
                        @else
                            <p class="text-ink-400">{{ __('whatsapp_updates_admin.no_template') }}</p>
                        @endif
                    </div>
                    <div>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 {{ $chip[$e['status']] }}">
                            <x-icon :name="$icon[$e['status']]" class="size-3.5" />{{ __('whatsapp_updates_admin.status.'.$e['status']) }}
                        </span>
                        @if ($e['status'] === 'rules_off')
                            <a href="{{ $rulesUrl }}" wire:navigate class="mt-1 block text-xs font-semibold text-brass-700 underline underline-offset-2 dark:text-brass-300">{{ __('whatsapp_updates_admin.rules_link') }}</a>
                        @endif
                    </div>
                    <p class="text-sm tabular-nums text-ink-600 dark:text-sand-300"><span class="lg:sr-only">{{ __('whatsapp_updates_admin.col_sent') }}: </span>{{ number_format($e['sent']) }}</p>
                    <div class="flex items-center gap-1 lg:justify-end">
                        <x-admin.switch :on="$e['template']['on']" :label="__('whatsapp_updates_admin.event_switch').' · '.$e['name']" :disabled="! $canEdit" wire:click="toggleEvent('{{ $e['key'] }}')" wire:loading.attr="disabled" wire:target="toggleEvent" />
                        @if ($canEdit)
                            <button type="button" class="btn-secondary min-h-11" wire:click="edit('{{ $e['key'] }}')" wire:loading.attr="disabled" wire:target="edit"><x-icon name="edit" class="size-4" />{{ __('whatsapp_updates_admin.edit') }}</button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- A test of any update, to the person's own number. --}}
    @if ($canEdit)
        <section class="card card-pad mb-6" aria-labelledby="wa-test-h">
            <h2 id="wa-test-h" class="font-display text-xl font-semibold">{{ __('whatsapp_updates_admin.test_title') }}</h2>
            <p class="mt-1 text-sm text-ink-500">{{ __('whatsapp_updates_admin.test_hint') }}</p>
            <form wire:submit="sendTest" class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1.3fr)_9rem_minmax(0,1fr)_auto] sm:items-end">
                <x-admin.field :label="__('whatsapp_updates_admin.test_event')" for="testEvent">
                    <select id="testEvent" wire:model="testEvent" class="input pe-10 rtl:[background-position:left_0.5rem_center]">
                        @foreach ($events as $e)<option value="{{ $e['key'] }}">{{ $e['name'] }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('whatsapp_updates_admin.test_locale')" for="testLocale">
                    <select id="testLocale" wire:model="testLocale" class="input pe-10 rtl:[background-position:left_0.5rem_center]">
                        <option value="ar">{{ __('whatsapp_updates_admin.lang_ar') }}</option>
                        <option value="en">{{ __('whatsapp_updates_admin.lang_en') }}</option>
                    </select>
                </x-admin.field>
                <x-admin.field :label="__('whatsapp_updates_admin.test_number')" for="testNumber">
                    <input id="testNumber" wire:model="testNumber" class="input" dir="ltr" inputmode="tel" autocomplete="tel" placeholder="+974 5555 0123">
                </x-admin.field>
                <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="sendTest"><x-icon name="whatsapp" class="size-4" />{{ __('whatsapp_updates_admin.test_send') }}</button>
            </form>
        </section>
    @endif

    {{-- The template editor: name, languages, variables in order. --}}
    <x-admin.dialog wire:model="showEditor" :title="$editing ? __('whatsapp_updates_admin.form_title', ['name' => collect($events)->firstWhere('key', $editing)['name'] ?? $editing]) : ''" max-width="max-w-xl">
        @if ($editing)
            <form wire:submit="saveTemplate" class="space-y-5">
                <x-admin.field :label="__('whatsapp_updates_admin.form_name')" for="form.name"
                               :hint="match ($provider) { 'meta' => __('whatsapp_updates_admin.form_name_hint_meta'), 'twilio' => __('whatsapp_updates_admin.form_name_hint_twilio'), default => __('whatsapp_updates_admin.form_name_hint') }">
                    <input id="form.name" wire:model="form.name" class="input font-mono" dir="ltr" autocomplete="off" spellcheck="false">
                </x-admin.field>
                <x-admin.field :label="__('whatsapp_updates_admin.form_name_ar')" for="form.name_ar" :hint="__('whatsapp_updates_admin.form_name_ar_hint')">
                    <input id="form.name_ar" wire:model="form.name_ar" class="input font-mono" dir="ltr" autocomplete="off" spellcheck="false">
                </x-admin.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.field :label="__('whatsapp_updates_admin.form_lang_en')" for="form.language_en"><input id="form.language_en" wire:model="form.language_en" class="input font-mono" dir="ltr"></x-admin.field>
                    <x-admin.field :label="__('whatsapp_updates_admin.form_lang_ar')" for="form.language_ar"><input id="form.language_ar" wire:model="form.language_ar" class="input font-mono" dir="ltr"></x-admin.field>
                </div>
                <fieldset>
                    <legend class="field-label">{{ __('whatsapp_updates_admin.form_vars') }}</legend>
                    <p class="text-sm text-ink-500">{{ __('whatsapp_updates_admin.form_vars_hint') }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($allowed as $v)
                            @php $picked = in_array($v, $form['variables'], true); @endphp
                            <button type="button" wire:click="toggleVariable('{{ $v }}')" aria-pressed="{{ $picked ? 'true' : 'false' }}" wire:key="var-{{ $v }}"
                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full border px-4 text-sm transition {{ $picked ? 'border-brass-500 bg-brass-50 font-semibold text-brass-700 dark:bg-brass-500/15 dark:text-brass-300' : 'border-sand-300 bg-white text-ink-700 hover:border-brass-400 dark:border-ink-600 dark:bg-ink-800 dark:text-sand-100' }}">
                                <x-icon :name="$picked ? 'check' : 'plus'" class="size-3.5" />{{ __('whatsapp_updates_admin.vars.'.$v) }}
                            </button>
                        @endforeach
                    </div>
                    <ol class="mt-4 space-y-2">
                        @forelse ($form['variables'] as $i => $v)
                            @php $slot = str_repeat('{', 2).($i + 1).str_repeat('}', 2); @endphp
                            <li class="flex items-center gap-3 rounded-xl border border-sand-200 px-3 py-2 dark:border-ink-700" wire:key="order-{{ $v }}">
                                <span class="rounded-md bg-ink-900 px-2 py-0.5 font-mono text-xs text-ivory dark:bg-sand-100 dark:text-ink-900" dir="ltr">{{ $slot }}</span>
                                <span class="min-w-0 flex-1 text-sm">{{ __('whatsapp_updates_admin.vars.'.$v) }}</span>
                                <button type="button" class="grid size-11 place-items-center rounded-full text-ink-500 hover:bg-sand-100 disabled:opacity-30 dark:hover:bg-ink-800" wire:click="moveVariable({{ $i }}, -1)" @disabled($i === 0) aria-label="{{ __('whatsapp_updates_admin.form_up') }}"><x-icon name="chevron-down" class="size-4 rotate-180" /></button>
                                <button type="button" class="grid size-11 place-items-center rounded-full text-ink-500 hover:bg-sand-100 disabled:opacity-30 dark:hover:bg-ink-800" wire:click="moveVariable({{ $i }}, 1)" @disabled($i === count($form['variables']) - 1) aria-label="{{ __('whatsapp_updates_admin.form_down') }}"><x-icon name="chevron-down" class="size-4" /></button>
                            </li>
                        @empty
                            <li class="text-sm text-ink-400">{{ __('whatsapp_updates_admin.form_vars_empty') }}</li>
                        @endforelse
                    </ol>
                    @error('form.variables')<p class="mt-1 text-sm text-ruby-soft" role="alert">{{ $message }}</p>@enderror
                </fieldset>
                <label class="flex min-h-11 items-center gap-3">
                    <input type="checkbox" wire:model="form.on" class="size-5 rounded border-sand-300 text-brass-600 focus:ring-brass-500">
                    <span class="text-sm font-medium">{{ __('whatsapp_updates_admin.form_on') }}</span>
                </label>
                <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                    <button type="button" class="btn-secondary" @click="requestClose()">{{ __('whatsapp_updates_admin.cancel') }}</button>
                    <button class="btn-primary" wire:loading.attr="disabled" wire:target="saveTemplate"><x-icon name="check" class="size-4" />{{ __('whatsapp_updates_admin.save') }}</button>
                </div>
            </form>
        @endif
    </x-admin.dialog>
</div>

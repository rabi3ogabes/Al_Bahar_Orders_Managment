@php
    $addr = $a->address_snapshot ?? [];
    $parts = collect(['unit_number' => 'Unit', 'building_number' => 'Bldg', 'street_number' => 'St', 'zone_number' => 'Zone'])
        ->map(fn ($label, $k) => ! empty($addr[$k]) ? $label.' '.$addr[$k] : null)->filter()->merge(collect([$addr['area'] ?? null, $addr['city'] ?? null])->filter())->implode(', ');
@endphp
<div class="mx-auto max-w-5xl">
    <a href="{{ route('admin.companies.index') }}" wire:navigate class="mb-4 inline-flex min-h-11 items-center gap-1.5 text-sm text-ink-500 hover:text-brass-600"><x-icon name="chevron-left" class="size-4 rtl-flip" />{{ __('company_admin.back') }}</a>

    <div class="mb-8 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <p class="eyebrow mb-2">{{ __('company_admin.application') }}</p>
            <h1 class="font-display text-3xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ $a->name_en }}</h1>
            @if ($a->name_ar)<p class="mt-1 text-lg text-ink-600 dark:text-sand-200" dir="rtl" lang="ar">{{ $a->name_ar }}</p>@endif
            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink-500">
                <x-admin.status :value="$a->status" />
                <span>{{ __('company_admin.submitted', ['at' => \App\Support\BusinessTime::display($a->submitted_at)]) }}</span>
                @if ($a->company)<a href="{{ route('admin.companies.show', $a->company) }}" wire:navigate class="text-brass-700 hover:underline dark:text-brass-300">{{ __('company_admin.company') }} <x-icon name="arrow-up-right" class="inline size-3.5 rtl-flip" /></a>@endif
            </div>
        </div>
        @if ($canManage && $a->status === 'submitted')
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="open('decline')" class="btn-ghost min-h-11 text-ruby-soft">{{ __('company_admin.decline') }}</button>
                <button type="button" wire:click="open('changes')" class="btn-secondary min-h-11"><x-icon name="edit" class="size-4" />{{ __('company_admin.ask_changes') }}</button>
                <button type="button" wire:click="open('approve')" class="btn-primary min-h-11"><x-icon name="check" class="size-4" />{{ __('company_admin.approve') }}</button>
            </div>
        @endif
    </div>

    @if (in_array($a->status, ['changes_requested', 'declined', 'approved'], true) && ($a->review_note || $a->reviewer))
        <div @class(['card mb-6 p-5 sm:p-6', 'border-ruby-soft/30 bg-ruby-soft/5' => $a->status === 'declined'])>
            <p class="text-xs text-ink-500">{{ __('company_admin.reviewed_by', ['name' => $a->reviewer?->name ?? '—', 'at' => \App\Support\BusinessTime::display($a->reviewed_at)]) }}</p>
            @if ($a->review_note)<p class="mt-2 whitespace-pre-line text-sm text-ink-800 dark:text-sand-100">{{ $a->review_note }}</p>@endif
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3 [&>*]:min-w-0">
        <section class="card p-5 sm:p-6 lg:col-span-2">
            <h2 class="font-display text-xl font-semibold">{{ __('company_admin.details') }}</h2>
            <dl class="mt-5 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.cr_number') }}</dt><dd class="mt-0.5 font-mono" dir="ltr">{{ $a->cr_number }}</dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.monthly_spend') }}</dt><dd class="mt-0.5">{{ __('companies.spend.'.$a->monthly_spend) }}</dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.contact') }}</dt><dd class="mt-0.5">{{ $a->contact_name }}</dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.phone') }}</dt><dd class="mt-0.5"><a href="tel:{{ $a->contact_phone }}" dir="ltr" class="hover:text-brass-600">{{ $a->contact_phone }}</a></dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.email') }}</dt><dd class="mt-0.5 break-all"><a href="mailto:{{ $a->contact_email }}" dir="ltr" class="hover:text-brass-600">{{ $a->contact_email }}</a></dd></div>
                <div><dt class="text-xs text-ink-500">{{ __('company_admin.applicant') }}</dt><dd class="mt-0.5">{{ $a->user?->name }} · <span dir="ltr">{{ $a->user?->phone }}</span></dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-ink-500">{{ __('company_admin.address') }}</dt><dd class="mt-0.5">{{ $parts ?: '—' }}@if (! empty($addr['landmark']))<span class="block text-xs text-ink-500">{{ $addr['landmark'] }}</span>@endif</dd></div>
            </dl>
        </section>
        <section class="card p-5 sm:p-6">
            <h2 class="font-display text-xl font-semibold">{{ __('company_admin.document') }}</h2>
            @if ($documentUrl)
                <a href="{{ $documentUrl }}" target="_blank" rel="noopener noreferrer" class="btn-secondary mt-4 min-h-11 w-full justify-center"><x-icon name="file-text" class="size-4" />{{ __('company_admin.document_open') }}</a>
                <p class="mt-3 text-xs text-ink-500">{{ __('company_admin.document_hint') }}</p>
            @else
                <p class="mt-3 text-sm text-ink-500">{{ __('company_admin.document_none') }}</p>
            @endif
        </section>
    </div>

    <x-admin.dialog wire:model="showDialog" :variant="$dialog === 'approve' ? 'drawer' : 'modal'"
        :title="match ($dialog) { 'approve' => __('company_admin.approve_title'), 'changes' => __('company_admin.changes_title'), default => __('company_admin.decline_title') }"
        :description="$dialog === 'approve' ? __('company_admin.approve_hint') : __('company_admin.reason_hint')">
        <form wire:submit="confirm" class="space-y-5">
            @if ($dialog === 'approve')
                <x-admin.field :label="__('company_admin.discount')" for="discountPercent" required :hint="__('company_admin.terms_hint')">
                    <div class="relative sm:max-w-xs" dir="ltr"><input id="discountPercent" wire:model="discountPercent" class="input pe-12 tabular-nums" inputmode="decimal" dir="ltr"><span class="pointer-events-none absolute top-1/2 end-3.5 -translate-y-1/2 text-xs text-ink-400">%</span></div>
                </x-admin.field>
                <x-admin.field :label="__('company_admin.credit_limit')" for="creditLimit" required>
                    <div class="relative sm:max-w-xs" dir="ltr"><span class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-xs text-ink-400">QAR</span><input id="creditLimit" wire:model="creditLimit" class="input ps-12 tabular-nums" inputmode="decimal" dir="ltr"></div>
                </x-admin.field>
                <x-admin.field :label="__('company_admin.terms')" for="termsDays" required>
                    <select id="termsDays" wire:model="termsDays" class="input pe-10 rtl:[background-position:left_0.5rem_center] sm:max-w-xs">
                        @foreach ($terms as $d)<option value="{{ $d }}">{{ __('company_admin.terms_days', ['days' => $d]) }}</option>@endforeach
                    </select>
                </x-admin.field>
                <label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" wire:model="onAccount" class="checkbox">{{ __('company_admin.on_account_allow') }}</label>
            @else
                <x-admin.field :label="__('company_admin.reason')" for="reason" required><textarea id="reason" wire:model="reason" rows="4" class="input" maxlength="1000"></textarea></x-admin.field>
            @endif
            <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                <button class="{{ $dialog === 'decline' ? 'btn-danger' : 'btn-primary' }} min-h-11" wire:loading.attr="disabled" wire:target="confirm">{{ match ($dialog) { 'approve' => __('company_admin.approve'), 'changes' => __('company_admin.ask_changes'), default => __('company_admin.decline') } }}</button>
            </div>
        </form>
    </x-admin.dialog>
</div>

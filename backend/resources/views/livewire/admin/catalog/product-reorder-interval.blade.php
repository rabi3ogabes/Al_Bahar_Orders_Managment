<form wire:submit="save" class="card card-pad mt-6">
    <div class="grid gap-3 sm:grid-cols-5 sm:items-center sm:gap-6">
        <div class="sm:col-span-3">
            <label for="reorder-days" class="text-sm font-medium text-ink-800 dark:text-sand-100">{{ __('reminders.admin.field_label') }}</label>
            <p class="mt-0.5 text-xs leading-relaxed text-ink-500">{{ __('reminders.admin.field_hint') }}</p>
        </div>
        <div class="sm:col-span-2">
            <div class="flex items-center gap-2">
                <div class="relative w-32" dir="ltr">
                    <input id="reorder-days" wire:model="days" inputmode="numeric" dir="ltr" placeholder="—" class="input pe-12 tabular-nums" @disabled(! $canEdit)>
                    <span class="pointer-events-none absolute top-1/2 end-3 -translate-y-1/2 text-xs text-ink-400">{{ __('org_admin.unit.days') }}</span>
                </div>
                @if ($canEdit)<button class="btn-secondary min-h-11" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" class="size-4" />{{ __('reminders.admin.save') }}</button>@endif
            </div>
            <p class="mt-1.5 text-xs text-ink-400">
                @if ($effective['days']){{ __('reminders.admin.basis_'.$effective['basis']) }}: {{ __('reminders.admin.days', ['days' => $effective['days']]) }}@else{{ __('reminders.admin.basis_none') }}@endif
            </p>
        </div>
    </div>
</form>

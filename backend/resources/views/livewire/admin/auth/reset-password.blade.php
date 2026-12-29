<div>
    @if ($invalid)
        <div class="mb-6 grid size-12 place-items-center rounded-2xl bg-ruby-soft/10 text-ruby-soft"><x-icon name="alert" /></div>
        <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('password_reset.title') }}</h2>
        <p class="mt-3 text-sm text-ink-500 dark:text-ink-400" role="alert">{{ __('password_reset.link_invalid') }}</p>
        <a href="{{ route('admin.password.request') }}" class="btn-primary mt-8 w-full py-3">{{ __('password_reset.request_new_link') }}</a>
    @else
        <div class="mb-6 grid size-12 place-items-center rounded-2xl bg-brass-50 text-brass-600 dark:bg-brass-500/15 dark:text-brass-300"><x-icon name="key" /></div>
        <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('password_reset.new_password_title') }}</h2>
        <p class="mt-3 text-sm text-ink-500 dark:text-ink-400">{{ __('password_reset.new_password_hint') }}</p>
        <p class="mt-4 text-sm text-ink-600 dark:text-ink-300"><span class="text-ink-400">{{ __('password_reset.account') }}:</span> {{ $shownEmail }}</p>

        <form wire:submit="save" class="mt-8 space-y-5" novalidate>
            @include('livewire.admin.auth.partials.new-password-fields')
            <button type="submit" class="btn-primary w-full py-3" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('password_reset.save') }}</span>
                <span wire:loading wire:target="save" class="inline-flex items-center gap-2"><x-icon name="refresh" class="size-4 animate-spin" />{{ __('password_reset.saving') }}</span>
            </button>
        </form>
    @endif

    <p class="mt-10"><a href="{{ route('admin.login') }}" class="inline-flex items-center gap-1.5 text-sm text-ink-500 underline-offset-4 hover:underline"><x-icon name="chevron-left" class="size-4 rtl-flip" />{{ __('password_reset.back_to_sign_in') }}</a></p>
</div>

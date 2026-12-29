<div>
    @if ($step === 'request')
        <p class="eyebrow mb-3">{{ __('admin.staff_access') }}</p>
        <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('password_reset.title') }}</h2>
        <p class="mt-3 text-sm text-ink-500 dark:text-ink-400">{{ __('password_reset.hint') }}</p>

        <form wire:submit="send" class="mt-10 space-y-5" novalidate>
            <x-admin.field :label="__('password_reset.identifier')" for="identifier" required>
                <input id="identifier" type="text" inputmode="email" wire:model="identifier" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus class="input @error('identifier') input-error @enderror" dir="ltr">
            </x-admin.field>
            <button type="submit" class="btn-primary w-full py-3" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="send">{{ __('password_reset.send') }}</span>
                <span wire:loading wire:target="send" class="inline-flex items-center gap-2"><x-icon name="refresh" class="size-4 animate-spin" />{{ __('password_reset.sending') }}</span>
            </button>
        </form>
    @elseif ($step === 'email_sent')
        <div class="mb-6 grid size-12 place-items-center rounded-2xl bg-brass-50 text-brass-600 dark:bg-brass-500/15 dark:text-brass-300"><x-icon name="mail" /></div>
        <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('password_reset.email_sent_title') }}</h2>
        <p class="mt-3 text-sm text-ink-500 dark:text-ink-400" role="status">{{ __('password_reset.email_sent', ['email' => $shownTo, 'minutes' => $linkMinutes]) }}</p>
        <p class="mt-4 rounded-xl border border-sand-200 bg-sand-50 p-3 text-sm text-ink-600 dark:border-ink-700 dark:bg-ink-800 dark:text-sand-200" role="note">{{ __('password_reset.email_sent_tip') }}</p>
        <button type="button" wire:click="restart" class="mt-6 text-sm text-ink-500 underline-offset-4 hover:underline">{{ __('password_reset.use_another') }}</button>
    @elseif ($step === 'code')
        <div class="mb-6 grid size-12 place-items-center rounded-2xl bg-brass-50 text-brass-600 dark:bg-brass-500/15 dark:text-brass-300"><x-icon name="phone" /></div>
        <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('password_reset.code_title') }}</h2>
        <p class="mt-3 text-sm text-ink-500 dark:text-ink-400" role="status">{{ __('password_reset.code_sent', ['phone' => $shownTo, 'minutes' => $codeMinutes]) }}</p>

        <form wire:submit="verify" class="mt-8 space-y-5" novalidate>
            <x-admin.field :label="__('password_reset.code')" for="code">
                <input id="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" autofocus maxlength="6" class="input text-center font-mono text-2xl tracking-[0.5em] @error('code') input-error @enderror" dir="ltr">
            </x-admin.field>
            <button type="submit" class="btn-primary w-full py-3" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="verify">{{ __('password_reset.verify') }}</span>
                <span wire:loading wire:target="verify" class="inline-flex items-center gap-2"><x-icon name="refresh" class="size-4 animate-spin" />{{ __('password_reset.verifying') }}</span>
            </button>
        </form>
        @if ($notice)
            <p class="mt-4 text-sm text-emerald-soft dark:text-emerald-300" role="status">{{ $notice }}</p>
        @endif
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
            <button type="button" wire:click="resend" wire:loading.attr="disabled" class="text-ink-500 underline-offset-4 hover:underline">{{ __('password_reset.resend') }}</button>
            <button type="button" wire:click="restart" class="text-ink-500 underline-offset-4 hover:underline">{{ __('password_reset.use_another') }}</button>
        </div>
    @else
        <div class="mb-6 grid size-12 place-items-center rounded-2xl bg-brass-50 text-brass-600 dark:bg-brass-500/15 dark:text-brass-300"><x-icon name="key" /></div>
        <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('password_reset.new_password_title') }}</h2>
        <p class="mt-3 text-sm text-ink-500 dark:text-ink-400">{{ __('password_reset.new_password_hint') }}</p>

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

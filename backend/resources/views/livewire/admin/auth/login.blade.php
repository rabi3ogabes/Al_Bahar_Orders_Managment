<div>
    <p class="eyebrow mb-3">{{ __('admin.staff_access') }}</p>
    <h2 class="font-display text-4xl font-semibold tracking-tight text-ink-900 dark:text-ivory">{{ __('admin.welcome_back') }}</h2>
    <p class="mt-3 text-sm text-ink-500 dark:text-ink-400">{{ __('admin.sign_in_hint') }}</p>
    @if (session('status'))
        <p class="mt-6 flex items-start gap-2 rounded-xl border border-emerald-soft/30 bg-emerald-soft/5 p-3 text-sm text-emerald-soft dark:text-emerald-300" role="status"><x-icon name="check" class="mt-0.5 size-4 shrink-0" />{{ session('status') }}</p>
    @endif

    <form wire:submit="login" class="mt-10 space-y-5" novalidate>
        <x-admin.field :label="__('branch_access.sign_in_identifier')" for="email" required>
            <input id="email" type="text" inputmode="email" wire:model="email" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus class="input @error('email') input-error @enderror" dir="ltr">
        </x-admin.field>
        <x-admin.field :label="__('admin.password')" for="password" required>
            <div x-data="{ show: false }" class="relative">
                <input id="password" :type="show ? 'text' : 'password'" wire:model="password" autocomplete="current-password" class="input pe-11 @error('password') input-error @enderror" dir="ltr">
                <button type="button" @click="show = !show" class="absolute inset-y-0 end-0 grid w-11 place-items-center text-ink-400 hover:text-ink-700" :aria-label="show ? '{{ __('admin.hide_password') }}' : '{{ __('admin.show_password') }}'"><x-icon name="eye" class="size-4" /></button>
            </div>
        </x-admin.field>
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <label class="flex items-center gap-2.5 text-sm text-ink-600 dark:text-ink-300">
                <input type="checkbox" wire:model="remember" class="checkbox"> {{ __('admin.remember_me') }}
            </label>
            <a href="{{ route('admin.password.request') }}" class="text-sm font-medium text-brass-600 underline-offset-4 hover:underline dark:text-brass-300">{{ __('password_reset.link') }}</a>
        </div>
        <button type="submit" class="btn-primary w-full py-3" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">{{ __('admin.sign_in') }}</span>
            <span wire:loading wire:target="login" class="inline-flex items-center gap-2"><x-icon name="refresh" class="size-4 animate-spin" />{{ __('admin.signing_in') }}</span>
        </button>
    </form>
    <p class="mt-10 flex items-center gap-2 text-xs text-ink-400"><x-icon name="lock" class="size-3.5" />{{ __('admin.secure_notice') }}</p>
</div>

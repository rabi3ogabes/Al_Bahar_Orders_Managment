{{-- The new password and its confirmation, shared by the "forgot password" code path and the e-mail link page. --}}
<x-admin.field :label="__('admin.new_password')" for="password" :hint="__('admin.password_policy')" required>
    <div x-data="{ show: false }" class="relative">
        <input id="password" :type="show ? 'text' : 'password'" wire:model="password" autocomplete="new-password" autofocus class="input pe-11 @error('password') input-error @enderror" dir="ltr">
        <button type="button" @click="show = !show" class="absolute inset-y-0 end-0 grid w-11 place-items-center text-ink-400 hover:text-ink-700" :aria-label="show ? @js(__('admin.hide_password')) : @js(__('admin.show_password'))"><x-icon name="eye" class="size-4" /></button>
    </div>
</x-admin.field>
<x-admin.field :label="__('admin.confirm_password')" for="password_confirmation" required>
    <input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" class="input @error('password_confirmation') input-error @enderror" dir="ltr">
</x-admin.field>

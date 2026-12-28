<div>
    <x-admin.page-header :title="__('site_icon_admin.title')" :eyebrow="__('nav.organization')" :description="__('site_icon_admin.hint')" />

    <div class="grid gap-6 lg:grid-cols-2 [&>*]:min-w-0">
        <section class="card card-pad" aria-labelledby="icon-now">
            <h2 id="icon-now" class="font-display text-xl font-semibold">{{ __('site_icon_admin.now') }}</h2>
            <p class="mt-1 text-sm text-ink-500">{{ $custom ? __('site_icon_admin.now_custom') : __('site_icon_admin.now_original') }}</p>
            <div class="mt-5 flex flex-wrap items-end gap-6 text-center text-xs text-ink-500">
                <div><img src="{{ $current }}" alt="" class="mx-auto size-28 rounded-3xl object-cover shadow-sm"><p class="mt-2">{{ __('site_icon_admin.home_screen') }}</p></div>
                <div><img src="{{ $mark }}" alt="" class="mx-auto size-12 rounded-full"><p class="mt-2">{{ __('site_icon_admin.dashboard') }}</p></div>
                <div><img src="{{ $favicon }}" alt="" class="mx-auto size-8"><p class="mt-2">{{ __('site_icon_admin.tab') }}</p></div>
            </div>
            @if ($custom)
                <button type="button" class="btn-ghost mt-6 min-h-11" wire:click="restore" wire:confirm="{{ __('site_icon_admin.restore_q') }}" wire:loading.attr="disabled">{{ __('site_icon_admin.restore') }}</button>
            @endif
        </section>

        <form wire:submit="save" class="card card-pad space-y-5">
            <h2 class="font-display text-xl font-semibold">{{ __('site_icon_admin.change') }}</h2>
            <x-admin.image-input model="image" :file="$image" :label="__('site_icon_admin.picture')" :hint="__('site_icon_admin.picture_hint')" :max-kb="4096" class="max-w-52" />
            <x-admin.field :label="__('site_icon_admin.background')" for="background" :hint="__('site_icon_admin.background_hint')">
                <input id="background" type="color" wire:model="background" class="h-11 w-20 cursor-pointer rounded-lg border border-sand-300 bg-transparent p-1 dark:border-ink-600">
            </x-admin.field>
            <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="save,image">{{ __('site_icon_admin.save') }}</button>
        </form>
    </div>

    <div class="mt-6 rounded-2xl bg-brass-500/10 px-5 py-4 text-sm text-ink-700 dark:text-sand-100">
        <p class="font-medium">{{ __('site_icon_admin.apps_title') }}</p>
        <p class="mt-1 text-ink-600 dark:text-ink-300">{{ __('site_icon_admin.apps_body') }}</p>
    </div>
</div>

<div>
    <x-admin.page-header :title="__('site_icon_admin.title')" :eyebrow="__('nav.organization')" :description="__('site_icon_admin.hint')" />

    <section class="card card-pad mb-6" aria-labelledby="icon-ready">
        <h2 id="icon-ready" class="font-display text-xl font-semibold">{{ __('site_icon_admin.ready') }}</h2>
        <p class="mt-1 text-sm text-ink-500">{{ __('site_icon_admin.ready_hint') }}</p>
        <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-6">
            @foreach ($choices as $key => $src)
                @php $on = $active === $key; @endphp
                {{-- The key carries the state, so a button whose action or question went away is made anew instead of keeping the old one. --}}
                <button type="button" wire:key="icon-{{ $key }}-{{ $on ? 'on' : 'off' }}-{{ $active === 'own' ? 'ask' : 'go' }}" aria-pressed="{{ $on ? 'true' : 'false' }}" data-icon-choice="{{ $key }}"
                        @if (! $on) wire:click="{{ $key === 'original' ? 'restore' : "choose('$key')" }}" @endif
                        @if ($active === 'own') wire:confirm="{{ __('site_icon_admin.replace_own_q') }}" @endif
                        wire:loading.attr="disabled" wire:target="choose,restore,save"
                        class="flex flex-col items-center gap-3 rounded-2xl border p-4 text-center transition focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-60 {{ $on ? 'cursor-default border-brass-500 bg-brass-500/5 ring-1 ring-brass-500' : 'cursor-pointer border-sand-200 hover:border-brass-400 dark:border-ink-700' }}">
                    <img src="{{ $src }}" alt="" width="96" height="96" class="size-20 rounded-2xl object-cover shadow-sm sm:size-24">
                    <span class="text-sm font-medium text-ink-900 dark:text-sand-100">{{ __('site_icon_admin.preset_'.$key) }}</span>
                    <span class="{{ $on ? 'badge-success' : 'text-xs text-ink-500' }}">{{ $on ? __('site_icon_admin.in_use') : __('site_icon_admin.use') }}</span>
                </button>
            @endforeach
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2 [&>*]:min-w-0">
        <section class="card card-pad" aria-labelledby="icon-now">
            <h2 id="icon-now" class="font-display text-xl font-semibold">{{ __('site_icon_admin.now') }}</h2>
            <p class="mt-1 text-sm text-ink-500">{{ $active === 'own' ? __('site_icon_admin.now_custom') : __('site_icon_admin.preset_'.$active) }}</p>
            <div class="mt-5 flex flex-wrap items-end gap-6 text-center text-xs text-ink-500">
                <div><img src="{{ $current }}" alt="" class="mx-auto size-28 rounded-3xl object-cover shadow-sm"><p class="mt-2">{{ __('site_icon_admin.home_screen') }}</p></div>
                <div><img src="{{ $mark }}" alt="" class="mx-auto size-12 rounded-full"><p class="mt-2">{{ __('site_icon_admin.dashboard') }}</p></div>
                <div><img src="{{ $favicon }}" alt="" class="mx-auto size-8"><p class="mt-2">{{ __('site_icon_admin.tab') }}</p></div>
            </div>
        </section>

        <form wire:submit="save" class="card card-pad space-y-5">
            <h2 class="font-display text-xl font-semibold">{{ __('site_icon_admin.own') }}</h2>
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

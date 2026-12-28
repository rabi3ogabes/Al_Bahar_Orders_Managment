@php
    $card = 'relative block cursor-pointer rounded-2xl border border-sand-200 p-4 transition hover:border-brass-400 has-checked:border-brass-500 has-checked:bg-brass-500/5 has-checked:ring-1 has-checked:ring-brass-500 has-focus-visible:ring-2 has-focus-visible:ring-brass-500 has-disabled:cursor-not-allowed has-disabled:opacity-60 dark:border-ink-700';
    $segment = 'inline-flex min-h-11 items-center justify-center rounded-[0.65rem] px-3 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2';
@endphp
<div x-data="{
        lang: @js(app()->getLocale() === 'ar' ? 'ar' : 'en'), dark: false,
        max: { title: {{ $limits['title'] }}, body: {{ $limits['body'] }} },
        val(f) { const v = this.$wire.form[f]; return typeof v === 'string' ? v : ''; },
        len(f) { return Array.from(this.val(f)).length; },
        plain(f) { return this.val(f).replace(/<\/?[a-z!][^>]*>/gi, '').replace(/\s+/g, ' ').trim(); },
        get only() { return this.$wire.form.layout === 'image_only' || (this.plain('title_' + this.lang) === '' && this.plain('body_' + this.lang) === ''); },
     }">
    <x-admin.page-header :title="__('intro_welcome_admin.title')" :eyebrow="__('nav.organization')" :description="__('intro_welcome_admin.hint')">
        <x-slot:actions>
            <span class="{{ $live ? 'badge-success' : 'badge-neutral' }}" data-live="{{ $live ? '1' : '0' }}">{{ $live ? __('intro_welcome_admin.live') : __('intro_welcome_admin.not_live') }}</span>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start">
        <form wire:submit="save" class="min-w-0">
            <fieldset class="space-y-6" @disabled(! $canEdit)>
                <legend class="sr-only">{{ __('intro_welcome_admin.title') }}</legend>

                <section class="card card-pad">
                    <x-admin.toggle :label="__('intro_welcome_admin.switch')" :hint="__('intro_welcome_admin.switch_hint')" wire:model="form.enabled" />

                    <h2 id="iw-layout" class="mt-6 font-display text-lg font-semibold">{{ __('intro_welcome_admin.layout') }}</h2>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2" role="radiogroup" aria-labelledby="iw-layout">
                        @foreach (\App\Domain\Branding\Services\IntroWelcomeService::LAYOUTS as $layout)
                            <label class="{{ $card }}" wire:key="iw-{{ $layout }}">
                                <input type="radio" name="iw-layout" value="{{ $layout }}" wire:model="form.layout" class="sr-only">
                                <span class="flex items-center gap-2 text-sm font-semibold text-ink-900 dark:text-sand-100"><x-icon name="{{ $layout === 'image_only' ? 'image' : 'file-text' }}" class="size-4" />{{ __('intro_welcome_admin.layout_'.$layout) }}</span>
                                <span class="mt-1 block text-xs leading-relaxed text-ink-500">{{ __('intro_welcome_admin.layout_'.$layout.'_hint') }}</span>
                            </label>
                        @endforeach
                    </div>
                </section>

                <section class="card card-pad" aria-labelledby="iw-pictures">
                    <h2 id="iw-pictures" class="font-display text-lg font-semibold">{{ __('intro_welcome_admin.pictures') }}</h2>
                    <p class="mt-1 text-sm text-ink-500" x-text="$wire.form.layout === 'image_only' ? @js(__('intro_welcome_admin.best_image_only')) : @js(__('intro_welcome_admin.best_image_text'))">{{ __('intro_welcome_admin.best_'.$form['layout']) }}</p>
                    <div class="mt-5 grid gap-6 sm:grid-cols-2">
                        <div class="min-w-0">
                            <x-admin.image-input model="image" :file="$image" :current="$stored" :label="__('intro_welcome_admin.picture')" :hint="__('intro_welcome_admin.picture_hint')" :max-kb="\App\Domain\Branding\Services\IntroWelcomeService::MAX_KB" ratio="4 / 5" class="max-w-56" />
                            @if ($image)
                                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-ink-600 dark:text-sand-200" role="status">{{ __('intro_welcome_admin.pending') }}
                                    <button type="button" class="btn-ghost btn-sm" wire:click="discard('image')">{{ __('intro_welcome_admin.discard') }}</button></p>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <x-admin.image-input model="image_ar" :file="$image_ar" :current="$storedAr" :label="__('intro_welcome_admin.picture_ar')" :hint="__('intro_welcome_admin.picture_ar_hint')" :max-kb="\App\Domain\Branding\Services\IntroWelcomeService::MAX_KB" ratio="4 / 5" class="max-w-56" />
                            @if ($image_ar)
                                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-ink-600 dark:text-sand-200" role="status">{{ __('intro_welcome_admin.pending') }}
                                    <button type="button" class="btn-ghost btn-sm" wire:click="discard('image_ar')">{{ __('intro_welcome_admin.discard') }}</button></p>
                            @elseif ($dropArabic)
                                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-ink-600 dark:text-sand-200" role="status">{{ __('intro_welcome_admin.removed_ar') }}
                                    <button type="button" class="btn-ghost btn-sm" wire:click="$set('dropArabic', false)">{{ __('intro_welcome_admin.discard') }}</button></p>
                            @elseif ($storedAr && $canEdit)
                                <button type="button" class="btn-ghost btn-sm mt-2 text-ruby-soft" wire:click="$set('dropArabic', true)"><x-icon name="trash" class="size-4" />{{ __('intro_welcome_admin.remove_ar') }}</button>
                            @endif
                        </div>
                    </div>
                </section>

                <section class="card card-pad" aria-labelledby="iw-texts" x-show="$wire.form.layout !== 'image_only'">
                    <h2 id="iw-texts" class="font-display text-lg font-semibold">{{ __('intro_welcome_admin.texts') }}</h2>
                    <p class="mt-1 text-sm text-ink-500">{{ __('intro_welcome_admin.texts_hint') }}</p>
                    <div class="mt-5 grid gap-8 md:grid-cols-2">
                        @foreach (['en' => 'ltr', 'ar' => 'rtl'] as $code => $dir)
                            <div class="min-w-0 space-y-4" wire:key="iw-text-{{ $code }}" x-on:focusin="lang = '{{ $code }}'">
                                <span class="badge-neutral" lang="{{ $code }}">{{ __('intro_admin.language.'.$code) }}</span>
                                @foreach (['title', 'body'] as $part)
                                    @php $f = $part.'_'.$code; @endphp
                                    <div>
                                        <div class="flex items-baseline justify-between gap-3">
                                            <label for="iw-{{ $f }}" class="field-label !mb-1.5">{{ __('intro_admin.'.$part.'_label') }}</label>
                                            <span class="text-xs tabular-nums text-ink-400" dir="ltr" x-text="len('{{ $f }}') + ' / ' + max.{{ $part }}" aria-hidden="true"></span>
                                        </div>
                                        @if ($part === 'title')
                                            <input id="iw-{{ $f }}" type="text" wire:model="form.{{ $f }}" dir="{{ $dir }}" lang="{{ $code }}" maxlength="{{ $limits[$part] }}" autocomplete="off" class="input @error('form.'.$f) input-error @enderror">
                                        @else
                                            <textarea id="iw-{{ $f }}" rows="3" wire:model="form.{{ $f }}" dir="{{ $dir }}" lang="{{ $code }}" maxlength="{{ $limits[$part] }}" @keydown.enter.prevent class="input resize-none leading-relaxed @error('form.'.$f) input-error @enderror"></textarea>
                                        @endif
                                        @error('form.'.$f)<p class="field-error" role="alert">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </section>
            </fieldset>

            @if ($canEdit)
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="save,image,image_ar">{{ __('intro_welcome_admin.save') }}</button>
                </div>
            @else
                <p class="mt-6 text-sm text-ink-500">{{ __('intro_welcome_admin.read_only') }}</p>
            @endif
        </form>

        {{-- The page as a phone shows it: a 390 x 844 screen drawn in cqw units, so it keeps its proportions at any width. --}}
        <aside class="card card-pad min-w-0 lg:sticky lg:top-6" aria-labelledby="iw-preview">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="iw-preview" class="font-display text-lg font-semibold">{{ __('intro_welcome_admin.preview') }}</h2>
                <div class="flex gap-2">
                    <div class="inline-flex rounded-xl border border-sand-300 bg-sand-50 p-0.5 dark:border-ink-600 dark:bg-ink-800">
                        @foreach (['ar' => 'ع', 'en' => 'EN'] as $code => $short)
                            <button type="button" class="{{ $segment }}" :aria-pressed="lang === '{{ $code }}'" aria-label="{{ __('intro_admin.language.'.$code) }}" @click="lang = '{{ $code }}'"
                                    :class="lang === '{{ $code }}' ? 'bg-white text-ink-900 shadow-sm dark:bg-ink-700 dark:text-ivory' : 'text-ink-500'">{{ $short }}</button>
                        @endforeach
                    </div>
                    <button type="button" class="{{ $segment }} border border-sand-300 text-ink-600 dark:border-ink-600 dark:text-sand-200" :aria-pressed="dark" aria-label="{{ __('intro_admin.theme_dark') }}" @click="dark = ! dark"><x-icon name="moon" class="size-4" /></button>
                </div>
            </div>
            <div class="mx-auto mt-5 w-full max-w-[17rem]" style="container-type: inline-size" aria-hidden="true" data-intro-preview>
                @foreach (['en' => 'ltr', 'ar' => 'rtl'] as $code => $dir)
                    <div x-show="lang === '{{ $code }}'" @if (app()->getLocale() !== $code) x-cloak @endif wire:key="iw-phone-{{ $code }}" dir="{{ $dir }}" lang="{{ $code }}"
                         class="flex flex-col overflow-hidden border {{ $code === 'ar' ? 'font-arabic' : 'font-sans' }}" style="aspect-ratio: 390 / 844; border-radius: 10cqw; padding: 10cqw 0 6cqw"
                         :class="dark ? 'border-[#3A2E34] bg-[#181115] text-[#F1ECE3]' : 'border-[#E4D6DB] bg-[#FCF9FA] text-[#2A1A20]'">
                        <div class="flex items-center justify-between" style="padding: 0 6cqw 3cqw; font-size: 3.4cqw">
                            <span class="opacity-70">{{ $code === 'ar' ? 'English' : 'العربية' }}</span><span class="opacity-70">{{ $code === 'ar' ? 'تخطٍّ' : 'Skip' }}</span>
                        </div>
                        <div class="flex min-h-0 flex-1 flex-col items-center justify-center" style="padding: 0 6.2cqw">
                            @if ($preview[$code])
                                <img x-show="only" src="{{ $preview[$code] }}" alt="" class="max-h-full max-w-full" style="border-radius: 5cqw">
                                <img x-show="! only" src="{{ $preview[$code] }}" alt="" class="w-full object-cover" style="height: 91cqw; border-radius: 50% 50% 0 0 / 46% 46% 0 0">
                            @else
                                <div class="flex w-full items-center justify-center text-center opacity-60" :class="dark ? 'bg-white/10' : 'bg-[#F0E4E8]'" :style="only ? 'height: 100%; border-radius: 5cqw' : 'height: 91cqw; border-radius: 50% 50% 0 0 / 46% 46% 0 0'"><span style="font-size: 3.6cqw; padding: 6cqw">{{ __('intro_welcome_admin.preview_empty') }}</span></div>
                            @endif
                            <div x-show="! only" class="w-full text-center" style="padding-top: 6cqw">
                                <p class="m-0 font-bold" style="font-size: 7.2cqw; line-height: 1.15; overflow-wrap: anywhere" x-show="plain('title_{{ $code }}') !== ''" x-text="plain('title_{{ $code }}')"></p>
                                <p class="m-0 opacity-70" style="font-size: 4.1cqw; line-height: 1.5; padding-top: 2cqw; overflow-wrap: anywhere" x-show="plain('body_{{ $code }}') !== ''" x-text="plain('body_{{ $code }}')"></p>
                            </div>
                        </div>
                        <div class="flex items-center justify-center" style="gap: 2cqw; padding: 4cqw 0">
                            @for ($d = 0; $d < 4; $d++)<span class="rounded-full" style="height: 2cqw; width: {{ $d === 0 ? '5.6cqw' : '2cqw' }}" :class="dark ? '{{ $d === 0 ? 'bg-[#E58AA5]' : 'bg-[#3A2E34]' }}' : '{{ $d === 0 ? 'bg-[#B3254F]' : 'bg-[#EADDE2]' }}'"></span>@endfor
                        </div>
                        <div class="flex items-center justify-center font-semibold text-white" style="margin: 0 6.2cqw; height: 13cqw; border-radius: 4cqw; font-size: 4cqw; background: #8A1538">{{ $code === 'ar' ? 'التالي' : 'Next' }}</div>
                    </div>
                @endforeach
            </div>
        </aside>
    </div>

    <div class="mt-6 rounded-2xl bg-brass-500/10 px-5 py-4 text-sm text-ink-700 dark:text-sand-100">
        <p class="font-medium">{{ __('intro_welcome_admin.who_title') }}</p>
        <p class="mt-1 text-ink-600 dark:text-ink-300">{{ __('intro_welcome_admin.who_body') }}</p>
        <a href="{{ route('admin.settings.index') }}" class="mt-2 inline-block underline underline-offset-2" wire:navigate>{{ __('intro_welcome_admin.slides_link') }}</a>
    </div>
</div>

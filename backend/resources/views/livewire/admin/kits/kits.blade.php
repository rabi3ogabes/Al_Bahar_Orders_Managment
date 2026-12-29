@use('App\Domain\Kits\Models\Kit')
@use('App\Support\BusinessTime')
@php
    $badge = [Kit::LIVE => 'badge-success', Kit::SCHEDULED => 'badge-info', Kit::OFF => 'badge-neutral', Kit::ENDED => 'badge-danger'];
    $filters = collect(\App\Livewire\Admin\Kits\KitIndex::FILTERS)->mapWithKeys(fn ($f) => [$f => ['gift', __('kits.admin.filter_'.$f)]])->all();
@endphp
<div>
    <x-admin.page-header :title="__('kits.admin.title')" :eyebrow="__('nav.marketing')" :description="__('kits.admin.hint')">
        <x-slot:actions>
            @if ($canCreate)
                <button type="button" wire:click="create" class="btn-primary"><x-icon name="plus" class="size-4" />{{ __('kits.admin.new') }}</button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-kit-kpis>
        <x-admin.kpi :label="__('kits.admin.kpi_live')" :note="__('kits.admin.kpi_live_note')" :value="$kpis['live']" icon="gift" tone="brass" />
        <x-admin.kpi :label="__('kits.admin.kpi_sold')" :note="__('kits.admin.kpi_30d')" :value="$kpis['sold']" icon="package" />
        <x-admin.kpi :label="__('kits.admin.kpi_revenue')" :note="__('kits.admin.kpi_orders', ['n' => $kpis['orders']])" :value="$kpis['revenue']->format()" icon="wallet" />
        <x-admin.kpi :label="__('kits.admin.kpi_saved')" :note="__('kits.admin.kpi_saved_note')" :value="$kpis['saved']->format()" icon="tag" />
    </div>

    <x-admin.tabs :tabs="$filters" :current="$filterState" model="filterState" />

    <div class="card">
        <x-admin.toolbar>
            <x-admin.search :placeholder="__('kits.admin.search')" />
        </x-admin.toolbar>

        @if ($rows->isEmpty())
            <x-admin.empty :title="__('kits.admin.empty')" :description="__('kits.admin.empty_hint')" icon="gift" />
        @else
            <ul class="divide-y divide-sand-100 dark:divide-ink-800">
                @foreach ($rows as $r)
                    @php $phase = $r->phase($now); @endphp
                    <li wire:key="kit-{{ $r->id }}" class="flex flex-wrap items-center gap-4 p-4 sm:p-5">
                        <div class="size-14 shrink-0 overflow-hidden rounded-xl bg-sand-100 dark:bg-ink-800">
                            @if ($img = $r->imageUrls()[0] ?? null)<img src="{{ $img }}" alt="" class="size-full object-cover" loading="lazy">@else<span class="grid size-full place-items-center text-ink-400"><x-icon name="gift" /></span>@endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="truncate font-display text-lg font-semibold text-ink-900 dark:text-ivory">{{ $r->localized('name') }}</h2>
                                <span class="{{ $badge[$phase] }}"><span class="size-1.5 rounded-full bg-current opacity-70"></span>{{ __('kits.admin.phase_'.$phase) }}</span>
                                @if ($r->show_on_home)<span class="badge-neutral"><x-icon name="home" class="size-3" />{{ __('kits.admin.on_home') }}</span>@endif
                            </div>
                            <p class="mt-1 text-xs text-ink-500">
                                {{ $r->pricing_type === Kit::FIXED ? __('kits.admin.rule_fixed', ['price' => \App\Support\Money::of((string) $r->price)->format()]) : __('kits.admin.rule_percent', ['n' => rtrim(rtrim((string) $r->percent_off, '0'), '.')]) }}
                                · {{ trans_choice('kits.admin.n_components', $r->items_count, ['n' => $r->items_count]) }}
                                @if ($r->per_customer_limit) · {{ __('kits.admin.limit_n', ['n' => $r->per_customer_limit]) }}@endif
                                @if ($r->ends_at) · {{ __('kits.admin.until', ['date' => BusinessTime::display($r->ends_at, 'd M Y, H:i')]) }}@endif
                            </p>
                        </div>
                        <dl class="grid grid-cols-3 gap-4 text-end text-xs" data-kit-stats>
                            <div><dt class="text-ink-500">{{ __('kits.admin.sold') }}</dt><dd class="font-display text-lg font-semibold tabular-nums">{{ (int) $r->sold }}</dd></div>
                            <div><dt class="text-ink-500">{{ __('kits.admin.revenue') }}</dt><dd class="font-semibold tabular-nums"><x-admin.money :value="(string) $r->revenue" /></dd></div>
                            <div><dt class="text-ink-500">{{ __('kits.admin.saved') }}</dt><dd class="font-semibold tabular-nums"><x-admin.money :value="(string) $r->saved" /></dd></div>
                        </dl>
                        <div class="flex flex-wrap items-center gap-1">
                            @if ($canEdit && $phase !== Kit::ENDED)
                                <x-admin.switch :on="$r->is_active" :label="$r->is_active ? __('kits.admin.switch_off') : __('kits.admin.switch_on')" wire:click="toggle('{{ $r->id }}')" wire:loading.attr="disabled" wire:target="toggle('{{ $r->id }}')" />
                            @endif
                            <button type="button" wire:click="edit('{{ $r->id }}')" class="btn-ghost btn-sm min-h-11"><x-icon name="edit" class="size-4" />{{ $canEdit ? __('admin.edit') : __('kits.admin.view') }}</button>
                            @if ($canDelete && (int) $r->any_sales === 0)
                                <button type="button" wire:click="askDelete('{{ $r->id }}')" class="btn-ghost btn-sm min-h-11 text-ruby-soft"><x-icon name="trash" class="size-4" />{{ __('admin.delete') }}</button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($rows->hasPages())<div class="border-t border-sand-100 p-4 dark:border-ink-800">{{ $rows->links('components.admin.pagination') }}</div>@endif
    </div>

    <x-admin.dialog wire:model.live="showEditor" :title="$editingId ? __('kits.admin.edit_title') : __('kits.admin.new_title')" :description="__('kits.admin.editor_hint')" max-width="max-w-4xl">
        @if ($editor)
            @php $type = $form['pricing_type'] ?? Kit::PERCENT; @endphp
            <form wire:submit="save" class="space-y-8" data-kit-editor>
                <section aria-labelledby="k1" class="space-y-4">
                    <h3 id="k1" class="font-display text-lg font-semibold">1 · {{ __('kits.admin.s_basics') }}</h3>
                    <div class="grid gap-4 sm:grid-cols-2 [&>*]:min-w-0">
                        <x-admin.field :label="__('kits.admin.name_en')" for="kit-name-en" error="form.name_en" required><input id="kit-name-en" wire:model="form.name_en" class="input" dir="ltr" maxlength="255" placeholder="Kitchen starter kit"></x-admin.field>
                        <x-admin.field :label="__('kits.admin.name_ar')" for="kit-name-ar" error="form.name_ar" required><input id="kit-name-ar" wire:model="form.name_ar" class="input" dir="rtl" maxlength="255" placeholder="باقة المطبخ الأساسية"></x-admin.field>
                        <x-admin.field :label="__('kits.admin.description_en')" for="kit-desc-en" error="form.description_en"><textarea id="kit-desc-en" wire:model="form.description_en" class="input min-h-24" dir="ltr" maxlength="4000"></textarea></x-admin.field>
                        <x-admin.field :label="__('kits.admin.description_ar')" for="kit-desc-ar" error="form.description_ar"><textarea id="kit-desc-ar" wire:model="form.description_ar" class="input min-h-24" dir="rtl" maxlength="4000"></textarea></x-admin.field>
                        <x-admin.field :label="__('kits.admin.slug')" for="kit-slug" error="form.slug" :hint="__('kits.admin.slug_hint')"><input id="kit-slug" wire:model="form.slug" class="input font-mono" dir="ltr" maxlength="100"></x-admin.field>
                    </div>
                    <div>
                        <p class="mb-2 text-sm font-medium">{{ __('kits.admin.images') }}</p>
                        <div class="flex flex-wrap gap-3">
                            @foreach ($editor['images'] as $n => $url)
                                <div class="relative size-24 overflow-hidden rounded-xl border border-sand-200 dark:border-ink-700" wire:key="img-{{ $n }}">
                                    <img src="{{ $url }}" alt="" class="size-full object-cover">
                                    <button type="button" wire:click="removeImage({{ $n }})" class="absolute end-1 top-1 grid size-7 place-items-center rounded-full bg-ink-900/70 text-ivory" aria-label="{{ __('kits.admin.remove_image') }}"><x-icon name="x" class="size-4" /></button>
                                </div>
                            @endforeach
                            @foreach ($editor['uploads'] as $n => $url)
                                <div class="size-24 overflow-hidden rounded-xl border border-brass-400" wire:key="up-{{ $n }}"><img src="{{ $url }}" alt="" class="size-full object-cover"></div>
                            @endforeach
                            <label class="grid size-24 cursor-pointer place-items-center rounded-xl border border-dashed border-sand-300 text-center text-xs text-ink-500 dark:border-ink-600">
                                <span><x-icon name="plus" class="mx-auto size-5" />{{ __('kits.admin.add_images') }}</span>
                                <input type="file" wire:model="uploads" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
                            </label>
                        </div>
                        @error('uploads.*')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-ink-500">{{ __('kits.admin.images_hint') }}</p>
                    </div>
                </section>

                <section aria-labelledby="k2" class="space-y-4">
                    <h3 id="k2" class="font-display text-lg font-semibold">2 · {{ __('kits.admin.components') }}</h3>
                    <p class="text-sm text-ink-500">{{ __('kits.admin.components_hint') }}</p>
                    <div class="relative">
                        <input type="search" wire:model.live.debounce.250ms="productSearch" placeholder="{{ __('kits.admin.search_products') }}" class="input" autocomplete="off" aria-label="{{ __('kits.admin.search_products') }}">
                        @if ($editor['matches']->isNotEmpty())
                            <ul class="absolute inset-x-0 top-full z-10 mt-1 max-h-72 overflow-auto rounded-xl border border-sand-200 bg-white shadow-lg dark:border-ink-700 dark:bg-ink-900">
                                @foreach ($editor['matches'] as $m)
                                    <li><button type="button" wire:click="addVariant('{{ $m['variant_id'] }}')" class="flex w-full items-center gap-3 px-3 py-2 text-start hover:bg-sand-50 dark:hover:bg-ink-800">
                                        @if ($m['image'])<img src="{{ $m['image'] }}" alt="" class="size-9 rounded-lg object-cover">@endif
                                        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ $m['name'] }}</span><span class="block text-xs text-ink-500"><span dir="ltr" class="font-mono">{{ $m['sku'] }}</span>@if ($m['variant']) · {{ $m['variant'] }}@endif</span></span>
                                        <x-icon name="plus" class="size-4 text-brass-600" />
                                    </button></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    @error('items')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    @if ($items === [])
                        <p class="rounded-xl border border-dashed border-sand-300 p-4 text-center text-sm text-ink-500 dark:border-ink-700">{{ __('kits.admin.no_components') }}</p>
                    @else
                        <ul class="divide-y divide-sand-100 rounded-xl border border-sand-200 dark:divide-ink-800 dark:border-ink-700">
                            @foreach ($items as $i => $item)
                                @php $row = $editor['rows'][$i] ?? null; @endphp
                                <li class="flex items-center gap-3 p-3" wire:key="ki-{{ $item['variant_id'] }}">
                                    @if ($row['image'] ?? null)<img src="{{ $row['image'] }}" alt="" class="size-10 rounded-lg object-cover">@endif
                                    <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ $row['name'] ?? '—' }}</p><p class="text-xs text-ink-500"><span dir="ltr" class="font-mono">{{ $row['sku'] ?? '' }}</span>@if ($row['variant'] ?? null) · {{ $row['variant'] }}@endif · {{ ($row['unit'] ?? null)?->format() }}</p></div>
                                    <label class="flex items-center gap-2 text-xs text-ink-500">{{ __('kits.admin.qty') }}<input type="number" min="1" max="99" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" class="input w-20 tabular-nums" dir="ltr"></label>
                                    <button type="button" wire:click="removeItem({{ $i }})" class="btn-ghost btn-sm min-h-11 text-ruby-soft" aria-label="{{ __('kits.admin.remove') }}"><x-icon name="trash" class="size-4" /></button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section aria-labelledby="k3" class="space-y-4">
                    <h3 id="k3" class="font-display text-lg font-semibold">3 · {{ __('kits.admin.s_price') }}</h3>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (Kit::PRICING as $t)
                            <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm {{ $type === $t ? 'border-brass-500 bg-brass-500/5 ring-1 ring-brass-500' : 'border-sand-200 dark:border-ink-700' }}">
                                <input type="radio" wire:model.live="form.pricing_type" value="{{ $t }}" class="mt-1">
                                <span><span class="block font-medium">{{ __('kits.admin.pricing_'.$t) }}</span><span class="text-xs text-ink-500">{{ __('kits.admin.pricing_'.$t.'_hint') }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @if ($type === Kit::FIXED)
                        <x-admin.field :label="__('kits.admin.price')" for="kit-price" error="form.price" required class="max-w-xs"><input id="kit-price" type="number" step="0.01" min="0.01" inputmode="decimal" wire:model.live.debounce.400ms="form.price" class="input tabular-nums" dir="ltr"></x-admin.field>
                    @else
                        <x-admin.field :label="__('kits.admin.percent_off')" for="kit-pct" error="form.percent_off" required class="max-w-xs"><input id="kit-pct" type="number" step="0.5" min="1" max="90" inputmode="decimal" wire:model.live.debounce.400ms="form.percent_off" class="input tabular-nums" dir="ltr"></x-admin.field>
                    @endif
                    <div class="rounded-2xl border border-sand-200 bg-sand-50 p-4 text-sm dark:border-ink-700 dark:bg-ink-900" aria-live="polite" data-kit-example>
                        @if ($editor['example'])
                            <p class="font-medium">{{ __('kits.admin.example', ['components' => $editor['example']['components']->format(), 'price' => $editor['example']['price']->format()]) }}</p>
                            <p class="mt-1 text-emerald-soft">{{ __('kits.admin.example_saving', ['saving' => $editor['example']['saving']->format(), 'percent' => $editor['example']['percent']]) }}</p>
                            @if ($editor['example']['too_high'])<p class="mt-1 text-amber-soft">{{ __('kits.admin.example_too_high') }}</p>@endif
                            <p class="mt-2 text-xs text-ink-500">{{ __('kits.admin.example_hint') }}</p>
                        @else
                            <p class="text-ink-500">{{ __('kits.admin.example_empty') }}</p>
                        @endif
                    </div>
                </section>

                <section aria-labelledby="k4" class="space-y-4">
                    <h3 id="k4" class="font-display text-lg font-semibold">4 · {{ __('kits.admin.s_rules') }}</h3>
                    <div class="grid gap-4 sm:grid-cols-3 [&>*]:min-w-0">
                        <x-admin.field :label="__('kits.admin.starts_at')" for="kit-start" error="form.starts_at" :hint="__('kits.admin.starts_hint')"><input id="kit-start" type="datetime-local" wire:model="form.starts_at" class="input"></x-admin.field>
                        <x-admin.field :label="__('kits.admin.ends_at')" for="kit-end" error="form.ends_at" :hint="__('kits.admin.ends_hint')"><input id="kit-end" type="datetime-local" wire:model="form.ends_at" class="input"></x-admin.field>
                        <x-admin.field :label="__('kits.admin.per_customer')" for="kit-limit" error="form.per_customer_limit" :hint="__('kits.admin.per_customer_hint')"><input id="kit-limit" type="number" min="1" max="99" wire:model="form.per_customer_limit" class="input tabular-nums" dir="ltr" placeholder="{{ __('kits.admin.no_limit') }}"></x-admin.field>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <x-admin.toggle :label="__('kits.admin.show_on_home')" :hint="__('kits.admin.show_on_home_hint')" wire:model="form.show_on_home" />
                        <x-admin.toggle :label="__('kits.admin.active')" :hint="__('kits.admin.active_hint')" wire:model="form.is_active" />
                    </div>
                </section>

                <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                    <button type="button" class="btn-secondary" @click="requestClose()">{{ __('admin.cancel') }}</button>
                    @if ($editingId ? $canEdit : $canCreate)
                        <button class="btn-primary" wire:loading.attr="disabled" wire:target="save,uploads"><x-icon name="check" class="size-4" />{{ $editingId ? __('kits.admin.save') : __('kits.admin.create') }}</button>
                    @endif
                </div>
            </form>
        @endif
    </x-admin.dialog>

    <x-admin.dialog wire:model="showDelete" variant="modal" :title="__('kits.admin.delete_q')" :description="__('kits.admin.delete_body')" max-width="max-w-md">
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" class="btn-secondary" data-cancel @click="requestClose()">{{ __('admin.cancel') }}</button>
            <button type="button" class="btn-danger" wire:click="deleteKit" wire:loading.attr="disabled" wire:target="deleteKit">{{ __('kits.admin.delete_confirm') }}</button>
        </div>
    </x-admin.dialog>
</div>

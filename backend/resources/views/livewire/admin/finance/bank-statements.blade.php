<div>
    <x-admin.page-header :title="__('bank_statement.title')" :eyebrow="__('nav.finance')" :description="__('bank_statement.hint')">
        <x-slot:actions>
            <a href="{{ route('admin.fawran.index') }}" wire:navigate class="btn-secondary"><x-icon name="wallet" class="size-4" />{{ __('bank_statement.back') }}</a>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid gap-6 [&>*]:min-w-0 lg:grid-cols-3">
        <div class="space-y-6">
            <form wire:submit="upload" class="card card-pad space-y-4">
                <div>
                    <p class="eyebrow mb-1">{{ __('bank_statement.step.upload') }}</p>
                    <h2 class="font-display text-xl font-semibold">{{ __('bank_statement.upload_title') }}</h2>
                </div>
                <x-admin.field :label="__('bank_statement.bank_label')" for="bs-bank" error="bank" :hint="__('bank_statement.bank_hint')">
                    <input id="bs-bank" type="text" wire:model="bank" value="{{ $bank }}" list="bs-banks" maxlength="60" class="input" autocomplete="off">
                    <datalist id="bs-banks">@foreach ($banks as $b)<option value="{{ $b }}"></option>@endforeach</datalist>
                </x-admin.field>
                <label x-data="{ drag: false }" @dragover.prevent="drag = true" @dragleave.prevent="drag = false" @drop="drag = false"
                       class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed px-6 py-10 text-center transition"
                       :class="drag ? 'border-brass-400 bg-brass-50/60 dark:bg-brass-500/10' : 'border-sand-300 bg-sand-50/50 hover:border-brass-300 dark:border-ink-600 dark:bg-ink-800/30'">
                    <span class="grid size-12 place-items-center rounded-2xl bg-white text-brass-600 shadow-sm dark:bg-ink-800 dark:text-brass-300"><x-icon name="upload" class="size-5" /></span>
                    @if ($file)
                        <span class="mt-3 max-w-full truncate text-sm font-medium" dir="ltr">{{ $file->getClientOriginalName() }}</span>
                        <span class="text-xs text-ink-500 tabular-nums" dir="ltr">{{ number_format($file->getSize() / 1024, 0) }} KB</span>
                    @else
                        <span class="mt-3 text-sm font-medium">{{ __('bank_statement.drop_file') }}</span>
                        <span class="mt-1 text-xs text-ink-500">{{ __('bank_statement.file_types') }}</span>
                    @endif
                    <input type="file" wire:model="file" accept=".csv,.txt,.tsv,.xlsx,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="sr-only" aria-label="{{ __('bank_statement.file') }}">
                </label>
                <div wire:loading wire:target="file" class="text-xs text-ink-500">{{ __('admin.loading') }}</div>
                @error('file')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <button class="btn-primary min-h-11 w-full" @disabled(! $file) wire:loading.attr="disabled" wire:target="upload,file">
                    <span wire:loading.remove wire:target="upload"><x-icon name="file-text" class="inline size-4" /> {{ __('bank_statement.read_button') }}</span>
                    <span wire:loading wire:target="upload">{{ __('bank_statement.reading') }}</span>
                </button>
            </form>

            <div class="card card-pad">
                <h3 class="font-display text-lg font-semibold">{{ __('bank_statement.how_title') }}</h3>
                <ol class="mt-4 space-y-3 text-sm">
                    @foreach (['how_1', 'how_2', 'how_3'] as $i => $k)
                        <li class="flex gap-3">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-brass-50 text-xs font-semibold text-brass-700 tabular-nums dark:bg-brass-500/15 dark:text-brass-300">{{ $i + 1 }}</span>
                            <span class="text-ink-600 dark:text-ink-300">{{ __('bank_statement.'.$k) }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>

            <div class="card card-pad">
                <h3 class="font-display text-lg font-semibold">{{ __('bank_statement.columns_title') }}</h3>
                <p class="mt-1 text-xs text-ink-500">{{ __('bank_statement.columns_hint') }}</p>
                <dl class="mt-4 space-y-2 text-sm">
                    @foreach ($fields as $f)
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                            <dt class="font-medium">{{ __('bank_statement.field.'.$f) }}</dt>
                            <dd class="text-xs text-ink-500">{{ __('bank_statement.field_examples.'.$f) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <div class="card card-pad">
                <h3 class="flex items-center gap-2 font-display text-lg font-semibold"><x-icon name="shield" class="size-4 text-brass-600" />{{ __('bank_statement.safety_title') }}</h3>
                <ul class="mt-3 space-y-2 text-sm text-ink-600 dark:text-ink-300">
                    @foreach (['safety_1', 'safety_2', 'safety_3', 'safety_4'] as $k)
                        <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-soft" />{{ __('bank_statement.'.$k) }}</li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="min-w-0 lg:col-span-2">
            <div class="card overflow-hidden">
                <div class="p-5 sm:p-6"><h2 class="font-display text-xl font-semibold">{{ __('bank_statement.history_title') }}</h2></div>
                @if ($statements->isEmpty())
                    <x-admin.empty :title="__('bank_statement.no_history')" :description="__('bank_statement.no_history_hint')" icon="file-text" class="!py-10" />
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr>
                                <th>{{ __('bank_statement.col_file') }}</th>
                                <th class="!text-end">{{ __('bank_statement.col_credits') }}</th>
                                <th class="!text-end">{{ __('bank_statement.col_matched') }}</th>
                                <th class="!text-end">{{ __('bank_statement.col_confirmed') }}</th>
                                <th class="!text-end">{{ __('bank_statement.col_unmatched') }}</th>
                                <th class="!text-end"><span class="sr-only">{{ __('admin.actions') }}</span></th>
                            </tr></thead>
                            <tbody>
                            @foreach ($statements as $s)
                                <tr wire:key="bs-{{ $s->id }}">
                                    <td class="min-w-[15rem] max-w-[20rem]">
                                        <a href="{{ route('admin.fawran.statements.show', $s->id) }}" wire:navigate class="block truncate text-sm font-medium hover:text-brass-600" title="{{ $s->original_name }}"><bdi dir="ltr">{{ $s->original_name }}</bdi></a>
                                        <span class="block truncate text-xs text-ink-500">{{ $s->bank_name }}@if ($s->period_from) · <span dir="ltr" class="tabular-nums">{{ __('bank_statement.period', ['from' => $s->period_from->format('d/m/Y'), 'to' => $s->period_to?->format('d/m/Y')]) }}</span>@endif</span>
                                        <span class="block truncate text-xs text-ink-500">{{ __('bank_statement.uploaded_by', ['name' => $s->uploader?->name ?? '—', 'date' => \App\Support\BusinessTime::display($s->created_at)]) }}</span>
                                        <span class="{{ $s->isMatched() ? 'badge-success' : 'badge-warning' }} mt-1">{{ __('bank_statement.status.'.$s->status) }}</span>
                                    </td>
                                    @if ($s->isMatched())
                                        <td class="text-end tabular-nums">{{ number_format($s->credits_count) }}<span class="block text-xs text-ink-500">{{ __('bank_statement.col_lines') }}: {{ number_format($s->lines_count) }}</span></td>
                                        <td class="text-end tabular-nums">{{ number_format($s->matched_count) }}</td>
                                        <td class="text-end tabular-nums">
                                            <span class="font-medium text-emerald-soft">{{ number_format($s->confirmed_count) }}</span>
                                            @if ($s->confirmed_count > 0)<span class="block text-xs text-ink-500"><x-admin.money :value="(string) $s->confirmed_total" /></span>@endif
                                        </td>
                                        <td class="text-end tabular-nums {{ $s->unmatched_count > 0 ? 'text-amber-soft' : '' }}">{{ number_format($s->unmatched_count) }}</td>
                                    @else
                                        <td class="text-end text-ink-400" colspan="4">—</td>
                                    @endif
                                    <td class="whitespace-nowrap text-end">
                                        <a href="{{ route('admin.fawran.statements.show', $s->id) }}" wire:navigate class="btn-secondary btn-sm">{{ __('bank_statement.open') }}</a>
                                        @if ($s->isMatched())
                                            <button type="button" wire:click="download('{{ $s->id }}')" class="btn-ghost btn-sm" title="{{ __('bank_statement.download') }}" aria-label="{{ __('bank_statement.download') }}"><x-icon name="download" class="size-4" /></button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($statements->hasPages())<div class="border-t border-sand-100 px-4 py-3 dark:border-ink-800">{{ $statements->links('components.admin.pagination') }}</div>@endif
                @endif
            </div>
        </div>
    </div>
</div>

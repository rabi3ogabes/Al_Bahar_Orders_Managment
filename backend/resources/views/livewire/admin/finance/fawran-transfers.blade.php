<div @if (in_array($tab, ['waiting', 'awaiting'], true) && $mayVerify) wire:poll.30s @endif>
    <x-admin.page-header :title="__('fawran.title')" :eyebrow="__('nav.finance')" :description="__('fawran.hint')">
        @if ($mayVerify)
            <x-slot:actions>
                <a href="{{ route('admin.fawran.statements') }}" wire:navigate class="btn-secondary"><x-icon name="file-text" class="size-4" />{{ __('bank_statement.open_matching') }}</a>
            </x-slot:actions>
        @endif
    </x-admin.page-header>

    @if ($mayVerify)
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3 [&>*]:min-w-0">
            <x-admin.stat :label="__('fawran.stat_waiting')" :value="number_format($counts['waiting'])" icon="clock" tone="brass" />
            <x-admin.stat :label="__('fawran.stat_late')" :value="number_format($counts['late'])" icon="alert" />
            <x-admin.stat :label="__('fawran.stat_verified_today')" :value="number_format($counts['verified_today'])" icon="check" />
        </div>
    @endif

    @php
        $tabs = [];
        if ($mayVerify) {
            $tabs['waiting'] = ['clock', __('fawran.tab_waiting'), $counts['waiting'] ?: null];
            $tabs['awaiting'] = ['wallet', __('payment_change.ui.tab_awaiting'), $counts['awaiting'] ?: null];
            $tabs['verified'] = ['check', __('fawran.tab_verified')];
            $tabs['rejected'] = ['x', __('fawran.tab_rejected')];
        }
        if ($canSeeSettings) {
            $tabs['settings'] = ['settings', __('fawran.tab_settings')];
        }
    @endphp
    <x-admin.tabs :tabs="$tabs" :current="$tab" />

    @if ($tab !== 'settings')
        <div class="card">
            {{-- The branch filter only when there is a choice (no empty bar for a person with one branch). --}}
            @if ($branches->count() > 1)
                <x-admin.toolbar>
                    <select wire:model.live="branch" class="input w-auto" aria-label="{{ __('fawran.filter_branch') }}">
                        <option value="">{{ __('fawran.all_branches') }}</option>
                        @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->localized('name') }}</option>@endforeach
                    </select>
                </x-admin.toolbar>
            @endif

            @if ($tab === 'awaiting')
                <p class="border-b border-sand-100 px-5 py-3 text-xs text-ink-500 dark:border-ink-800">{{ __('payment_change.ui.awaiting_hint') }}</p>
                @if ($rows === [])
                    <x-admin.empty :title="__('payment_change.ui.awaiting_empty')" icon="check" />
                @else
                    <div class="table-wrap"><table class="table">
                        <thead><tr>
                            <th>{{ __('fawran.col_order') }}</th>
                            <th class="!text-end">{{ __('fawran.expected') }}</th>
                            <th>{{ __('payment_change.ui.col_waiting') }}</th>
                            <th>{{ __('payment_change.ui.col_due_by') }}</th>
                            <th class="!text-end">{{ __('payment_change.ui.col_actions') }}</th>
                        </tr></thead>
                        <tbody>@foreach ($rows as $r)
                            @php
                                $mins = $r['waiting_minutes'];
                                $waited = $mins >= 60 ? __('fawran.hours', ['h' => intdiv($mins, 60), 'm' => $mins % 60]) : __('fawran.minutes', ['n' => $mins]);
                            @endphp
                            <tr wire:key="aw-{{ $r['id'] }}">
                                <td>
                                    <a href="{{ route('admin.orders.show', $r['id']) }}" wire:navigate class="font-semibold text-brass-700 hover:underline dark:text-brass-300">{{ $r['number'] }}</a>
                                    <span class="block text-xs text-ink-500">{{ $r['customer_name'] }} · <span dir="ltr">{{ $r['customer_phone'] }}</span></span>
                                    <span class="mt-1 flex flex-wrap gap-1"><span class="badge">{{ $r['status_label'] }}</span>@if ($r['branch'])<span class="badge-neutral">{{ $r['branch']['code'] }}</span>@endif</span>
                                    @if ($r['last_rejection'])<span class="mt-1 block text-xs text-ruby-soft">{{ __('payment_change.ui.last_rejected', ['reason' => $r['last_rejection']['reason_label']]) }}</span>@endif
                                </td>
                                <td class="text-end font-semibold tabular-nums">{{ $r['amount_due']['formatted'] }}</td>
                                <td class="whitespace-nowrap"><span class="badge tabular-nums">{{ $waited }}</span><span class="block text-xs text-ink-500">{{ \App\Support\BusinessTime::display($r['placed_at']) }}</span></td>
                                <td class="whitespace-nowrap text-sm">{{ $r['payment_due_at'] ? \App\Support\BusinessTime::display($r['payment_due_at']) : '—' }}</td>
                                <td class="text-end whitespace-nowrap">
                                    <a href="{{ route('admin.orders.show', ['order' => $r['id'], 'pay' => 'confirm']) }}" wire:navigate class="btn-primary btn-sm">{{ __('payment_change.ui.confirm_btn') }}</a>
                                    <a href="{{ route('admin.orders.show', ['order' => $r['id'], 'pay' => 'method']) }}" wire:navigate class="btn-secondary btn-sm">{{ __('payment_change.ui.switch_cash') }}</a>
                                </td>
                            </tr>
                        @endforeach</tbody>
                    </table></div>
                    @if ($page && $page->hasPages())<div class="border-t border-sand-100 px-4 py-3 dark:border-ink-800">{{ $page->links('components.admin.pagination') }}</div>@endif
                @endif
            @elseif ($rows === [])
                <x-admin.empty :title="$tab === 'waiting' ? __('fawran.empty_waiting') : __('fawran.empty')" :description="$tab === 'waiting' ? __('fawran.empty_waiting_hint') : null" icon="check" />
            @else
                <div class="table-wrap"><table class="table">
                    <thead><tr>
                        <th>{{ __('fawran.col_order') }}</th>
                        <th>{{ __('fawran.col_sender') }}</th>
                        <th class="!text-end">{{ __('fawran.col_amounts') }}</th>
                        <th>{{ __('fawran.col_reference') }}</th>
                        <th>{{ __('fawran.col_receipt') }}</th>
                        <th>{{ $tab === 'waiting' ? __('fawran.col_waiting') : __('fawran.col_decision') }}</th>
                        @if ($tab === 'waiting')<th class="!text-end">{{ __('admin.actions') }}</th>@endif
                    </tr></thead>
                    <tbody>@foreach ($rows as $r)
                        @php
                            $mins = $r['waiting_minutes'];
                            $timerTone = $mins === null ? '' : ($mins >= $adminMinutes ? 'badge-danger' : ($mins >= $staffMinutes ? 'badge-warning' : 'badge'));
                            $timer = $mins === null ? null : ($mins >= 60 ? __('fawran.hours', ['h' => intdiv($mins, 60), 'm' => $mins % 60]) : __('fawran.minutes', ['n' => $mins]));
                        @endphp
                        <tr wire:key="fw-{{ $r['id'] }}" @class(['bg-brass-50/60 dark:bg-brass-500/10' => $focus === $r['id']])>
                            <td class="min-w-[11rem]">
                                @if ($r['order'])
                                    <a href="{{ route('admin.orders.show', $r['order']['id']) }}" wire:navigate class="font-mono text-sm font-medium hover:text-brass-600" dir="ltr">{{ $r['order']['number'] }}</a>
                                    <span class="block text-xs text-ink-500">{{ $r['order']['customer_name'] }} @if ($r['order']['customer_phone'])· <span dir="ltr">{{ $r['order']['customer_phone'] }}</span>@endif</span>
                                @endif
                                <span class="block text-xs text-ink-500">{{ $r['branch']['name'] ?? '—' }}@if (($r['attempt'] ?? 1) > 1) · {{ __('fawran.attempt', ['n' => $r['attempt']]) }}@endif</span>
                            </td>
                            <td class="min-w-[10rem]">
                                <span class="block text-sm font-medium">{{ $r['sender_name'] }}</span>
                                <span class="block text-xs text-ink-500" dir="ltr">•••• {{ $r['sender_account_hint'] }}@if ($r['sender_bank']) · {{ $r['sender_bank'] }}@endif</span>
                                @if ($r['sent_at'])<span class="block text-xs text-ink-500">{{ \App\Support\BusinessTime::display($r['sent_at']) }}</span>@endif
                            </td>
                            <td class="text-end">
                                <x-admin.money :value="$r['expected_amount']['amount']" />
                                <span class="block text-xs text-ink-500"><x-admin.money :value="$r['reported_amount']['amount']" /></span>
                                <span class="mt-1 inline-block {{ $r['amount_matches'] ? 'badge-success' : 'badge-warning' }}">{{ $r['amount_matches'] ? __('fawran.amount_match') : __('fawran.amount_mismatch') }}</span>
                                @if ($r['received_amount'])<span class="block text-xs text-ink-500">{{ __('fawran.received', ['amount' => $r['received_amount']['formatted']]) }}</span>@endif
                            </td>
                            <td class="max-w-[13rem]">
                                <span class="block truncate font-mono text-xs" dir="ltr">{{ $r['bank_reference'] ?? '—' }}</span>
                                @if ($r['duplicate_reference'])
                                    <span class="mt-1 flex items-start gap-1 text-xs text-ruby-soft"><x-icon name="alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('fawran.duplicate_reference', ['number' => $r['duplicate_reference']['order_number'], 'status' => __('fawran.status.'.$r['duplicate_reference']['status'])]) }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($r['receipt_url'])
                                    <div x-data="{ big: false }">
                                        <button type="button" @click="big = true" class="block overflow-hidden rounded-lg border border-sand-200 dark:border-ink-700" aria-label="{{ __('fawran.open_receipt') }}">
                                            <img src="{{ $r['receipt_url'] }}" alt="" loading="lazy" class="size-14 object-cover">
                                        </button>
                                        <template x-teleport="body">
                                            <div x-show="big" x-cloak x-transition.opacity @keydown.escape.window="big = false" @click="big = false" class="fixed inset-0 z-[80] grid place-items-center bg-ink-950/80 p-4" role="dialog" aria-modal="true" aria-label="{{ __('fawran.open_receipt') }}">
                                                <img src="{{ $r['receipt_url'] }}" alt="{{ __('fawran.field.receipt') }}" class="max-h-[90vh] max-w-full rounded-xl shadow-2xl">
                                            </div>
                                        </template>
                                    </div>
                                @else
                                    <span class="text-xs text-ink-500">{{ __('fawran.no_receipt') }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($tab === 'waiting')
                                    <span class="{{ $timerTone }} tabular-nums">{{ $timer }}</span>
                                    <span class="block text-xs text-ink-500">{{ \App\Support\BusinessTime::display($r['submitted_at']) }}</span>
                                @else
                                    <span class="text-sm">{{ __($r['status'] === 'verified' ? 'fawran.verified_by' : 'fawran.rejected_by', ['name' => $r['reviewed_by']['name'] ?? '—']) }}</span>
                                    <span class="block text-xs text-ink-500">{{ \App\Support\BusinessTime::display($r['reviewed_at']) }}</span>
                                    @if ($r['reject_reason_label'])<span class="block max-w-[16rem] truncate text-xs text-ink-500" title="{{ $r['review_note'] }}">{{ $r['reject_reason_label'] }}</span>@endif
                                @endif
                            </td>
                            @if ($tab === 'waiting')
                                <td class="text-end whitespace-nowrap">
                                    <button type="button" wire:click="askVerify('{{ $r['id'] }}')" class="btn-primary btn-sm">{{ __('fawran.verify') }}</button>
                                    <button type="button" wire:click="askReject('{{ $r['id'] }}')" class="btn-secondary btn-sm">{{ __('fawran.reject') }}</button>
                                </td>
                            @endif
                        </tr>
                    @endforeach</tbody>
                </table></div>
                @if ($page && $page->hasPages())<div class="border-t border-sand-100 px-4 py-3 dark:border-ink-800">{{ $page->links('components.admin.pagination') }}</div>@endif
            @endif
        </div>
    @else
        @include('livewire.admin.finance.partials.fawran-settings')
    @endif

    <x-admin.dialog wire:model="showVerify" :title="__('fawran.verify_title')" :description="__('fawran.verify_hint')">
        @if ($targetRow)
            <form wire:submit="verify" class="space-y-5">
                <dl class="grid grid-cols-2 gap-3 rounded-xl bg-sand-50 p-4 text-sm dark:bg-ink-800/60">
                    <div><dt class="text-xs text-ink-500">{{ __('fawran.col_order') }}</dt><dd class="font-mono font-medium" dir="ltr">{{ $targetRow['order']['number'] ?? '' }}</dd></div>
                    <div><dt class="text-xs text-ink-500">{{ __('fawran.col_sender') }}</dt><dd>{{ $targetRow['sender_name'] }} <span dir="ltr" class="text-ink-500">•••• {{ $targetRow['sender_account_hint'] }}</span></dd></div>
                    <div><dt class="text-xs text-ink-500">{{ __('fawran.expected') }}</dt><dd class="text-lg font-semibold"><x-admin.money :value="$targetRow['expected_amount']['amount']" /></dd></div>
                    <div><dt class="text-xs text-ink-500">{{ __('fawran.reported') }}</dt><dd class="text-lg"><x-admin.money :value="$targetRow['reported_amount']['amount']" /></dd></div>
                    @if ($targetRow['bank_reference'])<div class="col-span-2"><dt class="text-xs text-ink-500">{{ __('fawran.col_reference') }}</dt><dd class="font-mono" dir="ltr">{{ $targetRow['bank_reference'] }}</dd></div>@endif
                </dl>
                <x-admin.field :label="__('fawran.received_label')" for="fw-received" error="received" :hint="__('fawran.received_hint')" required>
                    <input id="fw-received" type="text" inputmode="decimal" wire:model="received" class="input tabular-nums" dir="ltr" autocomplete="off">
                </x-admin.field>
                <x-admin.toggle wire:model="confirmChecked" :label="__('fawran.confirm_checked_bank')" />
                @error('confirmChecked')<p class="field-error">{{ $message }}</p>@enderror
                <x-admin.field :label="__('fawran.note_label')" for="fw-note" error="note"><textarea id="fw-note" wire:model="note" rows="2" maxlength="500" class="input"></textarea></x-admin.field>
                <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                    <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                    <button class="btn-primary min-h-11" wire:loading.attr="disabled" wire:target="verify">{{ __('fawran.verify_button') }}</button>
                </div>
            </form>
        @endif
    </x-admin.dialog>

    <x-admin.dialog wire:model="showReject" :title="__('fawran.reject_title')" :description="__('fawran.reject_hint', ['hours' => $retryHours])">
        <form wire:submit="reject" class="space-y-5">
            <fieldset>
                <legend class="field-label">{{ __('fawran.reason_label') }}</legend>
                <div class="space-y-2">
                    @foreach (\App\Domain\Payments\Models\FawranTransfer::REJECT_REASONS as $code)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-sm transition {{ $reason === $code ? 'border-brass-400 bg-brass-50/60 dark:border-brass-500/60 dark:bg-brass-500/10' : 'border-sand-100 hover:border-sand-200 dark:border-ink-800' }}">
                            <input type="radio" name="fw-reason" wire:model.live="reason" value="{{ $code }}" class="size-4 shrink-0 accent-brass-500">{{ __('fawran.reason.'.$code) }}
                        </label>
                    @endforeach
                </div>
                @error('reason')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>
            <x-admin.field :label="__('fawran.reject_note_label')" for="fw-reject-note" error="note" :hint="__('fawran.reject_note_hint')" :required="$reason === 'other'">
                <textarea id="fw-reject-note" wire:model="note" rows="3" maxlength="500" class="input"></textarea>
            </x-admin.field>
            <div class="flex flex-col-reverse gap-2 border-t border-sand-100 pt-5 sm:flex-row sm:justify-end dark:border-ink-800">
                <button type="button" class="btn-secondary min-h-11" @click="open = false">{{ __('admin.cancel') }}</button>
                <button class="btn-danger min-h-11" wire:loading.attr="disabled" wire:target="reject">{{ __('fawran.reject_button') }}</button>
            </div>
        </form>
    </x-admin.dialog>
</div>

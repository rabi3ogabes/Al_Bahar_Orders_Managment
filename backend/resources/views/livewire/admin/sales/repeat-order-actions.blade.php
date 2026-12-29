{{-- Row actions of a repeat order (needs $row and $canEdit). History for everyone who sees the list; the rest needs orders.edit (checked again on the server). --}}
<span class="inline-flex items-center gap-1">
    <button type="button" wire:click="openHistory('{{ $row->id }}')" class="btn-ghost btn-sm min-h-11" title="{{ __('repeat_orders.admin.action_history') }}"><x-icon name="history" class="size-4" /><span class="sr-only md:not-sr-only">{{ __('repeat_orders.admin.action_history') }}</span></button>
    @if ($canEdit && ! $row->isCancelled())
        @if ($row->isActive())
            <button type="button" wire:click="act('{{ $row->id }}', 'skip')" class="btn-ghost btn-sm min-h-11" title="{{ __('repeat_orders.admin.action_skip') }}" aria-label="{{ __('repeat_orders.admin.action_skip') }}"><x-icon name="chevron-right" class="size-4 rtl-flip" /></button>
            <button type="button" wire:click="act('{{ $row->id }}', 'pause')" class="btn-ghost btn-sm min-h-11" title="{{ __('repeat_orders.admin.action_pause') }}" aria-label="{{ __('repeat_orders.admin.action_pause') }}"><x-icon name="clock" class="size-4" /></button>
        @else
            <button type="button" wire:click="act('{{ $row->id }}', 'resume')" class="btn-secondary btn-sm min-h-11">{{ __('repeat_orders.admin.action_resume') }}</button>
        @endif
        <button type="button" wire:click="act('{{ $row->id }}', 'cancel')" wire:confirm="{{ __('repeat_orders.admin.confirm_cancel') }}" class="btn-ghost btn-sm min-h-11 text-ruby-soft" title="{{ __('repeat_orders.admin.action_cancel') }}" aria-label="{{ __('repeat_orders.admin.action_cancel') }}"><x-icon name="x" class="size-4" /></button>
    @endif
</span>

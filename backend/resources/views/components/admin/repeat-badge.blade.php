@props(['order'])
{{-- "Repeat" chip on an order placed by a customer's repeat order (orders.repeat_order_id), linking to Sales > Repeat orders. --}}
@if ($order->repeat_order_id)
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full bg-brass-50 px-2 py-0.5 text-[0.7rem] font-semibold text-brass-700 ring-1 ring-inset ring-brass-200 dark:bg-brass-500/15 dark:text-brass-200 dark:ring-brass-500/30']) }} title="{{ __('repeat_orders.name') }}">
        <x-icon name="refresh" class="size-3" />{{ __('repeat_orders.badge') }}
    </span>
@endif

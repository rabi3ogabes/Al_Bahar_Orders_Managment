@props(['address' => null])
{{-- The Qatar blue plate of a delivery address (zone, street, building) as a small plate, so it is read at a glance. docs/api/BLUE_PLATE.md. --}}
@php $plate = \App\Support\BluePlate::of($address); @endphp
@if ($plate)
    <span {{ $attributes->merge(['class' => 'inline-flex items-stretch overflow-hidden rounded-md border-2 border-white bg-[#1f4e9c] text-white shadow-sm ring-1 ring-[#1f4e9c] dark:border-ink-900']) }}
        dir="ltr" title="{{ $plate['text'] }}" role="img" aria-label="{{ __('blue_plate.title') }}: {{ $plate['text'] }}">
        @foreach (['zone', 'street', 'building'] as $key)
            @if ($plate[$key] !== null)
                <span class="flex flex-col items-center px-2 py-0.5 {{ $loop->first ? '' : 'border-s border-white/40' }}">
                    <span class="text-[9px] font-medium uppercase tracking-wide text-white/75">{{ __('blue_plate.'.$key) }}</span>
                    <span class="font-mono text-sm font-semibold leading-tight">{{ $plate[$key] }}</span>
                </span>
            @endif
        @endforeach
    </span>
@endif

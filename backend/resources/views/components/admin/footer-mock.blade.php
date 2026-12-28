@props(['design' => 'classic', 'items' => [], 'active' => 0, 'labels' => true, 'accent' => '#8A1538', 'badge' => true, 'large' => false, 'center' => 'none'])
{{-- A small HTML/CSS stand-in for the customer app's bottom menu. $items: list of ['key', 'icon', 'label']. Logical properties only, so it mirrors in Arabic.
     $center: the key of the item drawn as the raised round middle button (it is put in the exact middle, the others share both sides), or 'none'. --}}
@php
    $iconFor = ['home' => 'home', 'grid' => 'layers', 'gavel' => 'gavel', 'bag' => 'bag', 'person' => 'user', 'receipt' => 'receipt', 'heart' => 'heart', 'search' => 'search', 'headset' => 'life-buoy', 'bell' => 'bell', 'tag' => 'tag', 'star' => 'star', 'store' => 'store', 'gift' => 'gift', 'flame' => 'flame', 'bolt' => 'zap', 'timer' => 'timer', 'crown' => 'crown', 'percent' => 'percent', 'megaphone' => 'megaphone', 'sparkles' => 'sparkles', 'truck' => 'truck'];
    if ($center !== 'none' && ($mid = collect($items)->firstWhere('key', $center))) {
        $others = collect($items)->reject(fn ($i) => $i['key'] === $center)->values();
        $half = intdiv($others->count(), 2);
        $items = $others->slice(0, $half)->push($mid)->concat($others->slice($half))->values()->all();
    }
    $sz = $large ? 'size-5' : 'size-4';
    $text = $large ? 'text-[10px]' : 'text-[8px]';
    $bar = match ($design) {
        'floating' => 'mx-3 mb-2 rounded-full bg-white shadow-lg ring-1 ring-black/5 dark:bg-ink-800',
        'glass' => 'mx-2 mb-2 rounded-2xl border border-white/60 bg-white/40 shadow backdrop-blur-md dark:border-white/10 dark:bg-white/10',
        'minimal' => 'border-t border-sand-200 bg-white dark:border-ink-700 dark:bg-ink-800',
        'bubble' => 'border-t border-sand-200 bg-white px-1 dark:border-ink-700 dark:bg-ink-800',
        default => 'border-t border-sand-200 bg-white dark:border-ink-700 dark:bg-ink-800',
    };
@endphp
<div dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" class="pointer-events-none flex items-center justify-around gap-0.5 {{ $large ? 'h-14 px-2' : 'h-10 px-1' }} {{ $bar }}" aria-hidden="true">
    @foreach ($items as $i => $it)
        @php $on = $i === $active; @endphp
        @if ($center !== 'none' && $it['key'] === $center)
            <span class="relative -mt-5 flex min-w-0 flex-col items-center gap-0.5">
                <span class="grid {{ $large ? 'size-12' : 'size-8' }} place-items-center rounded-full text-white shadow-lg ring-4 ring-white dark:ring-ink-800" style="background: {{ $accent }}">@if (! empty($it['picture']))<img src="{{ $it['picture'] }}" alt="" class="size-full rounded-full object-cover">@else<x-icon :name="$iconFor[$it['icon']] ?? 'star'" :class="$sz" />@endif</span>
                @if ($labels && $design !== 'minimal')<span class="{{ $text }} max-w-full truncate font-semibold" style="color: {{ $accent }}">{{ $it['label'] }}</span>@endif
            </span>
        @elseif ($design === 'bubble')
            <span class="flex items-center gap-1 rounded-full {{ $large ? 'px-3 py-1.5' : 'px-1.5 py-1' }}" style="{{ $on ? 'background: '.$accent.'; color:#fff' : 'color: #8a7f83' }}">
                <span class="relative">@if (! empty($it['picture']))<img src="{{ $it['picture'] }}" alt="" class="{{ $sz }} rounded-[0.3rem] object-cover">@else<x-icon :name="$iconFor[$it['icon']] ?? 'star'" :class="$sz" />@endif@if ($badge && $it['key'] === 'cart')<i class="absolute -top-0.5 -end-0.5 size-1.5 rounded-full" style="background: {{ $accent }}"></i>@endif</span>
                @if ($on && $labels)<span class="{{ $text }} font-semibold">{{ $it['label'] }}</span>@endif
            </span>
        @else
            <span class="flex min-w-0 flex-col items-center gap-0.5 {{ $design === 'classic' && $on ? 'rounded-full px-2 py-0.5' : '' }}" style="color: {{ $on ? $accent : '#8a7f83' }}">
                <span class="relative">@if (! empty($it['picture']))<img src="{{ $it['picture'] }}" alt="" class="{{ $sz }} rounded-[0.3rem] object-cover">@else<x-icon :name="$iconFor[$it['icon']] ?? 'star'" :class="$sz" />@endif@if ($badge && $it['key'] === 'cart')<i class="absolute -top-0.5 -end-0.5 size-1.5 rounded-full bg-brass-500"></i>@endif</span>
                @if ($design === 'minimal')
                    <i class="size-1 rounded-full" style="background: {{ $on ? $accent : 'transparent' }}"></i>
                @elseif ($labels)
                    <span class="{{ $text }} max-w-full truncate {{ $on ? 'font-semibold' : '' }}">{{ $it['label'] }}</span>
                @endif
            </span>
        @endif
    @endforeach
</div>

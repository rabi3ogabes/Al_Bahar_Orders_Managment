@php
    $user = auth()->user();
    $rtl = in_array(app()->getLocale(), config('platform.rtl_locales'), true);
    $nav = \App\Support\AdminNavigation::for($user);
    // A wall display account (its only right is the live board, see AccessControl::isWallDisplay) sees the board alone: no menu, no search, no profile, no order toasts.
    $wallOnly = app(\App\Domain\Identity\Services\AccessControl::class)->isWallDisplay($user);
    // While a first step is pending (choose a password, enrol two-factor) only the profile page works: no cart components (their calls would be refused).
    $firstStepPending = ! $wallOnly && ($user->must_change_password || (! $user->hasTwoFactorEnabled() && app(\App\Domain\Identity\Services\TwoFactorService::class)->required()));
    $canOrder = ! $firstStepPending && app(\App\Domain\Identity\Services\AccessControl::class)->allows($user, 'orders.create');
    $brand = app()->getLocale() === 'ar' ? config('platform.brand.name_ar') : config('platform.brand.name_en');
    // Live new-order toasts on every page: staff who see orders of every branch hear one channel, the others one per branch they may see orders of.
    $ordersScope = $firstStepPending ? null : app(\App\Domain\Identity\Services\AccessControl::class)->scope($user, $wallOnly ? \App\Domain\Identity\Support\PermissionRegistry::WALL_DISPLAY_KEY : 'orders.view');
    // The live board's wall display (?wall=1): a screen in the branch shows the board alone, without the menu, the top bar and the footer. A wall display account always does.
    $wall = ! $firstStepPending && request()->routeIs('admin.operations.board') && ($wallOnly || request()->boolean('wall'));
    $liveChannels = $ordersScope === null || $ordersScope->isEmpty() ? [] : ($ordersScope->all ? ['live-orders'] : array_map(fn ($b) => 'live-orders.'.$b, $ordersScope->branchIds));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand }}</title>
    <link rel="icon" href="{{ app(\App\Domain\Branding\Services\SiteIconService::class)->faviconUrl() }}">
    <script>/* avoid theme flash */ (function(){try{var s=localStorage.getItem('theme');if(s==='dark'||(!s&&matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.classList.add('dark')}catch(e){}})();</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full" x-data="{ sidebar: false }" @keydown.escape="sidebar = false" data-route="{{ request()->route()?->getName() }}">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:start-3 focus:z-50 btn-primary">{{ __('admin.skip_to_content') }}</a>

@unless ($wall)
{{-- Mobile overlay --}}
<div x-cloak x-show="sidebar" x-transition.opacity class="fixed inset-0 z-40 bg-ink-950/60 backdrop-blur-sm lg:hidden" @click="sidebar = false"></div>

{{-- Sidebar --}}
<aside class="fixed inset-y-0 start-0 z-50 flex w-72 flex-col bg-ink-900 text-ink-300 transition-transform duration-300 lg:translate-x-0"
       :class="sidebar ? 'translate-x-0' : '{{ $rtl ? 'translate-x-full' : '-translate-x-full' }}'"
       aria-label="{{ __('admin.main_navigation') }}">
    <div class="flex h-20 items-center gap-3 px-6">
        <img src="{{ app(\App\Domain\Branding\Services\SiteIconService::class)->markUrl() }}" alt="" class="size-10 shrink-0 rounded-full">
        <div class="min-w-0">
            <div class="truncate font-display text-lg font-semibold leading-tight text-ivory">{{ $brand }}</div>
            <div class="text-[0.68rem] uppercase tracking-[0.2em] text-brass-300">{{ __('admin.console') }}</div>
        </div>
    </div>
    {{-- The menu remembers its scroll position across page loads (wire:navigate, reload) and keeps the current page's item in view. --}}
    <nav class="flex-1 space-y-6 overflow-y-auto px-4 pb-6 [scrollbar-width:thin]"
         x-data="{
             k: 'albahar.admin.nav.scroll',
             save() { try { localStorage.setItem(this.k, String(this.$el.scrollTop)); } catch (e) {} },
             restore() {
                 let y = 0;
                 try { y = parseInt(localStorage.getItem(this.k) || '0', 10) || 0; } catch (e) {}
                 this.$el.scrollTop = y;
                 const a = this.$el.querySelector('[aria-current=page]');
                 if (a) {
                     const n = this.$el.getBoundingClientRect(), r = a.getBoundingClientRect();
                     if (r.top < n.top + 8 || r.bottom > n.bottom - 8) { a.scrollIntoView({ block: 'nearest' }); }
                 }
             }
         }"
         x-init="restore(); $nextTick(() => restore())"
         x-on:scroll.passive.debounce.80ms="save()"
         x-on:click="save()">
        @php
            // Active item: exact route, or a child route (e.g. admin.orders.show) of an ".index" item when no nav item matches exactly.
            $navRoutes = collect($nav)->flatMap(fn ($g) => array_column($g['items'], 'route'));
            $current = request()->route()?->getName();
            $exactInNav = $navRoutes->contains($current);
        @endphp
        @foreach ($nav as $group)
            <div>
                <div class="mb-2 px-3 text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-ink-500">{{ __($group['label']) }}</div>
                <ul class="space-y-0.5">
                    @foreach ($group['items'] as $item)
                        @php $active = $current === $item['route'] || (! $exactInNav && str_ends_with($item['route'], '.index') && request()->routeIs(\Illuminate\Support\Str::beforeLast($item['route'], '.').'.*')); @endphp
                        <li>
                            <a href="{{ route($item['route']) }}" wire:navigate class="nav-link {{ $active ? 'nav-link-active' : '' }}" @if($active) aria-current="page" @endif>
                                <x-icon :name="$item['icon']" class="size-[1.15rem] shrink-0 {{ $active ? 'text-brass-300' : '' }}" />
                                <span class="truncate">{{ __($item['label']) }}</span>
                                @if (($item['badge'] ?? null) === 'attention' && ! $firstStepPending)<livewire:admin.operations.attention-badge lazy wire:key="attention-badge" />@endif
                                @if (($item['badge'] ?? null) === 'fawran' && ($fawranWaiting = app(\App\Domain\Payments\Services\FawranService::class)->waitingCount($user)) > 0)
                                    <span class="ms-auto grid min-w-5 place-items-center rounded-full bg-brass-500 px-1.5 text-[0.7rem] font-semibold leading-5 text-ink-950 tabular-nums" title="{{ __('fawran.stat_waiting') }}"><span aria-hidden="true">{{ $fawranWaiting > 99 ? '99+' : $fawranWaiting }}</span><span class="sr-only">{{ __('fawran.stat_waiting') }}: {{ $fawranWaiting }}</span></span>
                                @endif
                                @if (($item['badge'] ?? null) === 'abandoned' && ($badge = \App\Domain\Checkout\Support\AbandonedCarts::badge($user)) > 0)
                                    <span class="ms-auto grid min-w-5 place-items-center rounded-full bg-brass-500 px-1.5 text-[0.7rem] font-semibold leading-5 text-ink-950 tabular-nums" title="{{ __('abandoned_admin.kpi_carts_hint') }}"><span aria-hidden="true">{{ $badge > 99 ? '99+' : $badge }}</span><span class="sr-only">{{ trans_choice('abandoned_admin.count', $badge, ['count' => $badge]) }}</span></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>
    @if ($canOrder)
        <div class="px-4 pb-2"><livewire:admin.sales.order-cart-button variant="sidebar" lazy /></div>
    @endif
    <div class="border-t border-white/5 p-4">
        <a href="{{ route('admin.profile') }}" wire:navigate class="flex items-center gap-3 rounded-xl p-2 transition hover:bg-white/5">
            <div class="grid size-9 place-items-center rounded-full bg-ink-700 text-sm font-semibold text-sand-100">{{ mb_substr($user->name, 0, 1) }}</div>
            <div class="min-w-0 flex-1">
                <div class="truncate text-sm font-medium text-ivory">{{ $user->name }}</div>
                <div class="truncate text-xs text-ink-400">{{ $user->job_title ?: ($user->isSuperAdmin() ? __('admin.super_admin') : __('admin.staff')) }}</div>
            </div>
        </a>
    </div>
</aside>
@endunless

<div class="{{ $wall ? '' : 'lg:ps-72' }}">
    {{-- Top bar --}}
    @unless ($wall)
    <header class="sticky top-0 z-30 border-b border-sand-200/60 bg-ivory/85 backdrop-blur-md dark:border-ink-800 dark:bg-ink-950/85">
        <div class="flex h-16 items-center gap-1 px-4 sm:gap-3 sm:px-6 lg:px-10">
            <button type="button" class="btn-ghost -ms-2 lg:hidden" @click="sidebar = true" aria-label="{{ __('admin.open_menu') }}"><x-icon name="menu" /></button>
            <div class="min-w-0 flex-1">
                @isset($breadcrumb)<div class="truncate text-xs text-ink-500">{{ $breadcrumb }}</div>@endisset
            </div>
            @unless ($firstStepPending)
                {{-- Global search (Ctrl/Cmd+K or "/"): the window is <x-admin.command-palette /> further down, outside this blurred header. --}}
                <button type="button" data-command-palette-trigger aria-haspopup="dialog" onclick="window.dispatchEvent(new CustomEvent('open-command-palette'))"
                        x-data="{ mac: /Mac|iPhone|iPad/.test(navigator.platform) }" aria-label="{{ __('search.open') }}" title="{{ __('search.shortcut') }}"
                        class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-xl border border-sand-300 bg-white/70 px-3 text-sm text-ink-500 transition hover:border-brass-400 hover:text-ink-900 max-md:size-11 max-md:justify-center max-md:px-0 md:w-56 lg:w-72 dark:border-ink-600 dark:bg-ink-800/70 dark:text-ink-300 dark:hover:text-sand-100">
                    <x-icon name="search" class="size-4 shrink-0" />
                    <span class="hidden flex-1 truncate text-start md:inline">{{ __('search.open') }}…</span>
                    <kbd class="hidden rounded-md border border-sand-300 px-1.5 py-0.5 font-sans text-[0.7rem] text-ink-500 lg:inline dark:border-ink-600 dark:text-ink-400" x-text="mac ? '⌘K' : 'Ctrl K'">Ctrl K</kbd>
                </button>
            @endunless
            @if ($liveChannels !== [])
                {{-- New-order chime: a personal choice kept in this browser, OFF until turned on (resources/js/live-toasts.js plays it). Shown only when live updates are available. --}}
                <button type="button" class="btn-ghost btn-sm" data-sound-toggle x-cloak x-show="live"
                        x-data="{ on: false, live: false, init() { this.live = typeof window.echo === 'function' && window.echo() !== null; try { this.on = localStorage.getItem('live_toasts_sound') === '1'; } catch (e) {} }, flip() { this.on = ! this.on; try { localStorage.setItem('live_toasts_sound', this.on ? '1' : '0'); } catch (e) {} window.dispatchEvent(new CustomEvent('live-sound', { detail: { on: this.on } })); } }"
                        x-on:live-sound-state.window="on = $event.detail.on === true" x-on:click="flip()" :aria-pressed="on ? 'true' : 'false'"
                        :aria-label="on ? @js(__('ops_live.toast.sound_off')) : @js(__('ops_live.toast.sound_on'))" :title="on ? @js(__('ops_live.toast.sound_off')) : @js(__('ops_live.toast.sound_hint'))">
                    <svg class="size-4 rtl-flip" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 9v6h4l5 4V5L8 9H4z"/><path x-show="on" d="M16 9a4 4 0 0 1 0 6"/><path x-show="! on" d="m17 9 4 6M21 9l-4 6"/>
                    </svg>
                </button>
            @endif
            @if ($canOrder)<livewire:admin.sales.order-cart-button variant="header" lazy />@endif
            <a href="{{ route('admin.locale', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" class="btn-ghost btn-sm" title="{{ __('admin.switch_language') }}">
                <x-icon name="globe" class="size-4" /><span class="font-medium">{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</span>
            </a>
            <button type="button" onclick="toggleTheme()" class="btn-ghost btn-sm" aria-label="{{ __('admin.toggle_theme') }}">
                <x-icon name="moon" class="size-4 dark:hidden" /><x-icon name="sun" class="hidden size-4 dark:block" />
            </button>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button class="btn-ghost btn-sm" aria-label="{{ __('admin.logout') }}"><x-icon name="logout" class="size-4 rtl-flip" /><span class="hidden sm:inline">{{ __('admin.logout') }}</span></button>
            </form>
        </div>
    </header>
    @endunless

    <main id="main" class="{{ $wall ? 'px-4 py-4 sm:px-6' : 'px-4 py-8 sm:px-6 lg:px-10 lg:py-10' }}">
        {{ $slot }}
    </main>

    @unless ($wall)
    {{-- Which version is running and when it was last updated (see App\Support\BuildInfo). --}}
    @php $build = \App\Support\BuildInfo::get(); @endphp
    <footer class="px-4 pb-6 sm:px-6 lg:px-10" aria-label="{{ __('admin.build_info') }}" data-build-footer>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-sand-200/70 pt-4 text-xs text-ink-500 dark:border-ink-800 dark:text-ink-400">
            <span class="font-medium text-ink-600 dark:text-ink-300">{{ $brand }}</span>
            <span>{{ __('admin.version') }} <span dir="ltr" class="font-mono text-ink-700 dark:text-sand-200">{{ $build['version'] }}</span></span>
            @if ($build['commit'])<span class="hidden sm:inline" title="{{ __('admin.build') }}">· <span dir="ltr" class="font-mono">{{ $build['commit'] }}</span></span>@endif
            @if ($build['built_at'])<span>· {{ __('admin.updated') }} <time datetime="{{ $build['built_at']->utc()->toIso8601ZuluString() }}">{{ \App\Support\BusinessTime::display($build['built_at']) }}</time></span>@endif
        </div>
    </footer>
    @endunless
</div>

{{-- Order cart overlay (admin-assisted orders): opened from the header/sidebar button, anywhere in the dashboard. The New order page docks its own. --}}
@if ($canOrder && ! $wall && ! request()->routeIs('admin.orders.create'))
    <livewire:admin.sales.order-cart mode="overlay" />
@endif

@unless ($firstStepPending || $wallOnly)<x-admin.command-palette />@endunless

{{-- Toasts: $this->dispatch('toast', type: 'success', message: '...') — add undoLabel, undoEvent, undoParams for an Undo button --}}
{{-- z-[80]: above side windows (68) and decisions (72), below the themed confirm (90). While a window is open the stack sits above its pinned action row. --}}
<div x-data="{ toasts: [], over: window.Overlays ? window.Overlays.count() > 0 : false }"
     @toast.window="const t = { id: Date.now() + Math.random(), ...$event.detail }; toasts.push(t); setTimeout(() => toasts = toasts.filter(x => x.id !== t.id), t.undoEvent ? 9000 : 4500)"
     @overlays.window="over = $event.detail.count > 0"
     :class="over ? 'bottom-24' : 'bottom-6'"
     class="pointer-events-none fixed end-6 z-[80] flex w-[min(24rem,calc(100vw-3rem))] flex-col gap-3 transition-[bottom] duration-200" aria-live="polite">
    @if (session('toast'))
        <div x-init="$dispatch('toast', @js(session('toast')))"></div>
    @endif
    <template x-for="t in toasts" :key="t.id">
        <div x-transition class="pointer-events-auto card flex items-start gap-3 p-4 shadow-[var(--shadow-lift)]">
            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full"
                  :class="t.type === 'error' ? 'bg-ruby-soft/10 text-ruby-soft' : (t.type === 'warning' ? 'bg-amber-soft/10 text-amber-soft' : 'bg-emerald-soft/10 text-emerald-soft')">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path x-show="t.type !== 'error'" d="M20 6L9 17l-5-5"/><path x-show="t.type === 'error'" d="M18 6L6 18M6 6l12 12"/></svg>
            </span>
            <p class="min-w-0 flex-1 text-sm text-ink-800 dark:text-sand-100" x-text="t.message"></p>
            <template x-if="t.undoEvent">
                <button type="button" class="-my-2 -me-2 min-h-11 shrink-0 rounded-lg px-3 text-sm font-semibold text-brass-700 hover:bg-sand-100 focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-brass-300 dark:hover:bg-ink-800"
                        @click="Livewire.dispatch(t.undoEvent, t.undoParams || {}); toasts = toasts.filter(x => x.id !== t.id)" x-text="t.undoLabel"></button>
            </template>
        </div>
    </template>
</div>
{{-- New-order toasts, the instant refresh of the inbox and the menu badge on EVERY page. Kept alive across wire:navigate (@persist), so a toast is not cut off by a click.
     The fleet map shows its own toasts, so on that page this only passes the event on. See startOpsLive in resources/js/live-toasts.js. --}}
@if ($liveChannels !== [])
    @persist('ops-live')
        <div class="contents" x-data x-init="window.loadLiveToasts().then((m) => m.startOpsLive($el, JSON.parse($el.dataset.boot)))"
             data-boot="{{ json_encode(['channels' => $liveChannels, 'ordersUrl' => route('admin.orders.index'), 'orderUrl' => route('admin.orders.show', '__ID__'), 'text' => array_merge(trans('live'), trans('ops_live.toast')), 'quiet' => $wallOnly]) }}"></div>
    @endpersist
@endif
@livewireScripts
</body>
</html>

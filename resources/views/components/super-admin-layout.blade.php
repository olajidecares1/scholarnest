@props([
    'pageTitle' => 'Dashboard',
    'pageSubtitle' => null,
])

@php
    /*
     * The AkademicNest Team portal, built like the School Admin's (see
     * x-dashboard-layout): the same sidebar, header, floating bottom bar and
     * More sheet. What a member may open comes from one place,
     * App\Support\SuperAdminNavigation, so every menu agrees and nobody is
     * shown a page their role cannot open.
     */
    $platformSettings = \App\Models\Setting::current();
    $logoUrl = $platformSettings->logoUrl('images/logo-mark.png');
    $me = auth()->user();
    $navGroups = \App\Support\SuperAdminNavigation::groupsFor($me);
    $navItems = \App\Support\SuperAdminNavigation::itemsFor($me);
    $can = fn (string $route) => collect($navItems)->contains('route', $route);

    $pendingApprovals = $can('super-admin.subscriptions.index')
        ? \App\Models\Subscription::where('status', \App\Enums\SubscriptionStatus::PendingVerification)->count()
        : 0;
    $openTickets = $can('super-admin.support-tickets.index')
        ? \App\Models\SupportTicket::whereIn('status', [\App\Enums\TicketStatus::Open, \App\Enums\TicketStatus::InProgress])->count()
        : 0;
    $accessLabel = $me->hasFullAccess() ? 'Full access' : ($me->adminRole?->name ?? 'Limited access');

    $notifications = $me->notifications()->latest()->take(8)->get();
    $unreadCount = $me->unreadNotifications()->count();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $pageTitle }} | {{ config('app.name', 'AkademicNest') }} Team</title>

        <x-favicon />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        <script>
            if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>{!! \App\Support\ThemePreset::cssVariables($platformSettings->theme_preset) !!}</style>
        <style>
            .edn-sidebar-scroll { scrollbar-width: thin; scrollbar-color: rgba(100, 116, 139, 0.25) transparent; }
            .edn-sidebar-scroll::-webkit-scrollbar { width: 6px; }
            .edn-sidebar-scroll::-webkit-scrollbar-track { background: transparent; }
            .edn-sidebar-scroll::-webkit-scrollbar-thumb { background-color: rgba(100, 116, 139, 0.22); border-radius: 9999px; }
        </style>
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900 dark:text-gray-100">
        {{-- Desktop sidebar, as the School Admin's. --}}
        <aside class="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col border-r border-gray-200 bg-white shadow-sm print:hidden lg:flex dark:border-gray-800 dark:bg-gray-900">
            <div class="edn-sidebar-scroll flex-1 overflow-y-auto">
                <div class="mx-3 mb-3 mt-4 rounded-[8px] bg-gray-100 p-3 dark:bg-gray-800">
                    <div class="flex items-center gap-2.5">
                        <span class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary-100 dark:bg-primary-900/40">
                            <span class="absolute inset-0 flex items-center justify-center text-sm font-bold text-gray-900 dark:text-gray-100">A</span>
                            <img src="{{ $logoUrl }}" alt="" class="relative h-full w-full rounded-full bg-white object-contain p-1.5" onerror="this.style.display='none'">
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold leading-tight">{{ config('app.name', 'AkademicNest') }}</p>
                            <span class="mt-0.5 flex items-center gap-1 text-xs font-medium text-gray-600 dark:text-gray-300">
                                <i class="fa-solid fa-shield-halved shrink-0 text-[10px] leading-none text-primary-600 dark:text-primary-300" aria-hidden="true"></i>
                                <span class="truncate">Team · {{ $accessLabel }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <nav class="space-y-1 px-3 pb-4" aria-label="AkademicNest Team">
                    @foreach ($navItems as $item)
                        <a href="{{ $item['url'] }}" @class([
                            'group relative flex items-start gap-3 rounded-[10px] px-3 py-2.5 text-left transition-all duration-200 ease-out',
                            'bg-primary-50 text-primary-800 shadow-sm ring-1 ring-primary-200 dark:bg-primary-900/40 dark:text-primary-100 dark:ring-primary-700' => $item['active'],
                            'text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-white' => ! $item['active'],
                        ]) @if ($item['active']) aria-current="page" @endif>
                            <i class="{{ $item['icon'] }} fa-fw text-[18px] leading-none text-primary-600 transition-transform duration-200 group-hover:scale-110 dark:text-primary-300" aria-hidden="true"></i>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1.5">
                                    <span class="truncate text-[13px] font-semibold leading-tight">{{ $item['label'] }}</span>
                                    @php $count = ['super-admin.subscriptions.index' => $pendingApprovals, 'super-admin.support-tickets.index' => $openTickets][$item['route']] ?? 0; @endphp
                                    @if ($count > 0)
                                        <span class="ml-auto shrink-0 rounded-full bg-red-500 px-1.5 text-[10px] font-bold leading-4 text-white">{{ min($count, 99) }}</span>
                                    @endif
                                </span>
                                <small class="mt-0.5 block truncate text-[11px] font-normal leading-tight text-gray-500 dark:text-gray-400">{{ $item['description'] }}</small>
                            </span>
                        </a>
                    @endforeach
                </nav>

                <div class="m-3 space-y-3">
                    {{-- What is waiting, in place of the School Admin's plan card. --}}
                    @if ($can('super-admin.subscriptions.index') || $can('super-admin.support-tickets.index'))
                        <div class="rounded-[8px] bg-gray-100 p-4 dark:bg-gray-800">
                            <p class="flex items-center gap-1.5 text-sm font-semibold">
                                <i class="fa-solid fa-bell text-[13px] leading-none text-amber-500" aria-hidden="true"></i>
                                Waiting on you
                            </p>
                            @if ($can('super-admin.subscriptions.index'))
                                <small class="mt-2 flex items-center justify-between text-xs text-gray-600 dark:text-gray-300">
                                    <span>Subscriptions to approve</span>
                                    <span class="font-bold text-gray-900 dark:text-gray-100">{{ $pendingApprovals }}</span>
                                </small>
                            @endif
                            @if ($can('super-admin.support-tickets.index'))
                                <small class="mt-1 flex items-center justify-between text-xs text-gray-600 dark:text-gray-300">
                                    <span>Open support tickets</span>
                                    <span class="font-bold text-gray-900 dark:text-gray-100">{{ $openTickets }}</span>
                                </small>
                            @endif
                            @php $reviewUrl = $pendingApprovals > 0 || ! $can('super-admin.support-tickets.index') ? ($can('super-admin.subscriptions.index') ? route('super-admin.subscriptions.index') : null) : route('super-admin.support-tickets.index'); @endphp
                            @if ($reviewUrl)
                                <a href="{{ $reviewUrl }}" class="btn mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-[8px] bg-primary-600 px-3 py-2 text-xs font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-primary-700 hover:shadow-md active:scale-[0.97]">
                                    <i class="fa-solid fa-list-check btn-icon" aria-hidden="true"></i>
                                    Review now
                                </a>
                            @endif
                        </div>
                    @endif

                    {{-- The truth about this member's access, not "full access" for all. --}}
                    <div class="rounded-[8px] bg-gray-100 p-4 dark:bg-gray-800">
                        <p class="flex items-center gap-1.5 text-sm font-semibold">
                            <i class="fa-solid fa-user-shield text-[13px] leading-none text-primary-600 dark:text-primary-300" aria-hidden="true"></i>
                            Your access
                        </p>
                        <small class="mt-1 block text-xs text-gray-600 dark:text-gray-300">
                            @if ($me->hasFullAccess())
                                Full access to every part of the platform.
                            @else
                                {{ $accessLabel }}: {{ \App\Support\SuperAdminNavigation::areaCountFor($me) }} of {{ \App\Support\SuperAdminNavigation::areaCount() }} areas.
                            @endif
                        </small>
                    </div>
                </div>

                <div class="relative border-t border-gray-200 px-3 py-3 dark:border-gray-800" x-data="{ open: false }">
                    <button type="button" @click="open = !open" @click.outside="open = false" class="flex w-full items-center gap-2.5 rounded-[8px] px-2 py-2 text-left transition-all duration-200 hover:bg-gray-100 active:scale-[0.98] dark:hover:bg-gray-800" :aria-expanded="open.toString()">
                        <span class="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-sm font-bold text-gray-900 dark:bg-primary-900/40 dark:text-gray-100">
                            {{ Str::of($me->name)->substr(0, 1)->upper() }}
                            <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-green-400 dark:border-gray-900"></span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $me->name }}</span>
                            <small class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $me->role->label() }}</small>
                        </span>
                        <i :class="{ 'rotate-180': open }" class="fa-solid fa-chevron-down shrink-0 text-[14px] leading-none text-gray-500 transition-transform duration-300 ease-out dark:text-gray-400" aria-hidden="true"></i>
                    </button>

                    <div x-show="open" x-transition style="display: none;" class="absolute bottom-full left-3 right-3 z-30 mb-2 rounded-[8px] border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                        <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">Edit Profile</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">Log Out</button>
                        </form>
                    </div>
                </div>

                <small class="block px-5 pb-4 text-xs text-gray-500 dark:text-gray-400">&copy; {{ now()->year }} {{ config('app.name', 'AkademicNest') }}. All rights reserved.</small>
                <x-app-version class="-mt-3 px-5 pb-4" />
            </div>
        </aside>

        <div class="print:pl-0 lg:pl-64">
            <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-gray-200 bg-white/90 px-4 py-3 backdrop-blur print:hidden dark:border-gray-800 dark:bg-gray-900/90 sm:px-6">
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-base font-bold text-gray-900 dark:text-white">{{ $pageTitle }}</h1>
                    @if ($pageSubtitle)
                        <small class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $pageSubtitle }}</small>
                    @endif
                </div>

                <div class="relative hidden md:block" x-data="{
                    open: false,
                    query: '',
                    loading: false,
                    results: { schools: [], users: [], subscriptions: [] },
                    async search() {
                        if (this.query.length < 2) { this.results = { schools: [], users: [], subscriptions: [] }; this.open = false; return; }
                        this.loading = true;
                        try {
                            const res = await fetch('{{ route('super-admin.search') }}?q=' + encodeURIComponent(this.query), { headers: { Accept: 'application/json' } });
                            if (res.ok) { this.results = await res.json(); }
                        } finally {
                            this.loading = false;
                            this.open = true;
                        }
                    },
                }">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 dark:text-gray-500">
                        <i class="fa-solid fa-magnifying-glass text-[14px] leading-none" aria-hidden="true"></i>
                    </span>
                    <input
                        type="search"
                        x-model="query"
                        @input.debounce.300ms="search()"
                        @focus="if (query.length >= 2) open = true"
                        @click.outside="open = false"
                        @keydown.escape="open = false"
                        placeholder="Search schools, users, subscriptions..."
                        aria-label="Search the platform"
                        autocomplete="off"
                        class="w-64 pl-9 pr-3 transition-colors duration-200"
                    >

                    <div x-show="open" x-transition style="display: none;" class="absolute right-0 z-30 mt-2 w-80 rounded-[8px] border border-gray-200 bg-white py-2 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                        <template x-if="!loading && results.schools.length === 0 && results.users.length === 0 && results.subscriptions.length === 0">
                            <small class="block px-4 py-3 text-sm text-gray-500 dark:text-gray-400">No results found.</small>
                        </template>
                        @foreach (['schools' => 'Schools', 'users' => 'Users', 'subscriptions' => 'Subscriptions'] as $key => $heading)
                            <template x-if="results.{{ $key }}.length > 0">
                                <div class="px-2 pb-2">
                                    <p class="px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $heading }}</p>
                                    <template x-for="item in results.{{ $key }}" :key="item.url">
                                        <a :href="item.url" class="flex items-center justify-between gap-2 rounded-[6px] px-2 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">
                                            <span class="truncate font-medium" x-text="item.title"></span>
                                            <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400" x-text="item.subtitle"></span>
                                        </a>
                                    </template>
                                </div>
                            </template>
                        @endforeach
                    </div>
                </div>

                {{-- The School Admin's grouped icons: support, messages,
                     notifications and dark mode, each only when permitted. --}}
                <div class="flex items-center gap-2.5 rounded-[8px] border border-gray-200 bg-gray-50 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-900">
                    @if ($can('super-admin.support-tickets.index'))
                        <a href="{{ route('super-admin.support-tickets.index') }}" class="icon-btn icon-btn--neutral" data-tooltip="Support Tickets" aria-label="Support Tickets">
                            <i class="fa-solid fa-headset" aria-hidden="true"></i>
                            @if ($openTickets > 0)
                                <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-blue-500 px-1 text-[10px] font-bold text-white">{{ min($openTickets, 99) }}</span>
                            @endif
                        </a>
                    @endif

                    @if ($can('super-admin.communications.index'))
                        <a href="{{ route('super-admin.communications.index') }}" class="icon-btn icon-btn--neutral hidden sm:inline-flex" data-tooltip="Communications" aria-label="Communications">
                            <i class="fa-solid fa-comments" aria-hidden="true"></i>
                        </a>
                    @endif

                    <div class="sm:relative" x-data="{ open: false }">
                        <button type="button" @click="open = !open" @click.outside="open = false" class="icon-btn icon-btn--neutral" data-tooltip="Notifications" aria-label="Notifications">
                            <i class="fa-solid fa-bell" aria-hidden="true"></i>
                            @if ($unreadCount > 0)
                                <span class="absolute -right-0.5 -top-0.5 flex h-4 w-4 animate-pulse items-center justify-center rounded-full bg-red-500 text-[10px] font-bold text-white">{{ min($unreadCount, 99) }}</span>
                            @endif
                        </button>

                        <div
                            x-show="open"
                            x-transition:enter="transition ease-out duration-300"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            style="display: none;"
                            class="absolute inset-x-3 top-full z-30 mt-2 rounded-[8px] border border-gray-200 bg-white shadow-lg sm:inset-x-auto sm:right-0 sm:w-96 dark:border-gray-700 dark:bg-gray-800"
                        >
                            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-gray-700">
                                <p class="text-sm font-bold text-gray-900 dark:text-white">Notifications</p>
                                @if ($unreadCount > 0)
                                    <form method="POST" action="{{ route('notifications.read-all') }}">
                                        @csrf
                                        <button type="submit" class="icon-btn icon-btn--approve icon-btn--sm" data-tooltip="Mark all read" aria-label="Mark all read"><i class="fa-solid fa-check-double" aria-hidden="true"></i></button>
                                    </form>
                                @endif
                            </div>

                            <div class="max-h-[65vh] overflow-y-auto sm:max-h-96">
                                @forelse ($notifications as $notification)
                                    <a href="{{ route('notifications.read', $notification) }}" class="flex items-start gap-2 border-b border-gray-50 px-4 py-3 text-left transition-colors duration-200 hover:bg-gray-50 dark:border-gray-700/50 dark:hover:bg-gray-700">
                                        <span @class(['mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full', 'bg-blue-500' => is_null($notification->read_at), 'bg-transparent' => ! is_null($notification->read_at)])></span>
                                        <span>
                                            <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ $notification->data['title'] ?? 'Notification' }}</span>
                                            <small class="block text-xs text-gray-500 dark:text-gray-400">{{ $notification->data['body'] ?? '' }}</small>
                                            <small class="block text-xs text-gray-500 dark:text-gray-400">{{ $notification->created_at->diffForHumans() }}</small>
                                        </span>
                                    </a>
                                @empty
                                    <small class="block px-4 py-6 text-center text-sm text-gray-500 dark:text-gray-400">No notifications yet.</small>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        x-data="{ dark: document.documentElement.classList.contains('dark') }"
                        @click="
                            dark = !dark;
                            document.documentElement.classList.toggle('dark', dark);
                            localStorage.theme = dark ? 'dark' : 'light';
                            window.dispatchEvent(new CustomEvent('theme-changed', { detail: { dark } }));
                        "
                        class="icon-btn icon-btn--neutral"
                        role="switch"
                        :aria-checked="dark.toString()"
                        data-tooltip="Toggle dark mode"
                        aria-label="Toggle dark mode"
                    >
                        <i x-show="!dark" class="fa-solid fa-moon" aria-hidden="true"></i>
                        <i x-show="dark" style="display: none;" class="fa-solid fa-sun" aria-hidden="true"></i>
                    </button>
                </div>

                <span class="relative ml-2 hidden h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full border border-gray-200 bg-blue-50 dark:border-gray-700 sm:flex" data-tooltip="{{ $me->name }} · {{ $accessLabel }}">
                    <span class="absolute inset-0 flex items-center justify-center text-sm font-bold text-blue-700">{{ Str::of($me->name)->substr(0, 1)->upper() }}</span>
                </span>
            </header>

            @php
                $pageNav = \App\Support\PageNavigator::resolve($navItems, request()->route()?->getName());
            @endphp
            <x-mobile-page-nav :prev="$pageNav['prev']" :next="$pageNav['next']" :current-label="$pageNav['current']" />

            {{-- Room at the foot for the floating bottom bar and the handset's
                 home indicator. One Alpine scope for the page. --}}
            <main x-data class="p-4 pb-[calc(6.5rem+env(safe-area-inset-bottom))] sm:p-6 sm:pb-[calc(6.5rem+env(safe-area-inset-bottom))] lg:p-8 lg:pb-8 dark:bg-gray-900">
                {{ $slot }}
            </main>
        </div>

        {{-- Phone and tablet: the School Admin's floating bottom bar, Home and
             the two busiest pages this member may open, then More. --}}
        @php
            $bottomItems = collect($navItems)
                ->filter(fn ($item) => in_array($item['route'], ['super-admin.schools.index', 'super-admin.subscriptions.index', 'super-admin.support-tickets.index', 'super-admin.payments.index', 'super-admin.cbt.index'], true))
                ->take(2)
                ->values();
            $bottomLabels = ['super-admin.subscriptions.index' => 'Approvals', 'super-admin.support-tickets.index' => 'Support'];
            $badges = array_filter([
                'super-admin.subscriptions.index' => $pendingApprovals,
                'super-admin.support-tickets.index' => $openTickets,
            ]);
            $isHome = request()->routeIs('super-admin.dashboard');
            $bottomNavItemClasses = fn (bool $isActive) => 'group relative flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-semibold transition-all duration-300 ease-out active:scale-90 '
                .($isActive ? 'text-blue-600 dark:text-blue-400' : 'text-gray-500 hover:text-blue-500 dark:text-gray-400 dark:hover:text-blue-400');
            $bottomNavIconClasses = fn (bool $isActive) => 'flex h-6 w-6 shrink-0 items-center justify-center transition-all duration-300 ease-out group-active:scale-90 '.($isActive ? '-translate-y-0.5' : '');
            $sheetCategories = collect($navGroups)->map(fn ($items) => collect($items)->map(fn ($item) => collect($item)->only(['route', 'label', 'url', 'icon', 'active'])->all())->all())->all();
        @endphp
        <div x-data="{ moreOpen: false }" x-effect="$dispatch('edn-more-toggle', { open: moreOpen })">
            <nav class="edn-glass-nav z-40 print:hidden lg:hidden" :class="moreOpen && 'z-[60]'" aria-label="Quick menu">
                <div class="grid" style="grid-template-columns: repeat({{ $bottomItems->count() + 2 }}, minmax(0, 1fr));">
                    <a href="{{ route('super-admin.dashboard') }}" class="{{ $bottomNavItemClasses($isHome) }}" @if ($isHome) aria-current="page" @endif>
                        <i class="{{ \App\Support\SidebarMeta::icon('super-admin.dashboard') }} fa-fw {{ $bottomNavIconClasses($isHome) }} text-[20px] leading-none" aria-hidden="true"></i>
                        Home
                    </a>

                    @foreach ($bottomItems as $item)
                        <a href="{{ $item['url'] }}" class="{{ $bottomNavItemClasses($item['active']) }}" @if ($item['active']) aria-current="page" @endif>
                            <i class="{{ $item['icon'] }} fa-fw {{ $bottomNavIconClasses($item['active']) }} text-[20px] leading-none" aria-hidden="true"></i>
                            {{ $bottomLabels[$item['route']] ?? $item['label'] }}
                            @if (($badges[$item['route']] ?? 0) > 0)
                                <span class="absolute right-[calc(50%-1.35rem)] top-1.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">{{ min($badges[$item['route']], 99) }}</span>
                            @endif
                        </a>
                    @endforeach

                    <button type="button" @click="moreOpen = ! moreOpen" :class="moreOpen && 'edn-more-open'" :aria-expanded="moreOpen.toString()" data-more-tab class="{{ $bottomNavItemClasses(false) }}">
                        <span class="edn-more-icon relative flex h-6 w-6 items-center justify-center"><i class="fa-solid fa-ellipsis fa-fw text-[20px] leading-none" aria-hidden="true"></i><i class="fa-solid fa-xmark fa-fw text-[20px] leading-none" aria-hidden="true"></i></span>
                        <span x-text="moreOpen ? 'Close' : 'More'">More</span>
                    </button>
                </div>
            </nav>

            <x-app-more-sheet :categories="$sheetCategories" :badges="$badges" :logout-url="route('logout')" title="AkademicNest Team" class="lg:hidden" />
        </div>
    </body>
</html>

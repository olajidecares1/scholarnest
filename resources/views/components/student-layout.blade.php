@props([
    'pageTitle' => 'Dashboard',
    'pageSubtitle' => null,
])

@php
    $platformSettings = \App\Models\Setting::current();
    $logoUrl = $platformSettings->logoUrl();
    $student = auth('student')->user();
    $school = $student->school;

    // One source for what this pupil may see, the bottom bar, the More sheet
    // and the home screen all read it, so they cannot disagree.
    $portalNav = \App\Support\PortalNavigation::forStudent($student);

    $unreadNotifications = \App\Support\PortalNavigation::unreadNotifications($student);
    $unreadMessages = \App\Support\PortalNavigation::unreadMessages($student);

    $portalBadges = array_filter([
        'student.notifications.index' => $unreadNotifications,
        'student.messages.index' => $unreadMessages,
    ]);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Using the page counts as activity: see resources/js/session-keep-alive.js. --}}
        <meta name="session-keep-alive" content="{{ route('session.keep-alive', absolute: false) }}">

        <title>{{ $pageTitle }} | {{ $school->name }}</title>

        <x-favicon :school="$school" />

        {{-- Installable: an icon on the home screen that opens THIS school. --}}
        <x-pwa :school="$school" portal="student" />
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        <script>
            if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- The platform palette first, then this school's own brand colour
             over it. The sidebar icons read --color-primary, so School A
             gets School A's colour and a school that has set none falls
             back to the platform's rather than losing its icons. --}}
        <style>
            {!! \App\Support\ThemePreset::cssVariables($platformSettings->theme_preset) !!}
            {!! $school?->website?->brand_primary_color ? \App\Support\BrandColorScale::cssVariables('primary', $school->website->brand_primary_color) : '' !!}
        </style>
    </head>
    <body class="overflow-x-hidden bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900 dark:text-gray-100">

        {{-- The app shell. These portals are phone and tablet interfaces at
             every width: there is no desktop layout to fall through to, so on a
             wide screen the app is centred at a comfortable reading width
             rather than stretched across two feet of glass. --}}
        <div class="mx-auto w-full max-w-3xl">
            @php
                $notifications = $student->notifications()->latest()->take(8)->get();
                $unreadCount = $student->unreadNotifications()->count();
            @endphp

            <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-gray-200 bg-white/90 px-4 py-3 backdrop-blur print:hidden dark:border-gray-800 dark:bg-gray-900/90 sm:px-6">
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-base font-bold text-gray-900 dark:text-white">{{ $pageTitle }}</h1>
                    @if ($pageSubtitle)
                        <small class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $pageSubtitle }}</small>
                    @endif
                </div>

                <x-install-app-button />

                <div class="flex items-center gap-2.5 rounded-[8px] border border-gray-200 bg-gray-50 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-900">
                    {{-- Messages sit beside the bell, as they would on a phone.
                         The bell keeps its dropdown; this is the envelope. --}}
                    <x-portal-top-actions
                        :messages-url="\Illuminate\Support\Facades\Route::has('student.messages.index') ? route('student.messages.index', $school) : null"
                        :unread-messages="$unreadMessages"
                    />

                    <div class="relative" x-data="{ open: false }">
                        <button type="button" @click="open = !open" @click.outside="open = false" class="icon-btn icon-btn--neutral" data-tooltip="Notifications" aria-label="Notifications">
                            <i class="fa-solid fa-bell" aria-hidden="true"></i>
                            @if($unreadCount > 0)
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
                            class="absolute right-0 z-30 mt-2 w-80 rounded-[8px] border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800"
                        >
                            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-gray-700">
                                <p class="text-sm font-bold text-gray-900 dark:text-white">Notifications</p>
                            </div>

                            <div class="max-h-80 overflow-y-auto">
                                @forelse ($notifications as $notification)
                                    <div class="flex items-start gap-2 border-b border-gray-50 px-4 py-3 dark:border-gray-700/50">
                                        @if (is_null($notification->read_at))
                                            <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"></span>
                                        @else
                                            <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-transparent"></span>
                                        @endif
                                        <span>
                                            <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ $notification->data['title'] ?? 'Notification' }}</span>
                                            <small class="block text-xs text-gray-500 dark:text-gray-400">{{ $notification->data['body'] ?? '' }}</small>
                                            <small class="block text-xs text-gray-400">{{ $notification->created_at->diffForHumans() }}</small>
                                        </span>
                                    </div>
                                @empty
                                    <small class="block px-4 py-6 text-center text-sm text-gray-500 dark:text-gray-400">No notifications yet.</small>
                                @endforelse
                            </div>
                            @if (\Illuminate\Support\Facades\Route::has('student.notifications.index'))
                                <a href="{{ route('student.notifications.index', $school) }}" class="block border-t border-gray-100 px-4 py-2.5 text-center text-xs font-semibold text-blue-600 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700">View All</a>
                            @endif
                        </div>
                    </div>

                    <button
                        type="button"
                        x-data="{ dark: document.documentElement.classList.contains('dark') }"
                        @click="
                            dark = !dark;
                            document.documentElement.classList.toggle('dark', dark);
                            localStorage.theme = dark ? 'dark' : 'light';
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

                <span class="relative ml-2 hidden h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full border border-gray-200 bg-blue-50 dark:border-gray-700 sm:flex">
                    <span class="absolute inset-0 flex items-center justify-center text-sm font-bold text-blue-700">{{ Str::of($student->first_name)->substr(0, 1)->upper() }}</span>
                    @if ($photoSrc = $student->availablePhotoUrl())
                        <img data-fallback="{{ $student->initials() }}" src="{{ $photoSrc }}" alt="{{ $student->fullName() }}" class="relative h-full w-full object-cover">
                    @endif
                </span>
            </header>

            @php
                // Prev/next walks the same menu as everything else, so the
                // order a swipe follows is the order the home screen shows.
                $pageNavItems = collect([
                    ['route' => 'student.dashboard', 'label' => 'Home', 'url' => route('student.dashboard', $school)],
                ])
                    ->concat(collect($portalNav['categories'])->flatten(1)->map(
                        fn (array $item) => ['route' => $item['route'], 'label' => $item['label'], 'url' => $item['url']]
                    ))
                    ->values()
                    ->all();
                $pageNav = \App\Support\PageNavigator::resolve($pageNavItems, request()->route()?->getName());
            @endphp
            <x-mobile-page-nav :prev="$pageNav['prev']" :next="$pageNav['next']" :current-label="$pageNav['current']" always-visible />

            {{-- x-data: the page is one Alpine scope, so a button anywhere on it can
                 use @click (opening a preview, $store...) without its own x-data. --}}
            <main x-data class="edn-portal-main p-3 sm:p-5 dark:bg-gray-900">
                {{ $slot }}

                <x-app-version class="mt-6 text-center" />
            </main>
        </div>

        {{-- The app-style bottom bar. Every item, and every plan and role
             rule behind it, comes from App\Support\PortalNavigation. --}}
        <x-portal-bottom-nav
            :primary="$portalNav['primary']"
            :categories="$portalNav['categories']"
            :badges="$portalBadges"
            :logout-url="route('student.logout', $school)"
        />

        <x-idle-session-guard :logout-url="route('student.logout', $school)" />
    </body>
</html>

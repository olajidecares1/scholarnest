@props([
    'pageTitle' => 'Dashboard',
    'pageSubtitle' => null,
])

@php
    $platformSettings = \App\Models\Setting::current();
    $staff = auth('staff')->user();
    $school = $staff->school;

    // One source for what this member of staff may see, the bottom bar, the
    // More sheet and the home screen all read it, so they cannot disagree.
    $portalNav = \App\Support\PortalNavigation::forStaff($staff);
    $portalBadges = [];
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
        <x-pwa :school="$school" portal="staff" />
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
            <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-gray-200 bg-white/90 px-4 py-3 backdrop-blur print:hidden dark:border-gray-800 dark:bg-gray-900/90 sm:px-6">
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-base font-bold text-gray-900 dark:text-white">{{ $pageTitle }}</h1>
                    @if ($pageSubtitle)
                        <small class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $pageSubtitle }}</small>
                    @endif
                </div>

                <x-install-app-button />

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

                <span class="relative ml-2 hidden h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full border border-gray-200 bg-blue-50 dark:border-gray-700 sm:flex">
                    @if ($photoSrc = $staff->availablePhotoUrl())
                        <img data-fallback="{{ $staff->initials() }}" src="{{ $photoSrc }}" class="h-full w-full object-cover">
                    @else
                        <span class="absolute inset-0 flex items-center justify-center text-sm font-bold text-blue-700">{{ Str::of($staff->fullName())->substr(0, 1)->upper() }}</span>
                    @endif
                </span>
            </header>

            @php
                // Prev/next walks the same menu as everything else, so the
                // order a swipe follows is the order the home screen shows.
                $pageNavItems = collect([
                    ['route' => 'staff.dashboard', 'label' => 'Home', 'url' => route('staff.dashboard', $school)],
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
            :logout-url="route('staff.logout', $school)"
        />

        <x-idle-session-guard :logout-url="route('staff.logout', $school)" />
    </body>
</html>

{{-- Suspicious activity across every school and portal, and the addresses
     blocked for it. See App\Http\Controllers\SuperAdmin\SecurityController
     and App\Services\Security\SecurityMonitor. --}}
@php
    $severityStyle = [
        'high' => 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-900/30 dark:text-red-300 dark:ring-red-800',
        'medium' => 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-800',
        'low' => 'bg-gray-100 text-gray-600 ring-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:ring-gray-600',
    ];
    $severityLabel = ['high' => 'Serious', 'medium' => 'Watch', 'low' => 'Info'];
@endphp

<x-super-admin-layout page-title="Security" page-subtitle="Suspicious activity, and the addresses blocked for it.">
    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-[8px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400">{{ session('status') }}</div>
        @endif

        {{-- The last 24 hours. --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5" data-security-stats>
            @foreach ([
                ['Events today', $stats['events'], 'fa-list-check', 'text-gray-900 dark:text-white'],
                ['Serious', $stats['serious'], 'fa-triangle-exclamation', $stats['serious'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'],
                ['Failed sign-ins', $stats['failed_sign_ins'], 'fa-key', 'text-gray-900 dark:text-white'],
                ['Blocked now', $stats['blocked_now'], 'fa-ban', $stats['blocked_now'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'],
                ['Accounts locked', $stats['locked'], 'fa-lock', 'text-gray-900 dark:text-white'],
            ] as [$label, $value, $icon, $tone])
                <div class="rounded-[10px] border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                    <small class="flex items-center gap-1.5 text-xs font-medium text-gray-500 dark:text-gray-400"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i> {{ $label }}</small>
                    <p class="mt-1 text-2xl font-bold {{ $tone }}">{{ number_format($value) }}</p>
                    <small class="block text-[11px] text-gray-400">{{ $label === 'Blocked now' ? 'right now' : 'last 24 hours' }}</small>
                </div>
            @endforeach
        </div>

        {{-- Is the app seeing visitors' own addresses? --}}
        <div @class([
            'flex items-start gap-3 rounded-[10px] border p-4 text-sm',
            'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-900/50 dark:bg-blue-900/20 dark:text-blue-200' => $yourAddressBlockable || ! $blockingOn,
            'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/50 dark:bg-amber-900/20 dark:text-amber-200' => ! $yourAddressBlockable && $blockingOn,
        ]) data-your-address>
            <i class="fa-solid fa-location-dot mt-0.5" aria-hidden="true"></i>
            <div>
                <p class="font-semibold">Your address, as the website sees it: <span class="font-mono">{{ $yourAddress ?? 'unknown' }}</span></p>
                <small class="mt-1 block">
                    <i class="fa-solid fa-mobile-screen mr-1" aria-hidden="true"></i>{{ $yourDevice }}
                    @if ($yourLocation) · <i class="fa-solid fa-location-dot mx-1" aria-hidden="true"></i>{{ $yourLocation }} @endif
                </small>
                @if (! $blockingOn)
                    <small class="mt-1 block">Blocking is switched off (SECURITY_BLOCKING=false): suspicious activity is recorded, nothing is blocked.</small>
                @elseif ($yourAddressBlockable)
                    <small class="mt-1 block">This should match your real internet address (search "what is my IP" to check). If it does, blocking works one visitor at a time.</small>
                @else
                    <small class="mt-1 block">This is a private or shared address, not yours. Activity is still recorded, but no address like this is ever blocked, so blocking is not protecting the site yet. Tell your developer.</small>
                @endif
            </div>
        </div>

        @unless ($locationsOn)
            <div class="flex items-start gap-3 rounded-[10px] border border-gray-200 bg-white p-4 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300" data-locations-off>
                <i class="fa-solid fa-map-location-dot mt-0.5 text-gray-400" aria-hidden="true"></i>
                <small class="block">Locations are not on yet: approximate places (city, state, network) appear beside addresses after the next deploy, which fetches the free location database by itself. Nothing to set up. If it still shows after a deploy, add <span class="font-mono">php artisan security:geoip-update</span> as the last build command in Laravel Cloud.</small>
            </div>
        @endunless

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Blocked addresses, and blocking one by hand. --}}
            <div class="rounded-[10px] border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800 lg:col-span-1" data-blocked-ips>
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">Blocked addresses</h2>
                <small class="field-hint">Turned away from the whole website. Blocked automatically after a hacking tool, a scanner, break-in code or password guessing, or by you.</small>

                <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($blocked as $block)
                        <li class="flex items-start gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-mono text-sm font-semibold text-gray-900 dark:text-white">{{ $block->ip_address }}</p>
                                <small class="block text-xs text-gray-600 dark:text-gray-300">{{ $block->reason }}</small>
                                <small class="block text-[11px] text-gray-400">
                                    {{ $block->blocked_until ? 'Until '.$block->blocked_until->timezone('Africa/Lagos')->format('j M, g:ia') : 'Permanently' }}
                                    @if ($block->times_blocked > 1) · blocked {{ $block->times_blocked }} times @endif
                                    @if ($block->blocker) · by {{ $block->blocker->name }} @endif
                                </small>
                            </div>
                            <form method="POST" action="{{ route('super-admin.security.unblock', $block) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Unblock '.$block->ip_address.'?') }})">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn rounded-[8px] border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200">Unblock</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">No address is blocked.</li>
                    @endforelse
                </ul>

                <form method="POST" action="{{ route('super-admin.security.block') }}" class="mt-4 space-y-3 border-t border-gray-100 pt-4 dark:border-gray-700">
                    @csrf
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Block an address</p>
                    <div>
                        <input type="text" name="ip_address" value="{{ old('ip_address') }}" placeholder="e.g. 102.89.1.2" class="w-full font-mono" aria-label="Address to block" required>
                        @error('ip_address') <small class="mt-1 block text-xs text-red-600">{{ $message }}</small> @enderror
                    </div>
                    <x-select-field name="duration" :options="$durations" selected="1440" placeholder="How long" />
                    <input type="text" name="reason" value="{{ old('reason') }}" maxlength="200" placeholder="Reason (optional)" class="w-full" aria-label="Reason">
                    <button type="submit" class="btn w-full rounded-[8px] bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Block address</button>
                </form>
            </div>

            {{-- Everything suspicious, newest first. --}}
            <div class="rounded-[10px] border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800 lg:col-span-2" data-security-events>
                <form method="GET" action="{{ route('super-admin.security.index') }}" class="grid gap-3 border-b border-gray-100 p-4 dark:border-gray-700 sm:grid-cols-2 xl:grid-cols-4">
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Address, phone, place, person…" class="w-full sm:col-span-2 xl:col-span-1" aria-label="Search">
                    <x-select-field name="type" :options="collect(['' => 'Every kind'])->union(\App\Models\SecurityEvent::TYPES)" :selected="$filters['type'] ?? ''" placeholder="Every kind" />
                    <x-select-field name="severity" :options="['' => 'Any seriousness', 'high' => 'Serious', 'medium' => 'Watch', 'low' => 'Info']" :selected="$filters['severity'] ?? ''" placeholder="Any seriousness" />
                    <div class="flex gap-2">
                        <x-select-field name="days" :options="['1' => 'Last 24 hours', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days']" :selected="(string) $filters['days']" placeholder="When" />
                        <button type="submit" class="icon-btn icon-btn--neutral shrink-0" data-tooltip="Apply filters" aria-label="Apply filters"><i class="fa-solid fa-filter" aria-hidden="true"></i></button>
                    </div>
                </form>

                <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($events as $event)
                        <li class="flex gap-3 px-4 py-3" data-security-event>
                            <span class="mt-0.5 h-fit shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ring-1 {{ $severityStyle[$event->severity] ?? $severityStyle['low'] }}">{{ $severityLabel[$event->severity] ?? $event->severity }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $event->label() }}</p>
                                <p class="break-words text-sm text-gray-700 dark:text-gray-300">{{ $event->summary }}</p>
                                @if ($event->device || $event->location)
                                    <small class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-gray-600 dark:text-gray-300" data-event-device>
                                        @if ($event->device)
                                            <span><i class="fa-solid {{ ($event->details['device']['type'] ?? null) === 'computer' ? 'fa-display' : (($event->details['device']['type'] ?? null) === 'bot' ? 'fa-robot' : 'fa-mobile-screen') }} mr-1 text-gray-400" aria-hidden="true"></i>{{ $event->device }}</span>
                                        @endif
                                        @if ($event->location)
                                            <span><i class="fa-solid fa-location-dot mr-1 text-gray-400" aria-hidden="true"></i>{{ $event->location }}</span>
                                        @endif
                                    </small>
                                @endif
                                <small class="mt-0.5 block break-all text-xs text-gray-500 dark:text-gray-400">
                                    <span class="font-mono">{{ $event->ip_address ?? 'unknown address' }}</span>
                                    @if ($event->actor_name) · {{ $event->actor_name }}{{ $event->guard ? ' ('.$event->guard.')' : '' }} @endif
                                    @if ($event->school) · {{ $event->school->name }} @endif
                                    {{-- The app's own pages have long scrambled addresses
                                         (App\Support\SecureRoute): unreadable, so named instead. --}}
                                    @if ($event->path) · {{ $event->method }} {{ \Illuminate\Support\Str::limit(preg_replace('/[0-9a-f]{40,}/i', '[private page]', $event->path), 60) }} @endif
                                </small>
                            </div>
                            <small class="shrink-0 text-right text-[11px] text-gray-400" title="{{ $event->created_at->timezone('Africa/Lagos')->format('j M Y, g:i:sa') }}">
                                {{ $event->created_at->timezone('Africa/Lagos')->format('j M') }}<br>{{ $event->created_at->timezone('Africa/Lagos')->format('g:ia') }}
                            </small>
                        </li>
                    @empty
                        <li class="px-4 py-12 text-center text-sm text-gray-500 dark:text-gray-400">
                            <i class="fa-solid fa-shield-halved mb-2 block text-2xl text-green-500" aria-hidden="true"></i>
                            Nothing suspicious{{ ($filters['type'] ?? $filters['severity'] ?? $filters['search'] ?? null) ? ' matches these filters' : ' in this time' }}.
                        </li>
                    @endforelse
                </ul>

                @if ($events->hasPages())
                    <div class="border-t border-gray-100 px-4 py-3 dark:border-gray-700">{{ $events->links() }}</div>
                @endif
            </div>
        </div>

        {{-- DB-IP's licence (CC BY 4.0) asks for this credit wherever its places are shown. --}}
        @if ($locationCredit)
            <small class="block text-right text-[11px] text-gray-400" data-location-credit>
                Places: <a href="{{ $locationCredit['url'] }}" target="_blank" rel="noopener noreferrer" class="underline hover:text-gray-600">{{ $locationCredit['text'] }}</a>
            </small>
        @endif
    </div>
</x-super-admin-layout>

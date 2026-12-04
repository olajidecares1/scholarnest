@props([
    'categories' => [],
    'badges' => [],
    // A search box over the tiles: on in the More sheet, where a School
    // Admin has thirty-odd features to find, off on a home screen.
    'searchable' => false,
    // 'tiles' (the home screens' app grid) or 'list' (the More sheet: plain
    // grouped rows, as a phone's own settings list).
    'layout' => 'tiles',
])

{{-- The portal's features, laid out the way a phone app lays out its home
     screen: an icon, the name beneath it in <small>, grouped under a heading.

     Every portal uses it (School Admin, teacher, parent, pupil): on the
     teacher, parent and pupil home screens as a grid, and in the More sheet
     (x-app-more-sheet) as a list. The grid is drawn the way a bank or school
     app draws its own: each section a plain card with an ordinary heading, and
     each feature a flat icon on a pale square of its section's colour. No
     gloss, glow or gradient, and nothing that animates in. The main
     (Academic) section takes the school's own brand colour
     (--color-primary). --}}
@php
    // A pale square and a coloured glyph per section, picked by what the
    // section is about, so "Academic" is the same colour in every portal.
    // Full class strings, so Tailwind sees them.
    $tints = [
        'academic' => 'bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300',
        'result' => 'bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300',
        'exam' => 'bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300',
        'learn' => 'bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-300',
        'child' => 'bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-300',
        'overview' => 'bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-300',
        'communi' => 'bg-rose-50 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300',
        'support' => 'bg-rose-50 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300',
        'school life' => 'bg-violet-50 text-violet-600 dark:bg-violet-500/15 dark:text-violet-300',
        'operation' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'finance' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'payment' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'billing' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'website' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'content' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'people' => 'bg-cyan-50 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300',
        'account' => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
        'setting' => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
    ];
    $tintFallback = [
        'bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300',
        'bg-sky-50 text-sky-600 dark:bg-sky-500/15 dark:text-sky-300',
        'bg-rose-50 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300',
        'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'bg-violet-50 text-violet-600 dark:bg-violet-500/15 dark:text-violet-300',
        'bg-cyan-50 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300',
    ];
    $tintFor = function (string $category, int $index) use ($tints, $tintFallback): string {
        foreach ($tints as $word => $tint) {
            if (str_contains(strtolower($category), $word)) {
                return $tint;
            }
        }

        return $tintFallback[$index % count($tintFallback)];
    };

    // The list's small icon squares: one flat colour per section, no
    // gradient, glow or gloss.
    $solid = [
        'academic' => 'bg-primary-600', 'result' => 'bg-primary-600', 'exam' => 'bg-primary-600',
        'learn' => 'bg-sky-500', 'child' => 'bg-sky-500', 'overview' => 'bg-sky-500',
        'communi' => 'bg-rose-500', 'support' => 'bg-rose-500',
        'school life' => 'bg-violet-500',
        'operation' => 'bg-orange-500', 'finance' => 'bg-orange-500', 'payment' => 'bg-orange-500', 'billing' => 'bg-orange-500',
        'website' => 'bg-emerald-600', 'content' => 'bg-emerald-600',
        'people' => 'bg-cyan-600',
        'account' => 'bg-gray-500', 'setting' => 'bg-gray-500', 'platform' => 'bg-gray-500',
    ];
    $solidFallback = ['bg-primary-600', 'bg-sky-500', 'bg-rose-500', 'bg-emerald-600', 'bg-orange-500', 'bg-violet-500', 'bg-cyan-600'];
    $solidFor = function (string $category, int $index) use ($solid, $solidFallback): string {
        foreach ($solid as $word => $tone) {
            if (str_contains(strtolower($category), $word)) {
                return $tone;
            }
        }

        return $solidFallback[$index % count($solidFallback)];
    };
@endphp

@if ($layout === 'list')
<div
    {{ $attributes }}
    @if ($searchable)
        x-data="{
            q: '',
            has(label) { return label.toLowerCase().includes(this.q.trim().toLowerCase()); },
            any(labels) { return labels.some((label) => this.has(label)); },
        }"
    @endif
>
    @if ($searchable)
        <label class="relative mb-5 block">
            <span class="sr-only">Search the menu</span>
            <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[13px] text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
            <input
                type="search"
                x-model="q"
                placeholder="Search"
                autocomplete="off"
                class="edn-menu-search w-full rounded-[10px] border-0 bg-gray-200/80 py-2 pl-9 pr-3 text-[15px] text-gray-900 placeholder:text-gray-500 focus:bg-white focus:ring-2 focus:ring-primary-500/40 dark:bg-gray-800 dark:text-white dark:placeholder:text-gray-400"
            >
        </label>
    @endif

    <div class="space-y-5">
        @php $sectionIndex = 0; @endphp
        @foreach ($categories as $category => $items)
            @continue(empty($items))
            @php $tone = $solidFor((string) $category, $sectionIndex++); @endphp

            <section @if ($searchable) x-show="any(@js(collect($items)->pluck('label')->all()))" @endif>
                <h2 class="px-4 pb-1.5 text-[12px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $category }}</h2>

                <ul class="overflow-hidden rounded-[12px] bg-white dark:bg-gray-800">
                    @foreach ($items as $item)
                        @php
                            $isActive = ! empty($item['active']);
                            $badge = $badges[$item['route'] ?? ''] ?? null;
                        @endphp
                        <li @if ($searchable) x-show="has(@js($item['label']))" @endif>
                            <a
                                href="{{ $item['url'] }}"
                                @if ($isActive) aria-current="page" @endif
                                class="flex min-h-[48px] items-center gap-3 pl-3 transition-colors duration-100 hover:bg-gray-50 active:bg-gray-100 dark:hover:bg-gray-700/50 dark:active:bg-gray-700"
                            >
                                <span class="flex h-[30px] w-[30px] shrink-0 items-center justify-center rounded-[8px] {{ $tone }}">
                                    <i class="{{ $item['icon'] }} fa-fw text-[14px] leading-none text-white" aria-hidden="true"></i>
                                </span>
                                {{-- The separator starts after the icon, as in a phone's settings. --}}
                                <span @class([
                                    'flex min-h-[48px] min-w-0 flex-1 items-center gap-2 py-2.5 pr-3',
                                    'border-t border-gray-200/80 dark:border-gray-700' => ! $loop->first,
                                ])>
                                    <span @class([
                                        'min-w-0 flex-1 truncate text-[15px]',
                                        'font-semibold text-primary-700 dark:text-primary-300' => $isActive,
                                        'text-gray-900 dark:text-gray-100' => ! $isActive,
                                    ])>{{ $item['label'] }}</span>
                                    @if ($badge)
                                        <span class="shrink-0 rounded-full bg-red-600 px-1.5 text-[12px] font-semibold leading-5 text-white">{{ $badge > 99 ? '99+' : $badge }}</span>
                                    @endif
                                    @if ($isActive)
                                        <i class="fa-solid fa-check shrink-0 text-[13px] text-primary-600 dark:text-primary-300" aria-hidden="true"></i>
                                        <span class="sr-only">(this page)</span>
                                    @else
                                        <i class="fa-solid fa-chevron-right shrink-0 text-[12px] text-gray-400 dark:text-gray-500" aria-hidden="true"></i>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        @if ($searchable)
            <small x-show="q.trim() !== '' && ! any(@js(collect($categories)->flatten(1)->pluck('label')->all()))" x-cloak class="block py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                Nothing matches "<span x-text="q.trim()"></span>".
            </small>
        @endif

        {{ $slot }}
    </div>
</div>
@else

<div
    {{ $attributes->class(['edn-app-menu']) }}
    @if ($searchable)
        x-data="{
            q: '',
            has(label) { return label.toLowerCase().includes(this.q.trim().toLowerCase()); },
            any(labels) { return labels.some((label) => this.has(label)); },
        }"
    @endif
>
    @if ($searchable)
        <label class="edn-sheet-rise relative mb-4 block" style="--d: 130ms">
            <span class="sr-only">Search features</span>
            <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-gray-400" aria-hidden="true"></i>
            <input
                type="search"
                x-model="q"
                placeholder="Search features…"
                autocomplete="off"
                class="edn-menu-search w-full rounded-[14px] border-0 bg-gray-900/5 py-2.5 pl-10 pr-3 text-sm text-gray-900 placeholder:text-gray-400 focus:ring-2 focus:ring-primary-500/40 dark:bg-white/10 dark:text-white"
            >
        </label>
    @endif

    <div class="space-y-3">
        @php $sectionIndex = 0; @endphp
        @foreach ($categories as $category => $items)
            @continue(empty($items))
            @php $tint = $tintFor((string) $category, $sectionIndex++); @endphp

            <section
                @if ($searchable) x-show="any(@js(collect($items)->pluck('label')->all()))" @endif
                class="rounded-[14px] border border-gray-200/80 bg-white px-2 pb-3 pt-3.5 dark:border-gray-700/70 dark:bg-gray-800"
            >
                <h2 class="px-2 text-[15px] font-semibold text-gray-900 dark:text-gray-100">{{ \Illuminate\Support\Str::ucfirst(mb_strtolower((string) $category)) }}</h2>

                {{-- Four across on a phone (three below 360px), more as a
                     tablet widens. --}}
                <div class="mt-2.5 grid grid-cols-3 gap-y-1 min-[360px]:grid-cols-4 min-[540px]:grid-cols-5 md:grid-cols-6">
                    @foreach ($items as $item)
                        @php
                            $isActive = ! empty($item['active']);
                            $badge = $badges[$item['route'] ?? ''] ?? null;
                        @endphp
                        <a
                            href="{{ $item['url'] }}"
                            @if ($searchable) x-show="has(@js($item['label']))" @endif
                            @if ($isActive) aria-current="page" @endif
                            title="{{ $item['description'] ?? $item['label'] }}"
                            class="edn-grid-item flex flex-col items-center gap-1.5 rounded-[10px] px-1 py-2 text-center transition-colors duration-100 hover:bg-gray-50 active:bg-gray-100 dark:hover:bg-gray-700/40 dark:active:bg-gray-700/70"
                        >
                            <span @class([
                                'relative flex h-11 w-11 shrink-0 items-center justify-center rounded-[12px]',
                                $tint,
                                'outline outline-2 outline-offset-2 outline-primary-500 dark:outline-primary-300' => $isActive,
                            ])>
                                <i class="{{ $item['icon'] }} fa-fw text-[18px] leading-none" aria-hidden="true"></i>

                                @if ($badge)
                                    <span class="absolute -right-1.5 -top-1.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white dark:ring-gray-800">{{ $badge > 99 ? '99+' : $badge }}</span>
                                @endif
                            </span>

                            <small @class([
                                'line-clamp-2 w-full text-[12px] leading-[1.25]',
                                'font-semibold text-primary-700 dark:text-primary-300' => $isActive,
                                'font-medium text-gray-700 dark:text-gray-300' => ! $isActive,
                            ])>{{ $item['label'] }}</small>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach

        @if ($searchable)
            <small x-show="q.trim() !== '' && ! any(@js(collect($categories)->flatten(1)->pluck('label')->all()))" x-cloak class="block py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                No feature matches "<span x-text="q.trim()"></span>".
            </small>
        @endif
    </div>
</div>
@endif

@props([
    'categories' => [],
    'badges' => [],
    'logoutUrl',
    'title' => 'Menu',
])

{{-- The More sheet of every portal (School Admin, Super Admin, teacher,
     parent, pupil): a plain sheet that slides up over a dimmed page, with
     the portal's features as grouped list rows (x-portal-app-menu,
     layout "list"), the way a phone's own settings list looks, and Log Out
     as the last row.

     Lives inside the bottom bar's x-data, whose `moreOpen` opens it. --}}
<div
    x-show="moreOpen"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    @click="moreOpen = false"
    class="fixed inset-0 z-50 bg-black/40 print:hidden"
    style="display: none;"
></div>

<div
    x-show="moreOpen"
    x-transition:enter="transition ease-out duration-[250ms]"
    x-transition:enter-start="translate-y-full"
    x-transition:enter-end="translate-y-0"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="translate-y-0"
    x-transition:leave-end="translate-y-full"
    @keydown.escape.window="moreOpen = false"
    x-on:edn-sheet-close="moreOpen = false"
    {{ $attributes->class(['edn-more-sheet fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[90dvh] w-full max-w-3xl flex-col rounded-t-[16px] bg-gray-100 shadow-2xl print:hidden dark:bg-gray-900']) }}
    style="display: none;"
    role="dialog"
    aria-modal="true"
    aria-label="{{ $title }}"
>
    {{-- Drag this part down to close (resources/js/sheet-drag.js). --}}
    <div class="shrink-0 touch-none px-4 pb-2 pt-2" data-sheet-grab>
        <div class="mx-auto h-1 w-9 rounded-full bg-gray-300 dark:bg-gray-600"></div>

        <div class="mt-2.5 flex items-center justify-between gap-3">
            <p class="min-w-0 truncate text-[17px] font-semibold text-gray-900 dark:text-white">{{ $title }}</p>
            <button type="button" @click="moreOpen = false" class="shrink-0 rounded-[8px] px-2 py-1 text-[15px] font-semibold text-primary-600 hover:bg-gray-200/70 dark:text-primary-300 dark:hover:bg-gray-800">
                Done
            </button>
        </div>
    </div>

    {{-- Room at the foot for the bottom bar, which floats over the open sheet. --}}
    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-[calc(env(safe-area-inset-bottom)+6.5rem)] pt-2">
        <x-portal-app-menu :categories="$categories" :badges="$badges" layout="list" searchable>
            <form method="POST" action="{{ $logoutUrl }}" class="pt-1">
                @csrf
                <button type="submit" class="flex min-h-[48px] w-full items-center justify-center rounded-[12px] bg-white text-[15px] font-medium text-red-600 transition-colors duration-100 hover:bg-gray-50 active:bg-gray-100 dark:bg-gray-800 dark:text-red-400 dark:hover:bg-gray-700/50">
                    Log Out
                </button>
            </form>
        </x-portal-app-menu>
    </div>
</div>

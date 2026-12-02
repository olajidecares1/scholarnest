@props(['student', 'url', 'initial' => []])

{{--
    A pupil's Affective Domain and Psychomotor Skill ratings, 5 to 1, for their
    report card: optional, each tap saves at once. The same panel for the Class
    Teacher and the School Admin; see resources/js/student-ratings-box.js and
    App\Support\StudentRatings.
--}}
@php
    $groupsForBox = collect(\App\Support\StudentRatings::groups())->map(fn ($items, $title) => ['title' => $title, 'items' => collect($items)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()])->values();
@endphp
<div
    class="mt-2 w-full sm:w-80"
    x-data="studentRatingsBox({ url: @js($url), initial: @js((object) ($initial ?? [])), total: {{ count(\App\Support\StudentRatings::keys()) }} })"
>
    <button type="button" x-on:click="open = ! open" :aria-expanded="open" class="flex w-full items-center gap-2 rounded-[8px] border border-gray-200 bg-gray-50 px-2.5 py-1.5 text-left text-[12px] font-semibold text-gray-800 transition-colors duration-150 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-100 dark:hover:bg-gray-800">
        <i class="fa-solid fa-star-half-stroke text-[11px] text-primary-600" aria-hidden="true"></i>
        <span class="min-w-0 flex-1">Rate behaviour &amp; skills</span>
        <span class="rounded-full px-1.5 text-[10.5px] tabular-nums" :class="rated === total ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300' : 'bg-white text-gray-700 dark:bg-gray-800 dark:text-gray-200'" x-text="rated + '/' + total"></span>
        <i class="fa-solid fa-chevron-down text-[9px] transition-transform duration-200" :class="open && 'rotate-180'" aria-hidden="true"></i>
    </button>

    <div x-show="open" x-transition.opacity.duration.150ms x-cloak class="mt-1.5 space-y-2 rounded-[10px] border border-gray-200 bg-white p-2 shadow-sm dark:border-gray-700 dark:bg-gray-900">
        {{-- The scale, as the card's key reads. --}}
        <div class="flex flex-wrap gap-1">
            @foreach (\App\Support\StudentRatings::SCALE as $point => $meaning)
                <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 py-0.5 pl-0.5 pr-2 text-[10.5px] font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                    <span class="flex h-4 w-4 items-center justify-center rounded-full bg-white text-[9.5px] font-bold text-primary-700 dark:bg-gray-700 dark:text-primary-300">{{ $point }}</span>{{ $meaning }}
                </span>
            @endforeach
        </div>

        {{-- A table per group: the item, then a small circle under
             each of 5 to 1, as the card's own columns run. --}}
        <template x-for="group in @js($groupsForBox)" :key="group.title">
            <div class="overflow-hidden rounded-[8px] border border-gray-200 dark:border-gray-700">
                {{-- A grid, not a <table>: the page's list table restacks
                     every table body inside it into cards on a phone. --}}
                <div role="table" :aria-label="group.title">
                    <div role="row" class="grid grid-cols-[minmax(0,1fr)_repeat(5,28px)] items-center bg-gray-50 pr-1 dark:bg-gray-800/60">
                        <span role="columnheader" class="px-2 py-1.5 text-[10.5px] font-bold uppercase tracking-wide text-gray-900 [word-break:normal] dark:text-gray-100" x-text="group.title"></span>
                        <template x-for="n in [5, 4, 3, 2, 1]" :key="n">
                            <span role="columnheader" class="py-1.5 text-center text-[11px] font-bold text-gray-800 dark:text-gray-200" x-text="n"></span>
                        </template>
                    </div>
                    <template x-for="(item, index) in group.items" :key="item.key">
                        <div role="row" class="grid grid-cols-[minmax(0,1fr)_repeat(5,28px)] items-center border-t border-gray-100 pr-1 dark:border-gray-800" :class="index % 2 ? 'bg-gray-50/70 dark:bg-gray-800/30' : 'bg-white dark:bg-gray-900'">
                            <span role="rowheader" class="px-2 py-1 text-[12px] leading-snug text-gray-900 [overflow-wrap:normal] [word-break:normal] dark:text-gray-100" x-text="item.label"></span>
                            <template x-for="n in [5, 4, 3, 2, 1]" :key="n">
                                <span role="cell" class="flex justify-center py-1">
                                    <button type="button" role="radio" :aria-checked="isChosen(item.key, n)" :aria-label="item.label + ': ' + n"
                                            x-on:click="rate(item.key, n)"
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-full border text-[11px] font-bold tabular-nums transition-colors duration-100"
                                            :class="isChosen(item.key, n) ? 'border-primary-600 bg-primary-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-700 hover:border-primary-400 hover:text-primary-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200'"
                                            x-text="n"></button>
                                </span>
                            </template>
                        </div>
                    </template>
                    <div class="flex items-center justify-end gap-1 whitespace-nowrap border-t border-gray-100 bg-gray-50 px-2 py-1 text-[10.5px] dark:border-gray-800 dark:bg-gray-800/60">
                        <span class="text-gray-700 dark:text-gray-300">Fill empty with</span>
                        <template x-for="n in [5, 4, 3]" :key="n">
                            <button type="button" x-on:click="rateAll(group.items.map(i => i.key), n)" :aria-label="'Rate every empty ' + group.title + ' item ' + n" class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-gray-300 bg-white text-[10px] font-bold text-gray-700 hover:border-primary-400 hover:text-primary-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200" x-text="n"></button>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        <div class="flex min-h-[20px] items-center justify-between gap-2 px-0.5 text-[11px]" aria-live="polite">
            <span>
                <span x-show="state === 'saving'" x-cloak class="text-gray-700 dark:text-gray-300"><i class="fa-solid fa-spinner fa-spin mr-0.5" aria-hidden="true"></i> Saving…</span>
                <span x-show="state === 'saved'" x-cloak class="text-green-700 dark:text-green-400"><i class="fa-solid fa-circle-check mr-0.5" aria-hidden="true"></i> Saved</span>
                <span x-show="state === 'error'" x-cloak class="text-red-700 dark:text-red-400"><i class="fa-solid fa-triangle-exclamation mr-0.5" aria-hidden="true"></i> Not saved yet. Trying again…</span>
            </span>
            <button type="button" x-show="rated > 0" x-on:click="if (confirm({{ \Illuminate\Support\Js::from('Clear all of '.$student->first_name."'s ratings?") }})) clearAll(Object.keys(ratings))" class="inline-flex items-center gap-1 font-semibold text-red-700 hover:underline dark:text-red-400"><i class="fa-solid fa-eraser text-[10px]" aria-hidden="true"></i> Clear all</button>
        </div>
        <p x-show="needsRepush" x-cloak class="rounded-md bg-amber-50 px-2 py-1.5 text-[11px] text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
            This card is already in the Repository. Push it again so the published card shows these ratings.
        </p>
    </div>
</div>

{{--
    Why results were left out of a class push, after the "N were not ready"
    message. Pupils with the same reason share one line, so a class of 28
    held up for one reason reads as one sentence, not 28.
--}}

@php
    $push = session('push_skipped');
@endphp

@if ($push)
    @php
        $groups = collect($push['reasons'] ?? [])
            ->map(fn ($blockers) => implode(' ', (array) $blockers))
            ->groupBy(fn ($reason) => $reason, preserveKeys: true)
            ->map(fn ($pupils) => $pupils->keys()->values())
            ->sortByDesc(fn ($pupils) => $pupils->count());
    @endphp

    <div role="alert" class="rounded-[5px] border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-900/20 dark:text-amber-200 lg:rounded-[10px]">
        <p class="font-semibold">{{ session('status') }}</p>

        <details class="mt-2" open>
            <summary class="cursor-pointer font-medium">What each result is waiting for</summary>
            <ul class="mt-2 space-y-2">
                @foreach ($groups as $reason => $pupils)
                    <li>
                        <span class="font-medium">{{ $pupils->count() === 1 ? $pupils->first() : $pupils->count().' pupils' }}:</span>
                        {{ $reason }}
                        @if ($pupils->count() > 1)
                            <span class="block text-xs text-amber-800/80 dark:text-amber-300/80">{{ $pupils->implode(', ') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    </div>
@endif

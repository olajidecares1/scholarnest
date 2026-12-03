@props(['examination', 'url'])

{{--
    Whether this class's report cards show each pupil's position in class,
    this term. Off by default (some schools do not want positions on their
    cards); the Class Teacher or the School Admin turns it on. One switch,
    the same on both pages.
--}}
@php $on = (bool) $examination->show_positions; @endphp
<div {{ $attributes->class(['flex items-center gap-3 rounded-[10px] border border-gray-200 bg-white px-4 py-3 shadow-sm dark:border-gray-700 dark:bg-gray-800']) }}>
    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[8px] bg-primary-50 dark:bg-primary-900/30">
        <i class="fa-solid fa-ranking-star text-primary-600 dark:text-primary-300" aria-hidden="true"></i>
    </span>
    <div class="min-w-0 flex-1">
        <p class="text-sm font-semibold text-gray-900 dark:text-white">Positions on report cards</p>
        <small class="block text-xs leading-snug text-gray-600 dark:text-gray-300">
            @if ($on)
                Shown: each pupil's position in class prints on {{ $examination->class_name }}'s cards this term.
            @else
                Hidden: {{ $examination->class_name }}'s cards this term do not show positions. Turn on to show them.
            @endif
        </small>
    </div>
    <form method="POST" action="{{ $url }}" class="shrink-0">
        @csrf
        @method('PUT')
        <input type="hidden" name="show_positions" value="{{ $on ? 0 : 1 }}">
        <button
            type="submit"
            role="switch"
            aria-checked="{{ $on ? 'true' : 'false' }}"
            aria-label="Show positions on {{ $examination->class_name }}'s report cards"
            @class([
                'relative inline-flex h-7 w-12 items-center rounded-full transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2',
                'bg-primary-600' => $on,
                'bg-gray-300 dark:bg-gray-600' => ! $on,
            ])
        >
            <span @class([
                'inline-block h-5 w-5 rounded-full bg-white shadow transition-transform duration-200',
                'translate-x-6' => $on,
                'translate-x-1' => ! $on,
            ])></span>
        </button>
    </form>
</div>

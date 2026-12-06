{{-- A level's classes, with a class split into arms (JSS 1A, 1B, 1C, 1D)
     shown together under the class it came from. --}}
@php
    $stream ??= null;
    $groups = $classes->groupBy(fn ($class) => $class->arm_of ?? '__'.$class->id);
@endphp

<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
    @foreach ($groups as $key => $group)
        @if (str_starts_with((string) $key, '__'))
            @include('school-admin.academics._class-card', ['class' => $group->first()])
        @else
            <div class="col-span-full rounded-[10px] border border-indigo-100 bg-indigo-50/40 p-3 dark:border-indigo-900/40 dark:bg-indigo-900/10" data-class-arms="{{ $key }}">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <p class="flex items-center gap-2 text-xs font-bold text-gray-900 dark:text-white">
                        <i class="fa-solid fa-layer-group text-indigo-500" aria-hidden="true"></i>
                        {{ $key }}
                        <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-indigo-700 ring-1 ring-indigo-100 dark:bg-gray-800 dark:text-indigo-300 dark:ring-indigo-900/50">{{ $group->count() }} {{ Str::plural('arm', $group->count()) }}</span>
                    </p>
                    <small class="text-[11px] text-gray-500 dark:text-gray-400">Each arm has its own students, class teacher, subjects and results.</small>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
                    @foreach ($group->sortBy('id') as $arm)
                        @include('school-admin.academics._class-card', ['class' => $arm])
                    @endforeach
                    @if ($group->count() < \App\Services\ClassArms::MAX_ARMS)
                        <form method="POST" action="{{ route('academics.classes.add-arm', $group->first()) }}">
                            @csrf
                            <button type="submit" class="flex h-full min-h-[7rem] w-full flex-col items-center justify-center gap-1.5 rounded-[10px] border-2 border-dashed border-indigo-200 p-4 text-indigo-400 transition-all duration-300 ease-out hover:-translate-y-0.5 hover:border-indigo-400 hover:text-indigo-600 dark:border-indigo-800 dark:text-indigo-400">
                                <i class="fa-solid fa-plus text-[17px] leading-none" aria-hidden="true"></i>
                                <span class="text-xs font-semibold">Add Arm</span>
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    @endforeach
    @include('school-admin.academics._add-class-card', ['level' => $level, 'stream' => $stream])
</div>

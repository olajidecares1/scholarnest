<x-dashboard-layout page-title="Timetable" page-subtitle="Manage each class's weekly schedule.">
    <div class="space-y-6" x-data="{ open: false, editing: null }">
        @if (session('status'))
            <div class="rounded-[5px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400 lg:rounded-[10px]">
                {{ session('status') }}
            </div>
        @endif

        <div class="flex flex-wrap items-end justify-between gap-3">
            <form method="GET" class="w-56">
                <div x-data="{ classFilter: @js($selectedClass) }" x-init="$watch('classFilter', () => $el.closest('form').submit())">
                    <x-select-field
                        name="class"
                        label="Class"
                        model="classFilter"
                        :options="collect($classes)->mapWithKeys(fn ($name) => [$name => $name])->all()"
                        placeholder="Select a class"
                    />
                </div>
            </form>

            <button
                type="button"
                @click="editing = null; open = true"
                class="btn flex items-center gap-2 rounded-[8px] bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-blue-700 hover:shadow-md"
            >
                <i class="fa-solid fa-plus text-[14px] leading-none" aria-hidden="true"></i>
                Add Entry
            </button>
        </div>

        @if (! $selectedClass)
            <div class="rounded-[10px] border border-dashed border-gray-300 p-10 text-center dark:border-gray-700">
                <small class="block text-sm text-gray-500 dark:text-gray-400">Create a class under Academics before setting up a timetable.</small>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
                @foreach (range(1, 5) as $day)
                    <div class="rounded-[10px] border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <div class="border-b border-gray-100 px-5 py-3 dark:border-gray-700">
                            <h2 class="text-sm font-bold text-gray-900 dark:text-white">{{ ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'][$day] }}</h2>
                        </div>
                        <div class="gap-list divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($entries->get($day, collect()) as $entry)
                                <div class="flex items-center justify-between gap-3 px-5 py-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-gray-900 dark:text-white">{{ $entry->subject }}</p>
                                        <small class="field-hint">
                                            {{ \Illuminate\Support\Carbon::parse($entry->start_time)->format('h:i A') }} to {{ \Illuminate\Support\Carbon::parse($entry->end_time)->format('h:i A') }}
                                            @if ($entry->room)
                                                &middot; {{ $entry->room }}
                                            @endif
                                        </small>
                                    </div>
                                    <div class="icon-btn-group shrink-0">
                                        <button
                                            type="button"
                                            @click="editing = @js([
                                                'uuid' => $entry->uuid,
                                                'class_name' => $entry->class_name,
                                                'day_of_week' => (string) $entry->day_of_week,
                                                'start_time' => \Illuminate\Support\Carbon::parse($entry->start_time)->format('H:i'),
                                                'end_time' => \Illuminate\Support\Carbon::parse($entry->end_time)->format('H:i'),
                                                'subject' => $entry->subject,
                                                'room' => $entry->room,
                                            ]); open = true"
                                            class="icon-btn icon-btn--edit icon-btn--sm"
                                            data-tooltip="Edit entry"
                                            aria-label="Edit {{ $entry->subject }}"
                                        >
                                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                        </button>
                                        <form method="POST" action="{{ route('timetable.destroy', $entry) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Remove '.($entry->subject).'?') }});">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="icon-btn icon-btn--delete icon-btn--sm" data-tooltip="Delete entry" aria-label="Delete {{ $entry->subject }}">
                                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @empty
                                <small class="block px-5 py-6 text-center text-xs text-gray-400 dark:text-gray-500">No classes scheduled.</small>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Add/Edit Timetable Entry modal --}}
        <div x-show="open" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div @click.outside="open = false" class="w-full max-w-lg rounded-[8px] bg-white p-6 dark:bg-gray-800">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white" x-text="editing ? 'Edit Timetable Entry' : 'Add Timetable Entry'"></h3>
                <form
                    method="POST"
                    :action="editing ? '{{ route('timetable.update', ['timetableEntry' => '__ID__']) }}'.replace('__ID__', editing.uuid) : '{{ route('timetable.store') }}'"
                    class="mt-4 space-y-2"
                >
                    @csrf
                    <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>

                    <x-select-field
                        name="class_name"
                        label="Class"
                        required
                        model="editing ? editing.class_name : '{{ $selectedClass }}'"
                        :options="collect($classes)->mapWithKeys(fn ($name) => [$name => $name])->all()"
                        placeholder="Select a class"
                    />
                    <x-select-field
                        name="day_of_week"
                        label="Day"
                        required
                        model="editing ? editing.day_of_week : '1'"
                        :options="['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday']"
                        placeholder="Select a day"
                    />

                    <div class="grid grid-cols-2 gap-4">
                        <x-text-field name="start_time" label="Start Time" type="time" x-model="editing ? editing.start_time : ''" required />
                        <x-text-field name="end_time" label="End Time" type="time" x-model="editing ? editing.end_time : ''" required />
                    </div>

                    <x-text-field name="subject" label="Subject" icon="M4 19.5A2.5 2.5 0 016.5 17H20 M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z" x-model="editing ? editing.subject : ''" placeholder="e.g. Mathematics" required />
                    <x-text-field name="room" label="Room" icon="M4 20V10.5L12 4l8 6.5V20" x-model="editing ? editing.room : ''" placeholder="e.g. Room 4" helper="Optional." />

                    <div class="flex justify-end gap-2">
                        <button type="button" @click="open = false" class="btn rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200"><i class="fa-solid fa-xmark btn-icon" aria-hidden="true"></i> Cancel</button>
                        <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save Entry</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-dashboard-layout>

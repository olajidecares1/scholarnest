<x-dashboard-layout page-title="Class Subjects" page-subtitle="Choose which subjects each class offers.">
    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-[5px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400 lg:rounded-[10px]">
                {{ session('status') }}
            </div>
        @endif

        {{-- CBT subjects for JSS 1 to SS 3, for the whole school. See
             ClassSubjectController::cbt(). --}}
        <form method="POST" action="{{ route('class-subjects.cbt') }}" class="flex flex-col gap-3 rounded-[5px] border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:flex-row sm:items-center lg:rounded-[10px]" data-cbt-subjects>
            @csrf
            @method('PUT')
            <input type="hidden" name="enabled" value="{{ $cbtSubjects ? '0' : '1' }}">
            <div class="min-w-0 flex-1">
                <p class="flex items-center gap-2 text-sm font-bold text-gray-900 dark:text-white">
                    CBT subjects
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[11px] font-semibold',
                        'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' => $cbtSubjects,
                        'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' => ! $cbtSubjects,
                    ])>{{ $cbtSubjects ? 'On' : 'Off' }}</span>
                </p>
                <small class="mt-1 block text-xs text-gray-600 dark:text-gray-300">
                    For a school that runs CBT in every subject: JSS 1 to SS 3 get a CBT subject straight after each of their subjects (Mathematics, Mathematics CBT, Physics, Physics CBT…), on the score sheets and report cards. A CBT subject with no mark is left off the report card.
                </small>
            </div>
            <button
                type="submit"
                onclick="return confirm({{ \Illuminate\Support\Js::from($cbtSubjects ? 'Turn CBT subjects off? They will be taken off JSS and SS classes, except where marks have already been entered.' : 'Turn CBT subjects on? Every JSS and SS class will get a CBT subject after each of its subjects.') }})"
                @class([
                    'shrink-0 rounded-[8px] px-4 py-2 text-sm font-semibold',
                    'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200' => $cbtSubjects,
                    'bg-primary-600 text-white hover:bg-primary-700' => ! $cbtSubjects,
                ])
            >{{ $cbtSubjects ? 'Turn off' : 'Turn on CBT subjects' }}</button>
        </form>

        <div class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
            <form method="GET" class="max-w-xs">
                <label class="field-label">Class</label>
                <select name="class" onchange="this.form.submit()" class="mt-1 w-full">
                    @foreach ($classOptions as $class)
                        <option value="{{ $class }}" @selected($selectedClass === $class)>{{ $class }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if (! $selectedClass)
            <div class="rounded-[10px] border border-dashed border-gray-300 bg-white p-10 text-center dark:border-gray-700 dark:bg-gray-800">
                <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">No classes yet</p>
                <small class="block mt-1 text-sm text-gray-500 dark:text-gray-400">Add a class from the Academics page first.</small>
            </div>
        @else
            <form method="POST" action="{{ route('class-subjects.store') }}" class="space-y-2">
                @csrf
                <input type="hidden" name="class_name" value="{{ $selectedClass }}">

                <div class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
                    <h2 class="text-sm font-bold text-gray-900 dark:text-white">Subjects offered by {{ $selectedClass }}</h2>
                    <small class="field-hint mt-1">Check every other subject this class runs. Unchecked subjects won't appear when assigning teachers or creating exams for this class.</small>

                    @php
                        // The CBT subjects (a school that runs CBT in every
                        // subject) in a box of their own, under the class's
                        // subjects. On the score sheet each still follows its
                        // subject.
                        [$cbtDefaults, $plainDefaults] = $defaultSubjects->partition(fn ($subject) => \App\Services\DefaultClassSubjects::isCbtName($subject->name));
                        $groupLabel = $defaultGroupLabel ? \Illuminate\Support\Str::before($defaultGroupLabel, ' (with CBT)') : null;
                    @endphp

                    @if ($plainDefaults->isNotEmpty())
                        <div class="mt-4 rounded-[8px] border border-blue-200 bg-blue-50/60 p-4 dark:border-blue-900/50 dark:bg-blue-900/10" data-default-subjects>
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wide text-blue-700 dark:text-blue-400">Default subjects{{ $groupLabel ? ' for '.$groupLabel : '' }}</p>
                                <small class="block text-xs text-gray-600 dark:text-gray-300">These {{ $plainDefaults->count() }} subjects are set up for this class automatically, in result-sheet order, and can't be removed. They appear on teachers' score sheets without any setup. A subject a student has no score in is left off their report card.</small>
                            </div>
                            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($plainDefaults->values() as $subject)
                                    <label class="flex items-center gap-2 rounded-[8px] border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800" title="Default subject, can't be removed">
                                        <input type="checkbox" checked disabled class="text-blue-600" aria-label="{{ $subject->name }} (default, can't be removed)">
                                        <span class="w-6 shrink-0 text-right font-mono text-xs text-gray-400">{{ $loop->iteration }}.</span>
                                        <span class="flex-1 text-gray-700 dark:text-gray-200">{{ $subject->name }}</span>
                                        <i class="fa-solid fa-lock text-xs text-gray-400" aria-hidden="true"></i>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($cbtDefaults->isNotEmpty())
                        <div class="mt-4 rounded-[8px] border border-violet-200 bg-violet-50/60 p-4 dark:border-violet-900/50 dark:bg-violet-900/10" data-cbt-defaults>
                            <div>
                                <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide text-violet-700 dark:text-violet-300">
                                    <i class="fa-solid fa-laptop-code" aria-hidden="true"></i>
                                    CBT subjects{{ $groupLabel ? ' for '.$groupLabel : '' }}
                                </p>
                                <small class="block text-xs text-gray-600 dark:text-gray-300">These {{ $cbtDefaults->count() }} CBT subjects are on because CBT subjects are switched on for your school (above). On the score sheet and report card each comes straight after its subject. A CBT subject a student has no score in is left off their report card.</small>
                            </div>
                            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($cbtDefaults->values() as $subject)
                                    <label class="flex items-center gap-2 rounded-[8px] border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800" title="CBT subject, on while CBT subjects are switched on">
                                        <input type="checkbox" checked disabled class="text-violet-600" aria-label="{{ $subject->name }} (CBT subject, can't be removed here)">
                                        <span class="w-6 shrink-0 text-right font-mono text-xs text-gray-400">{{ $loop->iteration }}.</span>
                                        <span class="flex-1 text-gray-700 dark:text-gray-200">{{ $subject->name }}</span>
                                        <i class="fa-solid fa-lock text-xs text-gray-400" aria-hidden="true"></i>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="mt-4 space-y-5">
                        @if ($defaultSubjects->isNotEmpty() && $catalogue->isNotEmpty())
                            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Other subjects</p>
                        @endif
                        @foreach ($categoryOptions as $category)
                            @php $subjects = $catalogue->get($category->value, collect()); @endphp
                            @if ($subjects->isNotEmpty())
                                <div>
                                    <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $category->label() }}</p>
                                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                                        @foreach ($subjects as $subject)
                                            <label class="flex items-center gap-2 rounded-[8px] border border-gray-200 px-3 py-2 text-sm dark:border-gray-700">
                                                <input type="checkbox" name="subject_ids[]" value="{{ $subject->id }}" @checked($offered->contains($subject->name)) class="text-blue-600">
                                                <span class="text-gray-700 dark:text-gray-200">{{ $subject->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    <div class="mt-5">
                        <x-text-field name="custom_subject" label="Add a subject not listed above" placeholder="e.g. Robotics" helper="Optional. Added to the catalogue and offered for this class." />
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn rounded-[8px] bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save Subjects</button>
                </div>
            </form>
        @endif
    </div>
</x-dashboard-layout>

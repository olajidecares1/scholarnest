@php
    $statusBadge = fn (string $status) => match ($status) {
        'Complete' => 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
        'In Progress' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
        default => 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
    };
    $actionButtonClasses = 'inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-[8px] text-gray-500 transition-all duration-200 hover:-translate-y-0.5 hover:bg-primary-50 hover:text-primary-600 disabled:pointer-events-none disabled:opacity-40 dark:text-gray-400 dark:hover:bg-primary-900/30 dark:hover:text-primary-400';
@endphp

{{-- A Class Teacher READS their class's report cards and writes the teacher's
     remark. They do not print them, download them, or see a pupil's Student
     ID here: issuing a document is the school's job, and the teacher who
     marks it is not the one who hands it out.

     The routes behind print and pdf are gone from routes/staff.php, so this
     is not a page with its buttons taken off. --}}
<x-staff-layout page-title="Report Cards" page-subtitle="View and preview your class's report cards, and write each pupil's comment.">
    <div class="space-y-6">
        <x-flash-alert />

        {{-- A class push that left results out: the message, with why. --}}
        <x-results.push-skipped />

        @if (session('status') && ! session('push_skipped'))
            <div class="rounded-[5px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400 lg:rounded-[10px]">
                {{ session('status') }}
            </div>
        @endif

        @error('repository')
            <div class="rounded-[5px] bg-amber-50 p-4 text-sm font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-300 lg:rounded-[10px]">
                {{ $message }}
            </div>
        @enderror

        @if ($classes->isEmpty())
            <div class="rounded-[10px] border border-dashed border-gray-300 bg-white p-10 text-center dark:border-gray-700 dark:bg-gray-800">
                <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">You haven't been assigned as a Class Teacher yet</p>
                <small class="block mt-1 text-sm text-gray-500 dark:text-gray-400">Ask your School Admin to assign you as the Class Teacher of a class to view report cards.</small>
            </div>
        @else
            <div class="rounded-[5px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
                <form method="GET" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="field-label">Class</label>
                        @if ($classes->count() > 1)
                            <select name="class" onchange="this.form.submit()" class="mt-1 w-full">
                                @foreach ($classes as $class)
                                    <option value="{{ $class }}" @selected($className === $class)>{{ $class }}</option>
                                @endforeach
                            </select>
                        @else
                            <p class="mt-1 rounded-[8px] border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm font-semibold text-gray-700 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-200">{{ $className }}</p>
                        @endif
                    </div>
                    <div>
                        <label class="field-label">Academic Session</label>
                        <select name="session" onchange="this.form.submit()" class="mt-1 w-full">
                            @foreach ($sessionOptions as $sessionOption)
                                <option value="{{ $sessionOption }}" @selected($selectedSession === $sessionOption)>{{ $sessionOption }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="field-label">Term</label>
                        <select name="term" onchange="this.form.submit()" class="mt-1 w-full">
                            @foreach ($termOptions as $termOption)
                                <option value="{{ $termOption->value }}" @selected($selectedTerm === $termOption)>{{ $termOption->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>

            {{-- The class's exam tokens, one tap away (the page says if the
                 School Admin has not switched it on yet). --}}
            @if ($school->hasActiveSubscription())
                <a href="{{ route('staff.tokens.index', [$school, 'class' => $className, 'session' => $selectedSession, 'term' => $selectedTerm->value]) }}"
                   class="flex items-center gap-3 rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm transition hover:border-primary-300 hover:bg-primary-50/40 dark:border-gray-700 dark:bg-gray-800 dark:hover:bg-gray-700/40">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300"><i class="fa-solid fa-key" aria-hidden="true"></i></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-bold text-gray-900 dark:text-white">Exam Tokens for {{ $className }}</span>
                        <span class="block text-xs text-gray-700 dark:text-gray-300">Generate, download (PDF, A4), print and send your class's tokens to parents.</span>
                    </span>
                    <i class="fa-solid fa-chevron-right text-gray-500" aria-hidden="true"></i>
                </a>
            @endif

            @if (! $examination)
                <div class="rounded-[10px] border border-dashed border-gray-300 bg-white p-10 text-center dark:border-gray-700 dark:bg-gray-800">
                    <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">No examination recorded yet</p>
                    <small class="block mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $className }} has no examination for {{ $selectedSession }}, {{ $selectedTerm->label() }} yet.</small>
                </div>
            @else
                <x-push-to-repository
                    :push-class-url="route('staff.results.push-class', [$school, $examination])"
                    :class-name="$className"
                    :session="$selectedSession"
                    :term="$selectedTerm"
                    :published-count="$publishedResults->count()"
                    :total-count="$students->count()"
                    :stale-count="count($staleStudentIds)"
                />

                <x-results.positions-switch class="mb-4" :examination="$examination" :url="route('staff.results.positions', [$school, $examination])" />

                <x-results.saved-remarks-data
                    :items="$savedRemarks"
                    :suggested="$suggestedRemarks"
                    :keep-url="route('staff.results.saved-remarks.store', $school)"
                    :forget-url="route('staff.results.saved-remarks.destroy', [$school, '__REMARK__'])"
                />

                <div class="overflow-x-auto rounded-[10px] border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="overflow-x-auto">
                        <table class="stack-cards w-full min-w-[900px] text-left text-sm">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-900/40 dark:text-gray-400">
                                <tr>
                                    <th class="w-12 whitespace-nowrap px-4 py-3 font-semibold">S/N</th>
                                    <th class="px-4 py-3 font-semibold">Student &amp; Comment</th>
                                    <th class="px-4 py-3 font-semibold">Avg. Score</th>
                                    <th class="px-4 py-3 font-semibold">Percentage</th>
                                    <th class="px-4 py-3 font-semibold">Status</th>
                                    <th class="px-4 py-3 font-semibold">Repository</th>
                                    <th class="px-4 py-3 text-right font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @forelse ($students as $row)
                                    @php
                                        $student = $row['student'];
                                        $showUrl = route('staff.results.show', [$school, $examination, $student]);
                                        $remarksUrl = route('staff.results.remarks', [$school, $examination, $student]);
                                    @endphp
                                    <tr class="align-top transition-colors duration-150 hover:bg-gray-50 dark:hover:bg-gray-700/40">
                                        <td class="w-12 px-4 py-3 tabular-nums text-gray-500 dark:text-gray-400">{{ $loop->iteration }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center gap-2.5">
                                                @if ($student->photoUrl())
                                                    <img data-fallback="{{ $student->initials() }}" src="{{ $student->photoUrl() }}" class="h-9 w-9 shrink-0 rounded-full object-cover">
                                                @else
                                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-bold text-primary-700 dark:bg-primary-900/30 dark:text-primary-400">
                                                        {{ Str::of($student->first_name)->substr(0, 1)->upper() }}{{ Str::of($student->last_name)->substr(0, 1)->upper() }}
                                                    </span>
                                                @endif
                                                <span class="min-w-0">
                                                    <span class="block truncate font-semibold text-gray-900 dark:text-white">{{ $student->fullName() }}</span>
                                                    <span class="block truncate font-mono text-xs text-gray-500 dark:text-gray-400">{{ $student->admission_number ?: 'No admission no.' }}</span>
                                                </span>
                                            </div>

                                            <x-results.teacher-comment-box :student="$student" :url="$remarksUrl" :initial="$remarks->get($student->id)" :published="$publishedResults->has($student->id)" />
                                            <x-results.ratings-box :student="$student" :url="route('staff.results.ratings', [$school, $examination, $student])" :initial="$ratings->get($student->id) ?? []" />
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['averageScore'] ?? 'N/A' }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['average'] !== null ? $row['average'].'%' : 'N/A' }}</td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusBadge($row['status']) }}">{{ $row['status'] }}</span>
                                        </td>

                                        <x-repository-status-cell
                                            :published="$publishedResults->get($student->id)"
                                            :is-stale="in_array($student->id, $staleStudentIds, true)"
                                            :push-url="route('staff.results.push', [$school, $examination, $student])"
                                        />

                                        {{-- View and A4 preview only.

                                             No Print and no Download: a report
                                             card is a document the school
                                             issues, and the teacher who marks
                                             it is not the one who hands it
                                             out. The routes behind both are
                                             gone as well, so this is not a
                                             pair of buttons taken off a page
                                             that still answers. --}}
                                        <td class="px-4 py-3 text-right">
                                            <div class="icon-btn-group justify-end">
                                                <button
                                                    type="button"
                                                    data-tooltip="View result"
                                                    aria-label="View result"
                                                    @click="$store.resultPreview.openPreview('{{ $showUrl }}', '{{ $remarksUrl }}', '', '', '', 'details')"
                                                    class="icon-btn icon-btn--view"
                                                >
                                                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    data-tooltip="A4 preview"
                                                    aria-label="A4 preview"
                                                    @click="$store.resultPreview.openPreview('{{ $showUrl }}', '{{ $remarksUrl }}', '', '', '', 'report-card')"
                                                    class="icon-btn icon-btn--view"
                                                >
                                                    <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">No active students in {{ $className }} yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>

    <x-result-preview-modal :can-send="false" :can-print="false" :can-download="false" />
</x-staff-layout>

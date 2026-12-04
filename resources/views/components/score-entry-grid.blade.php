{{-- Score entry for one subject, one class.

     Test and Exam are the only things typed. Everything to the right of them,
     Total, Percentage, Grade, Remark, is worked out, shown live so the
     teacher can see what they are producing, and never editable. That is the
     point rather than a convenience: a grade somebody could type is a grade
     that can disagree with the marks it is supposed to come from.

     The live figures are a preview. The values that count are recalculated on
     the server from the two numbers actually submitted, against this school's
     own grade bands, the browser is showing its working, not deciding it.

     Shared by the School Admin's page and the teacher's, because a teacher and
     an administrator entering the same marks must produce the same result.

     Scores SAVE AUTOMATICALLY as they are typed: each student's two boxes go
     to the same save action, in the background, a moment after the typing
     stops, so a teacher can enter the test in week 7, leave the exam blank,
     and come back in week 10 for the exam. Anything waiting is sent before
     the page is left or the phone switches app. Save Scores still works, as
     before, for anyone who wants to press it. --}}
@props([
    'school',
    'examination',
    'subject',
    'students',
    'existing',
    'action',
    'subjectUrl',

    // The School Admin route takes a POST and the teacher's takes a PUT.
    // One grid, so the caller says which.
    'method' => 'POST',
])

@php
    use App\Models\GradeBand;

    // This school's own bands, in the order it arranged them, never a
    // hard-coded scale. One school's C is another school's B.
    $bands = ($school->gradeBands->isNotEmpty()
        ? $school->gradeBands
        : collect(GradeBand::defaultBands()))
        ->map(fn ($band) => [
            'min' => (float) (is_array($band) ? $band['min_percent'] : $band->min_percent),
            'max' => (float) (is_array($band) ? $band['max_percent'] : $band->max_percent),
            'letter' => is_array($band) ? $band['letter'] : $band->letter,
            'description' => is_array($band) ? ($band['description'] ?? '') : ($band->description ?? ''),
        ])
        ->values();
@endphp

<div
    x-data="{
        bands: @js($bands),
        max: {{ (float) $subject->max_score }},

        // Autosave: students waiting to go, by id, with both their boxes.
        action: @js($action),
        method: @js(strtoupper($method)),
        pending: {},
        timer: null,
        state: 'idle',      // idle | waiting | saving | saved | offline | error
        savedAt: null,
        error: null,
        blank(value) {
            return value === null || value === '' || Number.isNaN(value) ? null : value
        },
        queue(id, test, exam) {
            this.pending[id] = { test: this.blank(test), exam: this.blank(exam) }
            this.state = 'waiting'
            clearTimeout(this.timer)
            this.timer = setTimeout(() => this.flush(), 1200)
        },
        async flush(leaving = false) {
            clearTimeout(this.timer)
            const batch = this.pending
            const ids = Object.keys(batch)

            if (ids.length === 0) {
                return
            }

            this.pending = {}
            this.state = 'saving'

            const body = { test_scores: {}, exam_scores: {} }
            ids.forEach((id) => {
                body.test_scores[id] = batch[id].test
                body.exam_scores[id] = batch[id].exam
            })

            const retry = (message) => {
                // Put them back, unless newer typing has replaced them.
                this.pending = { ...batch, ...this.pending }
                this.state = 'error'
                this.error = message
                if (! leaving) {
                    this.timer = setTimeout(() => this.flush(), 8000)
                }
            }

            try {
                const response = await fetch(this.action, {
                    method: this.method,
                    keepalive: leaving,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': @js(csrf_token()),
                    },
                    body: JSON.stringify(body),
                })

                if (response.headers.get('X-Offline-Queued') === '1') {
                    // No connection: kept on this device by the app's offline
                    // mode, and sent to the school by itself once back online.
                    this.state = Object.keys(this.pending).length ? 'waiting' : 'offline'
                    this.error = null
                } else if (response.ok) {
                    this.state = Object.keys(this.pending).length ? 'waiting' : 'saved'
                    this.error = null
                    this.savedAt = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
                } else if (response.status === 422) {
                    const json = await response.json().catch(() => ({}))
                    this.state = 'error'
                    this.error = Object.values(json.errors ?? {})[0]?.[0] ?? 'A score is not valid. Check the boxes.'
                } else if (response.status === 419) {
                    retry('Your session has timed out. Reload the page, then carry on: what you typed is still on the page.')
                    clearTimeout(this.timer)
                } else {
                    retry('Not saved yet. Trying again…')
                }
            } catch (e) {
                retry('Not saved yet: no connection. Trying again…')
            }
        },
        get unsaved() {
            return Object.keys(this.pending).length > 0 || this.state === 'saving'
        },
        percentage(test, exam) {
            if (test === null && exam === null) {
                return null
            }

            const total = (Number(test) || 0) + (Number(exam) || 0)

            return this.max > 0 ? (total / this.max) * 100 : null
        },
        band(test, exam) {
            const percentage = this.percentage(test, exam)

            if (percentage === null) {
                return null
            }

            return this.bands.find((band) => percentage >= band.min && percentage < band.max + 1) ?? null
        },
    }"
    x-on:beforeunload.window="if (unsaved) { flush(true); $event.preventDefault(); $event.returnValue = '' }"
    x-on:visibilitychange.document="if (document.visibilityState === 'hidden') flush(true)"
>
    {{-- Whether what was typed is saved. --}}
    <div class="flex items-center gap-2 border-b border-gray-100 px-6 py-2.5 text-xs font-semibold dark:border-gray-700" aria-live="polite">
        <template x-if="state === 'idle'">
            <span class="text-gray-700 dark:text-gray-300"><i class="fa-solid fa-cloud mr-1" aria-hidden="true"></i>Scores save automatically as you type. Enter the test now and come back for the exam later.</span>
        </template>
        <template x-if="state === 'waiting' || state === 'saving'">
            <span class="text-gray-700 dark:text-gray-300"><i class="fa-solid fa-spinner fa-spin mr-1" aria-hidden="true"></i>Saving…</span>
        </template>
        <template x-if="state === 'saved'">
            <span class="text-green-700 dark:text-green-400"><i class="fa-solid fa-circle-check mr-1" aria-hidden="true"></i>All changes saved<span x-show="savedAt" x-text="' at ' + savedAt"></span>. You can come back any time to add the exam scores.</span>
        </template>
        <template x-if="state === 'offline'">
            <span class="text-amber-700 dark:text-amber-300"><i class="fa-solid fa-wifi mr-1" aria-hidden="true"></i>No connection: saved on this device. It will be sent to the school by itself when you are back online.</span>
        </template>
        <template x-if="state === 'error'">
            <span class="text-red-700 dark:text-red-400"><i class="fa-solid fa-triangle-exclamation mr-1" aria-hidden="true"></i><span x-text="error"></span></span>
        </template>
    </div>

    {{-- Subject by subject, without going back to the examination first. The
         teacher finishes one, picks the next, and carries on. --}}
    @if ($examination->subjects->count() > 1)
        <div class="border-b border-gray-100 px-6 py-4 dark:border-gray-700">
            <small class="field-hint">Subject</small>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($examination->subjects as $option)
                    @php($entered = $option->scores()->count())
                    <a
                        href="{{ $subjectUrl($option) }}"
                        @class([
                            'flex items-center gap-2 rounded-[8px] border px-3 py-1.5 text-xs font-semibold transition',
                            'border-primary-500 bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300' => $option->is($subject),
                            'border-gray-200 text-gray-600 hover:border-gray-300 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700/50' => ! $option->is($subject),
                        ])
                    >
                        {{ $option->name }}
                        <span @class([
                            'rounded-full px-1.5 text-[10px] font-bold',
                            'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400' => $entered >= $students->count() && $students->isNotEmpty(),
                            'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400' => $entered < $students->count() || $students->isEmpty(),
                        ])>{{ $entered }}/{{ $students->count() }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <form method="POST" action="{{ $action }}">
        @csrf
        @if (strtoupper($method) !== 'POST')
            @method($method)
        @endif

        <div class="overflow-x-auto">
            {{-- On a phone, one card per student/pupil with a gap between
                 (stack-cards, score-cards in resources/css/app.css): the
                 Test and Exam boxes side by side, Total / % / Grade as tiles,
                 the remark under them. --}}
            <table class="stack-cards score-cards w-full min-w-[46rem] text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-700/50 dark:text-gray-400">
                    <tr>
                        <th class="w-12 whitespace-nowrap px-4 py-3 font-semibold">S/N</th>
                        <th class="px-6 py-3 font-semibold">Student / Pupil</th>
                        {{-- A CBT subject has no test part: its 60 is all the CBT. --}}
                        <th class="px-4 py-3 font-semibold">{{ $subject->testMaxScore() > 0 ? 'Test / '.$subject->testMaxScore() : 'Test' }}</th>
                        <th class="px-4 py-3 font-semibold">Exam / {{ $subject->examMaxScore() }}</th>
                        <th class="px-4 py-3 font-semibold">Total / {{ (int) $subject->max_score }}</th>
                        <th class="px-4 py-3 font-semibold">%</th>
                        <th class="px-4 py-3 font-semibold">Grade</th>
                        <th class="px-4 py-3 font-semibold">Remark</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($students as $student)
                        @php($score = $existing->get($student->id))
                        <tr
                            class="transition-colors duration-200 hover:bg-gray-50 dark:hover:bg-gray-700"
                            x-data="{ test: {{ $score?->test_score ?? 'null' }}, exam: {{ $score?->exam_score ?? 'null' }} }"
                            x-init="$watch('test', () => queue({{ $student->id }}, test, exam)); $watch('exam', () => queue({{ $student->id }}, test, exam))"
                        >
                            <td class="w-12 px-4 py-3 tabular-nums text-gray-500 dark:text-gray-400">{{ $loop->iteration }}</td>
                            <td class="px-6 py-3">
                                <p class="font-semibold text-gray-900 dark:text-white">{{ $student->fullName() }}</p>
                                <small class="field-hint">{{ $student->admission_number }}</small>
                            </td>

                            <td class="score-input px-4 py-3">
                                @if ($subject->testMaxScore() > 0)
                                    <input
                                        type="number"
                                        name="test_scores[{{ $student->id }}]"
                                        x-model.number="test"
                                        min="0"
                                        max="{{ $subject->testMaxScore() }}"
                                        step="0.01"
                                        class="w-24"
                                        aria-label="Test score for {{ $student->fullName() }}"
                                    >
                                @else
                                    <span class="text-gray-400 dark:text-gray-500" title="A CBT subject has no test part">—</span>
                                @endif
                            </td>

                            <td class="score-input px-4 py-3">
                                <input
                                    type="number"
                                    name="exam_scores[{{ $student->id }}]"
                                    x-model.number="exam"
                                    min="0"
                                    max="{{ $subject->examMaxScore() }}"
                                    step="0.01"
                                    class="w-24"
                                    aria-label="Exam score for {{ $student->fullName() }}"
                                >
                            </td>

                            {{-- Not an input. Nothing below is. --}}
                            <td class="score-stat px-4 py-3 font-bold text-gray-900 dark:text-white" x-text="test === null && exam === null ? 'N/A' : (Number(test) || 0) + (Number(exam) || 0)"></td>
                            {{-- Test in, exam not yet (week 7 of 10): no grade from half the marks. --}}
                            <td class="score-stat px-4 py-3 text-gray-600 dark:text-gray-300" x-text="blank(exam) === null && blank(test) !== null ? '—' : (percentage(test, exam) === null ? 'N/A' : percentage(test, exam).toFixed(1) + '%')"></td>
                            <td class="score-stat px-4 py-3 font-bold text-gray-900 dark:text-white" x-text="blank(exam) === null && blank(test) !== null ? '—' : (band(test, exam)?.letter ?? 'N/A')"></td>
                            <td class="score-remark px-4 py-3 text-gray-600 dark:text-gray-300">
                                <span x-show="blank(exam) === null && blank(test) !== null" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">Exam pending</span>
                                <span x-show="! (blank(exam) === null && blank(test) !== null)" x-text="band(test, exam)?.description || 'N/A'"></span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                No active students in {{ $examination->class_name }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($students->isNotEmpty())
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 p-6 dark:border-gray-700">
                <small class="field-hint">
                    Scores save automatically. Enter the test now and the exam later: a student with only a test score shows Exam pending.
                    Total, percentage, grade and remark are worked out from the two scores and cannot be typed.
                </small>

                <button type="submit" x-on:click="clearTimeout(timer); pending = {}; state = 'idle'" class="btn rounded-[8px] bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-blue-700 hover:shadow-md">
                    <i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i>
                    Save Scores
                </button>
            </div>
        @endif
    </form>
</div>

@php
    $questionsData = $test->questions->map(fn ($q) => [
        'uuid' => $q->uuid,
        'text' => $q->question_text,
        'image' => $q->imageUrl(),
        'options' => $q->options->map(fn ($o) => ['label' => $o->label, 'text' => $o->option_text])->values()->all(),
        'correctLabel' => $q->correctOption()?->label,
    ]);
@endphp

<x-staff-layout :page-title="$test->title" :page-subtitle="$test->subject.' · '.$test->class_name">
    <div
        class="space-y-6"
        x-data="{
            mode: 'manage',
            questions: @js($questionsData),
            previewAnswers: {},
            previewSubmitted: false,
            previewSecondsLeft: {{ $test->duration_minutes * 60 }},
            previewTimer: null,
            startPreview() {
                this.mode = 'preview';
                this.previewAnswers = {};
                this.previewSubmitted = false;
                this.previewSecondsLeft = {{ $test->duration_minutes * 60 }};
                clearInterval(this.previewTimer);
                this.previewTimer = setInterval(() => {
                    if (this.previewSubmitted) return;
                    if (this.previewSecondsLeft > 0) {
                        this.previewSecondsLeft--;
                    } else {
                        this.submitPreview();
                    }
                }, 1000);
            },
            stopPreview() {
                this.mode = 'manage';
                clearInterval(this.previewTimer);
            },
            submitPreview() {
                this.previewSubmitted = true;
                clearInterval(this.previewTimer);
            },
            get previewScore() {
                return this.questions.filter(q => this.previewAnswers[q.uuid] === q.correctLabel).length;
            },
            get previewPercent() {
                return this.questions.length ? Math.round((this.previewScore / this.questions.length) * 100) : 0;
            },
            get previewMinutes() { return Math.floor(this.previewSecondsLeft / 60); },
            get previewSecondsPart() { return String(this.previewSecondsLeft % 60).padStart(2, '0'); },
        }"
    >
        @if (session('status'))
            <div class="rounded-[8px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400">
                {{ session('status') }}
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('staff.cbt.tests.index', $school) }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-600 transition-colors duration-150 hover:text-primary-700 dark:text-primary-400">
                <i class="fa-solid fa-chevron-left text-[14px] leading-none" aria-hidden="true"></i>
                Back to My Tests
            </a>

            <button
                type="button"
                x-show="mode === 'manage'"
                @click="startPreview()"
                :disabled="questions.length === 0"
                class="btn flex items-center gap-2 rounded-[8px] border border-primary-300 bg-primary-50 px-4 py-2 text-sm font-semibold text-primary-700 transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-primary-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-primary-800 dark:bg-primary-900/30 dark:text-primary-400"
            >
                <i class="fa-solid fa-play text-[14px] leading-none" aria-hidden="true"></i>
                Preview as Student
            </button>
            <button
                type="button"
                x-show="mode === 'preview'"
                style="display: none;"
                @click="stopPreview()"
                class="btn flex items-center gap-2 rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
            >
                <i class="fa-solid fa-xmark btn-icon" aria-hidden="true"></i>
                Exit Preview
            </button>
        </div>

        {{-- Manage mode --}}
        <div x-show="mode === 'manage'" class="space-y-6">
            {{-- Test meta + status controls --}}
            <div class="rounded-[10px] border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ $test->title }}</h2>
                            <span @class([
                                'rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase',
                                'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' => $test->status === \App\Enums\CbtTestStatus::Draft,
                                'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400' => $test->status === \App\Enums\CbtTestStatus::Locked,
                                'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400' => $test->status === \App\Enums\CbtTestStatus::Published,
                                'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' => $test->status === \App\Enums\CbtTestStatus::Archived,
                            ])>{{ $test->status->label() }}</span>
                        </div>
                        <small class="field-hint mt-1">
                            {{ $test->subject }} &middot; {{ $test->class_name }} &middot; {{ $test->duration_minutes }} min &middot; Pass mark {{ $test->pass_mark }}%
                            @if ($test->questions->isNotEmpty()) &middot; {{ $test->questions->count() }} question(s) @endif
                        </small>
                        @if ($test->status === \App\Enums\CbtTestStatus::Draft || $test->status === \App\Enums\CbtTestStatus::Locked)
                            <small class="block mt-1 text-xs font-semibold text-gray-400 dark:text-gray-500">Not visible to students while {{ strtolower($test->status->label()) }}.</small>
                        @endif

                        {{-- Where the marks land. See App\Services\CbtScoreToScoreSheet. --}}
                        @if ($scoreSheetSubject)
                            <p class="mt-2 flex items-start gap-1.5 text-xs font-semibold text-green-700 dark:text-green-400" data-cbt-destination>
                                <i class="fa-solid fa-file-lines mt-0.5" aria-hidden="true"></i>
                                <span>Each student's score goes straight to {{ $scoreSheetSubject }} on {{ $test->class_name }}'s report card this term, as the exam mark out of 60.</span>
                            </p>
                        @else
                            <p class="mt-2 flex items-start gap-1.5 text-xs font-semibold text-amber-700 dark:text-amber-400" data-cbt-destination>
                                <i class="fa-solid fa-triangle-exclamation mt-0.5" aria-hidden="true"></i>
                                <span>Scores won't reach the report card: {{ $test->class_name }} has no "{{ \App\Services\DefaultClassSubjects::isCbtName($test->subject) ? $test->subject : $test->subject.' CBT' }}" subject. Ask the School Admin to switch on CBT subjects under Class Subjects, and check the subject and class are spelt as on the score sheet.</span>
                            </p>
                        @endif
                    </div>

                    <div class="icon-btn-group shrink-0">
                        <form method="POST" action="{{ route('staff.cbt.tests.duplicate', [$school, $test]) }}">
                            @csrf
                            <button type="submit" class="icon-btn icon-btn--download" data-tooltip="Duplicate test" aria-label="Duplicate test"><i class="fa-solid fa-copy" aria-hidden="true"></i></button>
                        </form>
                        <form method="POST" action="{{ route('staff.cbt.tests.destroy', [$school, $test]) }}" onsubmit="return confirm('Delete this test? This cannot be undone.');">
                            @csrf @method('DELETE')
                            <button type="submit" class="icon-btn icon-btn--delete" data-tooltip="Delete test" aria-label="Delete test"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                        </form>
                    </div>
                </div>

                <form method="POST" action="{{ route('staff.cbt.tests.status', [$school, $test]) }}" class="mt-4 border-t border-gray-100 pt-4 dark:border-gray-700">
                    @csrf
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="w-48">
                            <label class="field-label">Available From</label>
                            <input type="datetime-local" name="available_from" value="{{ optional($test->available_from)->format('Y-m-d\TH:i') }}" class="mt-1 w-full">
                        </div>
                        <div class="w-48">
                            <label class="field-label">Closing Date &amp; Time</label>
                            <input type="datetime-local" name="available_until" value="{{ optional($test->available_until)->format('Y-m-d\TH:i') }}" class="mt-1 w-full">
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="submit" name="status" value="draft" @disabled($test->hasStudentAttempts()) title="{{ $test->hasStudentAttempts() ? 'Students have already started this test.' : '' }}" class="inline-flex items-center gap-2 rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition-all duration-200 hover:-translate-y-0.5 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:translate-y-0 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save as Draft</button>
                    {{-- One button, both ways.

                         It only ever sent "locked", so a test that was locked
                         had a Lock button that did nothing, the way back was
                         "Save as Draft", which does not read as the opposite of
                         Lock and nobody found it.

                         Unlocking returns the test to DRAFT because that is
                         genuinely what Lock froze: students only ever see
                         Published and Archived tests, so a locked test is a
                         finished draft held back from editing, not a live one
                         suspended. Returning it to Draft is the exact inverse.
                         Publishing is a separate, deliberate act, and it stays
                         that way. --}}
                    @php $isLocked = $test->status === \App\Enums\CbtTestStatus::Locked; @endphp

                        <button type="submit" name="status" value="{{ $isLocked ? 'draft' : 'locked' }}" @disabled($test->hasStudentAttempts()) title="{{ $test->hasStudentAttempts() ? 'Students have already started this test.' : ($isLocked ? 'Unlock this test so it can be edited again.' : 'Lock this test so it cannot be edited.') }}" class="flex items-center gap-1.5 rounded-[8px] border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-700 transition-all duration-200 hover:-translate-y-0.5 hover:bg-amber-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:translate-y-0 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-400">
                            <i class="fa-solid {{ $isLocked ? 'fa-lock-open' : 'fa-lock' }} text-[12px]" aria-hidden="true"></i>
                            {{ $isLocked ? 'Unlock' : 'Lock' }}
                        </button>
                        <button type="submit" name="status" value="published" @disabled($publishBlocker) title="{{ $publishBlocker ?? '' }}" class="btn rounded-[8px] bg-green-600 px-4 py-2 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:translate-y-0"><i class="fa-solid fa-globe btn-icon" aria-hidden="true"></i> Publish</button>
                        <button type="submit" name="status" value="archived" class="btn rounded-[8px] border border-red-300 bg-red-50 px-4 py-2 text-sm font-semibold text-red-700 transition-all duration-200 hover:-translate-y-0.5 hover:bg-red-100 dark:border-red-800 dark:bg-red-900/20 dark:text-red-400"><i class="fa-solid fa-box-archive btn-icon" aria-hidden="true"></i> Archive</button>
                    </div>
                </form>
                @if ($publishBlocker)
                    {{-- Publishing is the moment a test starts producing marks on
                         students' records, so the reason it is being held back is
                         worth stating in full rather than leaving the button dead. --}}
                    <div class="mt-3 flex items-start gap-2.5 rounded-[8px] border border-amber-200 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-900/20">
                        <i class="fa-solid fa-triangle-exclamation mt-0.5 shrink-0 text-amber-600 dark:text-amber-400"></i>
                        <p class="text-xs leading-[1.6] text-amber-900 dark:text-amber-300">{{ $publishBlocker }}</p>
                    </div>
                @endif
                @if ($test->hasStudentAttempts())
                    <small class="block mt-2 text-xs text-gray-400 dark:text-gray-500">Draft/Lock are disabled because students have already started this test. You can still archive it.</small>
                @endif
            </div>

            {{-- Document upload panel --}}
            <div class="rounded-[10px] border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">Upload a Document to Auto-Extract Questions</h3>
                <small class="field-hint mt-1">
                    Upload a PDF or Word document of your questions, up to
                    {{ \App\Http\Controllers\Staff\Cbt\DocumentUploadController::maxUploadLabel() }}, and the system will read it
                    and add the questions below automatically. Review each extracted question before publishing.
                </small>

                @if ($extractionWarning)
                    {{-- Said before the upload, not after it. Waiting on a document
                         that cannot be read is the failure this whole change is
                         about. --}}
                    <div class="mb-4 flex items-start gap-3 rounded-[8px] border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-900/20">
                        <i class="fa-solid fa-triangle-exclamation mt-0.5 shrink-0 text-amber-600 dark:text-amber-400"></i>
                        <p class="text-xs leading-[1.6] text-amber-900 dark:text-amber-300">{{ $extractionWarning }}</p>
                    </div>
                @endif

                <x-upload-progress-form
                    id="document-upload"
                    :action="route('staff.cbt.tests.uploads.store', [$school, $test])"
                    :max-mb="21"
                    class="mt-3 space-y-2"
                >
                    <div>
                        <x-input-label for="cbt-test-upload-file" value="Document" />
                        <input id="cbt-test-upload-file" type="file" name="file" accept=".pdf,.doc,.docx" required class="mt-1 w-full">
                        <x-input-error :messages="$errors->get('file')" class="mt-2" />
                    </div>

                    {{-- Only shown once this exact document has been refused as already
                         uploaded, so nobody ticks it out of habit. --}}
                    <label x-show="alreadyUploaded" x-cloak class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" name="upload_again" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600">
                        <span>
                            Upload this document again
                            <span class="field-hint block">Questions already in this test are still skipped, so nothing is duplicated.</span>
                        </span>
                    </label>
                </x-upload-progress-form>

                @if ($test->documentUploads->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach ($test->documentUploads as $upload)
                            <a href="{{ route('staff.cbt.tests.uploads.show', [$school, $test, $upload]) }}" class="flex items-center justify-between gap-2 rounded-[8px] border border-gray-200 px-3 py-2 text-sm transition-colors duration-150 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50">
                                <span class="truncate text-gray-700 dark:text-gray-200">{{ $upload->original_filename }}</span>
                                <span @class([
                                    'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase',
                                    'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' => $upload->status === \App\Enums\CbtDocumentUploadStatus::Pending,
                                    'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400' => $upload->status->isInProgress() && $upload->status !== \App\Enums\CbtDocumentUploadStatus::Pending,
                                    'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400' => $upload->status === \App\Enums\CbtDocumentUploadStatus::Completed,
                                    'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' => $upload->status === \App\Enums\CbtDocumentUploadStatus::Failed,
                                ])>{{ $upload->status->label() }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Question list --}}
            <div x-data="{
                open: false,
                editing: null,
                options: ['', '', '', ''],
                correctIndex: 0,
                openAdd() { this.editing = null; this.options = ['', '', '', '']; this.correctIndex = 0; this.open = true; },
                openEdit(q) {
                    this.editing = q;
                    this.options = q.options.map(o => o.text);
                    this.correctIndex = Math.max(0, q.options.findIndex(o => o.label === q.correctLabel));
                    this.open = true;
                },
                addOption() { if (this.options.length < 5) this.options.push(''); },
                removeOption(i) {
                    if (this.options.length <= 2) return;
                    this.options.splice(i, 1);
                    if (this.correctIndex >= this.options.length) this.correctIndex = this.options.length - 1;
                },
            }">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Questions</h3>
                        <small class="field-hint">Tap an option to mark it as the right answer. Students are marked against it automatically.</small>
                    </div>
                    <button type="button" @click="openAdd()" class="btn flex shrink-0 items-center gap-2 whitespace-nowrap rounded-[8px] bg-primary-600 px-4 py-2 text-sm font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-primary-700 hover:shadow-md">
                        <i class="fa-solid fa-plus text-[14px] leading-none" aria-hidden="true"></i>
                        Add Question
                    </button>
                </div>

                <div class="mt-4 space-y-4">
                    @forelse ($test->questions as $question)
                        @php $correctLabel = $question->correctOption()?->label; @endphp
                        {{-- One tap on an option marks it the right answer,
                             saved there and then (QuestionController::answer). --}}
                        <div
                            class="rounded-[10px] border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800"
                            x-data="{
                                correct: @js($correctLabel),
                                review: @js((bool) $question->needs_review),
                                saving: null,
                                note: '',
                                async mark(id, label) {
                                    if (this.saving || this.correct === label) return;
                                    this.saving = label;
                                    this.note = '';
                                    try {
                                        const response = await fetch(@js(route('staff.cbt.tests.questions.answer', [$school, $test, $question])), {
                                            method: 'PUT',
                                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                            body: JSON.stringify({ option: id }),
                                        });
                                        if (! response.ok) throw new Error();
                                        const data = await response.json();
                                        this.correct = data.correct;
                                        this.review = false;
                                        this.note = data.remarked > 0
                                            ? `Saved. ${data.remarked} student${data.remarked === 1 ? '' : 's'} who already took the test ${data.remarked === 1 ? 'was' : 'were'} marked again.`
                                            : 'Saved.';
                                    } catch (e) {
                                        this.note = 'Could not save. Check your connection and tap again.';
                                    } finally {
                                        this.saving = null;
                                    }
                                },
                            }"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ $loop->iteration }}. {{ $question->question_text }}
                                    @if ($question->needs_review)
                                        <span x-show="review" class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">Needs Review</span>
                                    @endif
                                </p>
                                <div class="icon-btn-group shrink-0">
                                    <button
                                        type="button"
                                        @click="openEdit(@js([
                                            'uuid' => $question->uuid,
                                            'text' => $question->question_text,
                                            'options' => $question->options->map(fn ($o) => ['label' => $o->label, 'text' => $o->option_text])->values()->all(),
                                            'correctLabel' => $correctLabel,
                                        ]))"
                                        class="icon-btn icon-btn--edit"
                                        data-tooltip="Edit question"
                                        aria-label="Edit question"
                                    >
                                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                    </button>
                                    <form method="POST" action="{{ route('staff.cbt.tests.questions.destroy', [$school, $test, $question]) }}" onsubmit="return confirm('Delete this question?');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="icon-btn icon-btn--delete" data-tooltip="Delete question" aria-label="Delete question"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                                    </form>
                                </div>
                            </div>

                            @if ($question->review_notes)
                                <p x-show="review" class="mt-2 text-xs text-amber-600 dark:text-amber-400">{{ $question->review_notes }}</p>
                            @endif

                            @if ($question->imageUrl())
                                <img src="{{ $question->imageUrl() }}" class="mt-3 max-h-56 rounded-[8px] border border-gray-200 object-contain dark:border-gray-700">
                            @endif

                            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Right answer for question {{ $loop->iteration }}">
                                @foreach ($question->options as $option)
                                    <button
                                        type="button"
                                        role="radio"
                                        data-mark-answer
                                        x-on:click="mark({{ $option->id }}, @js($option->label))"
                                        :aria-checked="correct === @js($option->label) ? 'true' : 'false'"
                                        :disabled="saving !== null"
                                        class="flex w-full items-center gap-2 rounded-lg border px-3 py-2 text-left text-sm transition-colors duration-100"
                                        :class="correct === @js($option->label)
                                            ? 'border-green-300 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-400'
                                            : 'border-gray-200 text-gray-600 hover:border-green-300 hover:bg-green-50/50 dark:border-gray-700 dark:text-gray-300 dark:hover:border-green-800 dark:hover:bg-green-900/10'"
                                    >
                                        <span class="font-bold">{{ $option->label }}</span>
                                        <span class="min-w-0 flex-1">{{ $option->option_text }}</span>
                                        <i x-show="saving === @js($option->label)" class="fa-solid fa-spinner fa-spin ml-auto shrink-0 text-[13px]" aria-hidden="true"></i>
                                        <i x-show="saving !== @js($option->label) && correct === @js($option->label)" class="fa-solid fa-check ml-auto shrink-0 text-[14px] leading-none" aria-hidden="true"></i>
                                    </button>
                                @endforeach
                            </div>

                            <p class="mt-2 text-xs" :class="note.startsWith('Could not') ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400'">
                                <span x-show="note" x-text="note"></span>
                                <span x-show="! note && ! correct" class="font-semibold text-amber-700 dark:text-amber-400">No right answer yet. Tap the right option.</span>
                                <span x-show="! note && correct">Tap another option to change the right answer.</span>
                            </p>
                        </div>
                    @empty
                        <div class="rounded-[10px] border border-dashed border-gray-300 p-10 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
                            No questions yet. Add one manually or upload a document above.
                        </div>
                    @endforelse
                </div>

                {{-- Add/Edit Question modal --}}
                <div x-show="open" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
                    <div @click.outside="open = false" class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-[8px] bg-white p-6 dark:bg-gray-800">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white" x-text="editing ? 'Edit Question' : 'Add Question'"></h3>
                        <form
                            method="POST"
                            :action="editing
                                ? '{{ route('staff.cbt.tests.questions.update', [$school, $test, '__ID__']) }}'.replace('__ID__', editing.uuid)
                                : '{{ route('staff.cbt.tests.questions.store', [$school, $test]) }}'"
                            enctype="multipart/form-data"
                            class="mt-4 space-y-2"
                        >
                            @csrf
                            <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>

                            <x-textarea-field
                                name="question_text"
                                label="Question"
                                icon="M9.5 9a2.5 2.5 0 115 .5c0 1.5-2.5 2-2.5 3.5M12 17h.01"
                                rows="3"
                                required
                                x-text="editing ? editing.text : ''"
                            />

                            <div>
                                <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" class="w-full">
                                <small class="field-hint mt-1">Optional image/diagram. Leave blank to keep the existing one when editing.</small>
                            </div>

                            <div>
                                <small class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Options</small>
                                <div class="space-y-2">
                                    <template x-for="(option, i) in options" :key="i">
                                        <div class="flex items-center gap-2">
                                            <input type="radio" name="correct_index" :value="i" x-model.number="correctIndex" class="shrink-0 text-primary-500">
                                            <input
                                                type="text"
                                                :name="'options[' + i + ']'"
                                                x-model="options[i]"
                                                required
                                                :placeholder="'Option ' + String.fromCharCode(65 + i)"
                                                class="flex-1"
                                            >
                                            <button type="button" @click="removeOption(i)" x-show="options.length > 2" class="icon-btn icon-btn--delete icon-btn--sm shrink-0" data-tooltip="Remove option" aria-label="Remove option">
                                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                                <button type="button" @click="addOption()" x-show="options.length < 5" class="mt-2 inline-flex items-center gap-2 text-xs font-semibold text-primary-600 transition-colors duration-150 hover:text-primary-700 dark:text-primary-400"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add another option</button>
                                <small class="field-hint mt-2">Select the radio button next to the correct answer.</small>
                            </div>

                            <div class="flex justify-end gap-2">
                                <button type="button" @click="open = false" class="btn rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200"><i class="fa-solid fa-xmark btn-icon" aria-hidden="true"></i> Cancel</button>
                                <button type="submit" class="btn rounded-[8px] bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save Question</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Preview mode --}}
        <div x-show="mode === 'preview'" style="display: none;">
            <div class="flex items-center justify-between rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div>
                    <p class="text-sm font-bold text-gray-900 dark:text-white">{{ $test->title }} &mdash; Student Preview</p>
                    <small class="field-hint">This is exactly what students will see. Nothing here is saved.</small>
                </div>
                <div class="rounded-[8px] bg-gray-900 px-3 py-1.5 font-mono text-sm font-bold text-white dark:bg-black" x-show="!previewSubmitted">
                    <span x-text="previewMinutes"></span>:<span x-text="previewSecondsPart"></span>
                </div>
            </div>

            <template x-if="!previewSubmitted">
                <div class="mt-4 space-y-4">
                    <template x-for="(question, index) in questions" :key="'preview-' + question.uuid">
                        <div class="rounded-[10px] border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                <span x-text="index + 1"></span>. <span x-text="question.text"></span>
                            </p>
                            <img x-show="question.image" :src="question.image" class="mt-3 max-h-56 rounded-[8px] border border-gray-200 object-contain dark:border-gray-700" style="display: none;">
                            <div class="mt-3 space-y-2">
                                <template x-for="option in question.options" :key="option.label">
                                    <label class="btn flex cursor-pointer items-center gap-2 rounded-[8px] border border-gray-200 px-3 py-2 text-sm transition-colors duration-150 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-700/50">
                                        <input type="radio" :name="'preview-' + question.uuid" :value="option.label" x-model="previewAnswers[question.uuid]" class="text-primary-500">
                                        <span class="font-bold" x-text="option.label"></span>
                                        <span x-text="option.text"></span>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="submitPreview()" class="btn rounded-[8px] bg-primary-600 px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-primary-600/30 transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-primary-700 hover:shadow-lg">
                        <i class="fa-solid fa-paper-plane btn-icon" aria-hidden="true"></i> Submit
                    </button>
                </div>
            </template>

            <template x-if="previewSubmitted">
                <div class="mt-4 rounded-[10px] border border-gray-200 bg-white p-6 text-center shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Preview Score</p>
                    <p class="mt-2 text-4xl font-extrabold text-gray-900 dark:text-white"><span x-text="previewScore"></span> / <span x-text="questions.length"></span></p>
                    <p class="mt-1 text-sm" :class="previewPercent >= {{ $test->pass_mark }} ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'">
                        <span x-text="previewPercent"></span>% &mdash; <span x-text="previewPercent >= {{ $test->pass_mark }} ? 'Pass' : 'Fail'"></span> (pass mark {{ $test->pass_mark }}%)
                    </p>
                    <button type="button" @click="startPreview()" class="btn mt-4 rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200"><i class="fa-solid fa-arrows-rotate btn-icon" aria-hidden="true"></i> Retake Preview</button>
                </div>
            </template>
        </div>
    </div>
</x-staff-layout>

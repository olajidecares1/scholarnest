{{-- The subtitle names the class, term and session rather than the
     examination. "First Term Examination" told a teacher nothing they could
     not read off the term beside it; which session's first term is the part
     that actually distinguishes one marking sheet from another. --}}
<x-staff-layout
    :page-title="'Scores · '.$subject->name"
    :page-subtitle="$examination->class_name.' · '.$examination->term->label().' · '.$examination->session"
>
    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-[5px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400 lg:rounded-[10px]">
                {{ session('status') }}
            </div>
        @endif

        <a href="{{ route('staff.exams.index', $school) }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-600 transition-colors duration-150 hover:text-primary-700">
            <i class="fa-solid fa-chevron-left text-[14px] leading-none" aria-hidden="true"></i>
            Back to Test/Exam Score
        </a>

        <div
            class="rounded-[5px] border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]"
            x-data="{
                search: '',
                matches(name, admission) {
                    return this.search === '' || (name + ' ' + admission).toLowerCase().includes(this.search.toLowerCase());
                },
            }"
        >
            <div class="border-b border-gray-100 p-6 dark:border-gray-700">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">{{ $subject->name }} &middot; Total {{ $subject->max_score }}</h2>
                <small class="field-hint mt-0.5">Enter Test (/{{ $subject->testMaxScore() }}) and Exam (/{{ $subject->examMaxScore() }}) for each student. Scores save automatically: enter the test now and come back for the exam later.</small>

                <div class="relative mt-4 max-w-xs">
                    <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-[14px] leading-none" aria-hidden="true"></i>
                    <input
                        type="text"
                        x-model="search"
                        placeholder="Search by name or Student ID"
                        class="w-full pl-9 pr-3"
                    >
                </div>
            </div>

            <x-score-entry-grid
                    :school="$school"
                    :examination="$examination"
                    :subject="$subject"
                    :students="$students"
                    :existing="$existing"
                    :action="route('staff.exams.scores.update', [$school, $examination, $subject])"
                    :subject-url="fn ($option) => route('staff.exams.scores.edit', [$school, $examination, $option])"
                    method="PUT"
                />
        </div>
    </div>
</x-staff-layout>

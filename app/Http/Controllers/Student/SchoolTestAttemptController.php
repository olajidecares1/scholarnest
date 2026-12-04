<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CbtTestAttempt;
use App\Models\CbtTestQuestionOption;
use App\Models\School;
use App\Services\CbtScoreToScoreSheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolTestAttemptController extends Controller
{
    public function show(Request $request, School $school, CbtTestAttempt $attempt): View
    {
        $this->authorizeAttempt($request, $attempt);

        if ($attempt->isExpired()) {
            $this->finalize($attempt, autoSubmitted: true);
        }

        $attempt->load(['test', 'answers']);

        if ($attempt->isSubmitted()) {
            return view('student.tests.result', [
                'school' => $school,
                'attempt' => $attempt,
                'reportCardSubject' => app(CbtScoreToScoreSheet::class)->destinationName($attempt->test),
                'questions' => $attempt->test->questions()->with('options')->get(),
            ]);
        }

        return view('student.tests.take', [
            'school' => $school,
            'attempt' => $attempt,
            'questions' => $attempt->test->questions()->with('options')->get(),
            'answeredMap' => $attempt->answers->mapWithKeys(fn ($answer) => [(string) $answer->cbt_test_question_id => $answer->cbt_test_question_option_id]),
        ]);
    }

    public function saveAnswer(Request $request, School $school, CbtTestAttempt $attempt): JsonResponse
    {
        $this->authorizeAttempt($request, $attempt);
        abort_if($attempt->isSubmitted(), 422, 'This attempt has already been submitted.');

        if ($attempt->isExpired()) {
            $this->finalize($attempt, autoSubmitted: true);

            return response()->json([
                'expired' => true,
                'redirect' => route('student.tests.attempts.show', [$school, $attempt]),
            ], 409);
        }

        $validated = $request->validate([
            'cbt_test_question_id' => ['required', 'integer', 'exists:cbt_test_questions,id'],
            'cbt_test_question_option_id' => ['nullable', 'integer', 'exists:cbt_test_question_options,id'],
        ]);

        $option = $validated['cbt_test_question_option_id'] ?? null
            ? CbtTestQuestionOption::find($validated['cbt_test_question_option_id'])
            : null;

        $attempt->answers()->updateOrCreate(
            ['cbt_test_question_id' => $validated['cbt_test_question_id']],
            ['cbt_test_question_option_id' => $option?->id, 'is_correct' => (bool) $option?->is_correct],
        );

        return response()->json(['saved' => true]);
    }

    public function submit(Request $request, School $school, CbtTestAttempt $attempt): RedirectResponse
    {
        $this->authorizeAttempt($request, $attempt);

        if (! $attempt->isSubmitted()) {
            $this->finalize($attempt, autoSubmitted: false);
        }

        return redirect()->route('student.tests.attempts.show', [$school, $attempt]);
    }

    /**
     * Mark the attempt, close it and put the score on the report card. See
     * CbtTestAttempt::close().
     */
    private function finalize(CbtTestAttempt $attempt, bool $autoSubmitted): void
    {
        $attempt->close($autoSubmitted);
    }

    private function authorizeAttempt(Request $request, CbtTestAttempt $attempt): void
    {
        abort_unless($attempt->student_id === $request->user('student')->id, 403);
    }
}

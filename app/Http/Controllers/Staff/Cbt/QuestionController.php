<?php

namespace App\Http\Controllers\Staff\Cbt;

use App\Http\Controllers\Controller;
use App\Models\CbtTest;
use App\Models\CbtTestAttemptAnswer;
use App\Models\CbtTestQuestion;
use App\Models\School;
use App\Rules\UploadedImage;
use App\Services\CbtScoreToScoreSheet;
use App\Services\Uploads\UploadStorage;
use App\Support\Uploads\ImageProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class QuestionController extends Controller
{
    public function __construct(private readonly UploadStorage $uploads) {}

    public function store(Request $request, School $school, CbtTest $test): RedirectResponse
    {
        $this->authorizeTest($request, $test);

        $validated = $this->validated($request);

        DB::transaction(function () use ($validated, $test, $request) {
            $question = $test->questions()->create([
                'question_text' => $validated['question_text'],
                'image_path' => $this->storeImage($request),
                'sort_order' => $test->questions()->count(),
            ]);

            $this->syncOptions($question, $validated);
        });

        return back()->with('status', 'Question added successfully.');
    }

    public function update(Request $request, School $school, CbtTest $test, CbtTestQuestion $question): RedirectResponse
    {
        $this->authorizeTest($request, $test);
        abort_unless($question->cbt_test_id === $test->id, 403);

        $validated = $this->validated($request);

        DB::transaction(function () use ($validated, $question, $request) {
            $newImage = $this->storeImage($request);

            // Saving the form is the review. It requires a correct answer to
            // be chosen, so whatever extraction could not work out has now
            // been settled by a person, and leaving the flag set would block
            // publishing on a question that is already fixed.
            $question->update([
                'question_text' => $validated['question_text'],
                'image_path' => $newImage ?: $question->image_path,
                'needs_review' => false,
                'review_notes' => null,
            ]);

            $question->options()->delete();
            $this->syncOptions($question, $validated);
        });

        return back()->with('status', 'Question updated successfully.');
    }

    /**
     * One tap on the review page: this option is the right answer.
     *
     * Ticking it is the teacher's review of the question, as saving the edit
     * form is. A student's answer is marked right or wrong against it, and
     * students who have already sat the test are marked again, so a teacher
     * who corrects the answer key afterwards does not leave anyone with the
     * wrong score.
     */
    public function answer(Request $request, School $school, CbtTest $test, CbtTestQuestion $question): JsonResponse
    {
        $this->authorizeTest($request, $test);
        abort_unless($question->cbt_test_id === $test->id, 403);

        $optionId = (int) $request->validate([
            'option' => ['required', 'integer', Rule::exists('cbt_test_question_options', 'id')->where('cbt_test_question_id', $question->id)],
        ])['option'];

        $remarked = DB::transaction(function () use ($question, $optionId, $test) {
            // Two plain updates rather than SQL built from the option number.
            $question->options()->whereKeyNot($optionId)->update(['is_correct' => false]);
            $question->options()->whereKey($optionId)->update(['is_correct' => true]);
            $question->update(['needs_review' => false, 'review_notes' => null]);

            // Answers already given to this question, marked again.
            $answers = CbtTestAttemptAnswer::query()->where('cbt_test_question_id', $question->id);
            (clone $answers)->where(fn ($query) => $query->where('cbt_test_question_option_id', '!=', $optionId)->orWhereNull('cbt_test_question_option_id'))
                ->update(['is_correct' => false]);
            (clone $answers)->where('cbt_test_question_option_id', $optionId)->update(['is_correct' => true]);

            $submitted = $test->attempts()->whereNotNull('submitted_at')->whereHas('answers', fn ($query) => $query->where('cbt_test_question_id', $question->id))->get();

            foreach ($submitted as $attempt) {
                $attempt->update(['score' => $attempt->markedScore()]);
                app(CbtScoreToScoreSheet::class)->record($attempt);
            }

            return $submitted->count();
        });

        return response()->json([
            'correct' => $question->options()->whereKey($optionId)->value('label'),
            'remarked' => $remarked,
            'blocker' => $test->fresh()->publishBlocker(),
        ]);
    }

    public function destroy(Request $request, School $school, CbtTest $test, CbtTestQuestion $question): RedirectResponse
    {
        $this->authorizeTest($request, $test);
        abort_unless($question->cbt_test_id === $test->id, 403);

        if ($question->image_path) {
            Storage::disk('public')->delete($question->image_path);
        }

        $question->delete();

        return back()->with('status', 'Question deleted successfully.');
    }

    /**
     * @return array{question_text: string, options: list<string>, correct_index: int}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'question_text' => ['required', 'string'],
            'image' => UploadedImage::rules(ImageProfile::Question),
            'options' => ['required', 'array', 'min:2', 'max:5'],
            'options.*' => ['required', 'string', 'max:1000'],
            'correct_index' => [
                'required',
                'integer',
                'min:0',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if ((int) $value >= count($request->input('options', []))) {
                        $fail('Select which option is the correct answer.');
                    }
                },
            ],
        ]);
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        return $this->uploads->storeImage($request->file('image'), 'public', 'cbt-test-questions', ImageProfile::Question, 'image')->path;
    }

    /**
     * @param  array{options: list<string>, correct_index: int}  $validated
     */
    private function syncOptions(CbtTestQuestion $question, array $validated): void
    {
        $labels = ['A', 'B', 'C', 'D', 'E'];

        foreach (array_values($validated['options']) as $index => $text) {
            $question->options()->create([
                'label' => $labels[$index],
                'option_text' => $text,
                'is_correct' => $index === (int) $validated['correct_index'],
            ]);
        }
    }

    private function authorizeTest(Request $request, CbtTest $test): void
    {
        abort_unless($test->staff_id === $request->user('staff')->id, 403);
    }
}

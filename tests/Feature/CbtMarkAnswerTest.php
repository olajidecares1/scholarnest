<?php

use App\Enums\CbtTestStatus;
use App\Enums\PlanKey;
use App\Enums\StaffRole;
use App\Models\CbtTest;
use App\Models\CbtTestAttempt;
use App\Models\CbtTestQuestion;
use App\Models\CbtTestQuestionOption;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;

/**
 * The teacher ticks the right answer on the review page with one tap, and
 * students are marked against it: right gets the mark, wrong does not.
 * Students who already sat the test are marked again when it changes.
 */
beforeEach(function () {
    $this->school = activateSchool(School::factory()->create(), PlanKey::Standard);
    $this->teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher, 'is_active' => true]);
    $this->test = CbtTest::factory()->create([
        'school_id' => $this->school->id, 'staff_id' => $this->teacher->id, 'class_name' => 'JSS 1',
        'status' => CbtTestStatus::Draft, 'duration_minutes' => 30,
    ]);

    // Two questions as a paper upload leaves them: options read, no answer known.
    $this->questions = collect([['What is 12 × 8?', ['84', '96', '108', '112']], ['Which is prime?', ['21', '27', '29', '33']]])
        ->map(function ($row, $i) {
            $question = CbtTestQuestion::create(['cbt_test_id' => $this->test->id, 'question_number' => $i + 1, 'question_text' => $row[0], 'marks' => 1, 'sort_order' => $i, 'needs_review' => true, 'review_notes' => 'No answer key found.']);
            foreach (['A', 'B', 'C', 'D'] as $j => $label) {
                CbtTestQuestionOption::create(['cbt_test_question_id' => $question->id, 'label' => $label, 'option_text' => $row[1][$j], 'is_correct' => false]);
            }

            return $question->load('options');
        });
});

function tick($test, CbtTestQuestion $question, string $label)
{
    return $test->actingAs($test->teacher, 'staff')->putJson(
        route('staff.cbt.tests.questions.answer', [$test->school, $test->test, $question]),
        ['option' => $question->options->firstWhere('label', $label)->id],
    );
}

test('the review page lets the teacher tap the right answer on each question', function () {
    $this->actingAs($this->teacher, 'staff')->get(route('staff.cbt.tests.show', [$this->school, $this->test]))
        ->assertOk()
        ->assertSee('Tap an option to mark it as the right answer.')
        ->assertSee('data-mark-answer', false)
        ->assertSee('No right answer yet. Tap the right option.');
});

test('one tap marks the right answer, clears the review flag, and lets the test be published', function () {
    expect($this->test->publishBlocker())->not->toBeNull();

    tick($this, $this->questions[0], 'B')->assertOk()->assertJson(['correct' => 'B', 'remarked' => 0]);
    $last = tick($this, $this->questions[1], 'C')->assertOk();

    expect($this->questions[0]->fresh()->correctOption()->label)->toBe('B')
        ->and($this->questions[0]->fresh()->needs_review)->toBeFalse()
        ->and($last->json('blocker'))->toBeNull();

    // Changing it leaves exactly one right answer.
    tick($this, $this->questions[0], 'A');
    expect($this->questions[0]->options()->where('is_correct', true)->pluck('label')->all())->toBe(['A']);
});

test('a student is marked right or wrong against the ticked answer, and marked again if it changes', function () {
    tick($this, $this->questions[0], 'B');
    tick($this, $this->questions[1], 'C');
    $this->test->update(['status' => CbtTestStatus::Published]);

    $student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1']);
    $this->actingAs($student, 'student')->post(route('student.tests.start', [$this->school, $this->test]));
    $attempt = CbtTestAttempt::sole();

    // B (right) for the first, A (wrong) for the second.
    foreach ([[0, 'B'], [1, 'A']] as [$i, $label]) {
        $this->actingAs($student, 'student')->postJson(route('student.tests.attempts.answer', [$this->school, $attempt]), [
            'cbt_test_question_id' => $this->questions[$i]->id,
            'cbt_test_question_option_id' => $this->questions[$i]->options->firstWhere('label', $label)->id,
        ])->assertOk();
    }

    $this->actingAs($student, 'student')->post(route('student.tests.attempts.submit', [$this->school, $attempt]));
    expect((float) $attempt->fresh()->score)->toBe(50.0);

    // The teacher finds the key was wrong: A was right for question 2.
    tick($this, $this->questions[1], 'A')->assertJson(['remarked' => 1]);
    expect((float) $attempt->fresh()->score)->toBe(100.0);
});

test('only the teacher who set the test can mark its answers, and only with one of the question\'s own options', function () {
    $other = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher, 'is_active' => true]);
    $this->actingAs($other, 'staff')->putJson(
        route('staff.cbt.tests.questions.answer', [$this->school, $this->test, $this->questions[0]]),
        ['option' => $this->questions[0]->options->first()->id],
    )->assertForbidden();

    // An option from another question.
    $this->actingAs($this->teacher, 'staff')->putJson(
        route('staff.cbt.tests.questions.answer', [$this->school, $this->test, $this->questions[0]]),
        ['option' => $this->questions[1]->options->first()->id],
    )->assertUnprocessable();

    expect($this->questions[0]->options()->where('is_correct', true)->exists())->toBeFalse();
});

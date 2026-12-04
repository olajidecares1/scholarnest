<?php

use App\Enums\CbtTestStatus;
use App\Enums\ExamTerm;
use App\Enums\PlanKey;
use App\Enums\StaffRole;
use App\Enums\UserRole;
use App\Models\CbtTest;
use App\Models\CbtTestAttempt;
use App\Models\CbtTestQuestion;
use App\Models\CbtTestQuestionOption;
use App\Models\Examination;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Services\DefaultAcademicStructure;
use App\Services\ResultCompleteness;
use Illuminate\Console\Scheduling\Schedule;

/**
 * A student signs in, sits the CBT, submits (or the time runs out), and the
 * score goes straight onto the report card: the subject's CBT subject, as the
 * examination mark out of 60.
 */
beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 11, 2));
    $this->school = activateSchool(School::factory()->create(['current_session' => '2026/2027']), PlanKey::Standard);
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
    DefaultAcademicStructure::seedFor($this->school);

    // CBT subjects on: JSS 1 has Mathematics CBT.
    $this->actingAs($this->admin)->put(route('class-subjects.cbt'), ['enabled' => '1']);

    $this->teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher, 'is_active' => true]);
    $this->student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1', 'is_active' => true]);

    $this->test = CbtTest::factory()->create([
        'school_id' => $this->school->id, 'staff_id' => $this->teacher->id, 'class_name' => 'JSS 1', 'subject' => 'Mathematics',
        'status' => CbtTestStatus::Published, 'duration_minutes' => 30,
    ]);

    // Five questions; A is right every time.
    $this->questions = collect(range(1, 5))->map(function ($n) {
        $question = CbtTestQuestion::create(['cbt_test_id' => $this->test->id, 'question_number' => $n, 'question_text' => "Question {$n}", 'marks' => 1, 'sort_order' => $n]);
        foreach (['A', 'B', 'C', 'D'] as $label) {
            CbtTestQuestionOption::create(['cbt_test_question_id' => $question->id, 'label' => $label, 'option_text' => "Option {$label}", 'is_correct' => $label === 'A']);
        }

        return $question->load('options');
    });
});

/** Sit the test, choosing these labels for the first questions, then submit. */
function sitCbt($test, array $labels, bool $letTimeRunOut = false): CbtTestAttempt
{
    $test->actingAs($test->student, 'student')->post(route('student.tests.start', [$test->school, $test->test]))->assertRedirect();
    $attempt = CbtTestAttempt::where('student_id', $test->student->id)->sole();

    foreach ($labels as $i => $label) {
        $question = $test->questions[$i];
        $test->actingAs($test->student, 'student')->postJson(route('student.tests.attempts.answer', [$test->school, $attempt]), [
            'cbt_test_question_id' => $question->id,
            'cbt_test_question_option_id' => $question->options->firstWhere('label', $label)->id,
        ])->assertOk();
    }

    if ($letTimeRunOut) {
        // The page was closed: the scheduled job hands it in.
        test()->travel(33)->minutes();
        test()->artisan('cbt:close-expired')->assertSuccessful();
    } else {
        $test->actingAs($test->student, 'student')->post(route('student.tests.attempts.submit', [$test->school, $attempt]));
    }

    return $attempt->fresh();
}

function cbtMark($test, string $subject = 'Mathematics CBT'): ?ExaminationScore
{
    $examination = Examination::where('school_id', $test->school->id)->where('class_name', 'JSS 1')->where('session', '2026/2027')->where('term', ExamTerm::First)->first();

    return ExaminationSubject::where('examination_id', $examination?->id)->where('name', $subject)->first()?->scores()->where('student_id', $test->student->id)->first();
}

test('a student who is not signed in cannot open a test', function () {
    $this->post(route('student.tests.start', [$this->school, $this->test]))->assertRedirect();
    expect(CbtTestAttempt::count())->toBe(0);
});

test('on submitting, the score goes to the report card as the CBT subject\'s exam mark out of 60', function () {
    // Four right out of five: 80%, so 48 out of 60.
    $attempt = sitCbt($this, ['A', 'A', 'A', 'A', 'B']);

    expect((float) $attempt->score)->toBe(80.0);

    $mark = cbtMark($this);
    expect((float) $mark->exam_score)->toBe(48.0)
        ->and($mark->test_score)->toBeNull()
        ->and((float) $mark->score)->toBe(48.0)
        // The written Mathematics paper is not touched.
        ->and(cbtMark($this, 'Mathematics'))->toBeNull();

    // And it does not hold the result back for want of a test mark.
    $examination = Examination::where('class_name', 'JSS 1')->where('term', ExamTerm::First)->sole();
    expect(app(ResultCompleteness::class)->blockers($examination, $this->student))->toBe([]);

    $this->actingAs($this->student, 'student')->get(route('student.tests.attempts.show', [$this->school, $attempt]))
        ->assertSee('On your report card: Mathematics CBT, 48/60');
});

test('when the time runs out with the page closed, the test is handed in and the score still goes to the report card', function () {
    $attempt = sitCbt($this, ['A', 'A'], letTimeRunOut: true);

    expect($attempt->auto_submitted)->toBeTrue()
        ->and((float) $attempt->score)->toBe(40.0)
        ->and((float) cbtMark($this)->exam_score)->toBe(24.0);
});

test('a CBT subject is out of 60 with no test part, so 48/60 is 80% and an A on the report card', function () {
    sitCbt($this, ['A', 'A', 'A', 'A', 'B']);

    $mark = cbtMark($this);
    expect($mark->subject->max_score)->toBe(60)
        ->and($mark->subject->testMaxScore())->toBe(0)
        ->and($mark->subject->examMaxScore())->toBe(60)
        ->and($mark->percentage())->toBe(80.0)
        ->and($mark->grade())->toBe('A');

    // The written paper is still out of 100, 40 and 60.
    $written = ExaminationSubject::where('examination_id', $mark->subject->examination_id)->where('name', 'Mathematics')->sole();
    expect($written->max_score)->toBe(100)->and($written->testMaxScore())->toBe(40);
});

test('a corrected answer key updates the report card too', function () {
    sitCbt($this, ['B', 'A', 'A', 'A', 'A']);
    expect((float) cbtMark($this)->exam_score)->toBe(48.0);

    $this->actingAs($this->teacher, 'staff')->putJson(
        route('staff.cbt.tests.questions.answer', [$this->school, $this->test, $this->questions[0]]),
        ['option' => $this->questions[0]->options->firstWhere('label', 'B')->id],
    )->assertOk();

    expect((float) cbtMark($this)->exam_score)->toBe(60.0);
});

test('the teacher\'s test page says where the scores go', function () {
    $this->actingAs($this->teacher, 'staff')->get(route('staff.cbt.tests.show', [$this->school, $this->test]))
        ->assertSee("goes straight to Mathematics CBT on JSS 1's report card this term, as the exam mark out of 60", false);
});

test('with no CBT subject for it, nothing is written and the teacher is told why', function () {
    $this->actingAs($this->admin)->put(route('class-subjects.cbt'), ['enabled' => '0']);

    sitCbt($this, ['A', 'A', 'A', 'A', 'A']);

    expect(cbtMark($this))->toBeNull()
        ->and(cbtMark($this, 'Mathematics'))->toBeNull();

    $this->actingAs($this->teacher, 'staff')->get(route('staff.cbt.tests.show', [$this->school, $this->test]))
        ->assertSee("Scores won't reach the report card", false)
        ->assertSee('Mathematics CBT');
});

test('an attempt still within its time, or just past it, is left for the page to hand in', function () {
    $this->actingAs($this->student, 'student')->post(route('student.tests.start', [$this->school, $this->test]));

    $this->travel(31)->minutes();
    $this->artisan('cbt:close-expired')->assertSuccessful();

    expect(CbtTestAttempt::sole()->submitted_at)->toBeNull();
});

test('the job that hands in closed pages runs every minute', function () {
    $events = collect(app(Schedule::class)->events());
    $event = $events->first(fn ($event) => str_contains((string) $event->command, 'cbt:close-expired'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *');
});

test('CBT subjects already on a score sheet at 100 are put at 60, unless they hold marks that do not fit', function () {
    $examination = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 3', 'session' => '2026/2027', 'term' => ExamTerm::First]);
    $plain = ExaminationSubject::factory()->create(['examination_id' => $examination->id, 'name' => 'Physics CBT', 'max_score' => 100]);
    $own = ExaminationSubject::factory()->create(['examination_id' => $examination->id, 'name' => 'Chemistry CBT', 'max_score' => 100]);
    ExaminationScore::factory()->create(['examination_subject_id' => $own->id, 'student_id' => $this->student->id, 'test_score' => 30, 'exam_score' => 50, 'score' => 80]);
    $paper = ExaminationSubject::factory()->create(['examination_id' => $examination->id, 'name' => 'Physics', 'max_score' => 100]);

    (require database_path('migrations/2026_12_04_160000_cbt_subjects_out_of_60.php'))->up();

    expect($plain->fresh()->max_score)->toBe(60)
        ->and($own->fresh()->max_score)->toBe(100)
        ->and($paper->fresh()->max_score)->toBe(100);
});

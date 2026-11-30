<?php

/*
| Scores save automatically, and a test score saves on its own: the test is
| written in week 7 of the term and the examination in week 10, so a teacher
| enters the test, leaves the exam blank, and comes back for it later.
*/

use App\Enums\PlanKey;
use App\Enums\StaffRole;
use App\Enums\TeacherAssignmentType;
use App\Enums\UserRole;
use App\Models\Examination;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\TeacherAssignment;
use App\Models\User;

beforeEach(function () {
    $this->school = activateSchool(School::factory()->create(), PlanKey::Standard);
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
    $this->teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher, 'is_active' => true]);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $this->teacher->id, 'class_name' => 'Primary 3', 'type' => TeacherAssignmentType::ClassTeacher]);

    $this->exam = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 3', 'session' => $this->school->currentSession(), 'term' => 'first']);
    $this->maths = ExaminationSubject::factory()->create(['examination_id' => $this->exam->id, 'name' => 'Mathematics', 'max_score' => 100]);
    $this->ada = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 3', 'is_active' => true, 'first_name' => 'Ada', 'last_name' => 'Obi']);
    $this->ben = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 3', 'is_active' => true, 'first_name' => 'Ben', 'last_name' => 'Eze']);
});

function autosave(object $test, array $test_scores, array $exam_scores)
{
    return $test->actingAs($test->teacher, 'staff')->putJson(
        route('staff.exams.scores.update', [$test->school, $test->exam, $test->maths]),
        ['test_scores' => $test_scores, 'exam_scores' => $exam_scores],
    );
}

test('a class teacher\'s scores save automatically in the background, one student at a time', function () {
    autosave($this, [$this->ada->id => 18], [$this->ada->id => null])
        ->assertOk()
        ->assertJson(['saved' => 1]);

    $score = ExaminationScore::where('student_id', $this->ada->id)->sole();
    expect((float) $score->test_score)->toBe(18.0)->and($score->exam_score)->toBeNull();

    // Ben is untouched: only what was typed is sent.
    expect(ExaminationScore::where('student_id', $this->ben->id)->exists())->toBeFalse();
});

test('the test is saved in week 7 with the exam blank, and the exam added in week 10 keeps the test', function () {
    // Week 7: tests only.
    autosave($this, [$this->ada->id => 18, $this->ben->id => 25], [$this->ada->id => null, $this->ben->id => null])->assertOk();

    // The page, reopened later, shows the tests and Exam pending.
    $this->actingAs($this->teacher, 'staff')->get(route('staff.exams.scores.edit', [$this->school, $this->exam, $this->maths]))
        ->assertOk()
        ->assertSee('test: 18', false)
        ->assertSee('exam: null', false)
        ->assertSee('Exam pending')
        ->assertSee('Scores save automatically');

    // Week 10: the exam, with the test the page still shows.
    autosave($this, [$this->ada->id => 18], [$this->ada->id => 55])->assertOk();

    $ada = ExaminationScore::where('student_id', $this->ada->id)->sole();
    expect((float) $ada->test_score)->toBe(18.0)
        ->and((float) $ada->exam_score)->toBe(55.0)
        ->and((float) $ada->score)->toBe(73.0);

    // Ben still has only his test, waiting for his exam.
    $ben = ExaminationScore::where('student_id', $this->ben->id)->sole();
    expect((float) $ben->test_score)->toBe(25.0)->and($ben->exam_score)->toBeNull();
});

test('a score over the limit is refused by autosave with a reason the page can show', function () {
    autosave($this, [$this->ada->id => 999], [$this->ada->id => null])
        ->assertStatus(422)
        ->assertJsonStructure(['errors']);

    expect(ExaminationScore::count())->toBe(0);
});

test('the School Admin\'s score grid saves automatically too', function () {
    $this->actingAs($this->admin)->postJson(route('examinations.scores.store', $this->maths), [
        'test_scores' => [$this->ada->id => 20],
        'exam_scores' => [$this->ada->id => null],
    ])->assertOk()->assertJson(['saved' => 1]);

    $score = ExaminationScore::where('student_id', $this->ada->id)->sole();
    expect((float) $score->test_score)->toBe(20.0)->and($score->exam_score)->toBeNull();
});

test('pressing Save Scores still works as before', function () {
    $this->actingAs($this->teacher, 'staff')->put(route('staff.exams.scores.update', [$this->school, $this->exam, $this->maths]), [
        'test_scores' => [$this->ada->id => 15],
        'exam_scores' => [$this->ada->id => ''],
    ])->assertRedirect();

    expect((float) ExaminationScore::where('student_id', $this->ada->id)->sole()->test_score)->toBe(15.0);
});

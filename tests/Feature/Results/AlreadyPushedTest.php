<?php

use App\Enums\UserRole;
use App\Models\ExaminationReport;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\RepositoryResult;
use App\Models\Student;
use App\Models\User;

/**
 * A card already in the Result Repository, with nothing changed since, is
 * not pushed again: the Class Teacher or School Admin is told so in an
 * alert, and can push again once a score, comment or rating changes.
 */
beforeEach(function () {
    ratingsSetup($this);
    $this->admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
});

function pushAsTeacher($test)
{
    return $test->actingAs($test->teacher, 'staff')
        ->from(route('staff.results.index', $test->school))
        ->post(route('staff.results.push', [$test->school, $test->examination, $test->student]));
}

test('pushing the same unchanged result again is refused with an alert, and no new version is made', function () {
    pushAsTeacher($this)->assertSessionHas('status');
    expect(RepositoryResult::where('student_id', $this->student->id)->value('version'))->toBe(1);

    pushAsTeacher($this)
        ->assertSessionHas('alert', fn ($alert) => $alert['title'] === 'Already pushed'
            && str_contains($alert['message'], 'has already been pushed')
            && str_contains($alert['message'], 'cannot be pushed again unless a change is made'));

    expect(RepositoryResult::where('student_id', $this->student->id)->value('version'))->toBe(1);
});

test('the alert pops up on the page', function () {
    pushAsTeacher($this);
    pushAsTeacher($this);

    $this->actingAs($this->teacher, 'staff')
        ->withSession(['alert' => ['title' => 'Already pushed', 'message' => 'Amaka Test\'s result has already been pushed.']])
        ->get(route('staff.results.index', [$this->school, 'class' => 'JSS 1', 'session' => $this->examination->session, 'term' => $this->examination->term->value]))
        ->assertOk()
        ->assertSee('role="alertdialog"', false)
        ->assertSee('Already pushed');
});

test('after a change (a score, a comment or a rating) the result can be pushed again', function (string $change) {
    pushAsTeacher($this);

    match ($change) {
        'score' => ExaminationScore::where('student_id', $this->student->id)->update(['exam_score' => 45, 'score' => 80]),
        'comment' => ExaminationReport::firstOrCreateFor($this->examination, $this->student)->update(['teacher_remark' => 'A good term.']),
        'rating' => ExaminationReport::firstOrCreateFor($this->examination, $this->student)->update(['ratings' => ['honesty' => 5]]),
    };

    pushAsTeacher($this)->assertSessionHas('status')->assertSessionMissing('alert');

    expect(RepositoryResult::where('student_id', $this->student->id)->value('version'))->toBe(2);
})->with(['score', 'comment', 'rating']);

test('a classmate\'s new marks that change this pupil\'s position let the card be pushed again', function () {
    $this->examination->update(['show_positions' => true]);
    pushAsTeacher($this);

    $classmate = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1', 'is_active' => true]);
    ExaminationScore::factory()->create([
        'examination_subject_id' => ExaminationSubject::where('examination_id', $this->examination->id)->value('id'),
        'student_id' => $classmate->id, 'test_score' => 40, 'exam_score' => 58, 'score' => 98,
    ]);

    pushAsTeacher($this)->assertSessionHas('status')->assertSessionMissing('alert');
});

test('the School Admin gets the same alert', function () {
    $this->actingAs($this->admin)->post(route('results.push', [$this->examination, $this->student]))->assertSessionHas('status');

    $this->actingAs($this->admin)->post(route('results.push', [$this->examination, $this->student]))
        ->assertSessionHas('alert', fn ($alert) => str_contains($alert['message'], 'cannot be pushed again unless a change is made'));

    $this->actingAs($this->admin)->postJson(route('results.push', [$this->examination, $this->student]))
        ->assertStatus(409)->assertJson(['already_published' => true]);
});

test('pushing a whole class again with nothing changed gives the alert; with one change, only that one is pushed', function () {
    $second = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1', 'is_active' => true]);
    ExaminationScore::factory()->create([
        'examination_subject_id' => ExaminationSubject::where('examination_id', $this->examination->id)->value('id'),
        'student_id' => $second->id, 'test_score' => 20, 'exam_score' => 40, 'score' => 60,
    ]);
    $pushClass = fn () => $this->actingAs($this->admin)->post(route('results.push-class', $this->examination));

    $pushClass()->assertSessionHas('status');

    $pushClass()->assertSessionHas('alert', fn ($alert) => str_contains($alert['message'], 'All 2 of JSS 1\'s results have already been pushed'));

    ExaminationReport::firstOrCreateFor($this->examination, $second)->update(['teacher_remark' => 'Improving.']);

    $pushClass()->assertSessionHas('status', fn ($status) => str_contains($status, '1 result(s) pushed') && str_contains($status, '1 already pushed and unchanged'));

    expect(RepositoryResult::where('student_id', $second->id)->value('version'))->toBe(2)
        ->and(RepositoryResult::where('student_id', $this->student->id)->value('version'))->toBe(1);
});

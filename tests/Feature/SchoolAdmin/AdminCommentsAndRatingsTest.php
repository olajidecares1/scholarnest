<?php

use App\Enums\StaffRole;
use App\Enums\UserRole;
use App\Models\Examination;
use App\Models\ExaminationReport;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\TeacherRemark;
use App\Models\User;
use App\Support\StudentRatings;

/**
 * The School Admin's Results page has what a class teacher's Report Cards
 * page has: the Class Teacher's comment with Save and the Comments picker,
 * and the behaviour and skills ratings, for any class in their school.
 */
beforeEach(function () {
    $this->school = activateSchool(School::factory()->create());
    $this->admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
    $this->examination = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 3']);
    $this->student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 3', 'is_active' => true, 'first_name' => 'Tobi']);
    $subject = ExaminationSubject::factory()->create(['examination_id' => $this->examination->id, 'name' => 'English', 'max_score' => 100]);
    ExaminationScore::factory()->create(['examination_subject_id' => $subject->id, 'student_id' => $this->student->id, 'test_score' => 30, 'exam_score' => 50, 'score' => 80]);
});

function adminResultsPage($test)
{
    return $test->actingAs($test->admin)->get(route('results.index', [
        'class' => 'Primary 3', 'session' => $test->examination->session, 'term' => $test->examination->term->value,
    ]));
}

function adminRatedReport($test): ExaminationReport
{
    return ExaminationReport::firstOrCreateFor($test->examination, $test->student)->fresh();
}

test('every pupil on the admin Results page has the comment box and the ratings panel', function () {
    ExaminationReport::firstOrCreateFor($this->examination, $this->student)->update(['teacher_remark' => 'A careful, steady worker.', 'ratings' => ['honesty' => 5]]);

    adminResultsPage($this)
        ->assertOk()
        ->assertSee('Student &amp; Comment', false)
        ->assertSee('teacherRemarkBox(', false)
        ->assertSee('A careful, steady worker.')
        ->assertSee('Rate behaviour &amp; skills', false)
        ->assertSee('studentRatingsBox(', false)
        ->assertSee('id="saved-remarks-data"', false);
});

test('the admin\'s comment saves as typed and goes on their own list', function () {
    $this->actingAs($this->admin)
        ->putJson(route('results.remarks', [$this->examination, $this->student]), ['teacher_remark' => '  Tobi reads with real confidence.  '])
        ->assertOk()
        ->assertJsonPath('teacher_remark', 'Tobi reads with real confidence.')
        ->assertJsonPath('saved_remarks.0.body', 'Tobi reads with real confidence.');

    expect(adminRatedReport($this)->teacher_remark)->toBe('Tobi reads with real confidence.')
        ->and(TeacherRemark::where('user_id', $this->admin->id)->pluck('body')->all())->toBe(['Tobi reads with real confidence.']);
});

test('the admin keeps and removes comments on their own list only', function () {
    $this->actingAs($this->admin)
        ->postJson(route('results.saved-remarks.store'), ['body' => 'A pleasure to teach.'])
        ->assertOk()
        ->assertJsonPath('saved_remarks.0.body', 'A pleasure to teach.');

    $mine = TeacherRemark::where('user_id', $this->admin->id)->firstOrFail();

    // A class teacher's list is theirs alone.
    $teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher]);
    $theirs = TeacherRemark::keep($teacher, 'Kind to classmates.');

    $this->actingAs($this->admin)->deleteJson(route('results.saved-remarks.destroy', $theirs))->assertNotFound();
    $this->actingAs($this->admin)->deleteJson(route('results.saved-remarks.destroy', $mine))->assertOk()->assertJsonPath('saved_remarks', []);

    expect(TeacherRemark::find($theirs->id))->not->toBeNull()
        ->and(TeacherRemark::find($mine->id))->toBeNull();
});

test('an admin\'s list and a teacher\'s list never mix', function () {
    $teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher]);
    TeacherRemark::keep($teacher, 'From the teacher.');
    TeacherRemark::keep($this->admin, 'From the admin.');

    expect(TeacherRemark::listFor($this->admin)->pluck('body')->all())->toBe(['From the admin.'])
        ->and(TeacherRemark::listFor($teacher)->pluck('body')->all())->toBe(['From the teacher.']);
});

test('the admin rates a pupil, one tap at a time, and the card shows it', function () {
    $this->actingAs($this->admin)->putJson(route('results.ratings', [$this->examination, $this->student]), ['ratings' => ['honesty' => 5]])
        ->assertOk()->assertJson(['rated' => 1]);
    $this->actingAs($this->admin)->putJson(route('results.ratings', [$this->examination, $this->student]), ['ratings' => ['handwriting' => 3, 'dancing' => 5]])
        ->assertOk()->assertJson(['rated' => 2]);
    $this->actingAs($this->admin)->putJson(route('results.ratings', [$this->examination, $this->student]), ['ratings' => ['honesty' => 9]])
        ->assertUnprocessable();

    expect(adminRatedReport($this)->ratings)->toBe(['honesty' => 5, 'handwriting' => 3]);

    $html = $this->actingAs($this->admin)->getJson(route('results.show', [$this->examination, $this->student]))->json('report_card_html');

    expect($html)->toContain('Affective Domain')->and(substr_count($html, '✓'))->toBe(2);
});

test('an admin cannot rate or comment on another school\'s pupils', function () {
    $other = activateSchool(School::factory()->create());
    $stranger = User::factory()->create(['school_id' => $other->id, 'role' => UserRole::SchoolAdmin]);

    $rating = $this->actingAs($stranger)->putJson(route('results.ratings', [$this->examination, $this->student]), ['ratings' => ['honesty' => 5]])->status();
    $comment = $this->actingAs($stranger)->putJson(route('results.remarks', [$this->examination, $this->student]), ['teacher_remark' => 'Hello'])->status();

    expect($rating)->toBeIn([403, 404])
        ->and($comment)->toBeIn([403, 404])
        ->and(adminRatedReport($this)->ratings)->toBeNull()
        ->and(adminRatedReport($this)->teacher_remark)->toBeNull();
});

test('ratings saved by the admin keep the rest the class teacher rated', function () {
    ExaminationReport::firstOrCreateFor($this->examination, $this->student)->update(['ratings' => array_fill_keys(StudentRatings::keys(), 4)]);

    $this->actingAs($this->admin)->putJson(route('results.ratings', [$this->examination, $this->student]), ['ratings' => ['honesty' => 2]])->assertOk();

    expect(adminRatedReport($this)->ratings)->toHaveCount(16)->and(adminRatedReport($this)->ratings['honesty'])->toBe(2);
});

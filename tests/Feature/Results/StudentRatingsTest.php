<?php

use App\Enums\PlanKey;
use App\Enums\StaffRole;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Examination;
use App\Models\ExaminationReport;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\Plan;
use App\Models\RepositoryResult;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\ResultRepository;
use App\Support\StudentRatings;

/**
 * Affective Domain and Psychomotor Skill: the class teacher rates each pupil
 * 5 to 1 per item, and the ratings print on the card, which stays one page.
 */
function ratingsSetup($test, string $className = 'JSS 1'): void
{
    $test->school = School::factory()->create();
    $plan = Plan::where('key', PlanKey::Standard)->first() ?? Plan::factory()->create(['key' => PlanKey::Standard]);
    Subscription::factory()->create(['school_id' => $test->school->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Active]);
    $test->teacher = Staff::factory()->create(['school_id' => $test->school->id, 'role' => StaffRole::Teacher]);
    TeacherAssignment::factory()->create(['school_id' => $test->school->id, 'staff_id' => $test->teacher->id, 'class_name' => $className]);
    $test->examination = Examination::factory()->create(['school_id' => $test->school->id, 'class_name' => $className]);
    $test->student = Student::factory()->create(['school_id' => $test->school->id, 'class_name' => $className, 'is_active' => true, 'first_name' => 'Amaka']);
    $subject = ExaminationSubject::factory()->create(['examination_id' => $test->examination->id, 'name' => 'Mathematics', 'max_score' => 100]);
    ExaminationScore::factory()->create(['examination_subject_id' => $subject->id, 'student_id' => $test->student->id, 'test_score' => 35, 'exam_score' => 50, 'score' => 85]);
}

function rate($test, array $ratings, ?Student $student = null, ?Staff $as = null)
{
    return $test->actingAs($as ?? $test->teacher, 'staff')
        ->putJson(route('staff.results.ratings', [$test->school, $test->examination, $student ?? $test->student]), ['ratings' => $ratings]);
}

function savedRatings($test): ?array
{
    return ExaminationReport::where('examination_id', $test->examination->id)->where('student_id', $test->student->id)->value('ratings')
        ? ExaminationReport::where('examination_id', $test->examination->id)->where('student_id', $test->student->id)->first()->ratings
        : null;
}

beforeEach(fn () => ratingsSetup($this));

test('the list holds the ten affective and six psychomotor items on the paper card', function () {
    expect(StudentRatings::AFFECTIVE)->toHaveCount(10)
        ->and(StudentRatings::PSYCHOMOTOR)->toHaveCount(6)
        ->and(StudentRatings::AFFECTIVE)->toContain('Attentiveness', 'Honesty', 'Neatness', 'Politeness', 'Punctuality / Assembly', 'Self Control / Calmness', 'Obedience', 'Reliability', 'Sense of Responsibility', 'Relationship with Others')
        ->and(StudentRatings::PSYCHOMOTOR)->toContain('Handling of Tools', 'Drawing / Painting', 'Handwriting', 'Public Speaking', 'Speech Fluency', 'Sports & Games');
});

test('the class teacher rates a pupil one item at a time, and each tap keeps the others', function () {
    rate($this, ['honesty' => 5])->assertOk()->assertJson(['rated' => 1]);
    rate($this, ['handwriting' => 3])->assertOk()->assertJson(['rated' => 2]);
    rate($this, ['honesty' => 4])->assertOk();

    expect(savedRatings($this))->toBe(['honesty' => 4, 'handwriting' => 3]);
});

test('a rating can be cleared, and clearing the last leaves no ratings at all', function () {
    rate($this, ['honesty' => 5, 'neatness' => 4]);
    rate($this, ['honesty' => null])->assertOk()->assertJson(['rated' => 1]);
    rate($this, ['neatness' => null])->assertOk()->assertJson(['rated' => 0]);

    expect(savedRatings($this))->toBeNull();
});

test('a rating outside 1 to 5 is refused, and an unknown item is ignored', function () {
    rate($this, ['honesty' => 6])->assertUnprocessable();
    rate($this, ['honesty' => 0])->assertUnprocessable();
    rate($this, ['honesty' => 'great'])->assertUnprocessable();
    rate($this, ['dancing' => 5, 'honesty' => 2])->assertOk();

    expect(savedRatings($this))->toBe(['honesty' => 2]);
});

test('a teacher cannot rate a pupil outside their class', function () {
    $other = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher]);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $other->id, 'class_name' => 'JSS 2']);

    rate($this, ['honesty' => 5], as: $other)->assertForbidden();

    expect(savedRatings($this))->toBeNull();
});

test('a teacher of another school cannot rate this school\'s pupils', function () {
    $elsewhere = School::factory()->create();
    $stranger = Staff::factory()->create(['school_id' => $elsewhere->id, 'role' => StaffRole::Teacher]);
    TeacherAssignment::factory()->create(['school_id' => $elsewhere->id, 'staff_id' => $stranger->id, 'class_name' => 'JSS 1']);

    $status = rate($this, ['honesty' => 5], as: $stranger)->status();

    expect($status)->toBeIn([302, 403, 404])
        ->and(savedRatings($this))->toBeNull();
});

test('every pupil on the Report Cards page has the rating box, with what is already rated', function () {
    rate($this, ['honesty' => 5, 'sports_games' => 4]);

    $this->actingAs($this->teacher, 'staff')->get(route('staff.results.index', [
        $this->school, 'class' => 'JSS 1', 'session' => $this->examination->session, 'term' => $this->examination->term->value,
    ]))
        ->assertOk()
        ->assertSee('Rate behaviour &amp; skills', false)
        ->assertSee('studentRatingsBox(', false)
        ->assertSee(str_replace('/', '\\/', route('staff.results.ratings', [$this->school, $this->examination, $this->student])), false)
        ->assertSee('Psychomotor Skill');
});

test('a card with ratings shows both tables, ticked, with the key', function () {
    rate($this, ['honesty' => 5, 'handwriting' => 2]);

    $html = $this->actingAs($this->teacher, 'staff')
        ->getJson(route('staff.results.show', [$this->school, $this->examination, $this->student]))
        ->assertOk()
        ->json('report_card_html');

    expect($html)->toContain('Affective Domain')
        ->toContain('Psychomotor Skill')
        ->toContain('Relationship with Others')
        ->toContain('Sports &amp; Games')
        ->toContain('Very Good')
        ->and(substr_count($html, '✓'))->toBe(2);
});

test('a card with no ratings is exactly as before: no ratings tables', function () {
    $html = $this->actingAs($this->teacher, 'staff')
        ->getJson(route('staff.results.show', [$this->school, $this->examination, $this->student]))
        ->json('report_card_html');

    expect($html)->not->toContain('Affective Domain')
        ->not->toContain('Psychomotor Skill');
});

test('a published card keeps its ratings, and rating after publishing asks for a push again', function () {
    rate($this, ['honesty' => 5]);
    $admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);

    $this->actingAs($admin)->post(route('results.push', [$this->examination, $this->student]))->assertSessionHasNoErrors()->assertSessionMissing('error');
    $stored = RepositoryResult::query()->where('student_id', $this->student->id)->firstOrFail();

    expect($this->actingAs($admin)->getJson(route('result-repository.show', $stored))->json('report_card_html'))
        ->toContain('Affective Domain');

    expect(app(ResultRepository::class)->stateFor($this->examination)['staleStudentIds'])->not->toContain($this->student->id);

    rate($this, ['neatness' => 3])->assertOk()->assertJson(['needs_repush' => true]);
});

test('a card published before ratings existed is not reported as needing a push', function () {
    $admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
    $this->actingAs($admin)->post(route('results.push', [$this->examination, $this->student]));

    // A report row with no ratings, as every report has after the migration.
    ExaminationReport::firstOrCreateFor($this->examination, $this->student)->update(['ratings' => null]);

    expect(app(ResultRepository::class)->stateFor($this->examination)['staleStudentIds'])->not->toContain($this->student->id);
});

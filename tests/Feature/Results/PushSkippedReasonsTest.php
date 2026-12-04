<?php

use App\Enums\ExamTerm;
use App\Enums\PlanKey;
use App\Enums\StaffRole;
use App\Enums\TeacherAssignmentType;
use App\Enums\UserRole;
use App\Models\Examination;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\RepositoryResult;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\TeacherAssignment;
use App\Models\User;

/**
 * Pushing without every subject recorded, and a class push that does leave
 * results out saying why: a teacher told only "28 were not ready" has nothing
 * to act on. Pupils with the same reason share a line.
 */
beforeEach(function () {
    $this->school = activateSchool(School::factory()->create(), PlanKey::Basic);
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
    $this->examination = Examination::factory()->create([
        'school_id' => $this->school->id, 'class_name' => 'Reception', 'session' => '2026/2027', 'term' => ExamTerm::First,
    ]);

    $this->pupils = collect(['Ada Obi', 'Bola Ade', 'Chidi Eze'])->map(function ($name) {
        [$first, $last] = explode(' ', $name);

        return Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Reception', 'first_name' => $first, 'last_name' => $last, 'is_active' => true]);
    });

    // Everybody has Number Work; nobody has Art/Craft yet.
    $numberWork = ExaminationSubject::factory()->create(['examination_id' => $this->examination->id, 'name' => 'Number Work', 'max_score' => 100]);
    ExaminationSubject::factory()->create(['examination_id' => $this->examination->id, 'name' => 'Art/Craft', 'max_score' => 100]);

    foreach ($this->pupils as $pupil) {
        ExaminationScore::factory()->create(['examination_subject_id' => $numberWork->id, 'student_id' => $pupil->id, 'test_score' => 30, 'exam_score' => 50, 'score' => 80]);
    }
});

test('a class is pushed without every subject recorded', function () {
    // Nobody has Art/Craft yet: everyone is pushed with Number Work.
    $this->actingAs($this->admin)
        ->from(route('results.index'))
        ->post(route('results.push-class', $this->examination))
        ->assertSessionMissing('push_skipped');

    $this->actingAs($this->admin)->get(route('results.index'))->assertSee('3 result(s) pushed to the Result Repository.');

    expect(RepositoryResult::count())->toBe(3);
});

test('a Class Teacher can push their class without every subject recorded too', function () {
    $teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher, 'is_active' => true]);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $teacher->id, 'class_name' => 'Reception', 'type' => TeacherAssignmentType::ClassTeacher]);

    $this->actingAs($teacher, 'staff')
        ->post(route('staff.results.push-class', [$this->school, $this->examination]))
        ->assertRedirect();

    expect(RepositoryResult::count())->toBe(3);
});

test('the pupils left out are named with why, sharing a line when the reason is the same', function () {
    // Two pupils with no marks at all, one with half a mark.
    foreach (['Dayo Ola', 'Emeka Nwosu'] as $name) {
        [$first, $last] = explode(' ', $name);
        Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Reception', 'first_name' => $first, 'last_name' => $last, 'is_active' => true]);
    }

    $half = $this->pupils->last();
    ExaminationScore::query()->where('student_id', $half->id)->update(['exam_score' => null]);

    $this->actingAs($this->admin)
        ->from(route('results.index'))
        ->post(route('results.push-class', $this->examination))
        ->assertSessionHas('push_skipped', fn ($push) => ! $push['none_pushed'] && count($push['reasons']) === 3);

    $this->actingAs($this->admin)->get(route('results.index'))
        ->assertSee('2 result(s) pushed. 3 were not ready and were left out.')
        ->assertSee('2 pupils:')
        ->assertSee('No marks have been recorded for this pupil yet.')
        ->assertSee('Dayo Ola, Emeka Nwosu')
        ->assertSee('Chidi Eze:')
        ->assertSee('Both the test and examination marks are needed for Number Work.');

    expect(RepositoryResult::count())->toBe(2);
});

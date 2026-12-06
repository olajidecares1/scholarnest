<?php

use App\Enums\ClassStream;
use App\Enums\UserRole;
use App\Models\AcademicLevel;
use App\Models\Examination;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\ClassArms;
use App\Services\DefaultClassSubjects;

/**
 * Class arms: JSS 1A, 1B, 1C, 1D. Each arm is a class of its own; the class
 * split into them becomes arm A and keeps everything it had.
 */
beforeEach(function () {
    $this->school = activateSchool(School::factory()->create());
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
    $this->level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'Junior Secondary School']);
    $this->jss1 = SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $this->level->id, 'name' => 'JSS 1']);
    DefaultClassSubjects::ensureForClass($this->jss1);
});

test('arm names follow how schools write them', function (string $base, string $arm, string $name) {
    expect(ClassArms::nameFor($base, $arm))->toBe($name);
})->with([
    ['JSS 1', 'A', 'JSS 1A'],
    ['Primary 4', 'b', 'Primary 4B'],
    ['Creche', 'A', 'Creche A'],
    ['Reception', 'C', 'Reception C'],
    ['SS 1 Science', 'A', 'SS 1 Science A'],
    ['JSS 1', 'Gold', 'JSS 1 Gold'],
]);

test('splitting a class gives arms A to D, and arm A keeps its students, teacher, subjects and scores', function () {
    $student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1']);
    $teacher = Staff::factory()->create(['school_id' => $this->school->id]);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $teacher->id, 'class_name' => 'JSS 1']);
    $exam = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1']);
    $subjects = SubjectOffering::where('school_id', $this->school->id)->where('class_name', 'JSS 1')->count();

    $this->actingAs($this->admin)
        ->post(route('academics.classes.arms', $this->jss1), ['names' => ['A', 'B', 'C', 'D']])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($this->school->schoolClasses()->orderBy('id')->pluck('name')->all())->toBe(['JSS 1A', 'JSS 1B', 'JSS 1C', 'JSS 1D'])
        ->and($this->jss1->refresh()->arm_of)->toBe('JSS 1')
        ->and($this->jss1->arm)->toBe('A')
        ->and($student->refresh()->class_name)->toBe('JSS 1A')
        ->and(TeacherAssignment::where('staff_id', $teacher->id)->value('class_name'))->toBe('JSS 1A')
        ->and($exam->refresh()->class_name)->toBe('JSS 1A');

    // Every arm offers the same subjects.
    foreach (['JSS 1A', 'JSS 1B', 'JSS 1C', 'JSS 1D'] as $arm) {
        expect(SubjectOffering::where('school_id', $this->school->id)->where('class_name', $arm)->count())->toBe($subjects);
    }
});

test('every class in a level, Science, Commercial and Art included, can be split at once', function () {
    $sss = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'Senior Secondary School']);
    foreach ([['SS 1 Science', ClassStream::Science], ['SS 1 Commercial', ClassStream::Commercial], ['SS 1 Art', ClassStream::Art]] as [$name, $stream]) {
        SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $sss->id, 'name' => $name, 'stream' => $stream]);
    }

    $this->actingAs($this->admin)
        ->post(route('academics.classes.arms', $sss->classes()->first()), ['names' => ['A', 'B'], 'whole_level' => 1])
        ->assertRedirect();

    expect($sss->classes()->orderBy('name')->pluck('name')->all())
        ->toBe(['SS 1 Art A', 'SS 1 Art B', 'SS 1 Commercial A', 'SS 1 Commercial B', 'SS 1 Science A', 'SS 1 Science B'])
        ->and($sss->classes()->where('name', 'SS 1 Science B')->first()->stream)->toBe(ClassStream::Science);
});

test('nursery, creche and reception classes take arms too', function () {
    $early = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'Nursery']);
    $creche = SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $early->id, 'name' => 'Creche']);
    $nursery = SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $early->id, 'name' => 'Nursery 1']);

    $this->actingAs($this->admin)->post(route('academics.classes.arms', $creche), ['names' => ['A', 'B', 'C', 'D'], 'whole_level' => 1]);

    expect($early->classes()->orderBy('name')->pluck('name')->all())->toBe([
        'Creche A', 'Creche B', 'Creche C', 'Creche D', 'Nursery 1A', 'Nursery 1B', 'Nursery 1C', 'Nursery 1D',
    ]);
});

test('an arm can be renamed to the school\'s own name, and everything in it follows', function () {
    ClassArms::split($this->jss1, 4);
    $b = $this->school->schoolClasses()->where('name', 'JSS 1B')->first();
    $student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1B']);

    $this->actingAs($this->admin)
        ->put(route('academics.classes.update', $b), ['arm' => 'Gold'])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($b->refresh()->name)->toBe('JSS 1 Gold')
        ->and($b->arm)->toBe('Gold')
        ->and($b->arm_of)->toBe('JSS 1')
        ->and($student->refresh()->class_name)->toBe('JSS 1 Gold')
        ->and(SubjectOffering::where('class_name', 'JSS 1 Gold')->count())->toBeGreaterThan(0)
        // Still JSS 1 for its default subjects.
        ->and(DefaultClassSubjects::groupForClass($b))->toBe('jss_1');
});

test('two arms cannot share a name', function () {
    ClassArms::split($this->jss1, 3);
    $b = $this->school->schoolClasses()->where('name', 'JSS 1B')->first();

    $this->actingAs($this->admin)
        ->put(route('academics.classes.update', $b), ['arm' => 'c'])
        ->assertSessionHasErrors('arm');

    expect($b->refresh()->name)->toBe('JSS 1B');
});

test('another arm can be added, taking the next letter', function () {
    ClassArms::split($this->jss1, 3);

    $this->actingAs($this->admin)
        ->post(route('academics.classes.add-arm', $this->jss1->refresh()))
        ->assertRedirect();

    expect($this->school->schoolClasses()->where('arm_of', 'JSS 1')->pluck('name')->sort()->values()->all())
        ->toBe(['JSS 1A', 'JSS 1B', 'JSS 1C', 'JSS 1D']);
});

test('each arm gets its own class teacher', function () {
    ClassArms::split($this->jss1, 2);
    [$first, $second] = Staff::factory()->count(2)->create(['school_id' => $this->school->id]);

    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $first->id, 'class_name' => 'JSS 1A']);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $second->id, 'class_name' => 'JSS 1B']);

    expect($this->school->configuredClassNames())->toContain('JSS 1A', 'JSS 1B')
        ->and(TeacherAssignment::where('class_name', 'JSS 1B')->value('staff_id'))->toBe($second->id);
});

test('ticked students move to an arm together', function () {
    ClassArms::split($this->jss1, 2);
    $students = Student::factory()->count(3)->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1A']);

    $this->actingAs($this->admin)
        ->put(route('students.bulk-move'), [
            'students' => $students->take(2)->pluck('uuid')->all(),
            'class_name' => 'JSS 1B',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect(Student::whereIn('id', $students->pluck('id'))->orderBy('id')->pluck('class_name')->all())->toBe(['JSS 1B', 'JSS 1B', 'JSS 1A']);
});

test('students cannot be moved into a class the school does not have, or another school\'s students moved', function () {
    $mine = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1']);
    $theirs = Student::factory()->create(['class_name' => 'JSS 1']);

    $this->actingAs($this->admin)
        ->put(route('students.bulk-move'), ['students' => [$mine->uuid], 'class_name' => 'Hacked Class'])
        ->assertSessionHasErrors('class_name');

    $this->actingAs($this->admin)
        ->put(route('students.bulk-move'), ['students' => [$theirs->uuid], 'class_name' => 'JSS 1'])
        ->assertSessionHasErrors('students');

    expect($theirs->refresh()->class_name)->toBe('JSS 1');
});

test('a class with students in it cannot be deleted until they are moved', function () {
    ClassArms::split($this->jss1, 2);
    $b = $this->school->schoolClasses()->where('name', 'JSS 1B')->first();
    $student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1B']);

    $this->actingAs($this->admin)->delete(route('academics.classes.destroy', $b))->assertSessionHasErrors('class');
    expect($b->fresh())->not->toBeNull();

    $student->update(['class_name' => 'JSS 1A']);
    $this->actingAs($this->admin)->delete(route('academics.classes.destroy', $b))->assertSessionHasNoErrors();
    expect($b->fresh())->toBeNull();
});

test('renaming any class now takes its students, teachers and subjects with it', function () {
    $student = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1']);

    $this->actingAs($this->admin)->put(route('academics.classes.update', $this->jss1), ['name' => 'Year 7']);

    expect($student->refresh()->class_name)->toBe('Year 7')
        ->and(SubjectOffering::where('class_name', 'Year 7')->count())->toBeGreaterThan(0)
        ->and(SubjectOffering::where('class_name', 'JSS 1')->count())->toBe(0);
});

test('one school\'s arms never touch another school\'s classes of the same name', function () {
    $other = activateSchool(School::factory()->create());
    $theirStudent = Student::factory()->create(['school_id' => $other->id, 'class_name' => 'JSS 1']);

    ClassArms::split($this->jss1, 4);

    expect($theirStudent->refresh()->class_name)->toBe('JSS 1');
});

test('another school\'s class cannot be split', function () {
    $other = activateSchool(School::factory()->create());
    $theirs = SchoolClass::factory()->create(['school_id' => $other->id, 'name' => 'JSS 1']);

    $this->actingAs($this->admin)
        ->post(route('academics.classes.arms', $theirs), ['names' => ['A', 'B', 'C', 'D']])
        ->assertForbidden();

    expect($theirs->refresh()->name)->toBe('JSS 1');
});

test('the academics page shows arms together and offers to split a class', function () {
    ClassArms::split($this->jss1, 4);

    $this->actingAs($this->admin)->get(route('academics.index'))
        ->assertOk()
        ->assertSee('data-class-arms="JSS 1"', false)
        ->assertSee('JSS 1A')
        ->assertSee('JSS 1D')
        ->assertSee('4 arms')
        ->assertSee('Add Arm')
        ->assertSee('data-arms-modal', false);
});

test('a school names its arms its own way when splitting, and can keep those names for next time', function () {
    $this->actingAs($this->admin)
        ->post(route('academics.classes.arms', $this->jss1), ['names' => ['Gold', 'Diamond', 'Silver'], 'remember' => 1])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->school->schoolClasses()->orderBy('id')->pluck('name')->all())->toBe(['JSS 1 Gold', 'JSS 1 Diamond', 'JSS 1 Silver'])
        ->and($this->school->refresh()->default_arm_names)->toBe(['Gold', 'Diamond', 'Silver']);

    // The next class split, and the next arm added, use them.
    $jss2 = SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $this->level->id, 'name' => 'JSS 2']);
    ClassArms::split($jss2, 2);
    expect($this->school->schoolClasses()->where('arm_of', 'JSS 2')->orderBy('id')->pluck('name')->all())->toBe(['JSS 2 Gold', 'JSS 2 Diamond']);

    $this->actingAs($this->admin)->post(route('academics.classes.add-arm', $jss2->refresh()));
    expect($this->school->schoolClasses()->where('arm_of', 'JSS 2')->pluck('name')->all())->toContain('JSS 2 Silver');
});

test('the school\'s usual arm names can be set on their own, and cleared back to A, B, C, D', function () {
    $this->actingAs($this->admin)
        ->put(route('academics.classes.arm-names'), ['arm_names' => 'Ruby,  Pearl , Emerald'])
        ->assertSessionHasNoErrors();

    expect($this->school->refresh()->default_arm_names)->toBe(['Ruby', 'Pearl', 'Emerald'])
        ->and(ClassArms::labelsFor($this->school, 5))->toBe(['Ruby', 'Pearl', 'Emerald', 'A', 'B']);

    $this->actingAs($this->admin)->get(route('academics.index'))->assertOk()->assertSee('Ruby, Pearl, Emerald');

    $this->actingAs($this->admin)->put(route('academics.classes.arm-names'), ['arm_names' => '']);
    expect($this->school->refresh()->default_arm_names)->toBeNull()
        ->and(ClassArms::labelsFor($this->school, 4))->toBe(['A', 'B', 'C', 'D']);
});

test('arm names must be real names and different from each other', function (array $names) {
    $this->actingAs($this->admin)
        ->post(route('academics.classes.arms', $this->jss1), ['names' => $names])
        ->assertSessionHasErrors();

    expect($this->jss1->refresh()->name)->toBe('JSS 1');
})->with([
    'repeated' => [['Gold', 'gold']],
    'blank' => [['A', '']],
    'just one' => [['A']],
    'markup' => [['A', '<b>B</b>']],
]);

<?php

/*
| CBT subjects (4 December 2026): a school that runs CBT in every subject
| switches them on under Class Subjects, and every JSS and SS class takes a
| CBT subject straight after each of its subjects. Off by default; off again
| takes them away, except where a mark has been entered.
*/

use App\Enums\ExamTerm;
use App\Enums\UserRole;
use App\Models\Examination;
use App\Models\ExaminationScore;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\DefaultAcademicStructure;
use App\Services\DefaultClassSubjects;

beforeEach(function () {
    $this->school = School::factory()->create(['current_session' => '2026/2027']);
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
    activateSchool($this->school);
    DefaultAcademicStructure::seedFor($this->school);
});

function cbtSwitch($test, bool $on)
{
    return $test->actingAs($test->admin)
        ->from(route('class-subjects.index'))
        ->put(route('class-subjects.cbt'), ['enabled' => $on ? '1' : '0']);
}

/** @return list<string> a list with "X CBT" after each X */
function withCbtAfterEach(array $subjects): array
{
    return collect($subjects)->flatMap(fn ($name) => [$name, "{$name} CBT"])->all();
}

test('no school has CBT subjects until it switches them on', function () {
    expect($this->school->cbt_subjects)->toBeFalse()
        ->and($this->school->offeredSubjectsFor('JSS 1')->all())->not->toContain('Mathematics CBT');

    $this->actingAs($this->admin)->get(route('class-subjects.index', ['class' => 'JSS 1']))
        ->assertOk()
        ->assertSee('CBT subjects')
        ->assertSee('Turn on CBT subjects')
        ->assertDontSee('English Language CBT');
});

test('switched on, every JSS and SS class has a CBT subject straight after each of its subjects', function () {
    $jss1 = DefaultClassSubjects::namesForGroup('jss_1');
    $science = DefaultClassSubjects::namesForGroup('sss_science');

    cbtSwitch($this, true)->assertRedirect()->assertSessionHas('status');

    $this->school->refresh();
    expect($this->school->cbt_subjects)->toBeTrue()
        ->and($this->school->offeredSubjectsFor('JSS 1')->all())->toBe(withCbtAfterEach($jss1))
        ->and($this->school->offeredSubjectsFor('SS 1 Science')->all())->toBe(withCbtAfterEach($science))
        ->and($this->school->offeredSubjectsFor('SS 1 Science')->all())->toContain('Physics CBT', 'Chemistry CBT')
        ->and($this->school->offeredSubjectsFor('JSS 2')->all())->toContain('PHE CBT')
        // Primary and nursery classes are left as they are.
        ->and($this->school->offeredSubjectsFor('Primary 6')->all())->not->toContain('Mathematics CBT')
        ->and($this->school->offeredSubjectsFor('Nursery 1')->filter(fn ($name) => str_ends_with($name, ' CBT')))->toBeEmpty();

    // Locked defaults, like the rest of the class's list.
    $this->actingAs($this->admin)->get(route('class-subjects.index', ['class' => 'JSS 1']))
        ->assertSee('Mathematics CBT')
        ->assertSee('Turn off');
});

test('the CBT subjects reach this session\'s score sheets, each after its subject', function () {
    $examination = Examination::factory()->create([
        'school_id' => $this->school->id, 'class_name' => 'JSS 1', 'session' => '2026/2027', 'term' => ExamTerm::First,
    ]);

    cbtSwitch($this, true);

    $names = DefaultClassSubjects::orderForClass($examination->subjects()->pluck('name'), $this->school->id, 'JSS 1')->all();
    expect($names)->toBe(withCbtAfterEach(DefaultClassSubjects::namesForGroup('jss_1')));
});

test('switched off, they come off again, except where a mark was entered', function () {
    $examination = Examination::factory()->create([
        'school_id' => $this->school->id, 'class_name' => 'JSS 1', 'session' => '2026/2027', 'term' => ExamTerm::First,
    ]);

    cbtSwitch($this, true);

    $marked = $examination->subjects()->where('name', 'Mathematics CBT')->sole();
    ExaminationScore::factory()->create([
        'examination_subject_id' => $marked->id,
        'student_id' => Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1'])->id,
        'test_score' => 20, 'exam_score' => 50, 'score' => 70,
    ]);

    cbtSwitch($this, false)->assertSessionHas('status');

    expect($this->school->fresh()->cbt_subjects)->toBeFalse()
        ->and($this->school->offeredSubjectsFor('JSS 1')->all())->toBe(DefaultClassSubjects::namesForGroup('jss_1'))
        // The marked one stays on its examination; the rest are gone.
        ->and($examination->subjects()->pluck('name')->filter(fn ($name) => str_ends_with($name, ' CBT'))->values()->all())->toBe(['Mathematics CBT']);
});

test('a CBT subject a school added itself becomes the default one, not a second copy', function () {
    // Typed as "Maths CBT", it is filed as the platform's Mathematics CBT.
    $this->actingAs($this->admin)->post(route('class-subjects.store'), ['class_name' => 'JSS 1', 'custom_subject' => 'Maths CBT']);
    expect($this->school->offeredSubjectsFor('JSS 1')->all())->toContain('Mathematics CBT');

    cbtSwitch($this, true);

    $subjects = $this->school->offeredSubjectsFor('JSS 1');
    expect($subjects->filter(fn ($name) => str_starts_with($name, 'Math') && str_ends_with($name, 'CBT'))->count())->toBe(1)
        ->and($subjects->search('Mathematics CBT'))->toBe($subjects->search('Mathematics') + 1);

    // Switched off again, the school's own choice is kept: it was theirs first.
    cbtSwitch($this, false);
    expect($this->school->offeredSubjectsFor('JSS 1')->all())->toContain('Mathematics CBT');
});

test('one school switching CBT subjects on does not touch another', function () {
    $other = School::factory()->create();
    activateSchool($other);
    DefaultAcademicStructure::seedFor($other);

    cbtSwitch($this, true);

    expect($other->offeredSubjectsFor('JSS 1')->all())->not->toContain('Mathematics CBT');

    // Nor does its Class Subjects page list them to pick.
    $otherAdmin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $other->id]);
    $page = $this->actingAs($otherAdmin)->get(route('class-subjects.index', ['class' => 'Primary 6']))->assertOk()->getContent();
    expect($page)->not->toMatch('/value="\d+"[^>]*>\s*(<[^>]+>\s*)*Mathematics CBT/');
});

test('only a School Admin can switch CBT subjects, and only a yes or no is accepted', function () {
    $this->put(route('class-subjects.cbt'), ['enabled' => '1'])->assertRedirect();

    $this->actingAs($this->admin)->from(route('class-subjects.index'))
        ->put(route('class-subjects.cbt'), ['enabled' => 'maybe'])
        ->assertSessionHasErrors('enabled');

    expect($this->school->fresh()->cbt_subjects)->toBeFalse();
});

test('on the Class Subjects page the CBT subjects have a box of their own, under the class\'s subjects', function () {
    cbtSwitch($this, true);

    $html = $this->actingAs($this->admin)->get(route('class-subjects.index', ['class' => 'JSS 1']))->assertOk()->getContent();

    $subjectsBox = substr($html, strpos($html, 'data-default-subjects'), strpos($html, 'data-cbt-defaults') - strpos($html, 'data-default-subjects'));
    $cbtBox = substr($html, strpos($html, 'data-cbt-defaults'), 6000);

    expect(strpos($html, 'data-default-subjects'))->toBeLessThan(strpos($html, 'data-cbt-defaults'))
        ->and($subjectsBox)->toContain('Mathematics')->not->toContain('Mathematics CBT')
        ->and($subjectsBox)->toContain('These '.count(DefaultClassSubjects::namesForGroup('jss_1')).' subjects')
        ->and($cbtBox)->toContain('Mathematics CBT', 'English Language CBT')
        ->and($cbtBox)->toContain('CBT subjects for JSS 1');
});

test('with CBT subjects off there is no CBT box', function () {
    $this->actingAs($this->admin)->get(route('class-subjects.index', ['class' => 'JSS 1']))
        ->assertOk()
        ->assertSee('data-default-subjects', false)
        ->assertDontSee('data-cbt-defaults', false);
});

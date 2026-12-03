<?php

/*
| Default subjects for every class, Reception to SS 3 (config/subjects.php):
| set up without the School Admin doing anything, locked, and in
| result-sheet order.
*/

use App\Enums\ClassStream;
use App\Enums\UserRole;
use App\Models\AcademicLevel;
use App\Models\Examination;
use App\Models\ExaminationScore;
use App\Models\ExaminationSubject;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\DefaultAcademicStructure;
use App\Services\DefaultClassSubjects;

beforeEach(function () {
    $this->school = School::factory()->create();
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
    activateSchool($this->school);
});

const RECEPTION_SUBJECTS = [
    'Numeracy', 'Literacy', 'Pre-Science', 'Protective Measures', 'Safety Measures',
    'Health Habits', 'Social Habits', 'Bible Story / CRS', 'Moral Instruction', 'Handwriting',
    'Art/Craft', 'Affective/Psychological Development',
];

const NURSERY_1_SUBJECTS = [
    'Number Work', 'Letter Work', 'Moral Instruction', 'Science', 'Food and Nutrition',
    'Social Habits', 'Health Habits', 'CRS', 'Writing', 'Creative Arts',
];

const NURSERY_2_SUBJECTS = [
    'Number Work', 'Letter Work', 'Basic Science', 'Basic Technology', 'Social Habits', 'Health Habits', 'CRS',
    'Food and Nutrition', 'Quantitative Reasoning', 'Verbal Reasoning', 'Civic Education',
    'Agricultural Science', 'Writing',
];

const PRIMARY_SUBJECTS = [
    'Mathematics', 'English', 'History', 'CCA', 'French', 'Quantitative Reasoning',
    'Verbal Reasoning', 'Social Studies', 'CRS', 'Civic Education', 'Basic Science', 'Basic Technology',
    'Phonics', 'Yoruba / Igbo', 'Handwriting', 'Computer', 'Music',
];

// Primary 1, 2 and 3 (3 December 2026): with PHE, and Yoruba, Igbo and
// Hausa separately in place of the combined Yoruba / Igbo.
const PRIMARY_1_3_SUBJECTS = [
    'Mathematics', 'English', 'History', 'CCA', 'French', 'Quantitative Reasoning',
    'Verbal Reasoning', 'Social Studies', 'CRS', 'Civic Education', 'Basic Science', 'Basic Technology',
    'PHE', 'Phonics', 'Yoruba', 'Igbo', 'Hausa', 'Handwriting', 'Computer', 'Music',
];

const JSS_1_SUBJECTS = [
    'English Language', 'Mathematics', 'Intermediate Science', 'Social and Citizenship Studies',
    'Nigerian History', 'Business Studies', 'CRS', 'PHE', 'Diction', 'French', 'Music',
    'Fashion Design', 'Digital Technology', 'Yoruba',
];

// JSS 2 & 3 (23 November 2026): each combined subject, then the separate
// subjects it is made of.
const JSS_2_3_SUBJECTS = [
    'English Language', 'Mathematics',
    'BST 1 (PHE & ICT)', 'PHE', 'ICT',
    'BST 2 (Basic Science & Technology)', 'Basic Science', 'Basic Technology',
    'Business Studies',
    'RNV (Social Studies, CRS & Civic Education)', 'Social Studies', 'CRS', 'Civic Education',
    'Music', 'French', 'Yoruba',
    'PVS (Agric & Home Economics)', 'Agricultural Science', 'Home Economics',
    'Phonics',
];

const SSS_GENERAL_SUBJECTS = [
    'English Language', 'Mathematics', 'Biology', 'Civic Education', 'Economics',
    'Digital Technology', 'Diction', 'Agricultural Science', 'Geography', 'Food and Nutrition',
];

test('every list comes from config/subjects.php, in result-sheet order', function () {
    expect(DefaultClassSubjects::namesForGroup('reception'))->toBe(RECEPTION_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('nursery_1'))->toBe(NURSERY_1_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('nursery_2'))->toBe(NURSERY_2_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('primary_1_3'))->toBe(PRIMARY_1_3_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('primary'))->toBe(PRIMARY_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('jss_1'))->toBe(JSS_1_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('jss_2_3'))->toBe(JSS_2_3_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('sss'))->toBe(SSS_GENERAL_SUBJECTS)
        ->and(DefaultClassSubjects::namesForGroup('sss_science'))->toBe([...SSS_GENERAL_SUBJECTS, 'Physics', 'Chemistry', 'Further Mathematics', 'Livestock Farming', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa'])
        ->and(DefaultClassSubjects::namesForGroup('sss_art'))->toBe([...SSS_GENERAL_SUBJECTS, 'CRS', 'Government', 'Literature in English', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa'])
        ->and(DefaultClassSubjects::namesForGroup('sss_commercial'))->toBe([...SSS_GENERAL_SUBJECTS, 'Financial Accounting', 'Commerce', 'Marketing', 'Yoruba', 'Igbo', 'Hausa']);
});

test('a newly set up school has the default subjects for every class, with nothing for the admin to do', function () {
    DefaultAcademicStructure::seedFor($this->school);

    $expected = [
        'Creche' => RECEPTION_SUBJECTS,
        'KG 1' => RECEPTION_SUBJECTS,
        'KG 2' => RECEPTION_SUBJECTS,
        'Nursery 1' => NURSERY_1_SUBJECTS,
        'Nursery 2' => NURSERY_2_SUBJECTS,
        'Nursery 3' => NURSERY_2_SUBJECTS,
        'Primary 1' => PRIMARY_1_3_SUBJECTS,
        'Primary 3' => PRIMARY_1_3_SUBJECTS,
        'Primary 6' => PRIMARY_SUBJECTS,
        'JSS 1' => JSS_1_SUBJECTS,
        'JSS 2' => JSS_2_3_SUBJECTS,
        'JSS 3' => JSS_2_3_SUBJECTS,
        'SS 1 Science' => [...SSS_GENERAL_SUBJECTS, 'Physics', 'Chemistry', 'Further Mathematics', 'Livestock Farming', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa'],
        'SS 2 Art' => [...SSS_GENERAL_SUBJECTS, 'CRS', 'Government', 'Literature in English', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa'],
        'SS 3 Commercial' => [...SSS_GENERAL_SUBJECTS, 'Financial Accounting', 'Commerce', 'Marketing', 'Yoruba', 'Igbo', 'Hausa'],
    ];

    foreach ($expected as $class => $subjects) {
        expect($this->school->offeredSubjectsFor($class)->all())->toBe($subjects, $class);
    }

    // Every one of them is a locked default.
    expect(SubjectOffering::where('school_id', $this->school->id)->where('is_default', false)->exists())->toBeFalse();
});

test('a school that registers gets the default subjects for every class', function () {
    $this->post(route('register'), [
        'school_name' => 'Brightfield College',
        'email' => 'admin@brightfield.example',
        'phone' => '+234 801 234 5678',
        'address' => '12 Allen Avenue, Ikeja, Lagos',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'terms' => '1',
    ])->assertRedirect();

    $school = School::where('name', 'Brightfield College')->firstOrFail();

    expect($school->offeredSubjectsFor('Nursery 1')->all())->toBe(NURSERY_1_SUBJECTS)
        ->and($school->offeredSubjectsFor('Primary 3')->all())->toBe(PRIMARY_1_3_SUBJECTS)
        ->and($school->offeredSubjectsFor('Primary 6')->all())->toBe(PRIMARY_SUBJECTS)
        ->and($school->offeredSubjectsFor('JSS 1')->all())->toBe(JSS_1_SUBJECTS);
});

test('a class added later starts with its default subjects', function (string $level, string $class, array $subjects) {
    $academicLevel = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => $level]);

    $this->actingAs($this->admin)
        ->post(route('academics.classes.store', $academicLevel), ['name' => $class])
        ->assertRedirect();

    expect($this->school->offeredSubjectsFor($class)->all())->toBe($subjects);
})->with([
    ['Nursery', 'Nursery 2 Gold', NURSERY_2_SUBJECTS],
    ['Primary', 'Primary 3B', PRIMARY_1_3_SUBJECTS],
    ['Primary', 'Primary 6B', PRIMARY_SUBJECTS],
    ['Primary', 'Primary 4B', ['Mathematics', 'English', 'BST', 'RNV', 'CCA', 'History', 'Phonics', 'Music', 'French', 'Computer', 'Yoruba', 'Igbo', 'Quantitative Reasoning', 'Verbal Reasoning', 'Handwriting']],
    ['JSS', 'JSS 1 Gold', JSS_1_SUBJECTS],
    ['Junior Secondary', 'Year 8', JSS_2_3_SUBJECTS],
    ['SSS', 'SS 2 Science', [...SSS_GENERAL_SUBJECTS, 'Physics', 'Chemistry', 'Further Mathematics', 'Livestock Farming', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa']],
]);

test('an SS class takes its department from its stream when its name does not say', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'SSS']);
    $class = SchoolClass::factory()->create([
        'school_id' => $this->school->id,
        'academic_level_id' => $level->id,
        'name' => 'SS 1 Gold',
        'stream' => ClassStream::Commercial,
    ]);

    DefaultClassSubjects::ensureForClass($class);

    expect($this->school->offeredSubjectsFor('SS 1 Gold')->all())->toBe([...SSS_GENERAL_SUBJECTS, 'Financial Accounting', 'Commerce', 'Marketing', 'Yoruba', 'Igbo', 'Hausa']);
});

test('a class the platform does not recognise gets no default subjects', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'Clubs']);

    $this->actingAs($this->admin)->post(route('academics.classes.store', $level), ['name' => 'Chess Club']);

    expect($this->school->offeredSubjectsFor('Chess Club')->isEmpty())->toBeTrue();
});

test('class names are recognised however they are written', function (string $name, ?string $level, ?string $expected) {
    expect(DefaultClassSubjects::groupFor($name, $level))->toBe($expected);
})->with([
    ['Reception', null, 'reception'], ['KG 2', null, 'reception'], ['Kindergarten', null, 'reception'],
    ['Creche', null, 'reception'], ['Pre-Nursery', null, 'reception'],
    ['Nursery 1', null, 'nursery_1'], ['Nursery 2', null, 'nursery_2'], ['Nursery 3', null, 'nursery_2'],
    ['Primary 1', null, 'primary_1_3'], ['Pry 2', null, 'primary_1_3'], ['Basic 3', null, 'primary_1_3'], ['Primary 3B', null, 'primary_1_3'],
    ['Pry 5', null, 'primary_4_5'], ['Basic 4', null, 'primary_4_5'], ['Primary 6', null, 'primary'], ['Primary', null, 'primary'],
    ['JSS 1', null, 'jss_1'], ['jss2', null, 'jss_2_3'], ['J.S.S. 3', null, 'jss_2_3'], ['JS 1', null, 'jss_1'],
    ['Basic 7', null, 'jss_1'], ['Basic 9', null, 'jss_2_3'], ['Year 7', 'JSS', 'jss_1'], ['Year 9', 'Junior Secondary', 'jss_2_3'],
    ['SS 1 Science', null, 'sss_science'], ['SSS 2 Art', null, 'sss_art'], ['S.S. 3 Commercial', null, 'sss_commercial'],
    ['SS 1', null, 'sss'], ['Year 10', 'Senior Secondary', 'sss'],
    ['Chess Club', null, null],
]);

test('an existing school keeps its own subjects, gets whichever defaults a class is missing, and loses old defaults no longer listed', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'JSS']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => 'JSS 2']);

    // The school's own subject, and an old JSS default the platform had put on the class.
    $robotics = Subject::factory()->create(['name' => 'Robotics']);
    $security = Subject::factory()->create(['name' => 'Security Education']);
    SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 2', 'subject_id' => $robotics->id]);
    SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 2', 'subject_id' => $security->id, 'is_default' => true]);

    expect(DefaultClassSubjects::ensureFor($this->school))->toBe(count(JSS_2_3_SUBJECTS));

    // The defaults in result-sheet order, then the school's own extra subject.
    expect($this->school->offeredSubjectsFor('JSS 2')->all())->toBe([...JSS_2_3_SUBJECTS, 'Robotics']);

    // Running it again adds nothing twice.
    expect(DefaultClassSubjects::ensureFor($this->school))->toBe(0);
});

test('the class subjects page lists the class\'s default subjects, numbered and locked', function (string $class, array $subjects, string $label) {
    DefaultAcademicStructure::seedFor($this->school);

    $response = $this->actingAs($this->admin)
        ->get(route('class-subjects.index', ['class' => $class]))
        ->assertOk()
        ->assertSee('Default subjects for '.$label, false)
        ->assertSee("can't be removed", false)
        ->assertSeeInOrder($subjects, false);

    // A locked default is shown once and is not a submittable checkbox, so
    // it cannot be unticked from the form.
    $html = $response->getContent();
    $ids = SubjectOffering::where('school_id', $this->school->id)->where('class_name', $class)->pluck('subject_id');
    foreach ($ids as $id) {
        expect(substr_count($html, 'name="subject_ids[]" value="'.$id.'"'))->toBe(0);
    }
})->with([
    ['Nursery 1', NURSERY_1_SUBJECTS, 'Nursery 1'],
    ['Primary 2', PRIMARY_1_3_SUBJECTS, 'Primary 1–3'],
    ['Primary 6', PRIMARY_SUBJECTS, 'Primary'],
    ['JSS 1', JSS_1_SUBJECTS, 'JSS 1'],
]);

test('the students list numbers each student down the page, continuing across pages', function () {
    foreach ([['Zainab', 'Bello'], ['Tunde', 'Adebayo'], ['Ada', 'Bello']] as [$first, $last]) {
        Student::factory()->create(['school_id' => $this->school->id, 'first_name' => $first, 'last_name' => $last]);
    }

    $this->actingAs($this->admin)
        ->get(route('students.index'))
        ->assertOk()
        ->assertSee('S/N')
        ->assertSeeInOrder(['>1<', 'Ada Bello', '>2<', 'Tunde Adebayo', '>3<', 'Zainab Bello'], false);
});

test('Reception, KG 1, KG 2 and Crèche take Art/Craft and Affective/Psychological Development by default, however the class is written', function (string $class) {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'KG/Creche']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => $class]);

    DefaultClassSubjects::ensureFor($this->school);

    expect($this->school->offeredSubjectsFor($class)->all())->toBe(RECEPTION_SUBJECTS)
        ->toContain('Art/Craft')
        ->toContain('Affective/Psychological Development');
})->with(['Reception', 'KG 1', 'KG 2', 'Crèche', 'CRÈCHE', 'Creche']);

test('a class already offering Arts and Crafts keeps its own, and is not given Art/Craft twice', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'KG/Creche']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => 'KG 1']);
    $own = Subject::factory()->create(['name' => 'Arts and Crafts']);
    SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'KG 1', 'subject_id' => $own->id]);

    DefaultClassSubjects::ensureFor($this->school);

    $subjects = $this->school->offeredSubjectsFor('KG 1');
    expect($subjects)->toContain('Arts and Crafts')->not->toContain('Art/Craft')
        ->and($subjects)->toContain('Affective/Psychological Development');
});

test('a KG class that had only the old ten subjects shows Art/Craft and Affective/Psychological Development as 11 and 12 when the page is opened', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'KG/Creche']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => 'KG 1']);

    // As on the live site before this update: the first ten only.
    foreach (array_slice(RECEPTION_SUBJECTS, 0, 10) as $name) {
        $subject = Subject::firstOrCreate(['name' => $name], ['category' => 'general']);
        SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'KG 1', 'subject_id' => $subject->id, 'is_default' => true]);
    }

    $this->actingAs($this->admin)->get(route('class-subjects.index', ['class' => 'KG 1']))
        ->assertOk()
        ->assertSeeInOrder(['Handwriting', 'Art/Craft', 'Affective/Psychological Development']);

    expect($this->school->offeredSubjectsFor('KG 1')->all())->toBe(RECEPTION_SUBJECTS);
});

test('SS Science, Art and Commercial classes take their new default subjects, however the class is written', function (string $science, string $art, string $commercial) {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'SSS']);
    foreach ([$science, $art, $commercial] as $name) {
        SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => $name]);
    }

    DefaultClassSubjects::ensureFor($this->school);

    expect($this->school->offeredSubjectsFor($science)->all())->toContain('Livestock Farming', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa')
        ->and($this->school->offeredSubjectsFor($art)->all())->toContain('Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa')->not->toContain('Livestock Farming')
        ->and($this->school->offeredSubjectsFor($commercial)->all())->toContain('Marketing', 'Yoruba', 'Igbo', 'Hausa')->not->toContain('Livestock Farming')->not->toContain('Data Processing');
})->with([
    ['SS 1 Science', 'SS 1 Art', 'SS 1 Commercial'],
    ['SSS 2 Science', 'SSS 2 Arts', 'SSS 2 Commercial'],
    ['SS3 Sciences', 'SS3 Art', 'SS3 Commercial'],
    ['SS 1A (Science)', 'SS 1B (Art)', 'SS 1C (Commercial)'],
]);

test('a class already offering Yoruba Language keeps its own, and is not given Yoruba twice', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'SSS']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => 'SS 2 Art']);
    $own = Subject::factory()->create(['name' => 'Yoruba Language']);
    SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'SS 2 Art', 'subject_id' => $own->id]);

    DefaultClassSubjects::ensureFor($this->school);

    expect($this->school->offeredSubjectsFor('SS 2 Art')->all())->toContain('Yoruba Language', 'Igbo', 'Hausa')
        ->not->toContain('Yoruba');
});

test('a science class already offering Animal Husbandry keeps its own, and is not given Livestock Farming twice', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'SSS']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => 'SS 1 Science']);
    $own = Subject::factory()->create(['name' => 'Animal Husbandry']);
    SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'SS 1 Science', 'subject_id' => $own->id]);

    DefaultClassSubjects::ensureFor($this->school);

    expect($this->school->offeredSubjectsFor('SS 1 Science')->all())->toContain('Animal Husbandry', 'Marketing', 'Data Processing')
        ->not->toContain('Livestock Farming');
});

test('the update adds the new subjects to SS Science, Art and Commercial classes of schools already on the platform', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'SSS']);
    $new = ['Livestock Farming', 'Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa'];

    // As on the live site before this update: each list without them.
    foreach (['SS 2 Science' => 'sss_science', 'SS 2 Art' => 'sss_art', 'SS 2 Commercial' => 'sss_commercial'] as $class => $group) {
        SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => $class]);

        foreach (array_diff(DefaultClassSubjects::namesForGroup($group), $new) as $name) {
            $subject = Subject::firstOrCreate(['name' => $name], ['category' => 'general']);
            SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => $class, 'subject_id' => $subject->id, 'is_default' => true]);
        }
    }

    (require database_path('migrations/2026_12_02_170000_more_default_ss_subjects.php'))->up();

    expect($this->school->offeredSubjectsFor('SS 2 Science')->all())->toContain(...$new)
        ->and($this->school->offeredSubjectsFor('SS 2 Art')->all())->toContain('Marketing', 'Data Processing', 'Yoruba', 'Igbo', 'Hausa')
        ->and($this->school->offeredSubjectsFor('SS 2 Commercial')->all())->toContain('Marketing', 'Yoruba', 'Igbo', 'Hausa');
});

test('Primary 1, 2 and 3 take PHE, Yoruba, Igbo and Hausa by default; Primary 6 does not', function (string $class) {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'Primary']);
    foreach ([$class, 'Primary 6'] as $name) {
        SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => $name]);
    }

    DefaultClassSubjects::ensureFor($this->school);

    expect($this->school->offeredSubjectsFor($class)->all())->toContain('PHE', 'Yoruba', 'Igbo', 'Hausa')->not->toContain('Yoruba / Igbo')
        ->and($this->school->offeredSubjectsFor('Primary 6')->all())->toBe(PRIMARY_SUBJECTS);
})->with(['Primary 1', 'Primary 2', 'Primary 3', 'Pry 2', 'Basic 3', 'Primary 1 Gold']);

test('an existing Primary 2 is brought in line: Yoruba / Igbo with scores keeps them, the new subjects are added', function () {
    $level = AcademicLevel::factory()->create(['school_id' => $this->school->id, 'name' => 'Primary']);
    SchoolClass::factory()->create(['school_id' => $this->school->id, 'academic_level_id' => $level->id, 'name' => 'Primary 2']);

    // As on the live site before this update: Primary 2 on the Primary list,
    // with a Yoruba / Igbo score already entered this term.
    foreach (PRIMARY_SUBJECTS as $name) {
        $subject = Subject::firstOrCreate(['name' => $name], ['category' => 'general']);
        SubjectOffering::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 2', 'subject_id' => $subject->id, 'is_default' => true]);
    }
    $examination = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 2']);
    $yorubaIgbo = ExaminationSubject::factory()->create(['examination_id' => $examination->id, 'name' => 'Yoruba / Igbo', 'max_score' => 100]);
    $pupil = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'Primary 2']);
    ExaminationScore::factory()->create(['examination_subject_id' => $yorubaIgbo->id, 'student_id' => $pupil->id, 'score' => 72]);

    (require database_path('migrations/2026_12_03_120000_primary_1_3_phe_and_nigerian_languages.php'))->up();

    expect($this->school->offeredSubjectsFor('Primary 2')->all())->toBe(PRIMARY_1_3_SUBJECTS)
        ->and(ExaminationScore::where('examination_subject_id', $yorubaIgbo->id)->value('score'))->toEqual(72)
        ->and(ExaminationSubject::find($yorubaIgbo->id))->not->toBeNull();
});

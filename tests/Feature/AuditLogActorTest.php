<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The activity log names who did something. Only a users-table account
 * (School Admin, AkademicNest Team) goes in user_id; a teacher, pupil or
 * parent is named, never stored as some user's id.
 */
test('a teacher\'s action is logged under the teacher\'s name, not as a School Admin\'s user id', function () {
    $school = activateSchool(School::factory()->create());
    // A School Admin whose id is the same number as the teacher's.
    $admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $school->id]);
    $teacher = Staff::factory()->create(['school_id' => $school->id, 'first_name' => 'Ada', 'last_name' => 'Obi']);
    $student = Student::factory()->create(['school_id' => $school->id]);

    Auth::shouldUse('staff');
    Auth::guard('staff')->setUser($teacher);

    $entry = AuditLog::record('students.updated', 'Updated a pupil.', $student);

    expect($entry->user_id)->toBeNull()
        ->and($entry->user_name)->toBe('Ada Obi')
        ->and($entry->school_id)->toBe($school->id)
        ->and($admin->id)->toBeInt();
});

test('a School Admin\'s action is still logged with their account', function () {
    $school = activateSchool(School::factory()->create());
    $admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $school->id, 'name' => 'Mrs Bello']);

    $this->actingAs($admin);
    $entry = AuditLog::record('settings.updated', 'Changed settings.', $school);

    expect($entry->user_id)->toBe($admin->id)->and($entry->user_name)->toBe('Mrs Bello');
});

test('a pupil\'s action is logged under the pupil\'s name', function () {
    $student = Student::factory()->create(['first_name' => 'Tunde', 'last_name' => 'Ade']);

    Auth::shouldUse('student');
    Auth::guard('student')->setUser($student);

    $entry = AuditLog::record('api.token_issued', 'Issued a token.', $student);

    expect($entry->user_id)->toBeNull()->and($entry->user_name)->toBe('Tunde Ade');
});

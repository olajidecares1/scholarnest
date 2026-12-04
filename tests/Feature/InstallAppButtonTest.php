<?php

use App\Enums\PlanKey;
use App\Enums\PortalApp;
use App\Enums\StaffRole;
use App\Enums\UserRole;
use App\Models\AppInstall;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;

/**
 * The Install button in every signed-in portal's top bar, and how it knows the
 * app is already on the device. What it does when pressed is in
 * resources/js/pwa.js; the server's part is the button, and remembering where
 * the installed app has been opened (the only way an iPhone's browser can
 * know).
 */
beforeEach(function () {
    $this->school = activateSchool(School::factory()->create(), PlanKey::Standard);
});

function installPupil(School $school): Student
{
    return Student::factory()->create(['school_id' => $school->id, 'class_name' => 'JSS 1', 'is_active' => true]);
}

function installPortals(School $school): array
{
    $guardian = Guardian::factory()->create(['school_id' => $school->id, 'is_active' => true]);
    $guardian->students()->attach(installPupil($school)->id);

    return [
        'admin' => [User::factory()->create(['school_id' => $school->id, 'role' => UserRole::SchoolAdmin]), 'web', route('dashboard')],
        'staff' => [Staff::factory()->create(['school_id' => $school->id, 'role' => StaffRole::Teacher, 'is_active' => true]), 'staff', route('staff.dashboard', $school)],
        'student' => [installPupil($school), 'student', route('student.dashboard', $school)],
        'guardian' => [$guardian, 'guardian', route('guardian.dashboard', $school)],
    ];
}

test('every signed-in portal has the Install button in its top bar, hidden until the script decides', function () {
    foreach (installPortals($this->school) as $portal => [$account, $guard, $url]) {
        $html = $this->actingAs($account, $guard)->get($url)->assertOk()->getContent();

        expect($html)->toMatch('/<header[^>]*>.*?<button\s+type="button"\s+data-pwa-install\s+hidden\s/s', "{$portal} has no Install button in its header")
            ->and($html)->toContain('data-pwa-install-label');
    }
});

test('the installed app records where it was opened, for the signed-in account only', function () {
    foreach (installPortals($this->school) as $portal => [$account, $guard]) {
        $this->actingAs($account, $guard)
            ->postJson(route('pwa.installed', [$this->school, $portal]), ['device' => 'iphone:18.1|393x852@3'])
            ->assertOk();

        expect(AppInstall::devicesFor($account, PortalApp::from($portal)))->toBe(['iphone:18.1|393x852@3']);
    }
});

test('opening the app again on the same device keeps one record, freshly dated', function () {
    $pupil = installPupil($this->school);

    $this->travel(-10)->days();
    $this->actingAs($pupil, 'student')->postJson(route('pwa.installed', [$this->school, 'student']), ['device' => 'android|412x915@2.63']);
    $this->travelBack();
    $this->actingAs($pupil, 'student')->postJson(route('pwa.installed', [$this->school, 'student']), ['device' => 'android|412x915@2.63']);

    expect(AppInstall::count())->toBe(1)
        ->and(AppInstall::first()->last_seen_at->isToday())->toBeTrue();
});

test('the page tells the Install button which devices the app is already on', function () {
    $pupil = installPupil($this->school);
    AppInstall::create(['school_id' => $this->school->id, 'portal' => 'student', 'owner_type' => $pupil->getMorphClass(), 'owner_id' => $pupil->id, 'device' => 'iphone:18.1|393x852@3', 'last_seen_at' => now()]);

    // Another account's install, and the same pupil's in another portal, are not this one's.
    $other = installPupil($this->school);
    AppInstall::create(['school_id' => $this->school->id, 'portal' => 'student', 'owner_type' => $other->getMorphClass(), 'owner_id' => $other->id, 'device' => 'android|1x1@1', 'last_seen_at' => now()]);

    $html = $this->actingAs($pupil, 'student')->get(route('student.dashboard', $this->school))->getContent();

    expect($html)->toContain('"installedDevices":["iphone:18.1|393x852@3"]')
        ->and($html)->not->toContain('android|1x1@1');
});

test('an app not opened for a long time is no longer claimed as installed', function () {
    $pupil = installPupil($this->school);
    AppInstall::create(['school_id' => $this->school->id, 'portal' => 'student', 'owner_type' => $pupil->getMorphClass(), 'owner_id' => $pupil->id, 'device' => 'iphone:17.0|390x844@3', 'last_seen_at' => now()->subDays(AppInstall::FORGET_AFTER_DAYS + 1)]);

    expect(AppInstall::devicesFor($pupil, PortalApp::Student))->toBe([]);
});

test('nobody can record an install for an account they are not signed in to', function () {
    // Signed out.
    $this->postJson(route('pwa.installed', [$this->school, 'student']), ['device' => 'iphone:18.1|393x852@3'])->assertForbidden();

    // Signed in at another school.
    $elsewhere = installPupil(activateSchool(School::factory()->create(), PlanKey::Standard));
    $this->actingAs($elsewhere, 'student')
        ->postJson(route('pwa.installed', [$this->school, 'student']), ['device' => 'iphone:18.1|393x852@3'])
        ->assertForbidden();

    // Signed in, but to a different portal than the one named.
    $this->actingAs(installPupil($this->school), 'student')
        ->postJson(route('pwa.installed', [$this->school, 'staff']), ['device' => 'iphone:18.1|393x852@3'])
        ->assertForbidden();

    // The hub belongs to nobody, and an unknown portal is not one.
    $this->postJson(route('pwa.installed', [$this->school, 'hub']), ['device' => 'x'])->assertNotFound();
    $this->postJson(route('pwa.installed', [$this->school, 'nonsense']), ['device' => 'x'])->assertNotFound();

    expect(AppInstall::count())->toBe(0);
});

test('only a plain device description is accepted', function () {
    $pupil = installPupil($this->school);

    foreach (['', str_repeat('a', 101), '<script>alert(1)</script>', 'iphone 18'] as $bad) {
        $this->actingAs($pupil, 'student')
            ->postJson(route('pwa.installed', [$this->school, 'student']), ['device' => $bad])
            ->assertUnprocessable();
    }

    expect(AppInstall::count())->toBe(0);
});

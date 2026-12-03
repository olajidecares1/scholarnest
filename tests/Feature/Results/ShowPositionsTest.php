<?php

use App\Enums\StaffRole;
use App\Enums\UserRole;
use App\Models\RepositoryResult;
use App\Models\School;
use App\Models\Staff;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\ResultRepository;

/**
 * Positions in class on report cards: off by default for every class (some
 * schools did not want them); the Class Teacher, or the School Admin, turns
 * them on for a class and term.
 */
beforeEach(fn () => ratingsSetup($this));

function cardHtml($test): string
{
    return $test->actingAs($test->teacher, 'staff')
        ->getJson(route('staff.results.show', [$test->school, $test->examination->fresh(), $test->student]))
        ->assertOk()
        ->json('report_card_html');
}

test('a new class\'s report cards show no positions', function () {
    expect($this->examination->fresh()->show_positions)->toBeFalse()
        ->and(cardHtml($this))->not->toContain('Position in Class')
        ->toContain('Number in Class');
});

test('the class teacher turns positions on, and the card shows them; off again, and they go', function () {
    $this->actingAs($this->teacher, 'staff')
        ->put(route('staff.results.positions', [$this->school, $this->examination]), ['show_positions' => 1])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($this->examination->fresh()->show_positions)->toBeTrue()
        ->and(cardHtml($this))->toContain('Position in Class')->toContain('1st');

    $this->actingAs($this->teacher, 'staff')
        ->put(route('staff.results.positions', [$this->school, $this->examination]), ['show_positions' => 0])
        ->assertRedirect();

    expect(cardHtml($this))->not->toContain('Position in Class');
});

test('the downloaded PDF follows the switch', function () {
    $admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
    $text = function () use ($admin) {
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'card'), $this->actingAs($admin)->get(route('results.pdf', [$this->examination->fresh(), $this->student]))->getContent());

        return (string) shell_exec('pdftotext '.escapeshellarg($file).' - 2>/dev/null');
    };

    expect($text())->not->toContain('POSITION IN CLASS');

    $this->examination->update(['show_positions' => true]);

    expect($text())->toContain('POSITION IN CLASS');
})->skip(fn () => trim((string) shell_exec('command -v pdftotext')) === '', 'pdftotext is not installed');

test('the switch is on the class teacher\'s Report Cards page and the admin\'s Results page', function () {
    $query = ['class' => 'JSS 1', 'session' => $this->examination->session, 'term' => $this->examination->term->value];

    $this->actingAs($this->teacher, 'staff')->get(route('staff.results.index', [$this->school, ...$query]))
        ->assertOk()->assertSee('Positions on report cards')->assertSee('role="switch"', false)->assertSee('aria-checked="false"', false);

    $admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
    $this->actingAs($admin)->get(route('results.index', $query))
        ->assertOk()->assertSee('Positions on report cards');

    $this->actingAs($admin)->put(route('results.positions', $this->examination), ['show_positions' => 1])->assertRedirect();
    expect($this->examination->fresh()->show_positions)->toBeTrue();
});

test('only this class\'s teacher, or this school\'s admin, can switch it', function () {
    $other = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher]);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $other->id, 'class_name' => 'JSS 2']);
    $this->actingAs($other, 'staff')->put(route('staff.results.positions', [$this->school, $this->examination]), ['show_positions' => 1])->assertForbidden();

    $otherSchool = activateSchool(School::factory()->create());
    $stranger = User::factory()->create(['school_id' => $otherSchool->id, 'role' => UserRole::SchoolAdmin]);
    expect($this->actingAs($stranger)->put(route('results.positions', $this->examination), ['show_positions' => 1])->status())->toBeIn([403, 404]);

    expect($this->examination->fresh()->show_positions)->toBeFalse();
});

test('a card published before this change shows no position, and is not reported as needing a push', function () {
    $admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
    $this->actingAs($admin)->post(route('results.push', [$this->examination, $this->student]))->assertSessionHasNoErrors();
    $stored = RepositoryResult::where('student_id', $this->student->id)->firstOrFail();

    // As published before the switch existed: no answer in the snapshot.
    $payload = $stored->payload;
    unset($payload['examination']['show_positions']);
    $stored->update(['payload' => $payload]);

    expect($this->actingAs($admin)->getJson(route('result-repository.show', $stored))->json('report_card_html'))->not->toContain('Position in Class')
        ->and(app(ResultRepository::class)->stateFor($this->examination->fresh())['staleStudentIds'])->not->toContain($this->student->id);
});

test('turning positions on asks for published cards to be pushed again, and the pushed card shows them', function () {
    $admin = User::factory()->create(['school_id' => $this->school->id, 'role' => UserRole::SchoolAdmin]);
    $this->actingAs($admin)->post(route('results.push', [$this->examination, $this->student]));

    $this->examination->update(['show_positions' => true]);
    expect(app(ResultRepository::class)->stateFor($this->examination->fresh())['staleStudentIds'])->toContain($this->student->id);

    $this->actingAs($admin)->post(route('results.push', [$this->examination->fresh(), $this->student]));
    $stored = RepositoryResult::where('student_id', $this->student->id)->latest('id')->firstOrFail();

    expect($this->actingAs($admin)->getJson(route('result-repository.show', $stored))->json('report_card_html'))->toContain('Position in Class')
        ->and(app(ResultRepository::class)->stateFor($this->examination->fresh())['staleStudentIds'])->not->toContain($this->student->id);
});

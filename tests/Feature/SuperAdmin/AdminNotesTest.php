<?php

use App\Enums\UserRole;
use App\Models\AdminNote;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Notes: each AkademicNest Team member's own private place to save
 * information, encrypted at rest.
 */
beforeEach(function () {
    $this->me = User::factory()->create(['role' => UserRole::SuperAdmin, 'school_id' => null]);
});

test('a team member saves a note and sees it on the Notes page', function () {
    $this->actingAs($this->me)->post(route('super-admin.notes.store'), [
        'title' => 'Bank contact',
        'body' => "Mrs Adeyemi, GTBank Abeokuta\n0803 000 0000",
    ])->assertRedirect(route('super-admin.notes.index'));

    $this->actingAs($this->me)->get(route('super-admin.notes.index'))
        ->assertOk()
        ->assertSee('Bank contact')
        ->assertSee('Mrs Adeyemi, GTBank Abeokuta');
});

test('a note with no title is fine, but an empty note is refused', function () {
    $this->actingAs($this->me)->post(route('super-admin.notes.store'), ['body' => 'Just a line.'])->assertSessionHasNoErrors();
    $this->actingAs($this->me)->post(route('super-admin.notes.store'), ['title' => 'Empty', 'body' => '   '])->assertSessionHasErrors('body');

    expect(AdminNote::count())->toBe(1)
        ->and(AdminNote::first()->title)->toBeNull();
});

test('the text is encrypted in the database', function () {
    $this->actingAs($this->me)->post(route('super-admin.notes.store'), ['title' => 'Secret title', 'body' => 'Secret body 12345']);

    $row = DB::table('admin_notes')->first();

    expect($row->title)->not->toContain('Secret')
        ->and($row->body)->not->toContain('Secret body')
        ->and(AdminNote::first()->body)->toBe('Secret body 12345');
});

test('notes are private: another team member, even with full access, cannot see, change or delete them', function () {
    $note = AdminNote::create(['user_id' => $this->me->id, 'title' => 'Mine', 'body' => 'Only for me.']);
    $other = User::factory()->create(['role' => UserRole::SuperAdmin, 'school_id' => null]);

    $this->actingAs($other)->get(route('super-admin.notes.index'))->assertOk()->assertDontSee('Only for me.');
    $this->actingAs($other)->put(route('super-admin.notes.update', $note), ['body' => 'Changed'])->assertNotFound();
    $this->actingAs($other)->post(route('super-admin.notes.pin', $note))->assertNotFound();
    $this->actingAs($other)->delete(route('super-admin.notes.destroy', $note))->assertNotFound();

    expect($note->fresh()->body)->toBe('Only for me.')->and($note->fresh()->is_pinned)->toBeFalse();
});

test('a team member edits, pins and deletes their own note', function () {
    $note = AdminNote::create(['user_id' => $this->me->id, 'title' => 'Old', 'body' => 'Old text']);

    $this->actingAs($this->me)->put(route('super-admin.notes.update', $note), ['title' => 'New', 'body' => 'New text'])->assertRedirect();
    expect($note->fresh()->only(['title', 'body']))->toBe(['title' => 'New', 'body' => 'New text']);

    $this->actingAs($this->me)->post(route('super-admin.notes.pin', $note))->assertRedirect();
    expect($note->fresh()->is_pinned)->toBeTrue();

    $this->actingAs($this->me)->delete(route('super-admin.notes.destroy', $note))->assertRedirect();
    expect(AdminNote::find($note->id))->toBeNull();
});

test('pinned notes come first, then the most recently edited', function () {
    $older = AdminNote::create(['user_id' => $this->me->id, 'body' => 'Older']);
    $this->travel(5)->minutes();
    $newer = AdminNote::create(['user_id' => $this->me->id, 'body' => 'Newer']);
    $pinned = AdminNote::create(['user_id' => $this->me->id, 'body' => 'Pinned', 'is_pinned' => true]);
    $pinned->timestamps = false;
    $pinned->forceFill(['updated_at' => now()->subDay()])->save();

    expect(AdminNote::query()->ownedBy($this->me)->pluck('body')->all())->toBe(['Pinned', 'Newer', 'Older']);
});

test('every team member has Notes in the menu, whatever their role', function () {
    $role = AdminRole::factory()->create(['permissions' => ['manage_cms']]);
    $limited = User::factory()->create(['role' => UserRole::SuperAdmin, 'school_id' => null, 'admin_role_id' => $role->id]);

    $this->actingAs($limited)->get(route('super-admin.dashboard'))->assertSee(route('super-admin.notes.index'), false);
    $this->actingAs($limited)->get(route('super-admin.notes.index'))->assertOk();
});

test('a school admin cannot open Notes', function () {
    $admin = User::factory()->create(['role' => UserRole::SchoolAdmin]);

    $this->actingAs($admin)->get(route('super-admin.notes.index'))->assertForbidden();
});

test('deleting a team member deletes their notes', function () {
    AdminNote::create(['user_id' => $this->me->id, 'body' => 'Goes with me']);

    $this->me->delete();

    expect(AdminNote::count())->toBe(0);
});

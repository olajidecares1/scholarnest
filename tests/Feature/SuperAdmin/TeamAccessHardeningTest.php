<?php

use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\School;
use App\Models\User;
use App\Support\SuperAdminNavigation;

/**
 * A team member with a limited role cannot make themselves, or anyone else,
 * more powerful than they are, cannot lock the owner out, and sees (in menus
 * and search) only what their role lets them open.
 */
function teamMember(array $permissions): User
{
    $role = AdminRole::factory()->create(['permissions' => $permissions]);

    return User::factory()->create(['role' => UserRole::SuperAdmin, 'school_id' => null, 'admin_role_id' => $role->id]);
}

beforeEach(function () {
    $this->owner = User::factory()->create(['role' => UserRole::SuperAdmin, 'school_id' => null, 'admin_role_id' => null]);
});

test('only a full-access member counts as full access', function () {
    expect($this->owner->hasFullAccess())->toBeTrue()
        ->and(teamMember(['manage_roles'])->hasFullAccess())->toBeFalse()
        ->and(User::factory()->create(['role' => UserRole::SchoolAdmin])->hasFullAccess())->toBeFalse();
});

test('a limited member cannot add a full-access team member', function () {
    $member = teamMember(['manage_roles']);

    $this->actingAs($member)->post(route('super-admin.roles.team.store'), [
        'name' => 'Sneaky Admin', 'email' => 'sneaky@example.com', 'admin_role_id' => '',
        'password' => 'Tr1cky-Horse-Battery!', 'password_confirmation' => 'Tr1cky-Horse-Battery!',
    ])->assertSessionHasErrors('admin_role_id');

    expect(User::where('email', 'sneaky@example.com')->exists())->toBeFalse();
});

test('a limited member cannot give a new member a role stronger than their own', function () {
    $member = teamMember(['manage_roles']);
    $strong = AdminRole::factory()->create(['permissions' => ['manage_roles', 'manage_settings']]);
    $weak = AdminRole::factory()->create(['permissions' => ['manage_roles']]);

    $this->actingAs($member)->post(route('super-admin.roles.team.store'), [
        'name' => 'Too Strong', 'email' => 'strong@example.com', 'admin_role_id' => $strong->id,
        'password' => 'Tr1cky-Horse-Battery!', 'password_confirmation' => 'Tr1cky-Horse-Battery!',
    ])->assertSessionHasErrors('admin_role_id');

    $this->actingAs($member)->post(route('super-admin.roles.team.store'), [
        'name' => 'Just Right', 'email' => 'right@example.com', 'admin_role_id' => $weak->id,
        'password' => 'Tr1cky-Horse-Battery!', 'password_confirmation' => 'Tr1cky-Horse-Battery!',
    ])->assertSessionHasNoErrors();

    expect(User::where('email', 'strong@example.com')->exists())->toBeFalse()
        ->and(User::where('email', 'right@example.com')->value('admin_role_id'))->toBe($weak->id);
});

test('the add-member form offers full access only to a full-access member', function () {
    $this->actingAs(teamMember(['manage_roles']))->get(route('super-admin.roles.team.create'))
        ->assertOk()->assertDontSee('Full Access (no restrictions)');

    $this->actingAs($this->owner)->get(route('super-admin.roles.team.create'))
        ->assertOk()->assertSee('Full Access (no restrictions)');
});

test('a limited member cannot write a role with permissions they do not hold', function () {
    $member = teamMember(['manage_roles']);

    $this->actingAs($member)->post(route('super-admin.roles.store'), [
        'name' => 'Everything', 'permissions' => ['manage_roles', 'manage_settings'],
    ])->assertSessionHasErrors('permissions');

    $this->actingAs($member)->post(route('super-admin.roles.store'), [
        'name' => 'Roles only', 'permissions' => ['manage_roles'],
    ])->assertSessionHasNoErrors();

    expect(AdminRole::where('name', 'Everything')->exists())->toBeFalse()
        ->and(AdminRole::where('name', 'Roles only')->exists())->toBeTrue();
});

test('a limited member cannot edit or delete their own role', function () {
    $member = teamMember(['manage_roles']);
    $own = $member->adminRole;

    $this->actingAs($member)->get(route('super-admin.roles.edit', $own))->assertForbidden();
    $this->actingAs($member)->put(route('super-admin.roles.update', $own), ['name' => $own->name, 'permissions' => ['manage_roles']])->assertForbidden();
    $this->actingAs($member)->delete(route('super-admin.roles.destroy', $own))->assertForbidden();

    expect(AdminRole::find($own->id))->not->toBeNull();
});

test('a limited member cannot deactivate the owner or another team member, but can manage school admins', function () {
    $member = teamMember(['manage_users']);
    $schoolAdmin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => School::factory()->create()->id]);

    $this->actingAs($member)->post(route('super-admin.users.deactivate', $this->owner))->assertForbidden();
    $this->actingAs($member)->post(route('super-admin.users.deactivate', $schoolAdmin))->assertRedirect();

    expect($this->owner->fresh()->is_active)->toBeTrue()
        ->and($schoolAdmin->fresh()->is_active)->toBeFalse();

    // The owner can still manage team accounts.
    $this->actingAs($this->owner)->post(route('super-admin.users.deactivate', $member))->assertRedirect();
    expect($member->fresh()->is_active)->toBeFalse();
});

test('result PINs can be given to a role', function () {
    expect(AdminRole::PERMISSIONS)->toHaveKey('manage_result_pins');

    $this->actingAs(teamMember(['manage_result_pins']))->get(route('super-admin.result-pins.index'))->assertOk();
});

test('search shows a member only what their role lets them open', function () {
    School::factory()->create(['name' => 'Searchable Academy']);
    User::factory()->create(['name' => 'Searchable Person', 'email' => 'searchable@example.com', 'role' => UserRole::SchoolAdmin]);

    $limited = $this->actingAs(teamMember(['manage_cms']))->getJson(route('super-admin.search', ['q' => 'Searchable']))->assertOk()->json();
    expect($limited['schools'])->toBe([])->and($limited['users'])->toBe([])->and($limited['subscriptions'])->toBe([]);

    $full = $this->actingAs($this->owner)->getJson(route('super-admin.search', ['q' => 'Searchable']))->assertOk()->json();
    expect(collect($full['schools'])->pluck('title'))->toContain('Searchable Academy')
        ->and(collect($full['users'])->pluck('subtitle'))->toContain('searchable@example.com');
});

test('search treats % and _ as ordinary characters', function () {
    School::factory()->create(['name' => 'Plain School']);

    $results = $this->actingAs($this->owner)->getJson(route('super-admin.search', ['q' => '%%']))->assertOk()->json();

    expect($results['schools'])->toBe([]);
});

test('the menus show a limited member only the pages they can open', function () {
    $member = teamMember(['manage_cms']);

    $this->actingAs($member)->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee(route('super-admin.cms.index'), false)
        ->assertDontSee(route('super-admin.payments.index'), false)
        ->assertDontSee(route('super-admin.users.index'), false)
        ->assertDontSee(route('super-admin.settings.index'), false)
        ->assertDontSee(route('super-admin.communications.index'), false)
        ->assertDontSee('Revenue Overview');
});

test('every page in the menu opens for a full-access member, including plan pricing', function () {
    $this->actingAs($this->owner)->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee(route('super-admin.plans.pricing.edit'), false)
        ->assertSee('Full access to every part of the platform.');

    foreach (SuperAdminNavigation::itemsFor($this->owner) as $item) {
        $this->actingAs($this->owner)->get($item['url'])->assertOk();
    }
});

test('a school name cannot break out of a confirmation prompt', function () {
    $school = School::factory()->create(['name' => "Evil');alert(1);('"]);

    $this->actingAs($this->owner)->get(route('super-admin.schools.index'))
        ->assertOk()
        ->assertDontSee("confirm('Suspend Evil&#039;", false)
        ->assertSee("confirm('Suspend Evil\\u0027);alert(1);(\\u0027", false);
});

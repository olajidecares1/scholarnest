<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreAdminRoleRequest;
use App\Http\Requests\SuperAdmin\StoreTeamMemberRequest;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(Request $request): View
    {
        return view('super-admin.roles.index', [
            'canGrantFullAccess' => $request->user()->hasFullAccess(),
            'roles' => AdminRole::withCount('users')->orderBy('name')->get(),
            'teamMembers' => User::where('role', UserRole::SuperAdmin)->with('adminRole')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('super-admin.roles.create', [
            'permissions' => AdminRole::PERMISSIONS,
        ]);
    }

    public function store(StoreAdminRoleRequest $request): RedirectResponse
    {
        $role = AdminRole::create($request->validated());

        AuditLog::record('role.created', "Created role {$role->name}.", $role);

        return redirect()->route('super-admin.roles.index')->with('status', 'Role created successfully.');
    }

    public function edit(Request $request, AdminRole $role): View
    {
        $this->refuseOwnRole($request, $role);

        return view('super-admin.roles.edit', [
            'role' => $role,
            'permissions' => AdminRole::PERMISSIONS,
        ]);
    }

    public function update(StoreAdminRoleRequest $request, AdminRole $role): RedirectResponse
    {
        $this->refuseOwnRole($request, $role);

        $role->update($request->validated());

        AuditLog::record('role.updated', "Updated role {$role->name}.", $role);

        return redirect()->route('super-admin.roles.index')->with('status', 'Role updated successfully.');
    }

    /**
     * Only a role nobody holds. Deleting one used to clear its members' role,
     * and a team member with no role has FULL access: deleting "Support"
     * quietly made everyone in Support a full Super Admin.
     */
    public function destroy(Request $request, AdminRole $role): RedirectResponse
    {
        $this->refuseOwnRole($request, $role);

        $members = $role->users()->count();

        if ($members > 0) {
            return back()->withErrors([
                'role' => "{$role->name} still has {$members} team ".str('member')->plural($members).'. Give '.($members === 1 ? 'them' : 'each of them').' another role first, then delete it.',
            ]);
        }

        $roleName = $role->name;
        $role->delete();

        AuditLog::record('role.deleted', "Deleted role {$roleName}.");

        return back()->with('status', 'Role deleted.');
    }

    /** A team member with a role cannot change or delete that role themselves. */
    private function refuseOwnRole(Request $request, AdminRole $role): void
    {
        $user = $request->user();

        abort_if(! $user->hasFullAccess() && (int) $user->admin_role_id === (int) $role->id, 403, 'You cannot change your own role. Ask a full-access team member.');
    }

    public function createTeamMember(Request $request): View
    {
        $actor = $request->user();

        return view('super-admin.roles.team-create', [
            // Only the roles this member may hand out, and "Full access" only
            // for a member who has it.
            'roles' => AdminRole::orderBy('name')->get()->filter(fn (AdminRole $role) => $actor->canGrant($role->permissions ?? []))->values(),
            'canGrantFullAccess' => $actor->hasFullAccess(),
        ]);
    }

    public function storeTeamMember(StoreTeamMemberRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $member = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'username' => User::generateUniqueUsernameFromEmail($validated['email']),
            'password' => Hash::make($validated['password']),
            'role' => UserRole::SuperAdmin,
            'admin_role_id' => $validated['admin_role_id'] ?? null,
        ]);

        AuditLog::record('team.added', "Added AkademicNest Team team member {$member->name}.", $member);

        return redirect()->route('super-admin.roles.index')->with('status', 'Team member added successfully.');
    }
}

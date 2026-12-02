<x-super-admin-layout page-title="Roles & Permissions" page-subtitle="Manage admin roles and your AkademicNest Team team.">
    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-[5px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400 lg:rounded-[10px]">
                {{ session('status') }}
            </div>
        @endif

        @error('role')
            <div class="rounded-[5px] bg-red-50 p-4 text-sm font-medium text-red-700 dark:bg-red-900/30 dark:text-red-300 lg:rounded-[10px]" role="alert">
                {{ $message }}
            </div>
        @enderror

        <div class="rounded-[5px] border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-700">
                <div>
                    <h2 class="text-sm font-bold text-gray-900 dark:text-white">Roles</h2>
                    <small class="field-hint">Custom permission sets for your team.</small>
                </div>
                <a
                    href="{{ route('super-admin.roles.create') }}"
                    class="btn flex items-center gap-2 rounded-[8px] bg-primary-500 px-4 py-2 text-sm font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-primary-600 hover:shadow-md"
                >
                    <i class="fa-solid fa-plus text-[14px] leading-none" aria-hidden="true"></i>
                    Add Role
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-700/50 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Role</th>
                            <th class="px-5 py-3 font-semibold">Permissions</th>
                            <th class="px-5 py-3 font-semibold">Team Members</th>
                            <th class="px-5 py-3 font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($roles as $role)
                            <tr class="transition-colors duration-200 hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-semibold text-gray-900 dark:text-white">{{ $role->name }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ count($role->permissions) }} permission(s)</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ $role->users_count }}</td>
                                <td class="px-5 py-3">
                                    {{-- A member's own role is changed only by a full-access member. --}}
                                    @if (! $canGrantFullAccess && (int) auth()->user()->admin_role_id === (int) $role->id)
                                        <span class="text-xs text-gray-600 dark:text-gray-300">Your role</span>
                                    @else
                                    <div class="icon-btn-group">
                                        <a href="{{ route('super-admin.roles.edit', $role) }}" class="icon-btn icon-btn--edit" data-tooltip="Edit role" aria-label="Edit role"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></a>
                                        <form method="POST" action="{{ route('super-admin.roles.destroy', $role) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.$role->name.'? A role can be deleted only once nobody has it.') }});">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn icon-btn--delete" data-tooltip="Delete role" aria-label="Delete role"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">No custom roles yet. Team members without a role have full AkademicNest Team access.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-[5px] border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-700">
                <div>
                    <h2 class="text-sm font-bold text-gray-900 dark:text-white">AkademicNest Team Team</h2>
                    <small class="field-hint">Everyone with AkademicNest Team access.</small>
                </div>
                <a
                    href="{{ route('super-admin.roles.team.create') }}"
                    class="btn flex items-center gap-2 rounded-[8px] bg-primary-500 px-4 py-2 text-sm font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-primary-600 hover:shadow-md"
                >
                    <i class="fa-solid fa-plus text-[14px] leading-none" aria-hidden="true"></i>
                    Add Team Member
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-700/50 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Name</th>
                            <th class="px-5 py-3 font-semibold">Email</th>
                            <th class="px-5 py-3 font-semibold">Role</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($teamMembers as $member)
                            <tr class="transition-colors duration-200 hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-semibold text-gray-900 dark:text-white">{{ $member->name }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ $member->email }}</td>
                                <td class="px-5 py-3">
                                    @if ($member->adminRole)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">{{ $member->adminRole->name }}</span>
                                    @else
                                        <span class="rounded-full bg-primary-100 px-2 py-0.5 text-xs font-semibold text-primary-700 dark:bg-primary-900/30 dark:text-primary-400">Full Access</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-super-admin-layout>

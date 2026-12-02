<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\AdminRole;
use App\Models\User;
use App\Rules\NotDerivedFromIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            // Full access (no role) only from someone who has it; anyone
            // else must pick a role, and one no stronger than their own.
            'admin_role_id' => [
                $this->user()?->hasFullAccess() ? 'nullable' : 'required',
                'integer',
                'exists:'.AdminRole::class.',id',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $role = AdminRole::find($value);

                    if ($role && ! $this->user()->canGrant($role->permissions ?? [])) {
                        $fail('You can only give a team member a role with permissions you have yourself.');
                    }
                },
            ],
            'password' => ['required', 'confirmed', Password::defaults(), new NotDerivedFromIdentity([
                $this->input('name'),
                $this->input('email'),
            ])],
        ];
    }
}

<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\AdminRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAdminRoleRequest extends FormRequest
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
        $roleId = $this->route('role')?->id;

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(AdminRole::class, 'name')->ignore($roleId)],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => [Rule::in(array_keys(AdminRole::PERMISSIONS))],
        ];
    }

    /**
     * Nobody gives a role more than they hold themselves: a team member who
     * may manage roles but not, say, settings cannot write a role that can.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $permissions = (array) $this->input('permissions', []);

                if (! $this->user()->canGrant($permissions)) {
                    $validator->errors()->add('permissions', 'You can only give a role permissions you have yourself.');
                }
            },
        ];
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROLE_ADMIN)
            || ($this->input('role') !== User::ROLE_ADMIN_LIMITED
                && app(PermissionService::class)->allows(
                    (string) $this->user()?->role,
                    'users',
                    'create'
                ));
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(['employee', 'kitchen_staff', 'admin_limited'])],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'full_name' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}

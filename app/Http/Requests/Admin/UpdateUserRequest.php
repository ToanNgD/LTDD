<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Rules\PersonalEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** UC-2.7: cập nhật vị trí công việc, phòng ban, thông tin liên hệ và vai trò phân quyền. */
class UpdateUserRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'full_name' => ['required', 'string', 'max:150'],
            // Chọn từ danh sách; tài khoản cũ đang có vị trí ngoài danh sách vẫn được giữ nguyên giá trị đó.
            'job_title' => ['required', 'string', Rule::in(array_values(array_unique(array_filter(array_merge(User::JOB_TITLES, [$user?->job_title])))))],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'phone' => ['nullable', 'string', 'regex:/^0\d{9,10}$/'],
            'personal_email' => ['nullable', 'email', 'max:150', new PersonalEmail, Rule::unique('users', 'personal_email')->ignore($user?->id)],
            // admin_limited chỉ được giữ nguyên cho tài khoản cũ đang có vai trò này.
            'role' => ['required', Rule::in(array_merge(array_keys(User::ASSIGNABLE_ROLES), $user?->role === User::ROLE_ADMIN_LIMITED ? [User::ROLE_ADMIN_LIMITED] : []))],
        ];
    }

    public function messages(): array
    {
        return [
            'job_title.required' => 'Vui lòng chọn vị trí công việc.',
            'job_title.in' => 'Vị trí công việc không có trong danh sách.',
            'phone.regex' => 'Số điện thoại phải bắt đầu bằng 0 và có 10–11 chữ số.',
            'personal_email.unique' => 'Email cá nhân đã được dùng cho tài khoản khác.',
        ];
    }
}

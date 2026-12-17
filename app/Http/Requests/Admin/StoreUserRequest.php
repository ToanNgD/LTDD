<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Rules\PersonalEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** UC-2.5 bước 5–6: Admin nhập họ tên, phòng ban, email cá nhân và chọn vị trí công việc; số điện thoại không bắt buộc. */
class StoreUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'personal_email' => ['required', 'email', 'max:150', new PersonalEmail, Rule::unique('users', 'personal_email')],
            'phone' => ['nullable', 'string', 'regex:/^0\d{9,10}$/'],
            'job_title' => ['required', 'string', Rule::in(User::JOB_TITLES)],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Vui lòng nhập họ tên.',
            'department_id.required' => 'Vui lòng chọn phòng ban.',
            'personal_email.required' => 'Vui lòng nhập email cá nhân để nhận thông tin tài khoản.',
            'personal_email.email' => 'Email cá nhân không đúng định dạng.',
            'personal_email.unique' => 'Email cá nhân đã được dùng cho tài khoản khác.',
            'phone.regex' => 'Số điện thoại phải bắt đầu bằng 0 và có 10–11 chữ số.',
            'job_title.required' => 'Vui lòng chọn vị trí công việc.',
            'job_title.in' => 'Vị trí công việc không có trong danh sách.',
        ];
    }
}

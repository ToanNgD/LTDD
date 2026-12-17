<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class JoinWaitlistRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Bếp và Admin cũng có quyền nghiệp vụ Nhân viên (TKH03), nên được nhượng suất và vào danh sách chờ.
        return $this->user()?->canUseEmployeeFeatures() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'serve_date' => ['required', 'date', 'after_or_equal:today'],
        ];
    }
}

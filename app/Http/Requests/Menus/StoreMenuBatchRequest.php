<?php

namespace App\Http\Requests\Menus;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreMenuBatchRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->hasRole('kitchen_staff', 'admin')) {
            return false;
        }

        return ! $this->boolean('submit_now') || $user->hasRole('admin')
            || app(PermissionService::class)->allows('kitchen_staff', 'menu', 'edit');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::menuRules();
    }

    public static function menuRules(): array
    {
        return [
            'menus' => ['required', 'array', 'list', 'min:1', 'max:31'],
            'menus.*' => ['required', 'array'],
            'menus.*.menu_date' => ['nullable', 'string', 'max:20'],
            'menus.*.dishes' => ['nullable', 'string', 'max:5000'],
            'menus.*.kitchen_notes' => ['nullable', 'string', 'max:5000'],
            'submit_now' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'menus.required' => 'Vui lòng thêm ít nhất một ngày thực đơn.',
            'menus.max' => 'Tối đa 31 ngày mỗi lần lưu.',
            'menus.*.dishes.max' => 'Danh sách món ăn tại dòng :position không được vượt quá 5000 ký tự.',
            'menus.*.kitchen_notes.max' => 'Ghi chú tại dòng :position không được vượt quá 5000 ký tự.',
        ];
    }
}

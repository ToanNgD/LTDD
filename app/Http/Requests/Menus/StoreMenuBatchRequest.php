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
            'menus.*' => ['required', 'array:menu_date,dishes,kitchen_notes,estimated_cost'],
            'menus.*.menu_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'distinct', 'unique:menus,serve_date'],
            'menus.*.dishes' => ['required_if:submit_now,1', 'nullable', 'string', 'max:5000'],
            'menus.*.kitchen_notes' => ['nullable', 'string', 'max:5000'],
            'menus.*.estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'submit_now' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'menus.*.menu_date.distinct' => 'Ngày tại dòng :position bị lặp trong danh sách.',
            'menus.*.menu_date.unique' => 'Ngày tại dòng :position đã có thực đơn; hãy mở bản hiện có để sửa.',
            'menus.*.menu_date.after_or_equal' => 'Ngày tại dòng :position phải từ hôm nay trở đi.',
            'menus.*.dishes.required_if' => 'Phải bổ sung món ăn tại dòng :position trước khi gửi duyệt.',
        ];
    }
}

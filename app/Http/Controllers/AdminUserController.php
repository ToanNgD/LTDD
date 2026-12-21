<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Department;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\UserAccountService;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request, UserManagementService $service): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:all,employee,kitchen_staff,admin_limited,admin'],
            'status' => ['nullable', 'in:all,active,pending,blocked'],
            'department_id' => ['nullable', 'integer'],
            'assign' => ['nullable', 'integer'],
        ]);

        return view('admin.users', [
            'users' => $service->users($filters),
            'filters' => $filters,
            'departments' => Department::query()->orderBy('name')->get(),
            'jobTitles' => User::query()->whereNotNull('job_title')->where('job_title', '!=', '')->distinct()->orderBy('job_title')->pluck('job_title'),
            'corporateDomain' => app(SettingsService::class)->get('corporate_email_domain'),
            'assignUser' => ! empty($filters['assign']) ? User::query()->where('status', User::STATUS_PENDING)->find($filters['assign']) : null,
        ]);
    }

    /** UC-2.5 bước 5–8: lưu Chờ phân quyền rồi mở biểu mẫu phân quyền. */
    public function store(StoreUserRequest $request, UserManagementService $service): RedirectResponse
    {
        $user = $service->create($request->validated(), $request->user());

        return redirect()->route('admin.users.index', ['assign' => $user->id])
            ->with('success', 'Đã tạo tài khoản Chờ phân quyền. Mã nhân viên: '.$user->employee_code.', email doanh nghiệp: '.$user->email.'. Hãy chọn vai trò để kích hoạt.');
    }

    /** UC-2.5 bước 9–14: phân quyền, kích hoạt, cấp mật khẩu ban đầu và gửi email. */
    public function activate(Request $request, User $user, UserManagementService $service): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(User::ASSIGNABLE_ROLES))]], ['role.required' => 'Chọn vai trò cho tài khoản.']);
        $result = $service->activate($user, $data['role'], $request->user());

        return redirect()->route('admin.users.index')->with(
            $result['mail_sent'] ? 'success' : 'warning',
            $result['mail_sent']
                ? 'Đã phân quyền '.$result['user']->roleLabel().' và kích hoạt tài khoản '.$result['user']->employee_code.'. Email cấp tài khoản đã gửi tới email cá nhân.'
                : 'Tài khoản '.$result['user']->employee_code.' đã được tạo và Hoạt động nhưng gửi email cấp tài khoản thất bại. Lỗi đã được ghi nhật ký; hãy kiểm tra email cá nhân rồi dùng chức năng Quên mật khẩu.'
        );
    }

    public function update(UpdateUserRequest $request, User $user, UserManagementService $service): RedirectResponse
    {
        $service->update($user, $request->validated(), $request->user());

        return back()->with('success', 'Đã cập nhật thông tin tài khoản '.$user->employee_code.'.');
    }

    public function toggleBlock(Request $request, User $user, UserManagementService $service, UserAccountService $accountService): RedirectResponse
    {
        $isBlocked = $service->toggleBlock($request->user(), $user, $accountService);

        return back()->with('success', $isBlocked ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
    }
}

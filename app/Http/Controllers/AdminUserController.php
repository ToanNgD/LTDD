<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\User;
use App\Services\UserAccountService;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request, UserManagementService $service): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:all,employee,kitchen_staff,admin'],
            'status' => ['nullable', 'in:all,active,pending,blocked'],
        ]);

        return view('admin.users', [
            'users' => $service->users($filters),
            'filters' => $filters,
        ]);
    }

    public function store(StoreUserRequest $request, UserManagementService $service): RedirectResponse
    {
        $service->create($request->validated());

        return back()->with('success', 'Đã tạo tài khoản.');
    }

    public function approve(User $user, UserManagementService $service): RedirectResponse
    {
        $service->approve($user);

        return back()->with('success', 'Đã duyệt tài khoản.');
    }

    public function toggleBlock(Request $request, User $user, UserManagementService $service, UserAccountService $accountService): RedirectResponse
    {
        $isBlocked = $service->toggleBlock($request->user(), $user, $accountService);

        return back()->with('success', $isBlocked ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
    }
}

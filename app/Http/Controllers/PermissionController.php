<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\SavePermissionsRequest;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PermissionController extends Controller
{
    public function index(PermissionService $service): View
    {
        return view('admin.permissions', [
            'permissions' => $service->matrix(),
            'roles' => PermissionService::ROLES,
            'modules' => PermissionService::MODULES,
        ]);
    }

    public function update(SavePermissionsRequest $request, PermissionService $service): RedirectResponse
    {
        $service->save($request->validated('permissions'));

        return back()->with('success', 'Đã lưu quyền theo vai trò.');
    }
}

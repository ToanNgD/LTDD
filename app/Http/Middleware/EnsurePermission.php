<?php

namespace App\Http\Middleware;

use App\Models\RolePermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Kiểm tra quyền phía máy chủ theo ma trận role_permissions (TKH03, NFR03).
     * Tham số $asRole = 'employee' dùng cho chức năng nghiệp vụ Nhân viên: Bếp và Admin được cấp thêm quyền này,
     * nên được phép khi ma trận của chính vai trò hoặc của vai trò Nhân viên cho phép.
     */
    public function handle(Request $request, Closure $next, string $module, string $action, ?string $asRole = null): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }
        if ($user->hasRole('admin')) {
            return $next($request);
        }

        $role = match ($user->role) {
            'admin_limited' => 'admin_limited',
            'kitchen_staff', 'kitchen', 'bep' => 'kitchen_staff',
            default => 'employee',
        };
        $roles = array_values(array_unique(array_filter([$role, $asRole === 'employee' ? 'employee' : null])));
        $allowed = RolePermission::query()->whereIn('role', $roles)->where('module', $module)
            ->where('can_'.$action, true)->exists();

        abort_unless($allowed, 403, 'Bạn không có quyền thực hiện thao tác này.');

        return $next($request);
    }
}

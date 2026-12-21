<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bếp và Admin có thêm quyền nghiệp vụ Nhân viên (TKH03): ghi nhớ giao diện đang dùng (quản trị/bếp hay nhân viên)
 * để các trang dùng chung (hồ sơ, thông báo) giữ đúng menu bên trái.
 */
class RememberInterfaceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->hasRole('kitchen_staff', 'admin', 'admin_limited') && $request->isMethod('GET')) {
            if ($request->routeIs('employee.*')) {
                $request->session()->put('interface_mode', 'employee');
            } elseif ($request->routeIs('admin.*', 'kitchen.*')) {
                $request->session()->put('interface_mode', 'manage');
            }
        }

        return $next($request);
    }
}

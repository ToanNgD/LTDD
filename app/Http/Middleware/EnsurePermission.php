<?php

namespace App\Http\Middleware;

use App\Models\RolePermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $module, string $action): Response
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
            'kitchen_staff' => 'kitchen_staff',
            default => 'employee',
        };
        $allowed = RolePermission::where('role', $role)
            ->where('module', $module)
            ->value('can_'.$action);

        abort_unless((bool) $allowed, 403, 'Bạn không có quyền thực hiện thao tác này.');

        return $next($request);
    }
}

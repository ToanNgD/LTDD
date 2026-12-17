<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuditLogService;
use App\Services\AuthenticationService;
use App\Services\PasswordChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        return auth()->check() ? redirect()->route('dashboard') : view('auth.login');
    }

    public function login(LoginRequest $request, AuthenticationService $service, AuditLogService $auditLog): RedirectResponse
    {
        $user = $service->authenticate($request->validated('identity'), $request->validated('password'));
        Auth::login($user);
        $request->session()->regenerate();
        $auditLog->log('user', $user->id, 'login', $user->id, $user->usesInitialPassword() ? 'Đăng nhập bằng mật khẩu ban đầu (phiên giới hạn).' : 'Đăng nhập thành công.');

        if ($user->usesInitialPassword()) {
            return redirect()->route('password.change.show')->with('warning', 'Bạn đang dùng mật khẩu ban đầu. Hãy đổi mật khẩu trước khi sử dụng hệ thống.');
        }

        return redirect()->route('dashboard');
    }

    public function logout(Request $request, AuditLogService $auditLog): RedirectResponse
    {
        if ($user = $request->user()) {
            $auditLog->log('user', $user->id, 'logout', $user->id, 'Đăng xuất.');
            // Hủy yêu cầu đổi mật khẩu đang gắn với phiên (UC-1.2 bước 3).
            app(PasswordChangeService::class)->cancel($user);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

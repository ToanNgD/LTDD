<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * TKH14: trong thời hạn mật khẩu ban đầu chỉ cho phép đổi mật khẩu hoặc đăng xuất.
 * Nếu mật khẩu ban đầu hết hạn trong lúc đang dùng phiên giới hạn thì kết thúc phiên.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->usesInitialPassword()) {
            return $next($request);
        }
        if ($user->initialPasswordExpired()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['identity' => 'Mật khẩu ban đầu đã hết hạn 24 giờ. Vui lòng chọn "Quên mật khẩu".']);
        }
        if ($request->routeIs('password.change.*', 'logout')) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Bạn cần đổi mật khẩu ban đầu trước khi sử dụng chức năng này.'], 403)
            : redirect()->route('password.change.show')->with('warning', 'Bạn cần đổi mật khẩu ban đầu trước khi sử dụng chức năng này.');
    }
}

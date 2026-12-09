<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordWithCodeRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function show(): View
    {
        return view('auth.password-reset');
    }

    public function send(ForgotPasswordRequest $request, PasswordResetService $service): RedirectResponse
    {
        $service->requestCode($request->validated('email'), $request->ip());

        return back()->with('success', 'Nếu email thuộc tài khoản hợp lệ, mã xác minh sẽ được gửi trong thời gian ngắn.');
    }

    public function reset(ResetPasswordWithCodeRequest $request, PasswordResetService $service): RedirectResponse
    {
        $service->reset(
            $request->validated('email'),
            $request->validated('reset_code'),
            $request->validated('password')
        );

        return redirect()->route('login')->with('success', 'Đã đặt lại mật khẩu. Vui lòng đăng nhập.');
    }
}

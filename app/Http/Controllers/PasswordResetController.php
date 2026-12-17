<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordWithCodeRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** UC-1.4 Quên mật khẩu → UC-1.5 Đặt lại mật khẩu. */
class PasswordResetController extends Controller
{
    public function show(Request $request, PasswordResetService $service): View
    {
        $state = $request->session()->get('password_reset');
        $grant = $request->session()->get('password_reset_grant');
        $step = $grant && $service->grantIsValid($grant) ? 'new' : ($state ? 'otp' : 'email');

        return view('auth.password-reset', ['step' => $step, 'state' => $state]);
    }

    public function send(ForgotPasswordRequest $request, PasswordResetService $service): RedirectResponse
    {
        $data = $request->validated();
        $result = $service->requestCode($data['corporate_email'], $data['personal_email']);
        $request->session()->put('password_reset', ['corporate' => $data['corporate_email'], 'personal' => $data['personal_email']]);
        $request->session()->forget('password_reset_grant');

        return redirect()->route('password.request')->with('success', $result['message']);
    }

    public function resend(Request $request, PasswordResetService $service): RedirectResponse
    {
        $state = $request->session()->get('password_reset');
        if (! $state) {
            return redirect()->route('password.request');
        }
        $result = $service->requestCode($state['corporate'], $state['personal'], true);

        return back()->with(isset($result['wait_seconds']) ? 'warning' : 'success', $result['message']);
    }

    public function verify(Request $request, PasswordResetService $service): RedirectResponse
    {
        $data = $request->validate(['otp' => ['required', 'digits:6']], ['otp.required' => 'Vui lòng nhập mã OTP.', 'otp.digits' => 'Mã OTP gồm 6 chữ số.']);
        $state = $request->session()->get('password_reset');
        if (! $state) {
            return redirect()->route('password.request');
        }
        $result = $service->verify($state['corporate'], $state['personal'], $data['otp']);
        if (! $result['ok']) {
            if ($result['ended'] ?? false) {
                $request->session()->forget(['password_reset', 'password_reset_grant']);

                return redirect()->route('login')->withErrors(['identity' => $result['message']]);
            }

            return back()->withErrors(['otp' => $result['message']]);
        }
        $request->session()->put('password_reset_grant', $result['grant']);

        return redirect()->route('password.request')->with('success', $result['message']);
    }

    public function reset(ResetPasswordWithCodeRequest $request, PasswordResetService $service): RedirectResponse
    {
        $service->reset($request->session()->get('password_reset_grant'), $request->validated('password'));
        $request->session()->forget(['password_reset', 'password_reset_grant']);

        return redirect()->route('login')->with('success', 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.');
    }

    public function cancel(Request $request, PasswordResetService $service): RedirectResponse
    {
        $state = $request->session()->get('password_reset');
        $service->cancel($state['corporate'] ?? null, $state['personal'] ?? null, $request->session()->get('password_reset_grant'));
        $request->session()->forget(['password_reset', 'password_reset_grant']);

        // "Nhập lại email" quay về bước nhập email; các trường hợp khác quay lại đăng nhập.
        return $request->boolean('restart') ? redirect()->route('password.request') : redirect()->route('login');
    }
}

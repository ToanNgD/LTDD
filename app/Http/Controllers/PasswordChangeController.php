<?php

namespace App\Http\Controllers;

use App\Rules\StrongPassword;
use App\Services\PasswordChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/** UC-1.3 Đổi mật khẩu; cũng là màn hình bắt buộc khi đăng nhập bằng mật khẩu ban đầu (TKH14). */
class PasswordChangeController extends Controller
{
    private const SESSION = 'password_change';

    public function show(Request $request, PasswordChangeService $service): View
    {
        $state = $request->session()->get(self::SESSION, []);
        $verifiedRecently = isset($state['verified_at']) && now()->diffInMinutes($state['verified_at'], true) <= 10;

        return view('account.password', [
            'step' => ! $verifiedRecently ? 'current' : (isset($state['new_hash']) ? 'otp' : 'new'),
            'lockedUntil' => $service->lockedUntil($request->user()),
            'isInitial' => $request->user()->usesInitialPassword(),
        ]);
    }

    public function verifyCurrent(Request $request, PasswordChangeService $service): RedirectResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string']], ['current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.']);
        $result = $service->verifyCurrent($request->user(), $data['current_password']);
        if ($result['status'] === 'locked') {
            $message = 'Chức năng đổi mật khẩu đang tạm khóa đến '.$result['until']->format('H:i d/m/Y').'.';
            if ($result['just_locked'] ?? false) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['identity' => $message.' Bạn đã bị đăng xuất.']);
            }

            return back()->withErrors(['current_password' => $message]);
        }
        if ($result['status'] === 'wrong') {
            return back()->withErrors(['current_password' => 'Mật khẩu hiện tại không đúng. Bạn còn '.$result['remaining'].' lần thử.']);
        }
        $request->session()->put(self::SESSION, ['verified_at' => now()]);

        return redirect()->route('password.change.show');
    }

    public function submitNew(Request $request, PasswordChangeService $service): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION, []);
        if (! isset($state['verified_at'])) {
            return redirect()->route('password.change.show');
        }
        $data = $request->validate([
            'password' => ['required', 'string', 'max:100', new StrongPassword, 'confirmed'],
        ], ['password.required' => 'Vui lòng nhập mật khẩu mới.', 'password.confirmed' => 'Mật khẩu nhập lại không khớp với mật khẩu mới.']);
        if (Hash::check($data['password'], (string) $request->user()->password)) {
            return back()->withErrors(['password' => 'Mật khẩu mới không được trùng mật khẩu hiện tại.']);
        }

        $result = $service->sendOtp($request->user());
        if ($result['status'] !== 'sent') {
            $message = match ($result['status']) {
                'locked' => 'Xác minh OTP đổi mật khẩu đang tạm khóa đến '.$result['until']->format('H:i d/m/Y').'.',
                'wait' => 'Vui lòng chờ '.$result['wait_seconds'].' giây trước khi gửi mã OTP.',
                default => 'Chưa gửi được mã OTP. Vui lòng thử lại.',
            };

            return back()->withErrors(['password' => $message]);
        }
        $request->session()->put(self::SESSION, $state + ['new_hash' => Hash::make($data['password'])]);

        return redirect()->route('password.change.show')->with('success', 'Đã gửi mã OTP đến email cá nhân '.$this->maskEmail((string) $request->user()->personal_email).'.');
    }

    public function resend(Request $request, PasswordChangeService $service): RedirectResponse
    {
        if (! $request->session()->has(self::SESSION.'.new_hash')) {
            return redirect()->route('password.change.show');
        }
        $result = $service->sendOtp($request->user());

        return back()->with($result['status'] === 'sent' ? 'success' : 'warning', match ($result['status']) {
            'sent' => 'Đã gửi lại mã OTP. Mã cũ không còn hiệu lực; số lần nhập sai được giữ nguyên.',
            'locked' => 'Xác minh OTP đang tạm khóa đến '.$result['until']->format('H:i d/m/Y').'.',
            'wait' => 'Vui lòng chờ '.$result['wait_seconds'].' giây trước khi gửi lại mã OTP.',
            default => 'Chưa gửi được mã OTP. Vui lòng thử lại.',
        });
    }

    public function confirm(Request $request, PasswordChangeService $service): RedirectResponse
    {
        $data = $request->validate(['otp' => ['required', 'digits:6']], ['otp.required' => 'Vui lòng nhập mã OTP.', 'otp.digits' => 'Mã OTP gồm 6 chữ số.']);
        $hash = $request->session()->get(self::SESSION.'.new_hash');
        if (! $hash) {
            return redirect()->route('password.change.show');
        }
        $result = $service->confirm($request->user(), $data['otp'], $hash, $request->session()->getId());
        if ($result['status'] === 'otp_error') {
            return back()->withErrors(['otp' => $result['message']]);
        }
        $request->session()->forget(self::SESSION);
        if ($result['status'] === 'invalid' || $result['status'] === 'initial_saved') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $result['status'] === 'invalid'
                ? redirect()->route('login')->withErrors(['identity' => $result['message']])
                : redirect()->route('login')->with('success', $result['message']);
        }

        return redirect()->route('dashboard')->with('success', $result['message']);
    }

    public function cancel(Request $request, PasswordChangeService $service): RedirectResponse
    {
        $service->cancel($request->user());
        $request->session()->forget(self::SESSION);
        if ($request->user()->usesInitialPassword()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('success', 'Đã hủy đổi mật khẩu. Phiên dùng mật khẩu ban đầu đã kết thúc.');
        }

        return redirect()->route('profile.edit')->with('success', 'Đã hủy đổi mật khẩu; mật khẩu cũ được giữ nguyên.');
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2).str_repeat('*', max(1, mb_strlen($name) - 2)).'@'.$domain;
    }
}

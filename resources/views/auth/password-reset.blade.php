@extends('layouts.app')

@section('title', 'Quên mật khẩu | QLBA CPC1')

@section('content')
<div class="row justify-content-center">
    <section class="col-md-7 col-lg-5"><div class="card"><div class="card-body">
        @if ($step === 'email')
            <h1 class="h4">Quên mật khẩu</h1>
            <p class="text-secondary small">Nhập email doanh nghiệp và email cá nhân đã đăng ký. Nếu thông tin phù hợp với tài khoản đang hoạt động, hệ thống gửi mã OTP 6 chữ số tới email cá nhân (hiệu lực 2 phút).</p>
            <form method="post" action="{{ route('password.email') }}">
                @csrf
                <label class="form-label" for="corporate_email">Email doanh nghiệp</label>
                <input class="form-control mb-2 @error('corporate_email') is-invalid @enderror" id="corporate_email" type="email" name="corporate_email" value="{{ old('corporate_email', $state['corporate'] ?? '') }}" autocomplete="username" required>
                @error('corporate_email')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <label class="form-label" for="personal_email">Email cá nhân</label>
                <input class="form-control mb-3 @error('personal_email') is-invalid @enderror" id="personal_email" type="email" name="personal_email" value="{{ old('personal_email', $state['personal'] ?? '') }}" autocomplete="email" required>
                @error('personal_email')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-primary">Gửi mã OTP</button>
            </form>
        @elseif ($step === 'otp')
            <h1 class="h4">Nhập mã OTP</h1>
            <p class="text-secondary small">Nếu thông tin phù hợp, hệ thống sẽ gửi mã đến email cá nhân đã đăng ký. Gửi lại cách nhau tối thiểu 60 giây, tối đa 5 lần trong 15 phút; nhập sai 3 lần liên tiếp sẽ tạm dừng xác minh 15 phút.</p>
            <form method="post" action="{{ route('password.verify') }}">
                @csrf
                <label class="form-label" for="otp">Mã OTP 6 chữ số</label>
                <input class="form-control mb-2 @error('otp') is-invalid @enderror" id="otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                @error('otp')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-primary">Xác nhận</button>
            </form>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <form method="post" action="{{ route('password.resend') }}">@csrf<button class="btn btn-outline-primary btn-sm">Gửi lại mã OTP</button></form>
                <form method="post" action="{{ route('password.cancel') }}">@csrf<input type="hidden" name="restart" value="1"><button class="btn btn-outline-secondary btn-sm" formaction="{{ route('password.cancel') }}">Nhập lại email</button></form>
            </div>
        @else
            <h1 class="h4">Đặt lại mật khẩu</h1>
            <p class="text-secondary small">{{ \App\Rules\StrongPassword::MESSAGE }} Quyền đặt lại chỉ dùng một lần trong 3 phút kể từ lúc xác minh OTP.</p>
            <form method="post" action="{{ route('password.update') }}">
                @csrf
                <label class="form-label" for="password">Mật khẩu mới</label>
                <input class="form-control mb-2 @error('password') is-invalid @enderror" id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
                <label class="form-label" for="password_confirmation">Nhập lại mật khẩu mới</label>
                <input class="form-control mb-2" id="password_confirmation" type="password" data-match="#password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
                @error('password')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                @error('grant')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                <button class="btn btn-primary">Đặt lại mật khẩu</button>
            </form>
        @endif
        <form method="post" action="{{ route('password.cancel') }}" class="mt-3 border-top pt-3">
            @csrf
            <button class="btn btn-link px-0">{{ $step === 'new' ? 'Hủy' : 'Quay lại đăng nhập' }}</button>
        </form>
    </div></div></section>
</div>
@endsection

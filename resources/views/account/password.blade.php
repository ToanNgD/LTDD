@extends('layouts.app')

@section('title', 'Đổi mật khẩu | QLBA CPC1')

@section('content')
@include('layouts.partials.page-tabs', ['set' => 'account'])
<div class="row justify-content-center">
    <section class="col-md-7 col-lg-5">
        <div class="card"><div class="card-body">
            <h1 class="h4">{{ $isInitial ? 'Đổi mật khẩu ban đầu' : 'Đổi mật khẩu' }}</h1>
            @if ($isInitial)
                <div class="alert alert-warning small">Bạn đang dùng mật khẩu ban đầu. Trong thời hạn 24 giờ chỉ được đổi mật khẩu hoặc đăng xuất. Sau khi đổi thành công, bạn cần đăng nhập lại.</div>
            @endif
            @if ($lockedUntil)
                <div class="alert alert-danger">Chức năng đổi mật khẩu/xác minh OTP đang tạm khóa đến {{ $lockedUntil->format('H:i d/m/Y') }}. Vui lòng thử lại sau.</div>
            @elseif ($step === 'current')
                <form method="POST" action="{{ route('password.change.current') }}">
                    @csrf
                    <label class="form-label" for="current_password">Mật khẩu hiện tại</label>
                    <input class="form-control mb-3 @error('current_password') is-invalid @enderror" id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                    @error('current_password')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    <button class="btn btn-primary" type="submit">Xác nhận</button>
                </form>
            @elseif ($step === 'new')
                <form method="POST" action="{{ route('password.change.new') }}">
                    @csrf
                    <p class="small text-muted">{{ \App\Rules\StrongPassword::MESSAGE }}</p>
                    <label class="form-label" for="password">Mật khẩu mới</label>
                    <input class="form-control mb-2 @error('password') is-invalid @enderror" id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
                    <label class="form-label" for="password_confirmation">Nhập lại mật khẩu mới</label>
                    <input class="form-control mb-2" id="password_confirmation" type="password" data-match="#password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
                    @error('password')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    <button class="btn btn-primary" type="submit">Gửi mã OTP</button>
                </form>
            @else
                <form method="POST" action="{{ route('password.change.confirm') }}">
                    @csrf
                    <p class="small text-muted">Nhập mã OTP 6 chữ số đã gửi tới email cá nhân. Mã có hiệu lực 2 phút, dùng một lần; nhập sai 3 lần liên tiếp sẽ tạm khóa xác minh 15 phút.</p>
                    <label class="form-label" for="otp">Mã OTP</label>
                    <input class="form-control mb-2 @error('otp') is-invalid @enderror" id="otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                    @error('otp')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    <button class="btn btn-primary" type="submit">Xác nhận</button>
                </form>
                <form method="POST" action="{{ route('password.change.resend') }}" class="mt-2">
                    @csrf
                    <button class="btn btn-link px-0" type="submit">Gửi lại mã OTP</button>
                </form>
            @endif
            <form method="POST" action="{{ route('password.change.cancel') }}" class="mt-3 border-top pt-3">
                @csrf
                <button class="btn btn-outline-secondary" type="submit">Hủy</button>
            </form>
        </div></div>
    </section>
</div>
@endsection

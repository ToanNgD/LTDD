@extends('layouts.app')

@section('title', 'Đăng nhập | QLBA CPC1')

@section('content')
<div class="login-stage d-flex align-items-center justify-content-center py-2">
    <div class="card login-card shadow-sm">
        <div class="card-body p-3 text-center">
            <img class="login-brand mb-2" src="{{ asset('images/duet-logo.png') }}" alt="CPC1">
            <h1 class="h3 fw-bold mb-1">Đăng nhập</h1>
            <p class="text-secondary mb-3">Hệ thống quản lý bếp ăn CPC1</p>
            <form method="post" action="{{ route('login.store') }}" class="text-start">
                @csrf
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="identity">Email doanh nghiệp</label>
                    <input class="form-control" id="identity" type="email" name="identity" value="{{ old('identity') }}" autocomplete="username" placeholder="ma.nhan.vien@cpc1hn.com.vn" required>
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <label class="form-label fw-semibold mb-0" for="password">Mật khẩu</label>
                        <a class="small text-decoration-none fw-semibold" href="{{ route('password.request') }}">Quên mật khẩu?</a>
                    </div>
                    <div class="input-group mt-2">
                        <input class="form-control" id="password" type="password" name="password" autocomplete="current-password" required>
                        <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Hiện mật khẩu">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                </div>
                <button class="btn btn-primary w-100 fw-bold py-2 mt-2">Đăng nhập</button>
            </form>
            <div class="mt-3 pt-2 border-top">
                <small class="text-secondary d-block mb-2">Tài khoản được quản trị viên cấp. Vui lòng liên hệ Admin nếu bạn chưa có tài khoản.</small>
            </div>
        </div>
    </div>
</div>
<script>
    document.getElementById('togglePassword').addEventListener('click', function () {
        const password = document.getElementById('password');
        const icon = document.getElementById('togglePasswordIcon');
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        icon.classList.toggle('bi-eye', !visible);
        icon.classList.toggle('bi-eye-slash', visible);
        this.setAttribute('aria-label', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    });
</script>
@endsection

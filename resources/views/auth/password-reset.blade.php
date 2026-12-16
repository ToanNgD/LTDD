@extends('layouts.app')

@section('title', 'Đặt lại mật khẩu | QLBA CPC1')

@section('content')
<div class="row justify-content-center g-4">
    <section class="col-md-5"><div class="card"><div class="card-body">
        <h1 class="h4">Nhận mã xác minh</h1>
        <p class="text-secondary">Mã có hiệu lực 2 phút; có thể yêu cầu lại sau 60 giây. Tối đa 5 lần gửi trong 15 phút và 5 lần nhập sai cho mỗi mã.</p>
        <form method="post" action="{{ route('password.email') }}">
            @csrf
            <label class="form-label" for="request_email">Email tài khoản</label>
            <input class="form-control mb-3" id="request_email" type="email" name="email" value="{{ old('email') }}" required>
            <button class="btn btn-outline-primary">Gửi mã</button>
        </form>
    </div></div></section>
    <section class="col-md-5"><div class="card"><div class="card-body">
        <h2 class="h4">Đổi mật khẩu</h2>
        <form method="post" action="{{ route('password.update') }}">
            @csrf
            <label class="form-label" for="reset_email">Email tài khoản</label>
            <input class="form-control mb-2" id="reset_email" type="email" name="email" value="{{ old('email') }}" required>
            <label class="form-label" for="reset_code">Mã 6 số</label>
            <input class="form-control mb-2" id="reset_code" name="reset_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
            <label class="form-label" for="password">Mật khẩu mới</label>
            <input class="form-control mb-2" id="password" type="password" name="password" minlength="8" required>
            <label class="form-label" for="password_confirmation">Nhập lại mật khẩu mới</label>
            <input class="form-control mb-3" id="password_confirmation" type="password" name="password_confirmation" minlength="8" required>
            <button class="btn btn-primary">Đặt lại mật khẩu</button>
            <a class="btn btn-link" href="{{ route('login') }}">Đăng nhập</a>
        </form>
    </div></div></section>
</div>
@endsection

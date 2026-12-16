@extends('layouts.app')

@section('title', 'Vui lòng thử lại sau | QLBA CPC1')

@section('content')
    <div class="card mx-auto my-4" style="max-width: 520px">
        <div class="card-body p-4">
            <h1 class="h4">Tạm giới hạn yêu cầu</h1>
            <p role="alert">{{ $message }}</p>
            <p class="small text-muted">Không cần tải lại hoặc gửi liên tục trong thời gian chờ.</p>
            <a href="{{ route('login') }}" class="btn btn-primary">Về trang đăng nhập</a>
        </div>
    </div>
@endsection

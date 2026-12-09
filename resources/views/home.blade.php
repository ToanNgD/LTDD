@extends('layouts.app')

@section('title', 'Quản lý bếp ăn CPC1')

@section('content')
<header class="hero-section home-hero text-center rounded-4 shadow-sm mb-4">
    <div class="container py-4 py-lg-5">
        <div class="hero-pill mb-3"><i class="bi bi-shield-check"></i> Chuẩn vận hành bếp ăn doanh nghiệp</div>
        <h1 class="display-5 fw-bold mb-3">Hệ thống quản lý bếp ăn CPC1</h1>
        <p class="lead text-secondary mx-auto mb-4" style="max-width: 720px">
            Kết nối Hành chính, Bếp và Nhân viên trên một nền tảng thống nhất: đăng ký suất ăn, quản lý thực đơn và theo dõi vận hành.
        </p>
        <div class="d-flex flex-wrap justify-content-center gap-3">
            <a href="{{ route('login') }}" class="btn btn-primary btn-lg px-4 fw-bold"><i class="bi bi-box-arrow-in-right me-2"></i>Đăng nhập hệ thống</a>
            <a href="#features" class="btn btn-outline-primary btn-lg px-4 fw-bold">Khám phá tính năng</a>
        </div>
    </div>
</header>

<section id="features" class="row g-3 g-lg-4 text-center mb-4">
    @foreach ([
        ['bi-calendar2-check', 'Đăng ký suất ăn', 'Nhân viên đăng ký, thay đổi hoặc hủy suất ăn trước thời hạn.'],
        ['bi-clipboard2-check', 'Quản lý thực đơn', 'Bếp lập thực đơn; quản lý theo dõi quy trình gửi và duyệt.'],
        ['bi-bar-chart-line', 'Theo dõi vận hành', 'Tổng hợp check-in, no-show, lịch sử và báo cáo suất ăn.'],
    ] as [$icon, $title, $description])
        <div class="col-md-4">
            <article class="card feature-card h-100 shadow-sm">
                <div class="card-body p-4">
                    <div class="feature-icon-box"><i class="bi {{ $icon }}"></i></div>
                    <h2 class="h5 fw-bold mb-2">{{ $title }}</h2>
                    <p class="text-secondary mb-0">{{ $description }}</p>
                </div>
            </article>
        </div>
    @endforeach
</section>

<section class="info-banner p-4 p-lg-5 mb-3">
    <div class="row g-4">
        @foreach ([
            ['Bước 1', 'Quản trị cấp tài khoản và phân quyền theo vai trò.'],
            ['Bước 2', 'Nhân viên đăng ký suất ăn và theo dõi lịch sử.'],
            ['Bước 3', 'Nhân viên bếp lập thực đơn và check-in bằng mã nhân viên.'],
            ['Bước 4', 'Quản lý theo dõi báo cáo, khiếu nại và thông báo nội bộ.'],
        ] as [$step, $description])
            <div class="col-sm-6 col-xl-3">
                <h3 class="h6 fw-bold text-primary mb-2">{{ $step }}</h3>
                <p class="small text-secondary mb-0">{{ $description }}</p>
            </div>
        @endforeach
    </div>
</section>
@endsection

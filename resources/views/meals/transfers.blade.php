@extends('layouts.app')

@section('title', 'Nhượng suất ăn · QLBA CPC1')

@section('content')
<div class="container-fluid meal-transfer-page py-3 py-lg-4">
    <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div><p class="text-uppercase text-primary fw-bold small mb-1">Suất ăn của bạn</p><h1 class="h3 fw-bold mb-1">Nhượng suất & danh sách chờ</h1><p class="text-muted mb-0">Chọn suất cần nhượng, gửi lời mời riêng hoặc ghép tự động theo thứ tự.</p></div>
        <a class="btn btn-outline-primary" href="{{ route('employee.screens.show', 'upcoming') }}"><i class="bi bi-arrow-left me-1"></i>Suất sắp tới</a>
    </header>
    <div class="row g-4">
        @if ($workflowTablesMissing ?? false)
            <div class="col-12"><div class="alert alert-warning mb-0"><strong>Chức năng chưa được khởi tạo trên cơ sở dữ liệu.</strong> Chạy <code>php artisan migrate</code> tại thư mục dự án để tạo bảng suất ăn, nhượng suất và danh sách chờ.</div></div>
        @endif
        <div class="col-12 col-xl-7">
            <section class="card portal-panel h-100" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon"><i class="bi bi-arrow-left-right"></i></span><span><strong>Nhượng suất ăn</strong><small>Đích danh hoặc công khai</small></span></div></div>
                <div class="card-body">
                    <div class="mb-3"><label class="form-label small" for="transfer_meal_date">Lọc theo ngày</label><input class="form-control form-control-sm" id="transfer_meal_date" type="date" data-filter-control="date"></div>
                    @forelse($meals as $meal)
                    <form method="POST" action="{{ route('employee.transfers.store') }}" class="transfer-meal-row" data-filter-item data-filter-date="{{ $meal->serve_date->toDateString() }}">
                        @csrf<input type="hidden" name="meal_id" value="{{ $meal->id }}">
                        <div class="d-flex flex-wrap align-items-center gap-2"><strong>{{ $meal->serve_date->format('d/m/Y') }}</strong><span class="badge text-bg-light border">Bữa trưa</span><span class="text-muted small">Suất #{{ $meal->id }}</span></div>
                        <div class="row g-2 mt-1"><div class="col-md-4"><label class="form-label small" for="transfer_type_{{ $meal->id }}">Hình thức nhượng</label><select class="form-select" id="transfer_type_{{ $meal->id }}" name="type" required><option value="public">Công khai · ghép FIFO</option><option value="direct">Đích danh</option></select></div><div class="col-md-4"><label class="form-label small" for="employee_code_{{ $meal->id }}">Mã nhân viên nhận</label><input class="form-control" id="employee_code_{{ $meal->id }}" name="employee_code" placeholder="Chỉ nhập khi đích danh"></div><div class="col-md-4 d-flex align-items-end"><button class="btn btn-primary w-100" type="submit"><i class="bi bi-send me-1"></i>Gửi yêu cầu</button></div></div>
                    </form>
                    @empty<div class="portal-empty-state py-3"><i class="bi bi-calendar2-x"></i><span>Không có suất đủ điều kiện hiển thị. Suất chỉ nhượng được trong khung giờ hệ thống cho phép.</span></div>@endforelse
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-5">
            <section class="card portal-panel mb-4" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-hourglass-split"></i></span><span><strong>Danh sách chờ</strong><small>Hệ thống tự ghép khi có suất công khai</small></span></div></div><div class="card-body">
                <form class="row g-2 mb-3" method="POST" action="{{ route('employee.waitlist.store') }}">@csrf<div class="col"><label class="visually-hidden" for="waitlist_date">Ngày ăn</label><input class="form-control" id="waitlist_date" name="serve_date" type="date" min="{{ today()->toDateString() }}" required></div><div class="col-auto"><button class="btn btn-outline-primary" type="submit">Vào hàng chờ</button></div></form>
                @if ($waitlists->isNotEmpty())<div class="mb-2"><label class="form-label small" for="waitlist_filter_date">Lọc ngày chờ</label><input class="form-control form-control-sm" id="waitlist_filter_date" type="date" data-filter-control="date"></div>@endif
                @forelse($waitlists as $entry)<div class="d-flex justify-content-between align-items-center border-top py-2" data-filter-item data-filter-date="{{ $entry->serve_date->toDateString() }}"><span>{{ $entry->serve_date->format('d/m/Y') }} · {{ ucfirst($entry->shift) }}</span><form method="POST" action="{{ route('employee.waitlist.destroy', $entry) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">Rút</button></form></div>@empty<p class="text-muted small mb-0">Bạn chưa có mục chờ nào.</p>@endforelse
            </div></section>
            <section class="card portal-panel mb-4" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon"><i class="bi bi-inbox"></i></span><span><strong>Lời mời nhận suất</strong><small>Phản hồi trước giờ bắt đầu ca</small></span></div></div><div class="card-body">
                @if ($incoming->isNotEmpty())<div class="mb-2"><label class="form-label small" for="incoming_search">Tìm lời mời</label><input class="form-control form-control-sm" id="incoming_search" type="search" maxlength="100" placeholder="Tên người nhượng" data-filter-control="search"></div>@endif
                @forelse($incoming as $invite)<article class="border-bottom pb-3 mb-3" data-filter-item><div class="fw-semibold">{{ $invite->fromUser->full_name ?: $invite->fromUser->employee_code }} mời bạn nhận suất</div><div class="small text-muted mb-2">{{ $invite->mealRegistration->serve_date->format('d/m/Y') }} · Hạn {{ $invite->expires_at->format('H:i') }}</div><div class="d-flex gap-2">@foreach(['accept'=>'Nhận suất','reject'=>'Từ chối'] as $action=>$label)<form method="POST" action="{{ route('employee.transfers.'.$action, $invite) }}">@csrf<button class="btn btn-sm {{ $action === 'accept' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</button></form>@endforeach</div></article>@empty<p class="text-muted small mb-0">Chưa có lời mời đang chờ.</p>@endforelse
            </div></section>
            <section class="card portal-panel" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-send-check"></i></span><span><strong>Yêu cầu của tôi</strong><small>Đang chờ ghép hoặc người nhận phản hồi</small></span></div></div><div class="card-body">
                @if ($outgoing->isNotEmpty())<div class="mb-2"><label class="form-label small" for="outgoing_type">Hình thức nhượng</label><select class="form-select form-select-sm" id="outgoing_type" data-filter-control="type"><option value="all">Tất cả hình thức</option><option value="public">Công khai</option><option value="direct">Đích danh</option></select></div>@endif
                @forelse($outgoing as $transfer)<div class="d-flex justify-content-between align-items-center border-bottom py-2" data-filter-item data-filter-type="{{ $transfer->type }}"><span>{{ $transfer->mealRegistration->serve_date->format('d/m/Y') }} · {{ $transfer->type === 'public' ? 'Công khai' : 'Đích danh' }}<small class="d-block text-muted">{{ $transfer->status === 'waiting' ? 'Đang chờ ghép' : 'Chờ người nhận' }}</small></span><form method="POST" action="{{ route('employee.transfers.cancel', $transfer) }}">@csrf<button class="btn btn-sm btn-outline-danger">Rút yêu cầu</button></form></div>@empty<p class="text-muted small mb-0">Không có yêu cầu đang mở.</p>@endforelse
            </div></section>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Nhượng suất ăn · QLBA CPC1')

@section('content')
<div class="container-fluid meal-transfer-page py-3 py-lg-4">
    @include('layouts.partials.page-tabs', ['set' => 'my-meals'])
    <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div><p class="text-uppercase text-primary fw-bold small mb-1">Suất ăn của bạn</p><h1 class="h3 fw-bold mb-1">Nhượng suất & danh sách chờ</h1><p class="text-muted mb-0">Nhượng lại suất đã đăng ký hoặc đăng ký chờ nhận suất từ đồng nghiệp.</p></div>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.screens.show', 'menu').'#upcoming-meals' }}"><i class="bi bi-arrow-left me-1"></i>Suất sắp tới</a>
    </header>
    <div class="transfer-flow-guide mb-3">
        <div><span class="transfer-flow-step">1</span><strong>Có suất cần nhượng</strong><p>Chọn suất, gửi cho một nhân viên hoặc nhượng công khai.</p></div>
        <div><span class="transfer-flow-step">2</span><strong>Cần nhận suất</strong><p>Vào danh sách chờ để được ghép tự động, hoặc xác nhận lời mời đích danh.</p></div>
    </div>
    @if ($publicStatus)
    <section class="card portal-panel mb-3" aria-label="Tình trạng nhượng công khai">
        <div class="card-header portal-panel-heading">
            <div class="portal-panel-heading-title">
                <span class="portal-panel-icon"><i class="bi bi-broadcast"></i></span>
                <span><strong>Tình trạng nhượng công khai ngày {{ $publicStatus['date']->format('d/m/Y') }}</strong><small>Đã đồng bộ trạng thái lúc {{ now()->format('H:i:s') }}</small></span>
            </div>
            <form method="GET" action="{{ route('employee.transfers.index') }}" class="d-flex gap-2 align-items-center">
                <label class="form-label small mb-0" for="status_date">Ngày</label>
                <input class="form-control form-control-sm" id="status_date" type="date" name="status_date" value="{{ $publicStatus['date']->toDateString() }}">
                <button class="btn btn-sm btn-outline-primary" type="submit">Xem</button>
            </form>
        </div>
        <div class="card-body">
            @if (! $publicStatus['is_open'])
                <p class="mb-0 text-muted">Ngày này bếp không phục vụ.</p>
            @else
                <div class="row g-3 text-center">
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Suất đang chờ nhượng công khai</div><div class="fs-4 fw-bold">{{ $publicStatus['public_offers'] }}</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Người đang trong danh sách chờ</div><div class="fs-4 fw-bold">{{ $publicStatus['waiting_count'] }}</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Thời hạn nhận suất</div><div class="fw-bold">{{ $publicStatus['opens_at']->format('H:i') }} – trước {{ $publicStatus['deadline']->format('H:i') }}</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Trạng thái chờ của bạn</div><div class="fw-bold">
                        @if ($publicStatus['has_meal'])
                            Đã có suất
                        @elseif ($publicStatus['my_entry'])
                            {{ ['waiting' => 'Đang chờ (vị trí '.$publicStatus['my_position'].')', 'matched' => 'Đã được ghép', 'cancelled' => 'Đã rút / đóng', 'expired' => 'Hết hạn'][$publicStatus['my_entry']->status] ?? $publicStatus['my_entry']->status }}
                        @else
                            Chưa tham gia
                        @endif
                    </div></div></div>
                </div>
                @if ($publicStatus['expired'])
                    <p class="small text-danger mt-2 mb-0">Đã hết thời gian nhận nhượng suất của ngày này; không thể tham gia hoặc rút khỏi danh sách chờ.</p>
                @elseif (! $publicStatus['window_open'])
                    <p class="small text-muted mt-2 mb-0">Danh sách chờ mở sau {{ $publicStatus['opens_at']->format('H:i:s') }} của ngày ăn.</p>
                @endif
            @endif
        </div>
    </section>
    @endif
    <div class="row g-3 transfer-layout">
        @if ($workflowTablesMissing ?? false)
            <div class="col-12"><div class="alert alert-warning mb-0"><strong>Chức năng chưa được khởi tạo trên cơ sở dữ liệu.</strong> Chạy <code>php artisan migrate</code> tại thư mục dự án để tạo bảng suất ăn, nhượng suất và danh sách chờ.</div></div>
        @endif
        <div class="col-12 col-xl-6">
            <section class="card portal-panel h-100" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon"><i class="bi bi-arrow-left-right"></i></span><span><strong>Nhượng suất ăn <span class="transfer-count">{{ $meals->count() }}</span></strong><small>Sau 08:00 đến trước giờ ăn 15 phút</small></span></div></div>
                <div class="card-body">
                    <div class="transfer-rule mb-3">Chỉ nhượng suất tự đăng ký ở trạng thái Đã đăng ký và chưa có yêu cầu nhượng đang mở. Suất nhận từ nhượng không được nhượng lại.</div>
                    @foreach ($receivedMeals as $receivedMeal)
                        <div class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>Suất ngày {{ $receivedMeal->serve_date->format('d/m/Y') }} nhận từ nhượng suất – không thể nhượng lại.</div>
                    @endforeach
                    <div class="mb-3"><label class="form-label small" for="transfer_meal_date">Lọc theo ngày</label><input class="form-control form-control-sm" id="transfer_meal_date" type="date" data-filter-control="date"></div>
                    @forelse($meals as $meal)
                    <form method="POST" action="{{ route('employee.transfers.store') }}" class="transfer-meal-row" data-filter-item data-filter-date="{{ $meal->serve_date->toDateString() }}">
                        @csrf<input type="hidden" name="meal_id" value="{{ $meal->id }}">
                        <div class="d-flex flex-wrap align-items-center gap-2"><strong>{{ $meal->serve_date->format('d/m/Y') }}</strong><span class="badge text-bg-light border">Bữa trưa</span><span class="text-muted small">Suất #{{ $meal->id }}</span></div>
                        <div class="row g-2 mt-1"><div class="col-md-4"><label class="form-label small" for="transfer_type_{{ $meal->id }}">Hình thức nhượng</label><select class="form-select" data-transfer-type id="transfer_type_{{ $meal->id }}" name="type" required><option value="public">Công khai — ghép người chờ sớm nhất</option><option value="direct">Đích danh</option></select></div><div class="col-md-4" data-transfer-recipient><label class="form-label small" for="employee_code_{{ $meal->id }}">Mã nhân viên nhận</label><input class="form-control" id="employee_code_{{ $meal->id }}" name="employee_code" placeholder="Nhập mã nhân viên nhận"></div><div class="col-md-4 d-flex align-items-end justify-content-end"><button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi yêu cầu</button></div></div>
                    </form>
                    @empty<div class="portal-empty-state py-3"><i class="bi bi-calendar2-x"></i><span>Không có suất đủ điều kiện hiển thị. Suất chỉ nhượng được trong khung giờ hệ thống cho phép.</span></div>@endforelse
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-6">
            <section class="card portal-panel h-100" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-hourglass-split"></i></span><span><strong>Danh sách chờ <span class="transfer-count">{{ $waitlists->count() }}</span></strong><small>Nhận suất công khai theo thứ tự vào chờ</small></span></div></div><div class="card-body">
                <div class="transfer-rule mb-3">Chưa có suất ăn? Chọn ngày để vào chờ trước giờ bắt đầu ca. Khi có suất công khai, hệ thống ghép tự động theo thứ tự. Mỗi ngày chỉ có một mục chờ.</div>
                <form class="row g-2 mb-3 transfer-join-form align-items-end" method="POST" action="{{ route('employee.waitlist.store') }}">@csrf<div class="col"><label class="form-label small" for="waitlist_date">Ngày ăn</label><input class="form-control" id="waitlist_date" name="serve_date" type="date" min="{{ today()->toDateString() }}" required></div><div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Vào hàng chờ</button></div></form>
                @if ($waitlists->isNotEmpty())<div class="mb-2"><label class="form-label small" for="waitlist_filter_date">Lọc ngày chờ</label><input class="form-control form-control-sm" id="waitlist_filter_date" type="date" data-filter-control="date"></div>@endif
                @forelse($waitlists as $entry)<div class="d-flex justify-content-between align-items-center border-top py-2" data-filter-item data-filter-date="{{ $entry->serve_date->toDateString() }}"><span>{{ $entry->serve_date->format('d/m/Y') }} · {{ $entry->shift === 'lunch' ? 'Bữa trưa' : $entry->shift }}</span><form method="POST" action="{{ route('employee.waitlist.destroy', $entry) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">Rút khỏi hàng chờ</button></form></div>@empty<p class="text-muted small mb-0">Bạn chưa có mục chờ nào.</p>@endforelse
            </div></section>
        </div>
        <div class="col-12 col-xl-6">
            <section class="card portal-panel h-100" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon"><i class="bi bi-inbox"></i></span><span><strong>Lời mời nhận suất <span class="transfer-count">{{ $incoming->count() }}</span></strong><small>Nhượng đích danh · xác nhận trước giờ bắt đầu ca</small></span></div></div><div class="card-body">
                @if ($incoming->isNotEmpty())<div class="mb-2"><label class="form-label small" for="incoming_search">Tìm lời mời</label><input class="form-control form-control-sm" id="incoming_search" type="search" maxlength="100" placeholder="Tên người nhượng" data-filter-control="search"></div>@endif
                @forelse($incoming as $invite)<article class="border-bottom pb-3 mb-3" data-filter-item><div class="fw-semibold">{{ $invite->fromUser->full_name ?: $invite->fromUser->employee_code }} mời bạn nhận suất</div><div class="small text-muted mb-2">{{ $invite->mealRegistration->serve_date->format('d/m/Y') }} · Hạn {{ $invite->expires_at->format('H:i') }}</div><div class="d-flex gap-2">@foreach(['accept'=>'Nhận suất','reject'=>'Từ chối'] as $action=>$label)<form method="POST" action="{{ route('employee.transfers.'.$action, $invite) }}">@csrf<button class="btn btn-sm {{ $action === 'accept' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</button></form>@endforeach</div></article>@empty<p class="text-muted small mb-0">Chưa có lời mời đang chờ.</p>@endforelse
            </div></section>
        </div>
        <div class="col-12 col-xl-6">
            <section class="card portal-panel h-100" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-send-check"></i></span><span><strong>Yêu cầu đã gửi <span class="transfer-count">{{ $outgoing->count() }}</span></strong><small>Theo dõi và rút yêu cầu chưa hoàn tất</small></span></div></div><div class="card-body">
                @if ($outgoing->isNotEmpty())<div class="mb-2"><label class="form-label small" for="outgoing_type">Hình thức nhượng</label><select class="form-select form-select-sm" id="outgoing_type" data-filter-control="type"><option value="all">Tất cả hình thức</option><option value="public">Công khai — ghép người chờ sớm nhất</option><option value="direct">Đích danh</option></select></div>@endif
                @forelse($outgoing as $transfer)<div class="d-flex justify-content-between align-items-center border-bottom py-2" data-filter-item data-filter-type="{{ $transfer->type }}"><span>{{ $transfer->mealRegistration->serve_date->format('d/m/Y') }} · {{ $transfer->type === 'public' ? 'Công khai' : 'Đích danh' }}<small class="d-block text-muted">{{ $transfer->status === 'waiting' ? 'Đang chờ ghép' : 'Chờ người nhận' }}</small></span><form method="POST" action="{{ route('employee.transfers.cancel', $transfer) }}">@csrf<button class="btn btn-sm btn-outline-danger">Rút yêu cầu</button></form></div>@empty<p class="text-muted small mb-0">Không có yêu cầu đang mở.</p>@endforelse
            </div></section>
        </div>
    </div>
</div>
    <script>
        document.querySelectorAll('[data-transfer-type]').forEach((select) => {
            const recipient = select.closest('form').querySelector('[data-transfer-recipient]');
            const input = recipient.querySelector('input');
            const updateRecipient = () => {
                const direct = select.value === 'direct';
                recipient.hidden = !direct;
                input.disabled = !direct;
                input.required = direct;
            };
            select.addEventListener('change', updateRecipient);
            updateRecipient();
        });
    </script>
@endsection

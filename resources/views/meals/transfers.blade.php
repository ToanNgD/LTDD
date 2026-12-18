@extends('layouts.app')

@section('title', 'Nhượng suất ăn · QLBA CPC1')

@section('content')
<div class="portal-page meal-transfer-page">
    @include('layouts.partials.page-tabs', ['set' => 'my-meals'])
    <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div><p class="text-uppercase text-primary fw-bold small mb-1">Suất ăn của bạn</p><h1 class="h3 fw-bold mb-1">Nhượng suất & danh sách chờ</h1></div>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.screens.show', 'menu').'#upcoming-meals' }}"><i class="bi bi-arrow-left me-1"></i>Suất sắp tới</a>
    </header>
    @php
        $activeTab = in_array(request('tab'), ['offer', 'receive', 'requests'], true) ? request('tab') : 'offer';
    @endphp
    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Nhượng và nhận suất">
        @foreach (['offer' => 'Nhượng suất', 'receive' => 'Nhận suất', 'requests' => 'Yêu cầu của tôi'] as $tab => $label)
            <a class="btn {{ $activeTab === $tab ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('employee.transfers.index', ['tab' => $tab, 'status_date' => request('status_date')]) }}" @if ($activeTab === $tab) aria-current="page" @endif>{{ $label }}@if ($tab === 'receive' && $incoming->count()) <span class="badge bg-white text-primary">{{ $incoming->count() }}</span>@endif</a>
        @endforeach
    </nav>
    @if ($workflowTablesMissing ?? false)
        <p class="alert alert-warning">Chức năng nhượng suất chưa sẵn sàng.</p>
    @elseif ($activeTab === 'offer')
<section id="transfer-offer" class="card portal-panel" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon"><i class="bi bi-arrow-left-right"></i></span><span><strong>Nhượng suất ăn <span class="transfer-count">{{ $meals->count() }}</span></strong></span></div></div>
                <div class="card-body">

                    @foreach ($receivedMeals as $receivedMeal)
                        <div class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>Suất ngày {{ $receivedMeal->serve_date->format('d/m/Y') }} nhận từ nhượng suất – không thể nhượng lại.</div>
                    @endforeach
                    @forelse($meals as $meal)
                    <form method="POST" action="{{ route('employee.transfers.store') }}" class="transfer-meal-row border rounded-3 p-3 mb-3" data-preview-url="{{ route('employee.transfers.preview') }}" data-filter-item data-filter-date="{{ $meal->serve_date->toDateString() }}">
                        @php
                            $settings = app(\App\Services\SettingsService::class);
                            $opensAt = $settings->cutoffAt($meal->serve_date);
                            $closesAt = $settings->transferCloseAt($meal->serve_date);
                            $deadline = $settings->shiftStartAt($meal->serve_date);
                            $hasRequest = $outgoing->contains('meal_registration_id', $meal->id);
                            $canTransfer = now()->gt($opensAt) && now()->lt($closesAt) && ! $hasRequest;
                        @endphp
                        @if ($hasRequest)<p class="text-warning">Suất đã có yêu cầu đang mở. Theo dõi tại mục Yêu cầu đã gửi.</p>@endif
                        <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between"><div class="d-flex flex-wrap gap-2 align-items-center"><strong>Suất trưa · {{ $meal->serve_date->format('d/m/Y') }}</strong><span class="badge text-bg-primary">Đã đăng ký</span></div>
                        @if ($hasRequest)
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.transfers.index', ['tab' => 'requests']) }}">Xem yêu cầu</a>
                        @elseif ($canTransfer)
                            <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" type="button" data-offer-type="direct" data-bs-toggle="modal" data-bs-target="#offer-{{ $meal->id }}">Nhượng cho đồng nghiệp</button><button class="btn btn-outline-primary" type="button" data-offer-public>Nhượng công khai</button></div>
                        @else
                            <p class="text-muted mb-0">{{ now()->lte($opensAt) ? 'Chưa đến thời gian nhượng suất.' : 'Đã hết thời gian gửi yêu cầu.' }}</p>
                        @endif
                        </div>
                        <div class="modal fade" id="offer-{{ $meal->id }}" tabindex="-1" aria-labelledby="offer-title-{{ $meal->id }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered transfer-offer-dialog"><div class="modal-content">
                                <div class="modal-header"><h2 class="modal-title fs-5" id="offer-title-{{ $meal->id }}">Nhượng suất trưa</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                <div class="modal-body">
                        @csrf<input type="hidden" name="meal_id" value="{{ $meal->id }}">
                        <div class="d-flex flex-wrap align-items-center gap-2"><strong>{{ $meal->serve_date->format('d/m/Y') }}</strong><span class="badge text-bg-light border">Bữa trưa</span><span class="text-muted small">Suất #{{ $meal->id }}</span></div>
                        <div class="row g-2 mt-1"><input type="hidden" data-transfer-type name="type" value="direct"><div class="col-md-8" data-transfer-recipient><label class="form-label small" for="employee_code_{{ $meal->id }}">Mã nhân viên nhận</label><input class="form-control" id="employee_code_{{ $meal->id }}" name="employee_code" placeholder="Nhập mã nhân viên nhận"></div><div class="col-md-4 d-flex align-items-end justify-content-end"><button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi yêu cầu</button></div></div>
                        </div>
                            </div></div>
                        </div>
                    </form>
                    @empty<div class="portal-empty-state py-3"><i class="bi bi-calendar2-x"></i><span>Không có suất đủ điều kiện hiển thị. Suất chỉ nhượng được trong khung giờ hệ thống cho phép.</span></div>@endforelse
                </div>
            </section>
    @elseif ($activeTab === 'receive')
<div class="mt-3">    @if ($publicStatus)
    <section class="card portal-panel mb-3" aria-label="Tình trạng nhượng công khai">
        <div class="card-header portal-panel-heading">
            <div class="portal-panel-heading-title">
                <span class="portal-panel-icon"><i class="bi bi-broadcast"></i></span>
                <span><strong>Tình trạng nhượng công khai ngày {{ $publicStatus['date']->format('d/m/Y') }}</strong></span>
            </div>
            <form method="GET" action="{{ route('employee.transfers.index') }}" class="d-flex gap-2 align-items-center">
                <input type="hidden" name="tab" value="receive"><label class="form-label small mb-0" for="status_date">Ngày</label>
                <input class="form-control form-control-sm" id="status_date" type="date" name="status_date" value="{{ $publicStatus['date']->toDateString() }}">
                <button class="btn btn-sm btn-outline-primary" type="submit">Xem</button>
            </form>
        </div>
        <div class="card-body">
            @if (! $publicStatus['is_open'])
                <p class="mb-0 text-muted">Ngày này bếp không phục vụ.</p>
            @else
                <div class="row g-3 text-center">
                    <div class="col-12 col-md-4"><div class="border rounded p-2"><div class="small text-muted">Suất đang chờ nhượng công khai</div><div class="fs-4 fw-bold">{{ $publicStatus['public_offers'] }}</div></div></div>
                    <div class="col-12 col-md-4"><div class="border rounded p-2"><div class="small text-muted">Người đang trong danh sách chờ</div><div class="fs-4 fw-bold">{{ $publicStatus['waiting_count'] }}</div></div></div>
                    <div class="col-12 col-md-4"><div class="border rounded p-2"><div class="small text-muted">Trạng thái chờ của bạn</div><div class="fw-bold">
                        @if ($publicStatus['has_meal'])
                            Đã có suất
                        @elseif ($publicStatus['my_entry'])
                            {{ ['waiting' => 'Đang chờ · thứ '.($publicStatus['my_position'] ?? '—'), 'matched' => 'Đã được ghép', 'cancelled' => 'Đã rút / đóng', 'expired' => 'Hết hạn'][$publicStatus['my_entry']->status] ?? $publicStatus['my_entry']->status }}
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
<section id="transfer-invites" class="card portal-panel mt-3" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon"><i class="bi bi-inbox"></i></span><span><strong>Lời mời nhận suất <span class="transfer-count">{{ $incoming->count() }}</span></strong></span></div></div><div class="card-body">
                @if ($incoming->isNotEmpty())<div class="mb-2"><label class="form-label small" for="incoming_search">Tìm lời mời</label><input class="form-control form-control-sm" id="incoming_search" type="search" maxlength="100" placeholder="Tên người nhượng" data-filter-control="search"></div>@endif
                @forelse($incoming as $invite)<article class="border-bottom pb-3 mb-3" data-filter-item><div class="fw-semibold">{{ $invite->fromUser->full_name ?: $invite->fromUser->employee_code }} mời bạn nhận suất</div><div class="small text-muted mb-2">{{ $invite->mealRegistration->serve_date->format('d/m/Y') }} · Hạn {{ $invite->expires_at->format('H:i') }}</div><div class="d-flex gap-2">@foreach(['accept'=>'Nhận suất','reject'=>'Từ chối'] as $action=>$label)<form method="POST" data-confirm="{{ $action === 'accept' ? 'Xác nhận nhận suất ăn này?' : 'Xác nhận từ chối lời mời?' }}" action="{{ route('employee.transfers.'.$action, $invite) }}">@csrf<button class="btn btn-sm {{ $action === 'accept' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</button></form>@endforeach</div></article>@empty<p class="text-muted small mb-0">Chưa có lời mời đang chờ.</p>@endforelse
            </div></section>
<section id="transfer-waitlist" class="card portal-panel mt-3" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-hourglass-split"></i></span><span><strong>Danh sách chờ <span class="transfer-count">{{ $waitlists->count() }}</span></strong></span></div></div><div class="card-body">

                @if ($publicStatus && $publicStatus['is_open'] && $publicStatus['window_open'] && ! $publicStatus['has_meal'] && $publicStatus['my_entry']?->status !== 'waiting')
                <form class="row g-2 mb-3 transfer-join-form align-items-end" method="POST" data-confirm="Tham gia hàng chờ? Hệ thống sẽ tự động nhận suất cho bạn khi đến lượt." action="{{ route('employee.waitlist.store') }}">@csrf<div class="col"><label class="form-label small" for="waitlist_date">Ngày ăn</label><input class="form-control" id="waitlist_date" name="serve_date" type="date" value="{{ $publicStatus['date']->toDateString() }}" readonly required></div><div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Vào hàng chờ</button></div></form>
                @elseif ($publicStatus && $publicStatus['has_meal'])
                    <a class="btn btn-outline-primary mb-3" href="{{ route('employee.screens.show', ['screen'=>'menu', 'date'=>$publicStatus['date']->toDateString()]) }}#upcoming-meals">Xem suất và QR của tôi</a>
                @endif
                @forelse($waitlists as $entry)<div class="d-flex justify-content-between align-items-center border-top py-2" data-filter-item data-filter-date="{{ $entry->serve_date->toDateString() }}"><span>{{ $entry->serve_date->format('d/m/Y') }} · {{ $entry->shift === 'lunch' ? 'Bữa trưa' : $entry->shift }}@if ($publicStatus && $entry->serve_date->isSameDay($publicStatus['date']) && $publicStatus['my_position']) · Thứ tự chờ: {{ $publicStatus['my_position'] }}@endif</span><form method="POST" data-confirm="Rút khỏi hàng chờ? Nếu tham gia lại, bạn sẽ xếp cuối hàng." action="{{ route('employee.waitlist.destroy', $entry) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">Rút khỏi hàng chờ</button></form></div>@empty<p class="text-muted small mb-0">Bạn chưa có mục chờ nào.</p>@endforelse
            </div></section></div>
    @else
<section id="transfer-sent" class="card portal-panel" data-list-filter><div class="card-header portal-panel-heading"><div class="portal-panel-heading-title"><span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-send-check"></i></span><span><strong>Yêu cầu đã gửi <span class="transfer-count">{{ $outgoing->count() }}</span></strong></span></div></div><div class="card-body">
                @if ($outgoing->isNotEmpty())<div class="mb-2"><label class="form-label small" for="outgoing_type">Hình thức nhượng</label><select class="form-select form-select-sm" id="outgoing_type" data-filter-control="type"><option value="all">Tất cả hình thức</option><option value="public">Công khai — ghép người chờ sớm nhất</option><option value="direct">Đích danh</option></select></div>@endif
                @forelse($outgoing as $transfer)<div class="d-flex justify-content-between align-items-center border-bottom py-2" data-filter-item data-filter-type="{{ $transfer->type }}"><span>{{ $transfer->mealRegistration->serve_date->format('d/m/Y') }} · {{ $transfer->type === 'public' ? 'Công khai' : 'Đích danh' }}<small class="d-block text-muted">{{ $transfer->status === 'waiting' ? 'Đang chờ ghép' : 'Chờ người nhận' }}</small>@if ($transfer->public_position)<small class="d-block text-primary">Thứ tự nhượng công khai: {{ $transfer->public_position }}</small>@endif</span><form method="POST" data-confirm="Xác nhận rút yêu cầu nhượng suất?" action="{{ route('employee.transfers.cancel', $transfer) }}">@csrf<button class="btn btn-sm btn-outline-danger">Rút yêu cầu</button></form></div>@empty<p class="text-muted small mb-0">Không có yêu cầu đang mở.</p>@endforelse
            </div></section>
    <section class="card portal-panel mt-3"><div class="card-body" data-list-filter>
        <h2 class="h5">Lịch sử nhượng và nhận</h2>
        <label for="history-transfer-status" class="form-label">Trạng thái</label>
        <select id="history-transfer-status" class="form-select mb-3" data-filter-control="status"><option value="all">Tất cả</option>@foreach (['waiting'=>'Chờ ghép', 'pending_accept'=>'Chờ xác nhận', 'completed'=>'Hoàn tất', 'cancelled'=>'Đã rút / đóng', 'rejected'=>'Bị từ chối', 'expired'=>'Hết hạn'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
        @forelse ($transferHistory as $transfer)
            <article class="border rounded-3 p-3 mb-2" data-filter-item data-filter-status="{{ $transfer->status }}">
                <div class="d-flex flex-wrap gap-2 justify-content-between"><strong>Suất trưa · {{ $transfer->mealRegistration->serve_date->format('d/m/Y') }}</strong><span class="badge text-bg-light border">{{ ['waiting'=>'Chờ ghép', 'pending_accept'=>'Chờ xác nhận', 'completed'=>'Hoàn tất', 'cancelled'=>'Đã rút / đóng', 'rejected'=>'Bị từ chối', 'expired'=>'Hết hạn'][$transfer->status] ?? $transfer->status }}</span></div>
                <p class="my-2">{{ $transfer->type === 'direct' ? 'Đích danh' : 'Công khai' }} · {{ $transfer->from_user_id === auth()->id() ? 'Bạn nhượng cho: '.($transfer->toUser?->full_name ?? 'Chưa có người nhận') : 'Nhận từ: '.($transfer->fromUser?->full_name ?? 'Nhân viên') }}</p>
                <details><summary>Chi tiết</summary><p class="small mt-2 mb-0">Gửi lúc {{ $transfer->created_at?->format('H:i d/m/Y') }} · Hạn {{ $transfer->expires_at->format('H:i d/m/Y') }}@if ($transfer->responded_at) · Xử lý lúc {{ $transfer->responded_at->format('H:i d/m/Y') }}@endif</p></details>
                @if ($transfer->to_user_id === auth()->id() && $transfer->receivedRegistration?->status === 'registered')<a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('employee.screens.show', ['screen'=>'menu', 'date'=>$transfer->mealRegistration->serve_date->toDateString()]) }}#upcoming-meals">Xem suất và QR</a>@endif
            </article>
        @empty<p class="text-muted">Chưa có giao dịch nhượng suất.</p>@endforelse
        @if ($transferHistory instanceof \Illuminate\Contracts\Pagination\Paginator){{ $transferHistory->appends(['tab'=>'requests'])->links() }}@endif
    </div></section>

    @endif
</div>
    <div class="modal fade" id="recipient-preview" tabindex="-1" aria-labelledby="recipient-preview-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="recipient-preview-title">Xác nhận người nhận</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div><div class="modal-body"><p>Suất trưa ngày <strong data-recipient-date></strong></p><dl class="row mb-0"><dt class="col-5">Họ tên</dt><dd class="col-7" data-recipient-name></dd><dt class="col-5">Mã nhân viên</dt><dd class="col-7" data-recipient-code></dd><dt class="col-5">Phòng ban</dt><dd class="col-7" data-recipient-department></dd></dl></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button><button type="button" class="btn btn-primary" data-recipient-confirm>Gửi lời mời</button></div></div></div></div>
    <script>
        document.querySelectorAll('[data-transfer-type]').forEach((select) => {
            const form = select.closest('form');
            const storeUrl = form.action;
            const recipient = form.querySelector('[data-transfer-recipient]');
            const input = recipient.querySelector('input');
            const updateRecipient = () => {
                const direct = select.value === 'direct';
                recipient.hidden = !direct;
                input.disabled = !direct;
                input.required = direct;
                form.action = direct ? form.dataset.previewUrl : storeUrl;
                if (direct) delete form.dataset.confirm;
                form.querySelector('button[type=submit]').textContent = direct ? 'Tra cứu người nhận' : 'Xác nhận nhượng công khai';
            };
            form.addEventListener('submit', (event) => {
                if (form.dataset.recipientConfirmed === 'true') { delete form.dataset.recipientConfirmed; return; }
                if (select.value === 'direct') {
                    event.preventDefault();
                    const data = new FormData(form);
                    fetch(form.dataset.previewUrl, {method: 'POST', body: data, headers: {Accept: 'application/json'}, credentials: 'same-origin'})
                        .then(async (response) => { const result = await response.json(); if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Không tra cứu được người nhận.'); return result; })
                        .then((result) => {
                            const dialog = document.getElementById('recipient-preview');
                            dialog.querySelector('[data-recipient-name]').textContent = result.full_name;
                            dialog.querySelector('[data-recipient-code]').textContent = result.employee_code;
                            dialog.querySelector('[data-recipient-department]').textContent = result.department;
                            dialog.querySelector('[data-recipient-date]').textContent = result.serve_date;
                            dialog.querySelector('[data-recipient-confirm]').onclick = () => { form.action = storeUrl; form.dataset.recipientConfirmed = 'true'; bootstrap.Modal.getInstance(dialog).hide(); form.requestSubmit(); };
                            bootstrap.Modal.getOrCreateInstance(dialog).show();
                        }).catch((error) => { if (window.AppToast) window.AppToast.show(error.message, 'error'); else alert(error.message); });
                    return;
                }
                form.dataset.confirm = 'Nhượng công khai? Suất sẽ được tự động chuyển cho người chờ hợp lệ sớm nhất.';
            });
            form.querySelectorAll('[data-offer-type]').forEach((button) => button.addEventListener('click', () => { select.value = button.dataset.offerType; updateRecipient(); }));
            form.closest('.transfer-meal-row').querySelector('[data-offer-public]')?.addEventListener('click', () => {
                select.value = 'public';
                updateRecipient();
                form.requestSubmit();
            });

            updateRecipient();
        });
    </script>
@endsection

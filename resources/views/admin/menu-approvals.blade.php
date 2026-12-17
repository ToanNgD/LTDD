@extends('layouts.app')

@section('title', 'Duyệt thực đơn | QLBA CPC1')

@section('content')
@use('App\Services\MenuApprovalQueueService')
@php
    $statusOptions = ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Không duyệt', 'expired' => 'Hết hạn duyệt', 'all' => 'Tất cả trạng thái'];
    $statusClasses = \App\Models\Menu::STATUS_CLASSES;
    $isFullAdmin = auth()->user()->hasRole('admin');
    $canReview = auth()->user()->hasRole('admin', 'admin_limited');
    $dateTime = fn ($value) => $value ? $value->format('H:i d/m/Y') : '—';
@endphp
<div class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow"><i class="bi bi-calendar2-check me-1"></i>Trung tâm quản trị</span>
            <h1 class="admin-page-title">Duyệt thực đơn</h1>
            <p class="admin-page-subtitle">Yêu cầu gửi duyệt thực đơn và đề xuất điều chỉnh của Bếp trong cùng một danh sách. Chọn "Xem chi tiết" để xem đầy đủ nội dung và lịch sử xử lý.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <span class="badge rounded-pill text-bg-warning fs-6">{{ $pendingMenus }} thực đơn chờ duyệt</span>
            <span class="badge rounded-pill text-bg-primary fs-6">{{ $pendingChanges }} đề xuất chờ duyệt</span>
        </div>
    </header>

    <section class="card admin-panel-card">
        <form method="GET" action="{{ route('admin.menu-approvals') }}" class="approval-filter-bar">
            <div class="approval-filter-search"><label class="form-label" for="approval_search">Tìm kiếm</label><input class="form-control" id="approval_search" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Món ăn, người gửi, lý do"></div>
            <div><label class="form-label" for="approval_status">Trạng thái</label><select class="form-select" id="approval_status" name="status">@foreach ($statusOptions as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? 'pending') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="approval_type">Loại yêu cầu</label><select class="form-select" id="approval_type" name="type"><option value="all">Tất cả loại</option>@foreach (MenuApprovalQueueService::TYPE_LABELS as $value => $label)<option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="approval_deadline">Hạn xử lý</label><select class="form-select" id="approval_deadline" name="deadline"><option value="">Tất cả</option>@foreach (MenuApprovalQueueService::DEADLINE_FILTERS as $value => $label)<option value="{{ $value }}" @selected(($filters['deadline'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="approval_from">Gửi từ ngày</label><input class="form-control" id="approval_from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div><label class="form-label" for="approval_to">Đến ngày</label><input class="form-control" id="approval_to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" min="{{ $filters['from'] ?? '' }}" data-min-message="Đến ngày phải sau hoặc bằng Từ ngày."></div>
            <div class="approval-filter-actions"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Lọc</button><a class="btn btn-outline-secondary" href="{{ route('admin.menu-approvals') }}">Đặt lại</a></div>
        </form>

        @if ($canReview)
            <div class="menu-list-toolbar px-3 py-2 border-top border-bottom">
                <button class="btn btn-success btn-sm" type="button" data-approve-selected disabled><i class="bi bi-check2-all me-1"></i>Duyệt các thực đơn đã chọn <span class="badge text-bg-light ms-1" data-approve-count>0</span></button>
                <span class="small text-muted">Chọn một hoặc nhiều thực đơn Chờ duyệt để phê duyệt cùng lúc. Từ chối thực hiện từng thực đơn kèm lý do. Sau 17:00 thứ Bảy, bản Chờ duyệt chuyển Hết hạn duyệt và áp dụng thực đơn dự phòng.</span>
            </div>
        @endif

        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0 approval-table">
                <thead><tr>
                    <th scope="col">@if ($canReview)<input class="form-check-input me-2" type="checkbox" aria-label="Chọn tất cả thực đơn chờ duyệt" data-approve-all>@endif Thời điểm gửi</th>
                    <th scope="col">Loại yêu cầu</th>
                    <th scope="col">Ngày áp dụng</th>
                    <th scope="col">Nội dung</th>
                    <th scope="col">Người gửi</th>
                    <th scope="col">Hạn xử lý</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                </tr></thead>
                <tbody>
                @forelse ($requests as $row)
                    @php
                        $key = $row['key'];
                        $isPending = $row['status'] === 'pending';
                        $model = $row['model'];
                        $overdue = $isPending && $row['deadline']->isPast();
                    @endphp
                    <tr>
                        <td class="text-nowrap">
                            @if ($canReview && $row['type'] === 'menu' && $isPending && ! $overdue)
                                <input class="form-check-input me-2" type="checkbox" aria-label="Chọn thực đơn {{ $row['serve_date']->format('d/m/Y') }}" data-approve-checkbox data-date="{{ $row['serve_date']->toDateString() }}" data-version="{{ $row['version'] }}" data-label="{{ \App\Support\VnDate::weekday($row['serve_date']).', '.$row['serve_date']->format('d/m/Y') }}">
                            @endif
                            <span class="fw-semibold">{{ $row['submitted_at']?->format('H:i') }}</span> <span>{{ $row['submitted_at']?->format('d/m/Y') }}</span>
                        </td>
                        <td><span class="badge {{ $row['type'] === 'menu' ? 'text-bg-light border' : 'text-bg-info' }}">{{ MenuApprovalQueueService::TYPE_LABELS[$row['type']] }}</span></td>
                        <td class="text-nowrap fw-semibold">{{ $row['serve_date']->format('d/m/Y') }}<small class="d-block fw-normal text-muted">{{ \App\Support\VnDate::weekday($row['serve_date']) }}</small></td>
                        <td>
                            <div class="pre-line approval-content">{{ $row['content'] ?: 'Chưa có món ăn' }}</div>
                            @if ($row['type'] === 'menu' && $model->is_late_submit)<span class="badge text-bg-warning mt-1">Gửi trễ hạn</span>@endif
                        </td>
                        <td>{{ $row['requester'] }}</td>
                        <td class="text-nowrap {{ $overdue ? 'text-danger fw-semibold' : '' }}">{{ $dateTime($row['deadline']) }}@if ($overdue)<small class="d-block">Đã quá hạn</small>@endif</td>
                        <td>
                            <span class="badge {{ $statusClasses[$row['status']] ?? 'text-bg-secondary' }}">{{ $row['status_label'] }}</span>
                            @if ($row['editing'])<small class="d-block text-muted">Bếp đang chỉnh sửa</small>@endif
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#detail-{{ $key }}"><i class="bi bi-eye me-1"></i>Xem chi tiết</button>
                                @if ($isPending && ! $overdue && ($row['type'] === 'menu' ? $canReview : $isFullAdmin))
                                    <button class="btn btn-success btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#approve-{{ $key }}"><i class="bi bi-check2 me-1"></i>Duyệt</button>
                                    <button class="btn btn-outline-danger btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#reject-{{ $key }}"><i class="bi bi-x-lg me-1"></i>Từ chối</button>
                                @endif
                            </div>

                            {{-- Xem chi tiết (UC-3.5 bước 3–4): đầy đủ nội dung, thời gian xử lý thực tế và lịch sử. --}}
                            <div class="modal fade" id="detail-{{ $key }}" tabindex="-1" aria-labelledby="detail-title-{{ $key }}" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
                                    <div class="modal-header"><h2 class="modal-title fs-5" id="detail-title-{{ $key }}">{{ MenuApprovalQueueService::TYPE_LABELS[$row['type']] }} – ngày {{ $row['serve_date']->format('d/m/Y') }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                    <div class="modal-body">
                                        <dl class="row approval-detail mb-0">
                                            <dt class="col-sm-4">Trạng thái</dt><dd class="col-sm-8"><span class="badge {{ $statusClasses[$row['status']] ?? 'text-bg-secondary' }}">{{ $row['status_label'] }}</span>@if ($row['editing']) <span class="small text-muted">(Bếp đang chỉnh sửa sau khi bị từ chối)</span>@endif</dd>
                                            <dt class="col-sm-4">Ngày áp dụng</dt><dd class="col-sm-8">{{ \App\Support\VnDate::weekday($row['serve_date']).', '.$row['serve_date']->format('d/m/Y') }}</dd>
                                            @if ($row['type'] === 'menu')
                                                <dt class="col-sm-4">Danh sách món ăn</dt><dd class="col-sm-8 pre-line">{{ $model->dishes ?: '—' }}</dd>
                                                <dt class="col-sm-4">Ghi chú</dt><dd class="col-sm-8 pre-line">{{ $model->note ?: '—' }}</dd>
                                                <dt class="col-sm-4">Người lập / gửi</dt><dd class="col-sm-8">{{ $row['requester'] }}</dd>
                                                <dt class="col-sm-4">Gửi duyệt lần đầu</dt><dd class="col-sm-8">{{ $dateTime($model->first_submitted_at) }}@if ($model->is_late_submit) <span class="badge text-bg-warning">Gửi trễ hạn</span>@endif</dd>
                                                <dt class="col-sm-4">Gửi duyệt gần nhất</dt><dd class="col-sm-8">{{ $dateTime($model->submitted_at) }}</dd>
                                                <dt class="col-sm-4">Hạn gửi lần đầu</dt><dd class="col-sm-8">{{ $dateTime($menuService->submissionDeadline($row['serve_date'])) }}</dd>
                                                <dt class="col-sm-4">Hạn phê duyệt</dt><dd class="col-sm-8">{{ $dateTime($row['deadline']) }}</dd>
                                            @else
                                                <dt class="col-sm-4">Món đang áp dụng</dt><dd class="col-sm-8 pre-line">{{ $model->original_dishes }}</dd>
                                                <dt class="col-sm-4">Món đề xuất</dt><dd class="col-sm-8 pre-line fw-semibold">{{ $model->proposed_dishes }}</dd>
                                                <dt class="col-sm-4">Lý do điều chỉnh</dt><dd class="col-sm-8 pre-line">{{ $model->reason }}</dd>
                                                <dt class="col-sm-4">Ghi chú</dt><dd class="col-sm-8 pre-line">{{ $model->proposed_note ?: '—' }}</dd>
                                                <dt class="col-sm-4">Người gửi</dt><dd class="col-sm-8">{{ $row['requester'] }}</dd>
                                                <dt class="col-sm-4">Thời điểm gửi</dt><dd class="col-sm-8">{{ $dateTime($row['submitted_at']) }}</dd>
                                                <dt class="col-sm-4">Hạn xử lý</dt><dd class="col-sm-8">{{ $dateTime($row['deadline']) }}</dd>
                                            @endif
                                            <dt class="col-sm-4">Thời gian xử lý thực tế</dt><dd class="col-sm-8">{{ $row['processed_at'] ? $dateTime($row['processed_at']) : 'Chưa xử lý' }}</dd>
                                            <dt class="col-sm-4">Người xử lý</dt><dd class="col-sm-8">{{ $row['processed_by'] ?? '—' }}</dd>
                                            @if ($row['reason'])<dt class="col-sm-4">Lý do từ chối / ghi chú xử lý</dt><dd class="col-sm-8 pre-line text-danger">{{ $row['reason'] }}</dd>@endif
                                        </dl>
                                        @if ($row['history'] !== [])
                                            <h3 class="h6 mt-3">Lịch sử xử lý</h3>
                                            <ol class="approval-history mb-0">
                                                @foreach ($row['history'] as $event)
                                                    <li><span class="text-muted">{{ $dateTime($event['at']) }}</span> – {{ $event['label'] }} ({{ $event['actor'] }})@if ($event['note'])<div class="small text-danger">Lý do: {{ $event['note'] }}</div>@endif</li>
                                                @endforeach
                                            </ol>
                                        @endif
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Đóng</button>
                                        @if ($isPending && ! $overdue && ($row['type'] === 'menu' ? $canReview : $isFullAdmin))
                                            <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#reject-{{ $key }}">Từ chối</button>
                                            <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#approve-{{ $key }}">Duyệt</button>
                                        @endif
                                    </div>
                                </div></div>
                            </div>

                            @if ($isPending && ! $overdue && ($row['type'] === 'menu' ? $canReview : $isFullAdmin))
                                @php
                                    $approveAction = $row['type'] === 'menu' ? route('admin.menus.approve', $row['serve_date']->toDateString()) : route('admin.menu-change-requests.review', $model);
                                    $rejectAction = $row['type'] === 'menu' ? route('admin.menus.reject', $row['serve_date']->toDateString()) : route('admin.menu-change-requests.review', $model);
                                    $reasonField = $row['type'] === 'menu' ? 'rejection_reason' : 'review_note';
                                    $rejectForm = 'reject-'.$key;
                                @endphp
                                <div class="modal fade" id="approve-{{ $key }}" tabindex="-1" aria-labelledby="approve-title-{{ $key }}" aria-hidden="true">
                                    <div class="modal-dialog"><div class="modal-content">
                                        <form method="POST" action="{{ $approveAction }}">
                                            @csrf
                                            @if ($row['type'] === 'menu')<input type="hidden" name="version" value="{{ $row['version'] }}">@else<input type="hidden" name="decision" value="approve">@endif
                                            <div class="modal-header"><h2 class="modal-title fs-5" id="approve-title-{{ $key }}">Xác nhận phê duyệt</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                            <div class="modal-body">
                                                <p class="mb-2">{{ $row['type'] === 'menu' ? 'Phê duyệt và công bố thực đơn ngày' : 'Phê duyệt đề xuất điều chỉnh thực đơn ngày' }} <strong>{{ $row['serve_date']->format('d/m/Y') }}</strong>?</p>
                                                @if ($row['type'] === 'change')
                                                    <div class="small text-muted mb-1">Món hiện tại</div>
                                                    <div class="readonly-value small mb-2">{{ $row['original'] }}</div>
                                                    <div class="small text-muted mb-1">Món đề xuất</div>
                                                @endif
                                                <div class="readonly-value small">{{ $row['content'] }}</div>
                                                @if ($row['type'] === 'change')<p class="small text-muted mt-2 mb-0">Thực đơn sẽ đổi sang món đề xuất; nhân viên đã đăng ký ngày này được thông báo.</p>@endif
                                            </div>
                                            <div class="modal-footer"><button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn btn-success" type="submit">Xác nhận</button></div>
                                        </form>
                                    </div></div>
                                </div>
                                <div class="modal fade" id="reject-{{ $key }}" tabindex="-1" aria-labelledby="reject-title-{{ $key }}" aria-hidden="true">
                                    <div class="modal-dialog"><div class="modal-content">
                                        <form method="POST" action="{{ $rejectAction }}">
                                            @csrf
                                            <input type="hidden" name="_form" value="{{ $rejectForm }}">
                                            @if ($row['type'] === 'menu')<input type="hidden" name="version" value="{{ $row['version'] }}">@else<input type="hidden" name="decision" value="reject">@endif
                                            <div class="modal-header"><h2 class="modal-title fs-5" id="reject-title-{{ $key }}">{{ $row['type'] === 'menu' ? 'Từ chối thực đơn' : 'Từ chối đề xuất điều chỉnh' }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                            <div class="modal-body">
                                                <dl class="row mb-2">
                                                    <dt class="col-4">Ngày áp dụng</dt><dd class="col-8">{{ \App\Support\VnDate::weekday($row['serve_date']).', '.$row['serve_date']->format('d/m/Y') }}</dd>
                                                    @if ($row['type'] === 'change')
                                                        <dt class="col-4">Món hiện tại</dt><dd class="col-8 pre-line">{{ $row['original'] }}</dd>
                                                    @endif
                                                    <dt class="col-4">{{ $row['type'] === 'menu' ? 'Danh sách món ăn' : 'Món đề xuất' }}</dt><dd class="col-8 pre-line">{{ $row['content'] }}</dd>
                                                    @if ($row['change_reason'])
                                                        <dt class="col-4">Lý do của Bếp</dt><dd class="col-8 pre-line">{{ $row['change_reason'] }}</dd>
                                                    @endif
                                                </dl>
                                                <label class="form-label" for="reason-{{ $key }}">Lý do từ chối</label>
                                                <textarea class="form-control" id="reason-{{ $key }}" name="{{ $reasonField }}" rows="3" maxlength="2000" data-required-message="Vui lòng nhập lý do từ chối." required>{{ old('_form') === $rejectForm ? old($reasonField) : '' }}</textarea>
                                            </div>
                                            <div class="modal-footer"><button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn btn-danger" type="submit">Xác nhận từ chối</button></div>
                                        </form>
                                    </div></div>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="admin-empty-cell"><i class="bi bi-calendar2-x"></i><span>{{ ($filters['status'] ?? 'pending') === 'pending' && empty($filters['search']) && empty($filters['type']) ? 'Không có thực đơn chờ phê duyệt.' : 'Không có yêu cầu phù hợp với bộ lọc.' }}</span></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="kitchen-menu-pagination border-top p-3">
            <span class="text-muted">{{ $requests->total() }} yêu cầu</span>
            {{ $requests->onEachSide(1)->links('pagination::bootstrap-5') }}
        </div>
    </section>

    @if ($canReview)
        <div class="modal fade" id="approve-selected-modal" tabindex="-1" aria-labelledby="approve-selected-title" aria-hidden="true" data-approve-selected-modal>
            <div class="modal-dialog"><div class="modal-content">
                <form method="POST" action="{{ route('admin.menus.approve-batch') }}" data-native-validation>
                    @csrf
                    <div class="modal-header"><h2 class="modal-title fs-5" id="approve-selected-title">Xác nhận phê duyệt</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                    <div class="modal-body">
                        <p class="mb-2">Phê duyệt và công bố thực đơn của các ngày sau? Hệ thống xử lý và báo kết quả từng ngày.</p>
                        <ul class="mb-0" data-approve-list></ul>
                    </div>
                    <div class="modal-footer"><button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn btn-success" type="submit">Xác nhận</button></div>
                </form>
            </div></div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const boxes = [...document.querySelectorAll('[data-approve-checkbox]')];
    const all = document.querySelector('[data-approve-all]');
    const button = document.querySelector('[data-approve-selected]');
    const count = document.querySelector('[data-approve-count]');
    const modalElement = document.querySelector('[data-approve-selected-modal]');
    if (!button || !modalElement) return;
    const refresh = () => {
        const selected = boxes.filter((box) => box.checked).length;
        count.textContent = String(selected);
        button.disabled = selected === 0;
        if (all) {
            all.checked = selected > 0 && selected === boxes.length;
            all.indeterminate = selected > 0 && selected < boxes.length;
            all.disabled = boxes.length === 0;
        }
    };
    boxes.forEach((box) => box.addEventListener('change', refresh));
    all?.addEventListener('change', () => { boxes.forEach((box) => { box.checked = all.checked; }); refresh(); });
    button.addEventListener('click', () => {
        const list = modalElement.querySelector('[data-approve-list]');
        list.replaceChildren();
        boxes.filter((box) => box.checked).forEach((box) => {
            const item = document.createElement('li');
            item.textContent = box.dataset.label;
            const date = document.createElement('input');
            date.type = 'hidden';
            date.name = 'dates[]';
            date.value = box.dataset.date;
            const version = document.createElement('input');
            version.type = 'hidden';
            version.name = `versions[${box.dataset.date}]`;
            version.value = box.dataset.version;
            item.append(date, version);
            list.append(item);
        });
        window.bootstrap?.Modal.getOrCreateInstance(modalElement).show();
    });
    refresh();
})();
</script>
@endpush

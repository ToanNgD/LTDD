{{--
    Màn Thực đơn của Bếp: UC-3.2 lập, UC-3.3 chỉnh sửa, UC-3.4 gửi duyệt (có hộp thoại xác nhận, chọn một hoặc nhiều ngày),
    UC-3.7 đề xuất điều chỉnh thực đơn đã duyệt.
--}}
@use('App\Models\Menu')
@use('App\Services\MenuService')
@php
    $window = $creationWindow;
    $menuStatusLabels = Menu::STATUS_LABELS;
    $menuStatusClasses = Menu::STATUS_CLASSES;
    $submitItem = fn (Menu $menu): array => [
        'date' => $menu->serve_date->toDateString(),
        'label' => \App\Support\VnDate::weekday($menu->serve_date).', '.$menu->serve_date->format('d/m/Y'),
        'dishes' => $menu->dishes,
        'late' => $menuService->isFirstSubmitLate($menu),
        'block' => $menuService->submitBlockReason($menu),
    ];
    $confirmItems = $confirmMenus->map($submitItem)->values();
    $menuResults = collect(session('menu_results', []))->filter(fn ($row) => is_array($row));
@endphp

@if ($menuResults->isNotEmpty())
    <section class="alert {{ $menuResults->every(fn ($row) => $row['ok']) ? 'alert-success' : 'alert-warning' }} mb-0" aria-label="Kết quả theo từng ngày">
        <strong class="d-block mb-1">Kết quả theo từng ngày</strong>
        <ul class="mb-0 ps-3">
            @foreach ($menuResults as $row)
                <li><i class="bi {{ $row['ok'] ? 'bi-check-circle text-success' : 'bi-x-circle text-danger' }} me-1"></i><strong>{{ $row['date'] ? \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') : 'Dòng chưa chọn ngày' }}:</strong> {{ $row['message'] }}</li>
            @endforeach
        </ul>
    </section>
@endif

<section class="card portal-panel menu-window-card">
    <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div>
            <div class="fw-semibold">Tuần được phép lập: {{ \App\Support\VnDate::label($window['start'], 'd/m', true) }} – {{ \App\Support\VnDate::label($window['end'], 'd/m/Y') }}</div>
            <div class="small text-muted">Hạn gửi lần đầu: 17:00 {{ \App\Support\VnDate::label($window['soft_deadline'], 'd/m', true) }} · Hạn chốt: 17:00 {{ \App\Support\VnDate::label($window['hard_deadline'], 'd/m', true) }}</div>
        </div>
        <div class="menu-create-actions">
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#menu-batch-modal" @disabled(! $window['open'])><i class="bi bi-calendar2-plus me-2"></i>Lập thực đơn</button>
            <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#menu-import-modal" @disabled(! $window['open'])><i class="bi bi-upload me-2"></i>Nhập từ tệp</button>
        </div>
    </div>
    @if (! $window['open'])
        <div class="alert alert-danger rounded-0 mb-0 border-0 border-top">{{ MenuService::MSG_CREATE_CLOSED }}</div>
    @elseif (now()->greaterThan($window['soft_deadline']))
        <div class="alert alert-warning rounded-0 mb-0 border-0 border-top">{{ MenuService::MSG_SOFT_LATE }}</div>
    @endif
</section>

@if ($window['open'])
    <div class="modal fade menu-batch-modal" id="menu-batch-modal" tabindex="-1" aria-labelledby="menu-batch-title" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-lg-down">
            <div class="modal-content">
                <div class="modal-header"><h2 class="modal-title fs-5" id="menu-batch-title">Lập thực đơn</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng biểu mẫu"></button></div>
                <div class="modal-body">@include('menus.batch-form', ['inModal' => true, 'creationWindow' => $window])</div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="menu-import-modal" tabindex="-1" aria-labelledby="menu-import-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('kitchen.menus.import.preview') }}" enctype="multipart/form-data" data-menu-import>
                    @csrf
                    <input type="hidden" name="_form" value="menu-import">
                    <div class="modal-header"><h2 class="modal-title fs-5" id="menu-import-title">Nhập thực đơn từ tệp</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng biểu mẫu"></button></div>
                    <div class="modal-body p-4">
                        <label for="menu-import-file" class="form-label">Tệp CSV hoặc Excel XLSX (tối đa 2 MB)</label>
                        <div class="menu-import-picker">
                            <input id="menu-import-file" type="file" name="file" accept=".csv,.xlsx" data-label="tệp thực đơn" required>
                            <div aria-hidden="true"><i class="bi bi-cloud-arrow-up"></i><strong data-import-filename>Chọn hoặc kéo thả tệp vào đây</strong></div>
                        </div>
                        <p class="small text-muted mt-3 mb-0">Tệp gồm 3 cột: ngay (năm-tháng-ngày), mon_an (các món cách nhau bằng dấu chấm phẩy hoặc xuống dòng), ghi_chu. Hệ thống cho xem trước, chưa lưu ngay.</p>
                        <div class="menu-import-templates mt-3">
                            <a href="{{ route('kitchen.menus.import.template') }}" class="btn btn-outline-secondary"><i class="bi bi-filetype-csv me-2"></i>Tải mẫu CSV</a>
                            <a href="{{ route('kitchen.menus.import.template', ['format' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-2"></i>Tải mẫu Excel</a>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-primary">Xem trước<i class="bi bi-arrow-right ms-2"></i></button></div>
                </form>
            </div>
        </div>
    </div>
@endif

@if ($editMenu)
    @php
        $canChangeDate = ! $editMenu->wasEverSubmitted();
        $dayLocked = $canChangeDate && $menuService->isPastHardDeadline($editMenu->serve_date);
    @endphp
    <div class="modal fade" id="kitchen-menu-modal" tabindex="-1" aria-labelledby="kitchen-menu-title" aria-hidden="true" data-edit-menu-modal data-list-url="{{ route('kitchen.screens.show', 'menu') }}">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" action="{{ route('kitchen.menus.update', $editMenu->serve_date->toDateString()) }}" id="kitchenMenuForm" data-edit-menu-form data-original-date="{{ $editMenu->serve_date->toDateString() }}" data-day-locked="{{ $dayLocked ? '1' : '0' }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form" value="edit-menu">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="kitchen-menu-title">Chỉnh sửa thực đơn ngày {{ $editMenu->serve_date->format('d/m/Y') }}</h2>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>
                    <div class="modal-body row g-3">
                        @if ($editMenu->reject_reason)
                            <div class="col-12">
                                <div class="alert alert-danger mb-0">
                                    <strong class="d-block"><i class="bi bi-exclamation-octagon me-1"></i>Lý do từ chối của Admin</strong>
                                    <div class="pre-line">{{ $editMenu->reject_reason }}</div>
                                </div>
                            </div>
                        @endif
                        <div class="col-md-6">
                            @if ($canChangeDate)
                                <label for="menu_date" class="form-label">Ngày áp dụng</label>
                                <input id="menu_date" class="form-control {{ $dayLocked && ! $errors->has('menu_date') ? 'is-invalid' : '' }}" type="date" name="menu_date" min="{{ $window['start']->toDateString() }}" max="{{ $window['end']->toDateString() }}" value="{{ old('menu_date', $editMenu->serve_date->toDateString()) }}" data-min-message="{{ MenuService::MSG_OUTSIDE_WEEK }}" data-max-message="{{ MenuService::MSG_OUTSIDE_WEEK }}" required>
                                @if ($dayLocked && ! $errors->has('menu_date'))
                                    <div class="invalid-feedback d-block" data-day-locked-message>{{ MenuService::MSG_DAY_LOCKED }}</div>
                                @endif
                                <div class="form-text">Bản nháp chưa từng gửi duyệt được đổi sang ngày phục vụ khác của tuần {{ $window['start']->format('d/m') }} – {{ $window['end']->format('d/m') }} nếu ngày đó chưa có thực đơn.</div>
                            @else
                                <span class="form-label d-block">Ngày áp dụng</span>
                                <div class="readonly-value">{{ \App\Support\VnDate::weekday($editMenu->serve_date).', '.$editMenu->serve_date->format('d/m/Y') }}</div>
                                <div class="form-text">Thực đơn đã từng gửi duyệt giữ nguyên ngày áp dụng và lịch sử gửi duyệt.</div>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <span class="form-label d-block">Trạng thái</span>
                            <div class="readonly-value">{{ $editMenu->statusLabel() }}</div>
                        </div>
                        <div class="col-12">
                            <label for="dishes" class="form-label">Danh sách món ăn</label>
                            <textarea id="dishes" class="form-control" name="dishes" rows="5" maxlength="5000" placeholder="Mỗi món một dòng">{{ old('dishes', $editMenu->dishes) }}</textarea>
                            <div class="form-text">Mỗi món một dòng. Có thể để trống khi lưu nháp; bắt buộc khi gửi duyệt.</div>
                        </div>
                        <div class="col-12">
                            <label for="kitchen_notes" class="form-label">Ghi chú <span class="text-muted fw-normal">(không bắt buộc)</span></label>
                            <textarea id="kitchen_notes" class="form-control" name="kitchen_notes" rows="2" maxlength="5000">{{ old('kitchen_notes', $editMenu->note) }}</textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Hủy</button>
                        <button class="btn btn-outline-primary" type="submit" name="intent" value="save"><i class="bi bi-save me-1"></i>Lưu nháp</button>
                        <button class="btn btn-primary" type="submit" name="intent" value="submit" data-edit-submit @disabled($dayLocked)>Gửi duyệt<i class="bi bi-send ms-2"></i></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

<div class="modal fade" id="menu-submit-confirm" tabindex="-1" aria-labelledby="menu-submit-confirm-title" aria-hidden="true" data-submit-confirm
     data-initial-items="{{ json_encode($confirmItems, JSON_UNESCAPED_UNICODE) }}" data-soft-late-message="{{ MenuService::MSG_SOFT_LATE }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" action="{{ route('kitchen.menus.submit-batch') }}" data-native-validation>
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="menu-submit-confirm-title">Xác nhận gửi duyệt thực đơn</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Kiểm tra ngày áp dụng và danh sách món ăn trước khi gửi Admin duyệt. Chọn "Hủy" để giữ các thực đơn ở trạng thái Nháp; Admin không nhận thông báo.</p>
                    <div class="d-flex flex-column gap-2" data-submit-list></div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Hủy</button>
                    <button class="btn btn-primary" type="submit" data-submit-confirm-button>Xác nhận gửi duyệt</button>
                </div>
            </form>
        </div>
    </div>
</div>

<section class="card portal-panel kitchen-menu-list" aria-label="Danh sách thực đơn" data-menu-list>
    <form method="GET" action="{{ route('kitchen.screens.show', 'menu') }}" class="kitchen-menu-filters p-3 border-bottom">
        <div><label class="form-label" for="menu_date_from">Từ ngày</label><input class="form-control" id="menu_date_from" type="date" name="date_from" value="{{ request('date_from') }}" max="{{ request('date_to') }}" data-max-message="Từ ngày phải trước hoặc bằng Đến ngày."></div>
        <div><label class="form-label" for="menu_date_to">Đến ngày</label><input class="form-control" id="menu_date_to" type="date" name="date_to" value="{{ request('date_to') }}" min="{{ request('date_from') }}" data-min-message="Đến ngày phải sau hoặc bằng Từ ngày."></div>
        <div><label class="form-label" for="menu_status">Trạng thái</label><select class="form-select" id="menu_status" name="status"><option value="">Tất cả trạng thái</option>@foreach ($menuStatusLabels as $status => $label)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $label }}</option>@endforeach</select></div>
        <div><label class="form-label" for="menu_sort">Sắp xếp</label><select class="form-select" id="menu_sort" name="sort">@foreach (['date_desc' => 'Ngày: mới đến cũ', 'date_asc' => 'Ngày: cũ đến mới'] as $value => $label)<option value="{{ $value }}" @selected(request('sort', 'date_desc') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Lọc</button><a class="btn btn-outline-secondary" href="{{ route('kitchen.screens.show', 'menu') }}">Đặt lại</a></div>
    </form>
    <div class="menu-list-toolbar px-3 py-2 border-bottom">
        <button class="btn btn-primary btn-sm" type="button" data-submit-selected disabled><i class="bi bi-send me-1"></i>Gửi duyệt các ngày đã chọn <span class="badge text-bg-light ms-1" data-selected-count>0</span></button>
        <span class="small text-muted">Chọn một hoặc nhiều thực đơn Nháp/Không duyệt còn hạn để gửi duyệt cùng lúc.</span>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0 kitchen-menu-table">
            <thead><tr><th scope="col" class="text-center"><input class="form-check-input" type="checkbox" aria-label="Chọn tất cả thực đơn gửi duyệt được" data-select-all-submit></th><th scope="col">Ngày áp dụng</th><th scope="col">Món ăn / Ghi chú</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
            <tbody>
            @forelse ($menus as $menu)
                @php
                    $item = $submitItem($menu);
                    $editBlock = $menuService->editBlockReason($menu);
                    $isOpenStatus = in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED], true);
                    $deadlineBlocked = $isOpenStatus && in_array($item['block'], [MenuService::MSG_SUBMIT_CLOSED, MenuService::MSG_DAY_LOCKED], true);
                @endphp
                <tr class="{{ $deadlineBlocked ? 'menu-row-locked' : '' }}">
                    <td class="text-center">
                        @if ($item['block'] === null)
                            <input class="form-check-input" type="checkbox" aria-label="Chọn thực đơn {{ $menu->serve_date->format('d/m/Y') }}" data-submit-checkbox data-submit-item="{{ json_encode($item, JSON_UNESCAPED_UNICODE) }}">
                        @endif
                    </td>
                    <td class="text-nowrap fw-semibold {{ $deadlineBlocked ? 'text-danger' : '' }}">{{ $menu->serve_date->format('d/m/Y') }}<small class="d-block fw-normal text-muted">{{ \App\Support\VnDate::weekday($menu->serve_date) }}</small></td>
                    <td>
                        <div class="pre-line">{{ $menu->dishes ?: 'Chưa có món ăn' }}</div>
                        @if ($menu->note)<div class="text-muted mt-1 pre-line">Ghi chú: {{ $menu->note }}</div>@endif
                        @if ($menu->reject_reason)<div class="text-danger mt-1 pre-line">Lý do từ chối{{ $menu->status === 'draft' ? ' (lần trước)' : '' }}: {{ $menu->reject_reason }}</div>@endif
                    </td>
                    <td>
                        <span class="badge rounded-pill {{ $menuStatusClasses[$menu->status] ?? 'text-bg-light' }}">{{ $menuStatusLabels[$menu->status] ?? $menu->status }}</span>
                        @if ($menu->is_late_submit)<span class="badge text-bg-warning ms-1" title="Lần gửi duyệt thành công đầu tiên sau 17:00 thứ Năm">Gửi trễ hạn</span>@endif
                        @if (in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED, Menu::STATUS_PENDING], true))
                            <div class="small mt-1 text-muted">Hạn gửi lần đầu: 17:00 {{ $menuService->submissionDeadline($menu->serve_date)->format('d/m') }} · Hạn chốt: 17:00 {{ $menuService->approvalDeadline($menu->serve_date)->format('d/m') }}</div>
                        @endif
                        @if ($isOpenStatus && $item['block'] === null && $item['late'])
                            <div class="small mt-1 menu-warning-orange">{{ MenuService::MSG_SOFT_LATE }}</div>
                        @endif
                        @if ($isOpenStatus && $item['block'] !== null)
                            <div class="small mt-1 {{ $deadlineBlocked ? 'text-danger fw-semibold' : 'text-danger' }}">{{ $item['block'] }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="d-flex gap-2 flex-wrap">
                        @if ($isOpenStatus && $editBlock === null)
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => $menu->serve_date->toDateString()] + request()->only(['date_from', 'date_to', 'status', 'sort', 'page'])) }}">Sửa</a>
                        @endif
                        @if ($item['block'] === null)
                            <button class="btn btn-sm btn-outline-primary" type="button" data-submit-one="{{ $menu->serve_date->toDateString() }}">{{ $menu->status === Menu::STATUS_REJECTED ? 'Gửi duyệt lại' : 'Gửi duyệt' }}</button>
                        @endif
                        @if ($menu->status === Menu::STATUS_APPROVED)
                            @php($changeBlock = $menuService->canRequestChange($menu))
                            @php($pendingChange = $menu->changeRequests->firstWhere('status', 'pending'))
                            @if ($pendingChange)
                                <span class="small text-warning">Đề xuất điều chỉnh đang chờ duyệt (hạn xử lý {{ $pendingChange->expires_at?->format('H:i d/m') }})</span>
                            @elseif ($changeBlock === null)
                                @php($crForm = 'change-request-'.$menu->id)
                                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#change-request-{{ $menu->id }}">Đề xuất điều chỉnh</button>
                                <div class="modal fade" id="change-request-{{ $menu->id }}" tabindex="-1" aria-labelledby="change-request-title-{{ $menu->id }}" aria-hidden="true">
                                    <div class="modal-dialog modal-lg"><div class="modal-content">
                                        <form method="POST" action="{{ route('kitchen.menus.change-requests.store', $menu) }}">
                                            @csrf
                                            <input type="hidden" name="_form" value="{{ $crForm }}">
                                            <input type="hidden" name="original_dishes" value="{{ $menu->dishes }}">
                                            <div class="modal-header"><h2 class="modal-title fs-5" id="change-request-title-{{ $menu->id }}">Đề xuất điều chỉnh thực đơn {{ $menu->serve_date->format('d/m/Y') }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                            <div class="modal-body row g-3">
                                                <div class="col-md-6"><span class="form-label d-block">Ngày áp dụng</span><div class="readonly-value">{{ \App\Support\VnDate::weekday($menu->serve_date).', '.$menu->serve_date->format('d/m/Y') }}</div></div>
                                                <div class="col-md-6"><span class="form-label d-block">Hạn gửi đề xuất</span><div class="readonly-value">{{ $menuService->changeRequestSubmitDeadline($menu->serve_date)->format('H:i d/m/Y') }}</div></div>
                                                <div class="col-12"><span class="form-label d-block">Danh sách món ăn hiện tại</span><div class="readonly-value">{{ $menu->dishes }}</div></div>
                                                <div class="col-12"><label class="form-label" for="proposed-{{ $menu->id }}">Danh sách món ăn đề xuất</label><textarea id="proposed-{{ $menu->id }}" class="form-control" name="proposed_dishes" rows="4" maxlength="5000" data-required-message="Vui lòng nhập danh sách món ăn đề xuất." required>{{ old('_form') === $crForm ? old('proposed_dishes') : $menu->dishes }}</textarea><div class="form-text">Mỗi món một dòng; phải khác danh sách hiện tại.</div></div>
                                                <div class="col-12"><label class="form-label" for="reason-{{ $menu->id }}">Lý do điều chỉnh</label><textarea id="reason-{{ $menu->id }}" class="form-control" name="reason" rows="2" maxlength="2000" data-required-message="Vui lòng nhập lý do điều chỉnh." required>{{ old('_form') === $crForm ? old('reason') : '' }}</textarea></div>
                                                <div class="col-12"><label class="form-label" for="cr-note-{{ $menu->id }}">Ghi chú <span class="text-muted fw-normal">(không bắt buộc)</span></label><textarea id="cr-note-{{ $menu->id }}" class="form-control" name="proposed_note" rows="2" maxlength="2000">{{ old('_form') === $crForm ? old('proposed_note') : '' }}</textarea></div>
                                            </div>
                                            <div class="modal-footer"><button class="btn btn-outline-secondary me-auto" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary" type="submit">Gửi đề xuất</button></div>
                                        </form>
                                    </div></div>
                                </div>
                            @else
                                <span class="small text-muted">{{ $changeBlock }}</span>
                            @endif
                            @foreach ($menu->changeRequests->where('status', '!=', 'pending')->take(1) as $lastChange)
                                <div class="small text-muted w-100">Đề xuất gần nhất: {{ $changeRequestStatusLabels[$lastChange->status] ?? $lastChange->status }}{{ $lastChange->review_note ? ' – '.$lastChange->review_note : '' }}</div>
                            @endforeach
                        @elseif ($menu->status === Menu::STATUS_PENDING)
                            <span class="small text-muted">Đang chờ Admin phê duyệt</span>
                        @elseif ($isOpenStatus && $editBlock !== null)
                            <span class="small text-muted">{{ $editBlock }}</span>
                        @elseif ($menu->status === Menu::STATUS_EXPIRED)
                            <span class="small text-muted">Đã hết thời hạn chỉnh sửa thực đơn.</span>
                        @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">Không có thực đơn phù hợp.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="kitchen-menu-pagination border-top p-3">
        <span class="text-muted">{{ $menus->total() }} thực đơn</span>
        {{ $menus->onEachSide(1)->links('pagination::bootstrap-5') }}
    </div>
</section>

@push('scripts')
    <script src="{{ asset('js/kitchen-menus.js') }}?v={{ filemtime(public_path('js/kitchen-menus.js')) }}" defer></script>
@endpush

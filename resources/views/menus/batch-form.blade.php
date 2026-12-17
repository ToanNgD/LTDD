{{--
    UC-3.2 Lập thực đơn: chỉ chọn ngày phục vụ thuộc tuần kế tiếp, chưa có thực đơn. Lưu Nháp từng ngày hợp lệ;
    "Lưu và gửi duyệt" lưu trước rồi mở hộp thoại xác nhận gửi duyệt (UC-3.4).
--}}
@php
    $window = $creationWindow;
    $availableDays = collect($window['days'])->where('status', 'available')->values();
    $initialRows = old('menus', $batchRows ?? null);
    $initialRows = is_array($initialRows) ? array_values(array_filter($initialRows, 'is_array')) : [];
    if ($initialRows === []) {
        $initialRows = [['menu_date' => $availableDays->first()['date'] ?? '']];
    }
    $rowErrors = $rowErrors ?? [];
@endphp
<form method="POST" action="{{ route('kitchen.menus.batch.store') }}" data-menu-batch class="menu-batch-form"
      data-week-start="{{ $window['start']->toDateString() }}" data-week-end="{{ $window['end']->toDateString() }}"
      data-week-days="{{ json_encode($window['days'], JSON_UNESCAPED_UNICODE) }}"
      data-outside-message="{{ \App\Services\MenuService::MSG_OUTSIDE_WEEK }}">
    @csrf
    <input type="hidden" name="_form" value="menu-batch">
    <div class="menu-batch-toolbar">
        <div class="menu-batch-week">
            <span class="form-label d-block">Tuần áp dụng</span>
            <div class="readonly-value">{{ \App\Support\VnDate::label($window['start'], 'd/m') }} – {{ \App\Support\VnDate::label($window['end'], 'd/m/Y') }}</div>
            <div class="form-text">Chỉ lập cho tuần kế tiếp. Hạn gửi lần đầu 17:00 {{ \App\Support\VnDate::label($window['soft_deadline'], 'd/m', true) }}, hạn chốt 17:00 {{ \App\Support\VnDate::label($window['hard_deadline'], 'd/m', true) }}.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="menu-batch-count" data-batch-count>{{ count($initialRows) }} ngày</span>
            <button type="button" class="btn btn-outline-primary" data-batch-week-fill><i class="bi bi-calendar-week me-2"></i>Tạo cả tuần</button>
            <button type="button" class="btn btn-outline-primary" data-batch-add><i class="bi bi-plus-lg me-2"></i>Thêm ngày</button>
        </div>
    </div>
    <div class="menu-week-days" aria-label="Tình trạng các ngày trong tuần áp dụng">
        @foreach ($window['days'] as $day)
            <button type="button" class="menu-week-day is-{{ $day['status'] }}" data-week-day="{{ $day['date'] }}" @disabled($day['status'] !== 'available') title="{{ $day['message'] ?? 'Bấm để thêm ngày này' }}">
                @php($weekDay = \Illuminate\Support\Carbon::parse($day['date']))
                <strong>{{ \App\Support\VnDate::short($weekDay) }} {{ $weekDay->format('d/m') }}</strong>
                <span>{{ match ($day['status']) { 'available' => 'Còn trống', 'closed' => 'Không phục vụ', default => 'Đã có thực đơn' } }}</span>
            </button>
        @endforeach
    </div>
    <p class="small text-muted mb-2">"Tạo cả tuần" tạo dòng cho mọi ngày phục vụ còn trống trong tuần (mặc định thứ Hai đến thứ Bảy, trừ ngày nghỉ và ngày đã có thực đơn). Bấm vào ngày còn trống ở trên để thêm riêng ngày đó.</p>
    <div class="table-responsive menu-batch-grid">
        <table class="table align-middle menu-batch-table mb-0">
            <thead><tr><th scope="col" class="text-center">STT</th><th scope="col"><label class="form-label mb-0" for="menu-row-date-0" data-label-text="Ngày áp dụng">Ngày áp dụng</label></th><th scope="col">Danh sách món ăn</th><th scope="col">Ghi chú <span class="text-muted fw-normal">(không bắt buộc)</span></th><th scope="col"><span class="visually-hidden">Thao tác</span></th></tr></thead>
            <tbody data-batch-rows>
                @foreach ($initialRows as $index => $row)
                    @php($dateError = $errors->first('menus.'.$index.'.menu_date') ?: ($rowErrors[$index] ?? null))
                    <tr>
                        <td class="text-center text-muted" data-row-number>{{ $index + 1 }}</td>
                        <td>
                            <input type="date" class="form-control {{ $dateError ? 'is-invalid' : '' }}" id="menu-row-date-{{ $index }}" name="menus[{{ $index }}][menu_date]" min="{{ $window['start']->toDateString() }}" max="{{ $window['end']->toDateString() }}" value="{{ $row['menu_date'] ?? '' }}" data-date-input data-label="Ngày áp dụng" data-min-message="{{ \App\Services\MenuService::MSG_OUTSIDE_WEEK }}" data-max-message="{{ \App\Services\MenuService::MSG_OUTSIDE_WEEK }}" required>
                            @if ($dateError)<div class="invalid-feedback d-block" data-server-feedback>{{ $dateError }}</div>@endif
                        </td>
                        <td><textarea class="form-control" name="menus[{{ $index }}][dishes]" rows="3" maxlength="5000" aria-label="Danh sách món ăn" placeholder="Mỗi món một dòng, ví dụ:&#10;Cơm trắng&#10;Cá kho&#10;Canh cải">{{ $row['dishes'] ?? '' }}</textarea></td>
                        <td><textarea class="form-control" name="menus[{{ $index }}][kitchen_notes]" rows="3" maxlength="5000" aria-label="Ghi chú" placeholder="Không bắt buộc">{{ $row['kitchen_notes'] ?? '' }}</textarea></td>
                        <td><button type="button" class="btn btn-outline-danger menu-row-remove" data-batch-remove aria-label="Xóa ngày" title="Xóa ngày"><i class="bi bi-trash3"></i></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="small text-muted mt-2 mb-0">Danh sách món ăn có thể để trống khi lưu nháp, bắt buộc khi gửi duyệt. Ngày không hợp lệ sẽ không được lưu; các ngày hợp lệ khác vẫn được lưu.</p>
    <div class="menu-batch-footer">
        @if ($inModal ?? false)
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        @else
            <a href="{{ route('kitchen.screens.show', 'menu') }}" class="btn btn-outline-secondary">Hủy</a>
        @endif
        <div class="d-flex gap-2 flex-wrap"><button type="submit" class="btn btn-outline-primary" name="submit_now" value="0">Lưu nháp</button><button type="submit" class="btn btn-primary" name="submit_now" value="1">Lưu và gửi duyệt<i class="bi bi-send ms-2"></i></button></div>
    </div>
</form>
@push('scripts')
    <script src="{{ asset('js/menu-batch.js') }}?v={{ filemtime(public_path('js/menu-batch.js')) }}" defer></script>
@endpush

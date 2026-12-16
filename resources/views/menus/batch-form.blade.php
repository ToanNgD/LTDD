@php
    $initialRows = old('menus', $batchRows ?? [['menu_date' => today()->addDay()->toDateString()]]);
    $initialRows = is_array($initialRows) ? array_values(array_filter($initialRows, 'is_array')) : [];
    if ($initialRows === []) {
        $initialRows = [['menu_date' => today()->addDay()->toDateString()]];
    }
@endphp
<form method="POST" action="{{ route('kitchen.menus.batch.store') }}" data-menu-batch class="menu-batch-form">
    @csrf
    <div class="menu-batch-toolbar">
        <div class="menu-batch-week">
            <label class="form-label" for="batch-week">Tuần áp dụng</label>
            <div class="input-group"><input type="date" id="batch-week" class="form-control" value="{{ now()->next('Monday')->toDateString() }}" data-batch-week><button type="button" class="btn btn-outline-primary" data-batch-week-fill>Tạo 7 ngày</button></div>
        </div>
        <div class="d-flex align-items-center gap-3"><span class="menu-batch-count" data-batch-count>{{ count($initialRows) }} ngày</span><button type="button" class="btn btn-outline-primary" data-batch-add><i class="bi bi-plus-lg me-2"></i>Thêm ngày</button></div>
    </div>
    <div class="table-responsive menu-batch-grid">
        <table class="table align-middle menu-batch-table mb-0">
            <thead><tr><th scope="col" class="text-center">STT</th><th scope="col">Ngày áp dụng</th><th scope="col">Danh sách món ăn</th><th scope="col">Ghi chú</th><th scope="col">Chi phí dự kiến (đ)</th><th scope="col"><span class="visually-hidden">Thao tác</span></th></tr></thead>
            <tbody data-batch-rows>
                @foreach ($initialRows as $index => $row)
                    <tr>
                        <td class="text-center text-muted" data-row-number>{{ $index + 1 }}</td>
                        <td><input type="date" class="form-control" name="menus[{{ $index }}][menu_date]" min="{{ today()->toDateString() }}" value="{{ $row['menu_date'] ?? '' }}" aria-label="Ngày áp dụng" required></td>
                        <td><textarea class="form-control" name="menus[{{ $index }}][dishes]" rows="3" maxlength="5000" aria-label="Danh sách món ăn" placeholder="Nhập món ăn…">{{ $row['dishes'] ?? '' }}</textarea></td>
                        <td><textarea class="form-control" name="menus[{{ $index }}][kitchen_notes]" rows="3" maxlength="5000" aria-label="Ghi chú" placeholder="Ghi chú">{{ $row['kitchen_notes'] ?? '' }}</textarea></td>
                        <td><input type="number" class="form-control" name="menus[{{ $index }}][estimated_cost]" value="{{ $row['estimated_cost'] ?? '' }}" min="0" max="9999999999.99" step="0.01" aria-label="Chi phí dự kiến" placeholder="0"></td>
                        <td><button type="button" class="btn btn-outline-danger menu-row-remove" data-batch-remove aria-label="Xóa ngày" title="Xóa ngày"><i class="bi bi-trash3"></i></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="menu-batch-footer">
        @if ($inModal ?? false)
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        @else
            <a href="{{ route('kitchen.screens.show', 'menu') }}" class="btn btn-outline-secondary">Quay lại</a>
        @endif
        <div class="d-flex gap-2 flex-wrap"><button type="submit" class="btn btn-outline-primary" name="submit_now" value="0">Lưu nháp</button><button type="submit" class="btn btn-primary" name="submit_now" value="1">Lưu và gửi duyệt<i class="bi bi-send ms-2"></i></button></div>
    </div>
</form>
@push('scripts')
    <script src="{{ asset('js/menu-batch.js') }}?v={{ filemtime(public_path('js/menu-batch.js')) }}" defer></script>
@endpush

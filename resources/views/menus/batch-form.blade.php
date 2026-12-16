<form method="POST" action="{{ route('kitchen.menus.batch.store') }}" data-menu-batch>
    @csrf
    <div class="d-flex gap-2 align-items-end flex-wrap mb-3">
        <div><label class="form-label" for="batch-week">Tuần áp dụng (chọn một ngày trong tuần)</label><input type="date" id="batch-week" class="form-control" value="{{ now()->next('Monday')->toDateString() }}" data-batch-week></div>
        <button type="button" class="btn btn-outline-primary" data-batch-week-fill>Tạo 7 dòng theo tuần</button>
        <button type="button" class="btn btn-outline-secondary" data-batch-add>Thêm ngày</button>
    </div>
    <p class="small text-muted">Mỗi dòng là một thực đơn trưa độc lập, tối đa 31 ngày. Hạn gửi mềm: thứ Năm 17:00; hạn duyệt mềm: thứ Bảy 17:00 trước tuần áp dụng. Trễ hạn được ghi nhận và cảnh báo. Nháp có thể để trống món; phải bổ sung trước khi gửi duyệt.</p>
    <div class="table-responsive">
        <table class="table align-middle menu-batch-table"><thead><tr><th>Ngày áp dụng</th><th>Món ăn</th><th>Ghi chú</th><th>Chi phí dự kiến</th><th></th></tr></thead>
            <tbody data-batch-rows>
                @foreach (old('menus', $batchRows ?? [['menu_date' => today()->addDay()->toDateString()]]) as $index => $row)
                    <tr>
                        <td><input type="date" class="form-control" name="menus[{{ $index }}][menu_date]" min="{{ today()->toDateString() }}" value="{{ $row['menu_date'] ?? '' }}" aria-label="Ngày áp dụng" required></td>
                        <td><textarea class="form-control" name="menus[{{ $index }}][dishes]" rows="3" maxlength="5000" aria-label="Món ăn">{{ $row['dishes'] ?? '' }}</textarea></td>
                        <td><textarea class="form-control" name="menus[{{ $index }}][kitchen_notes]" rows="3" maxlength="5000" aria-label="Ghi chú">{{ $row['kitchen_notes'] ?? '' }}</textarea></td>
                        <td><input type="number" class="form-control" name="menus[{{ $index }}][estimated_cost]" value="{{ $row['estimated_cost'] ?? '' }}" min="0" max="9999999999.99" step="0.01" aria-label="Chi phí dự kiến"></td>
                        <td><button type="button" class="btn btn-sm btn-outline-danger" data-batch-remove aria-label="Xóa dòng">Xóa</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="d-flex gap-2 flex-wrap"><button class="btn btn-primary" name="submit_now" value="0">Lưu nháp tất cả</button><button class="btn btn-outline-primary" name="submit_now" value="1">Lưu và gửi duyệt tất cả</button><a href="{{ route('kitchen.screens.show', 'recent-menus') }}" class="btn btn-outline-secondary">Về danh sách</a></div>
    <p class="small text-muted mt-2 mb-0">Nếu có dòng không hợp lệ, hệ thống không lưu bất kỳ ngày nào; thực đơn đã tồn tại không bị ghi đè.</p>
</form>
@push('scripts')
    <script src="{{ asset('js/menu-batch.js') }}?v={{ filemtime(public_path('js/menu-batch.js')) }}" defer></script>
@endpush

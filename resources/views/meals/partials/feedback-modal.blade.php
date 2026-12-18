<div class="modal fade" id="employee-complaint-modal" tabindex="-1" aria-labelledby="employee-complaint-title" aria-hidden="true" data-feedback-modal>
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="{{ route('employee.complaints.store') }}" enctype="multipart/form-data" data-feedback-form>
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="employee-complaint-title">Gửi phản hồi suất ăn</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-md-5">
                        <label for="complaint_date" class="form-label">Suất ăn đã nhận</label>
                        <select id="complaint_date" name="meal_registration_id" class="form-select" required>
                            <option value="">Chọn suất đã nhận</option>
                            @foreach ($feedbackEligibleMeals as $eligibleMeal)
                                <option value="{{ $eligibleMeal->id }}" @selected((string) old('meal_registration_id') === (string) $eligibleMeal->id)>{{ $eligibleMeal->serve_date->format('d/m/Y') }} · nhận lúc {{ $eligibleMeal->checkin?->checked_at?->format('H:i') }} · hạn {{ $eligibleMeal->checkin?->checked_at?->copy()->addHours($feedbackWindowHours)->format('H:i d/m') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label for="complaint_type" class="form-label">Phân loại <span class="text-muted fw-normal">(tùy chọn)</span></label>
                        <select id="complaint_type" name="category" class="form-select">
                            <option value="">Không phân loại</option>
                            @foreach (['Chất lượng món ăn', 'Khẩu phần', 'Vệ sinh', 'Thái độ phục vụ', 'Khác'] as $category)
                                <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="complaint_content" class="form-label">Nội dung phản hồi</label>
                        <textarea id="complaint_content" name="content" class="form-control" rows="3" maxlength="5000" placeholder="Mô tả cụ thể nhận xét hoặc đề xuất cải thiện..." required>{{ old('content') }}</textarea>
                    </div>
                    <div class="col-12">
                        <label for="evidence_images" class="form-label">Ảnh đính kèm <span class="text-muted fw-normal">(tùy chọn · JPG, PNG, WEBP · tối đa 4 MB)</span></label>
                        <input id="evidence_images" type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp" data-feedback-image>
                        <div class="mt-2 d-none" data-feedback-preview>
                            <img alt="Xem trước ảnh đính kèm" class="img-thumbnail" style="max-height: 160px">
                            <button class="btn btn-sm btn-outline-danger ms-2" type="button" data-feedback-remove>Xóa ảnh</button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi phản hồi</button>
                </div>
            </form>
        </div>
    </div>
</div>

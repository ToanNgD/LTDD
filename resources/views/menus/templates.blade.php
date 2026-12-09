@extends('layouts.app')

@section('title', 'Mẫu thực đơn | QLBA CPC1')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h1 class="h3 mb-1">Mẫu thực đơn</h1><p class="text-secondary mb-0">Lưu món theo ngày trong tuần và áp dụng vào lịch thực đơn.</p></div>
    <a class="btn btn-outline-secondary" href="{{ route('kitchen.dashboard') }}">Bảng điều khiển</a>
</div>
<div class="card mb-4"><div class="card-body">
    <h2 class="h5">Tạo mẫu</h2>
    <form method="post" action="{{ route('kitchen.menu-templates.store') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-4"><label class="form-label">Tên mẫu</label><input class="form-control" name="template_name" maxlength="100" required></div>
        <div class="col-md-6"><label class="form-label">Mô tả</label><input class="form-control" name="description"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Tạo mẫu</button></div>
    </form>
</div></div>
<div class="row g-3">
@forelse ($templates as $template)
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between gap-2"><div><h2 class="h5">{{ $template->template_name }}</h2><p class="text-secondary">{{ $template->description }}</p></div>
            <form method="post" action="{{ route('kitchen.menu-templates.destroy', $template) }}">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">Xóa</button></form>
        </div>
        <form method="post" action="{{ route('kitchen.menu-templates.apply', $template) }}" class="row g-2 mb-3">
            @csrf
            <div class="col"><label class="form-label">Ngày bắt đầu</label><input class="form-control" type="date" name="start_date" required></div>
            <div class="col-auto d-flex align-items-end"><button class="btn btn-outline-primary">Áp dụng</button></div>
        </form>
        @if ($template->meals->isNotEmpty())
            <ul class="list-group list-group-flush mb-3">
                @foreach ($template->meals as $meal)
                    <li class="list-group-item px-0">{{ ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][$meal->day_of_week] }} · {{ $meal->shift === 'lunch' ? 'Trưa' : 'Tối' }}: {{ $meal->meal_name }}</li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('kitchen.menu-templates.meals.store', $template) }}" class="border-top pt-3">
            @csrf
            <h3 class="h6">Thêm món</h3>
            <div class="row g-2">
                <div class="col-4"><label class="form-label">Ngày</label><select class="form-select" name="day_of_week">@foreach (['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'] as $day => $label)<option value="{{ $day }}">{{ $label }}</option>@endforeach</select></div>
                <div class="col-4"><label class="form-label">Bữa</label><select class="form-select" name="shift"><option value="breakfast">Sáng</option><option value="lunch">Trưa</option><option value="dinner">Tối</option></select></div>
                <div class="col-4"><label class="form-label">Calories</label><input class="form-control" type="number" min="0" name="calories" value="0"></div>
                <div class="col-12"><label class="form-label">Tên món / nội dung</label><input class="form-control" name="meal_name" required></div>
                <div class="col-12"><label class="form-label">URL ảnh (tùy chọn)</label><input class="form-control" type="url" name="image_url"></div>
                <div class="col"><label class="form-label">Protein (g)</label><input class="form-control" type="number" step="0.01" min="0" name="protein_g" value="0"></div>
                <div class="col"><label class="form-label">Carbs (g)</label><input class="form-control" type="number" step="0.01" min="0" name="carbs_g" value="0"></div>
                <div class="col"><label class="form-label">Fat (g)</label><input class="form-control" type="number" step="0.01" min="0" name="fat_g" value="0"></div>
                <div class="col-12"><button class="btn btn-sm btn-outline-primary">Thêm món</button></div>
            </div>
        </form>
    </div></div></div>
@empty
    <div class="col-12"><div class="alert alert-light">Chưa có mẫu thực đơn.</div></div>
@endforelse
</div>
@endsection

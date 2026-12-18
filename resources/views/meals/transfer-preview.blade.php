@extends('layouts.app')
@section('title', 'Xác nhận nhượng suất')
@section('content')
<div class="container py-4">
    <section class="card portal-panel mx-auto" style="max-width: 640px">
        <div class="card-body p-4">
            <h1 class="h4">Xác nhận người nhận suất</h1>
            <p class="text-muted">Suất trưa ngày {{ $meal->serve_date->format('d/m/Y') }}</p>
            <dl class="row">
                <dt class="col-sm-4">Mã nhân viên</dt><dd class="col-sm-8">{{ $recipient->employee_code }}</dd>
                <dt class="col-sm-4">Họ tên</dt><dd class="col-sm-8">{{ $recipient->full_name }}</dd>
                <dt class="col-sm-4">Phòng ban</dt><dd class="col-sm-8">{{ $recipient->department?->name ?? 'Chưa phân công' }}</dd>
            </dl>
            <p>Suất ăn và QR vẫn thuộc bạn cho đến khi người nhận đồng ý. Hệ thống sẽ kiểm tra lại điều kiện khi gửi lời mời.</p>
            <form method="POST" action="{{ route('employee.transfers.store') }}" class="d-flex gap-2">
                @csrf
                <input type="hidden" name="meal_id" value="{{ $meal->id }}">
                <input type="hidden" name="type" value="direct">
                <input type="hidden" name="employee_code" value="{{ $recipient->employee_code }}">
                <a class="btn btn-outline-secondary" href="{{ route('employee.transfers.index') }}">Hủy</a>
                <button class="btn btn-primary" type="submit">Xác nhận gửi lời mời</button>
            </form>
        </div>
    </section>
</div>
@endsection

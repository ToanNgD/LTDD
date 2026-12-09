@extends('layouts.app')

@section('title', 'Lịch sử suất ăn | QLBA CPC1')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h1 class="h3 mb-1">Lịch sử suất ăn</h1><p class="text-secondary mb-0">Lịch sử đăng ký, hủy và thay đổi trạng thái.</p></div>
    <a class="btn btn-outline-secondary" href="{{ route('employee.dashboard') }}">Bảng điều khiển</a>
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Thời gian</th><th>Ngày ăn</th><th>Ca</th><th>Thao tác</th><th>Trạng thái</th><th>Ghi chú</th></tr></thead>
    <tbody>
    @forelse ($history as $item)
        <tr><td>{{ $item->created_at?->format('d/m/Y H:i') }}</td><td>{{ $item->meal_date?->format('d/m/Y') }}</td><td>{{ $item->meal_type }}</td><td>{{ $item->action }}</td><td>{{ $item->previous_status }} → {{ $item->new_status }}</td><td>{{ $item->reason }}</td></tr>
    @empty
        <tr><td colspan="6" class="p-3 text-secondary">Chưa có lịch sử suất ăn.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
<div class="mt-3">{{ $history->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Xem trước thực đơn nhập | QLBA CPC1')
@section('content')
    <div class="portal-page portal-page--kitchen">
        <header class="portal-header"><h1 class="portal-title">Xem trước thực đơn nhập</h1></header>
        <div class="alert alert-info">Đã đọc {{ count($batchRows) }} ngày. Chưa lưu dữ liệu. Kiểm tra và chỉnh sửa trước khi lưu.</div>
        @if ($rowErrors !== [])
            <div class="alert alert-warning">{{ count($rowErrors) }} ngày chưa hợp lệ (lý do ghi dưới từng ngày). Khi lưu, hệ thống chỉ lưu các ngày hợp lệ; có thể sửa hoặc xóa các dòng này trước.</div>
        @endif
        <section class="card portal-panel"><div class="card-body">@include('menus.batch-form', ['creationWindow' => $creationWindow, 'rowErrors' => $rowErrors])</div></section>
    </div>
@endsection

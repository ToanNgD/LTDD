@extends('layouts.app')
@section('title', 'Xem trước thực đơn nhập | QLBA CPC1')
@section('content')
    <div class="portal-page">
        <header class="portal-header"><h1 class="portal-title">Xem trước thực đơn nhập</h1></header>
        <div class="alert alert-info">Đã đọc {{ count($batchRows) }} ngày. Chưa lưu dữ liệu. Kiểm tra và chỉnh sửa trước khi xác nhận.</div>
        <section class="card portal-panel"><div class="card-body">@include('menus.batch-form')</div></section>
    </div>
@endsection

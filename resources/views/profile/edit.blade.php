@extends('layouts.app')

@section('title', 'Hồ sơ cá nhân | QLBA CPC1')

@section('content')
<div class="row justify-content-center"><div class="col-lg-8">
    <div class="card"><div class="card-body">
        <h1 class="h3 mb-3">Hồ sơ cá nhân</h1>
        <div class="mb-3 text-secondary">{{ $user->email }} · {{ $user->role }}</div>
        @if ($user->employeeProfile?->photo_path)
            <img class="rounded mb-3" width="100" height="100" style="object-fit:cover" src="{{ Storage::disk('public')->url($user->employeeProfile->photo_path) }}" alt="Ảnh hồ sơ">
        @endif
        <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <label class="form-label" for="phone">Số điện thoại</label>
            <input class="form-control mb-3" id="phone" name="phone" value="{{ old('phone', $user->employeeProfile?->phone ?: $user->phone) }}" maxlength="30">
            @if ($user->hasRole('employee'))
                <label class="form-label" for="present_address">Địa chỉ hiện tại</label>
                <textarea class="form-control mb-3" id="present_address" name="present_address" rows="3">{{ old('present_address', $user->employeeProfile?->present_address) }}</textarea>
                <label class="form-label" for="photo">Ảnh hồ sơ (JPG, PNG, GIF; tối đa 4 MB)</label>
                <input class="form-control mb-3" id="photo" type="file" name="photo" accept=".jpg,.jpeg,.png,.gif">
            @endif
            <button class="btn btn-primary">Lưu hồ sơ</button>
            <a class="btn btn-outline-secondary" href="{{ route('dashboard') }}">Quay lại</a>
        </form>
    </div></div>
</div></div>
@endsection

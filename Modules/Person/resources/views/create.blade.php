@extends('layouts.backend')
@section('title', 'Thêm person')

@section('content')
<div class="max-w-lg">
    <a href="{{ route('backend.persons.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Person</a>
    <h1 class="text-2xl font-bold text-base-content mb-5">Thêm hồ sơ cá nhân</h1>
    <p class="text-sm text-base-content/50 mb-4">Tạo Person thuần (chưa có tài khoản đăng nhập). Muốn mời họ dùng hệ thống, tạo Person rồi bấm "Mời sử dụng" ở trang chi tiết, hoặc dùng <a href="{{ route('backend.invitations.create') }}" class="link">Invitation</a> trực tiếp.</p>

    <form method="POST" action="{{ route('backend.persons.store') }}" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf
        <div class="form-control">
            <label class="label label-text text-sm">Họ tên <span class="text-error">*</span></label>
            <input type="text" name="legal_name" value="{{ old('legal_name') }}" required maxlength="255" class="input input-bordered input-sm w-full @error('legal_name') input-error @enderror">
            @error('legal_name')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" maxlength="255" class="input input-bordered input-sm w-full @error('email') input-error @enderror">
            @error('email')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Điện thoại</label>
            <input type="text" name="phone" value="{{ old('phone') }}" maxlength="20" class="input input-bordered input-sm w-full">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Tạo</button>
    </form>
</div>
@endsection

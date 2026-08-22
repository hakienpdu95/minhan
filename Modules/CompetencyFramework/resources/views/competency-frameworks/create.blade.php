@extends('layouts.backend')
@section('title', 'Tạo khung năng lực')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tạo khung năng lực mới</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Tạo bản nháp trống — thêm miền/năng lực/mức thành thạo ở bước sau</p>
    </div>
    <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Quay lại
    </a>
</div>

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 flex items-start gap-3 text-sm">
    <div>
        <p class="font-semibold">Có {{ $errors->count() }} lỗi cần kiểm tra:</p>
        <ul class="mt-1.5 list-disc list-inside space-y-0.5 text-xs opacity-90">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
</div>
@endif

<form method="POST" action="{{ route('backend.competency-frameworks.store') }}">
    @csrf

    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body">
            <h2 class="card-title text-base mb-5">Thông tin khung</h2>

            <div class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-control">
                        <label class="label py-0 pb-1.5">
                            <span class="label-text font-medium">Mã khung <span class="text-error">*</span></span>
                            <span class="label-text-alt text-xs text-base-content/40">VD: TCF-01</span>
                        </label>
                        <input type="text" name="code" value="{{ old('code') }}"
                               class="input input-bordered input-sm w-full font-mono @error('code') input-error @enderror"
                               placeholder="TCF-01" required>
                        @error('code')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="form-control">
                        <label class="label py-0 pb-1.5">
                            <span class="label-text font-medium">Phiên bản <span class="text-error">*</span></span>
                            <span class="label-text-alt text-xs text-base-content/40">VD: v1.0</span>
                        </label>
                        <input type="text" name="version" value="{{ old('version', 'v1.0') }}"
                               class="input input-bordered input-sm w-full @error('version') input-error @enderror"
                               required>
                        @error('version')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="form-control">
                    <label class="label py-0 pb-1.5">
                        <span class="label-text font-medium">Tên khung <span class="text-error">*</span></span>
                    </label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           class="input input-bordered input-sm w-full @error('name') input-error @enderror"
                           placeholder="VD: THUCHOCVN Competency Framework" required>
                    @error('name')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                </div>

                <div class="form-control">
                    <label class="label py-0 pb-1.5">
                        <span class="label-text font-medium">Mô tả</span>
                    </label>
                    <textarea name="description" rows="3"
                              class="textarea textarea-bordered textarea-sm w-full @error('description') textarea-error @enderror">{{ old('description') }}</textarea>
                    @error('description')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2 mt-5">
        <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button type="submit" class="btn btn-primary btn-sm">Tạo bản nháp</button>
    </div>
</form>

@endsection

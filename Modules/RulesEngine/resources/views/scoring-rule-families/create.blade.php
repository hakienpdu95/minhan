@extends('layouts.backend')
@section('title', 'Tạo họ quy tắc')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tạo họ quy tắc mới</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Mã định danh ổn định — thêm phiên bản quy tắc ở bước sau</p>
    </div>
    <a href="{{ route('backend.scoring-rule-families.index') }}" class="btn btn-ghost btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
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

<form method="POST" action="{{ route('backend.scoring-rule-families.store') }}">
    @csrf

    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body">
            <h2 class="card-title text-base mb-5">Thông tin họ quy tắc</h2>

            <div class="space-y-4">
                <div class="form-control">
                    <label class="label py-0 pb-1.5">
                        <span class="label-text font-medium">Mã họ quy tắc <span class="text-error">*</span></span>
                        <span class="label-text-alt text-xs text-base-content/40">VD: RULE-AVG-WEIGHTED</span>
                    </label>
                    <input type="text" name="code" value="{{ old('code') }}"
                           title="Mã ổn định để Đồ thị phụ thuộc nhận diện khi có phiên bản mới ra đời — tránh đổi sau khi đã có phiên bản."
                           class="input input-bordered input-sm w-full font-mono @error('code') input-error @enderror"
                           placeholder="RULE-AVG-WEIGHTED" required>
                    @error('code')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                </div>

                <div class="form-control">
                    <label class="label py-0 pb-1.5">
                        <span class="label-text font-medium">Tên quy tắc <span class="text-error">*</span></span>
                    </label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           class="input input-bordered input-sm w-full @error('name') input-error @enderror"
                           placeholder="VD: Tính trung bình có trọng số" required>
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
        <a href="{{ route('backend.scoring-rule-families.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button type="submit" class="btn btn-primary btn-sm">Tạo</button>
    </div>
</form>

@endsection

@extends('layouts.backend')
@section('title', 'Sửa vị trí — ' . $jobPosition->name)

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $jobPosition->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $jobPosition->organization?->name ?? 'Dùng chung toàn hệ thống' }}
            · <span class="badge badge-sm {{ $jobPosition->status->badgeClass() }}">{{ $jobPosition->status->label() }}</span>
        </p>
    </div>
    <a href="{{ route('backend.job-positions.index') }}" class="btn btn-ghost btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Quay lại
    </a>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 flex items-start gap-3 text-sm">
    <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
    </svg>
    <div>
        <p class="font-semibold">Có {{ $errors->count() }} lỗi cần kiểm tra:</p>
        <ul class="mt-1.5 list-disc list-inside space-y-0.5 text-xs opacity-90">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
</div>
@endif

<form method="POST" action="{{ route('backend.job-positions.update', $jobPosition) }}" novalidate data-job-position-form>
    @csrf @method('PUT')

    <div class="space-y-5">
        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">
                <h2 class="card-title text-base mb-5">Thông tin vị trí</h2>

                <div class="space-y-4">

                    <div class="form-control">
                        <label class="label py-0 pb-1.5">
                            <span class="label-text font-medium">Tên vị trí <span class="text-error">*</span></span>
                        </label>
                        <input type="text" name="name" value="{{ old('name', $jobPosition->name) }}"
                               data-req="Vui lòng nhập tên vị trí"
                               class="input input-bordered input-sm w-full @error('name') input-error @enderror">
                        @error('name')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                        <div class="form-control">
                            <label class="label py-0 pb-1.5">
                                <span class="label-text font-medium">Mã nội bộ</span>
                            </label>
                            <input type="text" name="code" value="{{ old('code', $jobPosition->code) }}"
                                   data-val-maxlength="50"
                                   class="input input-bordered input-sm w-full font-mono @error('code') input-error @enderror">
                            @error('code')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="form-control">
                            <label class="label py-0 pb-1.5">
                                <span class="label-text font-medium">Mã nhóm nghề quốc gia</span>
                                <span class="label-text-alt text-xs text-base-content/40">Không bắt buộc</span>
                            </label>
                            <select id="ts-job_category_code" name="job_category_code"
                                    class="select select-bordered select-sm w-full ts-init @error('job_category_code') select-error @enderror"
                                    data-ts-placeholder="— Chọn nhóm nghề —">
                                <option value="">— Chọn nhóm nghề —</option>
                                @foreach($jobCategories as $cat)
                                <option value="{{ $cat->code }}" data-admin-level="{{ $cat->administrativeSkillLevelSummary() }}"
                                        {{ old('job_category_code', $jobPosition->jobCategory?->code) === $cat->code ? 'selected' : '' }}>
                                    {{ $cat->code }} — {{ $cat->name }}
                                </option>
                                @endforeach
                            </select>
                            <div id="job-category-hint" class="mt-1 text-xs text-info hidden"></div>
                            @error('job_category_code')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                        </div>

                    </div>

                    <div class="form-control sm:max-w-xs">
                        <label class="label py-0 pb-1.5">
                            <span class="label-text font-medium">Trạng thái</span>
                        </label>
                        <select id="ts-status" name="status"
                                class="select select-bordered select-sm w-full ts-init">
                            @foreach($statuses as $s)
                            <option value="{{ $s['value'] }}" {{ old('status', $jobPosition->status->value) === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                            @endforeach
                        </select>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <div class="flex gap-2 pt-4 mt-2 border-t border-base-200">
        <button type="submit" class="btn btn-primary btn-sm gap-1.5">Lưu thay đổi</button>
        <a href="{{ route('backend.job-positions.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
    </div>

</form>

<form method="POST" action="{{ route('backend.job-positions.destroy', $jobPosition) }}" class="mt-4"
      onsubmit="return confirm('Xóa vị trí này? Các hồ sơ vị trí liên quan sẽ không tạo được nữa.');">
    @csrf @method('DELETE')
    <button type="submit" class="btn btn-ghost btn-sm text-error">Xóa vị trí</button>
</form>

@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite([
        'resources/js/modules/tom-select.js',
        'Modules/RoleProfile/resources/assets/js/role-profile.js',
    ], 'build/backend')
@endpush

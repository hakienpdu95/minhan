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
    <a href="{{ route('backend.job-positions.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

<form method="POST" action="{{ route('backend.job-positions.update', $jobPosition) }}" class="card bg-base-100 shadow-sm border border-base-200">
    @csrf @method('PUT')
    <div class="card-body space-y-4">

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Tên vị trí <span class="text-error">*</span></span></label>
            <input type="text" name="name" value="{{ old('name', $jobPosition->name) }}" class="input input-bordered input-sm w-full @error('name') input-error @enderror">
            @error('name')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Mã nội bộ</span></label>
            <input type="text" name="code" value="{{ old('code', $jobPosition->code) }}" class="input input-bordered input-sm w-full @error('code') input-error @enderror">
            @error('code')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5">
                <span class="label-text font-medium">Mã nhóm nghề quốc gia</span>
                <span class="label-text-alt text-xs text-base-content/40">Để trống nếu vị trí chưa có mã tương ứng</span>
            </label>
            <input type="text" name="job_category_code" list="job-categories-datalist"
                   value="{{ old('job_category_code', $jobPosition->jobCategory?->code) }}"
                   class="input input-bordered input-sm w-full @error('job_category_code') input-error @enderror"
                   placeholder="Gõ mã hoặc tên nghề để tìm...">
            <datalist id="job-categories-datalist">
                @foreach($jobCategories as $cat)
                <option value="{{ $cat->code }}">{{ $cat->code }} — {{ $cat->name }}</option>
                @endforeach
            </datalist>
            @error('job_category_code')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Trạng thái</span></label>
            <select name="status" class="select select-bordered select-sm w-full">
                @foreach($statuses as $s)
                <option value="{{ $s['value'] }}" {{ old('status', $jobPosition->status->value) === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2">
            <a href="{{ route('backend.job-positions.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button type="submit" class="btn btn-primary btn-sm">Lưu thay đổi</button>
        </div>

    </div>
</form>

<form method="POST" action="{{ route('backend.job-positions.destroy', $jobPosition) }}" class="mt-4"
      onsubmit="return confirm('Xóa vị trí này? Các hồ sơ vị trí liên quan sẽ không tạo được nữa.');">
    @csrf @method('DELETE')
    <button type="submit" class="btn btn-ghost btn-sm text-error">Xóa vị trí</button>
</form>

@endsection

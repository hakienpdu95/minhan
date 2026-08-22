@extends('layouts.backend')
@section('title', 'Tạo hồ sơ vị trí')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tạo hồ sơ vị trí mới</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Sau khi tạo, bạn sẽ thêm nhiệm vụ và yêu cầu năng lực ở trang chi tiết</p>
    </div>
    <a href="{{ route('backend.role-profiles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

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

<form method="POST" action="{{ route('backend.role-profiles.store') }}" novalidate data-role-profile-form class="card bg-base-100 shadow-sm border border-base-200">
    @csrf
    <div class="card-body space-y-4">

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Vị trí việc làm <span class="text-error">*</span></span></label>
            <select id="ts-job_position_id" name="job_position_id" data-req="Vui lòng chọn vị trí việc làm"
                    class="select select-bordered select-sm w-full ts-init @error('job_position_id') select-error @enderror"
                    data-ts-placeholder="— Chọn vị trí —">
                <option value="">— Chọn vị trí —</option>
                @foreach($jobPositions as $position)
                <option value="{{ $position->id }}" {{ old('job_position_id', request('job_position_id')) == $position->id ? 'selected' : '' }}>{{ $position->name }}</option>
                @endforeach
            </select>
            @error('job_position_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            <p class="mt-1 text-xs text-base-content/40">Chưa có vị trí phù hợp? <a href="{{ route('backend.job-positions.create') }}" class="link">Tạo vị trí mới</a></p>
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Phiên bản <span class="text-error">*</span></span></label>
            <input type="text" name="version" value="{{ old('version', 'v1.0') }}"
                   data-req="Vui lòng nhập phiên bản"
                   class="input input-bordered input-sm w-full @error('version') input-error @enderror">
            @error('version')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        @if($isGlobalManager)
        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Tổ chức <span class="text-error">*</span></span></label>
            <select id="ts-organization_id" name="organization_id" required data-req="Vui lòng chọn tổ chức"
                    class="select select-bordered select-sm w-full ts-init @error('organization_id') select-error @enderror"
                    data-ts-placeholder="— Chọn tổ chức —">
                <option value="">— Chọn tổ chức —</option>
                @foreach($organizations as $org)
                <option value="{{ $org->id }}" {{ old('organization_id') == $org->id ? 'selected' : '' }}>{{ $org->name }}</option>
                @endforeach
            </select>
            @error('organization_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>
        @else
        <div class="alert alert-info py-2 px-3 text-xs">Hồ sơ vị trí sẽ thuộc tổ chức của bạn.</div>
        @endif

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Giá trị đầu ra / Mục tiêu vị trí</span></label>
            <input type="text" name="target_output" value="{{ old('target_output') }}" class="input input-bordered input-sm w-full">
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Phạm vi trách nhiệm</span></label>
            <textarea name="responsibility_scope" rows="3" class="textarea textarea-bordered textarea-sm w-full">{{ old('responsibility_scope') }}</textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Hiệu lực từ</span></label>
                <input type="datetime-local" name="effective_from" value="{{ old('effective_from') }}" class="input input-bordered input-sm w-full">
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Hiệu lực đến</span></label>
                <input type="datetime-local" name="effective_to" value="{{ old('effective_to') }}" class="input input-bordered input-sm w-full">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5">
                    <span class="label-text font-medium">Chu kỳ rà soát</span>
                    <span class="label-text-alt text-xs text-base-content/40">Số tháng</span>
                </label>
                <input type="number" name="review_cycle_months" min="1" max="60" value="{{ old('review_cycle_months') }}"
                       class="input input-bordered input-sm w-full @error('review_cycle_months') input-error @enderror"
                       placeholder="VD: 12">
                @error('review_cycle_months')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Người phê duyệt</span></label>
                <select id="ts-approver_id" name="approver_id"
                        class="select select-bordered select-sm w-full ts-init @error('approver_id') select-error @enderror"
                        data-ts-placeholder="— Chưa chọn —">
                    <option value="">— Chưa chọn —</option>
                    @foreach($approvers as $approver)
                    <option value="{{ $approver->id }}" {{ old('approver_id') == $approver->id ? 'selected' : '' }}>{{ $approver->name }}</option>
                    @endforeach
                </select>
                @error('approver_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Trạng thái</span></label>
            <select id="ts-status" name="status"
                    class="select select-bordered select-sm w-full ts-init"
                    data-ts-placeholder="— Chọn trạng thái —">
                @foreach($statuses as $s)
                <option value="{{ $s['value'] }}" {{ old('status', 'draft') === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('backend.role-profiles.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button type="submit" class="btn btn-primary btn-sm">Tạo hồ sơ vị trí</button>
        </div>

    </div>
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

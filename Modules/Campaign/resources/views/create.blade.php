@extends('layouts.backend')
@section('title', 'Tạo chiến dịch Pilot')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tạo chiến dịch Pilot mới</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Chiến dịch dùng để mời và theo dõi onboarding người tham gia</p>
    </div>
    <a href="{{ route('backend.campaigns.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

<form method="POST" action="{{ route('backend.campaigns.store') }}" class="card bg-base-100 shadow-sm border border-base-200">
    @csrf
    <div class="card-body space-y-4">

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Tên chiến dịch <span class="text-error">*</span></span></label>
            <input type="text" name="name" value="{{ old('name') }}" class="input input-bordered input-sm w-full @error('name') input-error @enderror"
                   placeholder="VD: Đánh giá năng lực Khối Vận hành 2026">
            @error('name')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Mô tả</span></label>
            <textarea name="description" rows="3" class="textarea textarea-bordered textarea-sm w-full">{{ old('description') }}</textarea>
        </div>

        @if($isGlobalManager)
        <div class="form-control">
            <label class="label py-0 pb-1.5">
                <span class="label-text font-medium">Tổ chức chủ trì</span>
                <span class="label-text-alt text-xs text-base-content/40">Để trống = THUCHOCVN chủ trì toàn hệ thống</span>
            </label>
            <select name="organization_id" class="select select-bordered select-sm w-full">
                <option value="">— THUCHOCVN (toàn hệ thống) —</option>
                @foreach($organizations as $org)
                <option value="{{ $org->id }}" {{ old('organization_id') == $org->id ? 'selected' : '' }}>{{ $org->name }}</option>
                @endforeach
            </select>
        </div>
        @else
        <div class="alert alert-info py-2 px-3 text-xs">Chiến dịch sẽ thuộc tổ chức của bạn.</div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Ngày bắt đầu <span class="text-error">*</span></span></label>
                <input type="date" name="start_date" value="{{ old('start_date') }}" class="input input-bordered input-sm w-full @error('start_date') input-error @enderror">
                @error('start_date')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Ngày kết thúc</span></label>
                <input type="date" name="end_date" value="{{ old('end_date') }}" class="input input-bordered input-sm w-full @error('end_date') input-error @enderror">
                @error('end_date')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Trạng thái</span></label>
            <select name="status" class="select select-bordered select-sm w-full">
                @foreach($statuses as $s)
                <option value="{{ $s['value'] }}" {{ old('status', 'draft') === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('backend.campaigns.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button type="submit" class="btn btn-primary btn-sm">Tạo chiến dịch</button>
        </div>

    </div>
</form>

@endsection

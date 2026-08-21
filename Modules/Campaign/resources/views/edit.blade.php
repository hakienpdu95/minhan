@extends('layouts.backend')
@section('title', 'Sửa chiến dịch — ' . $campaign->name)

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $campaign->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $campaign->organization?->name ?? 'THUCHOCVN (toàn hệ thống)' }}
            · <span class="badge badge-sm {{ $campaign->status->badgeClass() }}">{{ $campaign->status->label() }}</span>
        </p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('backend.campaigns.participants.index', $campaign) }}" class="btn btn-outline btn-sm">Người tham gia</a>
        <a href="{{ route('backend.campaigns.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
    </div>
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

<form method="POST" action="{{ route('backend.campaigns.update', $campaign) }}" class="card bg-base-100 shadow-sm border border-base-200">
    @csrf @method('PUT')
    <div class="card-body space-y-4">

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Tên chiến dịch <span class="text-error">*</span></span></label>
            <input type="text" name="name" value="{{ old('name', $campaign->name) }}" class="input input-bordered input-sm w-full @error('name') input-error @enderror">
            @error('name')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Mô tả</span></label>
            <textarea name="description" rows="3" class="textarea textarea-bordered textarea-sm w-full">{{ old('description', $campaign->description) }}</textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Ngày bắt đầu <span class="text-error">*</span></span></label>
                <input type="date" name="start_date" value="{{ old('start_date', $campaign->start_date->format('Y-m-d')) }}" class="input input-bordered input-sm w-full @error('start_date') input-error @enderror">
                @error('start_date')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Ngày kết thúc</span></label>
                <input type="date" name="end_date" value="{{ old('end_date', $campaign->end_date?->format('Y-m-d')) }}" class="input input-bordered input-sm w-full @error('end_date') input-error @enderror">
                @error('end_date')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Trạng thái</span></label>
            <select name="status" class="select select-bordered select-sm w-full">
                @foreach($statuses as $s)
                <option value="{{ $s['value'] }}" {{ old('status', $campaign->status->value) === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2">
            <a href="{{ route('backend.campaigns.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button type="submit" class="btn btn-primary btn-sm">Lưu thay đổi</button>
        </div>

    </div>
</form>

<form method="POST" action="{{ route('backend.campaigns.destroy', $campaign) }}" class="mt-4"
      onsubmit="return confirm('Xóa chiến dịch này? Toàn bộ người tham gia sẽ mất liên kết.');">
    @csrf @method('DELETE')
    <button type="submit" class="btn btn-ghost btn-sm text-error">Xóa chiến dịch</button>
</form>

@endsection

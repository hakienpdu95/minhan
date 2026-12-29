@extends('layouts.backend')
@section('title', 'Hồ sơ lao động')

@section('content')
<div class="flex items-center justify-between mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $profile->person->full_name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Kỳ {{ $profile->period->code }} · {{ $profile->period->status->label() }}{{ $profile->is_synthetic ? ' · Dữ liệu giả lập' : '' }}</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('backend.labor-profiles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        @if ($mayManage)<a href="{{ route('backend.labor-profiles.edit', $profile) }}" class="btn btn-primary btn-sm">Sửa</a>@endif
    </div>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@php($yesNo = fn (?bool $value) => match ($value) { true => 'Có', false => 'Không', null => 'Chưa có thông tin' })
<div class="grid gap-5 lg:grid-cols-2">
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <h2 class="font-semibold mb-2">Thông tin lao động</h2>
            <dl class="grid grid-cols-2 gap-y-2 text-sm">
                <dt class="text-base-content/60">Số định danh</dt><dd>{{ $showsId ? ($profile->person->identifiers->first()?->masked() ?? '—') : 'Không còn đồng ý' }}</dd>
                <dt class="text-base-content/60">Năm sinh</dt><dd>{{ $profile->birth_year ?? '—' }}</dd>
                <dt class="text-base-content/60">Việc làm</dt><dd>{{ $profile->employment_status?->label() ?? '—' }}</dd>
                <dt class="text-base-content/60">Tính chất</dt><dd>{{ $profile->formality?->label() ?? '—' }}</dd>
                <dt class="text-base-content/60">{{ $profile->employment_status === \App\Enums\EmploymentStatus::Unemployed ? 'Nghề đang tìm' : 'Nghề đang làm' }}</dt><dd>{{ $profile->jobCategory ? $profile->jobCategory->code . ' – ' . $profile->jobCategory->name : '—' }}</dd>
                <dt class="text-base-content/60">Xã/phường nơi ở</dt><dd>{{ $profile->ward?->name ?? '—' }}</dd>
                <dt class="text-base-content/60">Trình độ chuyên môn</dt><dd>{{ $profile->qualification_level?->label() ?? '—' }}</dd>
                <dt class="text-base-content/60">Ngành, nghề theo bằng cấp</dt><dd>{{ $profile->academicMajor ? $profile->academicMajor->code . ' – ' . $profile->academicMajor->name : '—' }}</dd>
                <dt class="text-base-content/60">Kỹ năng số (tự khai)</dt><dd>{{ $profile->digital_skill_level?->label() ?? '—' }}</dd>
                <dt class="text-base-content/60">Bảo hiểm xã hội</dt><dd>{{ $profile->social_insurance?->label() ?? '—' }}</dd>
                <dt class="text-base-content/60">Nhu cầu học nghề</dt><dd>{{ $yesNo($profile->wants_training) }}{{ $profile->trainingMajor ? ': ' . $profile->trainingMajor->optionLabel() : '' }}</dd>
                <dt class="text-base-content/60">Cán bộ cơ sở</dt><dd>{{ $yesNo($profile->is_grassroots_official) }}</dd>
            </dl>
        </div>
    </div>

    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <h2 class="font-semibold mb-2">Dữ liệu nhạy cảm</h2>
            @if ($sensitive !== null)
            <dl class="grid grid-cols-2 gap-y-2 text-sm">
                <dt class="text-base-content/60">Dân tộc (mã)</dt>
                <dd>{{ array_key_exists('ethnicity_code', $sensitive) ? ($sensitive['ethnicity_code'] ?? 'Chưa có thông tin') : 'Không có đồng ý' }}</dd>
                <dt class="text-base-content/60">Khuyết tật</dt>
                <dd>{{ array_key_exists('is_disabled', $sensitive) ? $yesNo($sensitive['is_disabled']) : 'Không có đồng ý' }}</dd>
            </dl>
            <p class="text-xs text-base-content/50 mt-2">Lần xem này đã được ghi nhật ký.</p>
            @elseif ($mayReveal)
            <form method="POST" action="{{ route('backend.labor-profiles.reveal', $profile) }}" class="space-y-2">@csrf
                <label class="form-control"><span class="label-text text-xs font-medium mb-1">Lý do xem dân tộc, khuyết tật</span>
                    <input name="reason" required minlength="10" maxlength="255" class="input input-bordered input-sm w-full"></label>
                <button class="btn btn-warning btn-sm">Xem và ghi nhật ký</button>
            </form>
            @else
            <p class="text-sm text-base-content/60">Bạn chưa được cấp quyền xem dân tộc, khuyết tật.</p>
            @endif
        </div>
    </div>
</div>
@endsection

@extends('layouts.backend')
@section('title', 'Phiếu đồng ý ' . $consent->proof_reference)

@section('crumb', $consent->person->full_name)

@section('content')
@includeUnless($consent->purpose === \App\Enums\ConsentPurpose::CompetencyTwin, 'backend.partials.data-process')
@includeWhen($consent->purpose === \App\Enums\ConsentPurpose::CompetencyTwin, 'backend.partials.assessment-process')
@php
    $next     = $consent->replacement();
    $allowed  = $consent->scopes->where('is_allowed', true);
    $labels   = collect(\App\Enums\DataCategory::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]);
    $twin     = $consent->purpose === \App\Enums\ConsentPurpose::CompetencyTwin;
    $back     = $twin ? route('backend.twin-consents.index') : route('backend.paper-consents.index', ['purpose' => $consent->purpose->value]);
    $rows     = [
        'Số định danh'        => $consent->allows(\App\Enums\DataCategory::NationalId) ? $consent->person->identifiers->first()?->masked() : 'Không còn được dùng',
        'Tổ chức'             => $consent->organization->name,
        'Mục đích'            => $consent->purpose->label(),
        'Căn cứ'              => $consent->legal_basis->label(),
        'Bản điều khoản'      => $consent->policy_version,
        'Ngày ký'             => $consent->granted_at->format('d/m/Y'),
        'Hết hạn'             => $consent->expires_at?->format('d/m/Y') ?? 'Không thời hạn',
        'Người ghi nhận'      => trim(($consent->recorder?->name ?? 'Không rõ') . ', ' . $consent->created_at?->format('H:i d/m/Y'), ', '),
    ];
    if ($twin) {
        unset($rows['Số định danh']); // phiếu này không cho dùng số định danh
    }
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">{{ $consent->person->full_name }} @include('backend.paper-consents._status')</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Phiếu {{ $consent->proof_reference }}{{ $consent->person->merged_into_person_id ? ', dòng hồ sơ đã gộp, mã ' . $consent->person_id : '' }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ $back }}" class="btn btn-ghost btn-sm">Về danh sách</a>
        @if ($consent->isActive() && $consent->legal_basis === \App\Enums\LegalBasis::Consent)<button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('withdraw').showModal()">Rút lại đồng ý</button>@endif
        @if ($mayEnter)<a href="{{ route('backend.labor-profiles.create', ['consent' => $consent->id, 'period' => $period->id]) }}" class="btn btn-primary btn-sm">Nhập hồ sơ</a>@endif
    </div>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

<div class="grid gap-4 lg:grid-cols-2 items-start">
    <div class="grid gap-4">
    <section class="card bg-base-100 border border-base-200 p-5">
        <h2 class="font-semibold mb-3">Thông tin phiếu</h2>
        <dl class="grid grid-cols-[9rem_1fr] gap-x-4 gap-y-2 text-sm">
            @foreach ($rows as $label => $value)<dt class="text-base-content/70">{{ $label }}</dt><dd class="wrap-anywhere">{{ $value }}</dd>@endforeach
        </dl>
    </section>

    @if ($consent->purpose === \App\Enums\ConsentPurpose::LaborStatistics)
    <section class="card bg-base-100 border border-base-200 p-5">
        <h2 class="font-semibold mb-3">Hồ sơ lao động</h2>
        @if ($profiles === null)<p class="text-sm text-base-content/70">{{ auth()->user()->can('labor.view') ? 'Không xem được, vì phiếu này không còn cho dùng thông tin lao động.' : 'Bạn chưa được cấp quyền xem hồ sơ lao động.' }}</p>
        @elseif ($profiles->isEmpty())<p class="text-sm text-base-content/70">Chưa có hồ sơ ở kỳ nào.</p>
        @else
        <ul class="text-sm divide-y divide-base-200">
            @foreach ($profiles as $profile)<li class="flex items-center justify-between gap-3 py-2"><span>{{ $profile->period->name }}</span><a href="{{ route('backend.labor-profiles.show', $profile) }}" class="link shrink-0">Xem hồ sơ</a></li>@endforeach
        </ul>
        @endif
    </section>
    @endif

    <section class="card bg-base-100 border border-base-200 p-5">
        <h2 class="font-semibold mb-3">Thuộc đơn vị và Bản sao số</h2>
        @if ($isMember)
        <p class="text-sm">Đang thuộc {{ $consent->organization->name }}.</p>
        @if ($consent->purpose === \App\Enums\ConsentPurpose::LaborStatistics)
        <p class="mt-3"><a href="{{ route('backend.paper-consents.create-twin', ['person' => $consent->person_id, 'organization_id' => $consent->organization_id]) }}" class="btn btn-outline btn-sm">Ghi phiếu Bản sao số</a></p>
        @endif
        @elseif (! $twin && $consent->isActive() && $consent->person->user_id === null)
        <p class="text-sm text-base-content/70 mb-3">Chưa thuộc {{ $consent->organization->name }}. Chỉ thêm khi đơn vị đã xác nhận bằng giấy.</p>
        <form method="POST" action="{{ route('backend.paper-consents.add-member', $consent) }}" class="grid gap-3">@csrf
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Mã giấy xác nhận của đơn vị</span><input name="reference" required maxlength="255" class="input input-bordered input-sm w-full"></label>
            <div class="flex flex-col"><label for="position_id" class="text-xs font-medium mb-1">Vị trí việc làm (nếu có)</label>
                <select id="position_id" name="position_id" class="select select-bordered select-sm w-full ts-init"><option value="">Chưa xác định</option>
                    @foreach ($positions as $position)<option value="{{ $position->id }}">{{ $position->name }}</option>@endforeach</select></div>
            <div class="text-right"><button class="btn btn-outline btn-sm">Thêm vào đơn vị</button></div>
        </form>
        @else
        <p class="text-sm text-base-content/70">Không thuộc {{ $consent->organization->name }}.</p>
        @endif
    </section>
    </div>
    <div class="grid gap-4">
    <section class="card bg-base-100 border border-base-200 p-5">
        <h2 class="font-semibold mb-3">Dữ liệu được đồng ý cho dùng</h2>
        <ul class="text-sm divide-y divide-base-200">
            @foreach ($consent->purpose->categories() as $category)
            @php($scope = $consent->scopes->firstWhere('data_category', $category))
            <li class="flex items-center justify-between gap-3 py-2"><span>{{ $category->label() }}</span>
                @if ($consent->allows($category))<span class="badge badge-sm badge-success">Được dùng</span>
                @else<span class="text-base-content/70">{{ $scope ? ($scope->is_allowed ? 'Hết hiệu lực' : 'Đã rút ' . $scope->updated_at->format('d/m/Y')) : 'Không đồng ý' }}</span>@endif</li>
            @endforeach
        </ul>
    </section>

    <section class="card bg-base-100 border border-base-200 p-5">
        <h2 class="font-semibold mb-3">Lịch sử đồng ý</h2>
        <ul class="text-sm divide-y divide-base-200">
            <li class="py-2">{{ $consent->granted_at->format('d/m/Y') }}: ký phiếu {{ $consent->proof_reference }}</li>
            @foreach ($withdrawals as $log)
            @php($parts = $log->context_map)
            <li class="py-2">{{ $log->created_at->format('d/m/Y') }}: rút lại {{ ($parts['categories'] ?? 'all') === 'all' ? 'toàn bộ' : mb_strtolower(collect(explode(',', $parts['categories']))->map(fn ($key) => $labels[$key] ?? $key)->join(', ')) }}{{ empty($parts['reference']) ? '' : ', phiếu yêu cầu ' . $parts['reference'] }}{{ $log->causer ? ', ' . $log->causer->name . ' ghi nhận' : '' }}</li>
            @endforeach
            @if ($next)<li class="py-2">{{ $next->granted_at->format('d/m/Y') }}: thay bằng phiếu {{ $next->proof_reference }}</li>@endif
        </ul>
        @if ($others->isNotEmpty())
        <h3 class="text-sm font-medium mt-3 mb-1">Phiếu khác của người này</h3>
        <ul class="text-sm divide-y divide-base-200">
            @foreach ($others as $other)<li class="flex items-center justify-between gap-3 py-2"><a href="{{ route('backend.paper-consents.show', $other) }}" class="link">{{ $other->proof_reference }}</a><span class="flex items-center gap-2">Ký {{ $other->granted_at->format('d/m/Y') }} @include('backend.paper-consents._status', ['consent' => $other])</span></li>@endforeach
        </ul>
        @endif
    </section>
    </div>
</div>

@if ($consent->isActive() && $consent->legal_basis === \App\Enums\LegalBasis::Consent)
<dialog id="withdraw" class="modal" aria-labelledby="withdraw-title">
    <form method="POST" action="{{ route('backend.paper-consents.withdraw', $consent) }}" class="modal-box max-w-sm">@csrf
        <h3 id="withdraw-title" class="font-semibold text-lg">Rút lại đồng ý</h3>
        <p class="text-sm mt-1">{{ $consent->person->full_name }}. Có hiệu lực ngay: dữ liệu bị rút không còn hiện và không được tính nữa.</p>
        <label class="flex flex-col mt-3"><span class="text-xs font-medium mb-1">Rút lại phần nào</span>
            <select name="category" class="select select-bordered select-sm w-full"><option value="">Toàn bộ</option>
                @foreach ($allowed as $scope)<option value="{{ $scope->data_category->value }}">{{ $scope->data_category->label() }}</option>@endforeach</select></label>
        <label class="flex flex-col mt-3"><span class="text-xs font-medium mb-1">Mã phiếu yêu cầu rút lại</span><input name="reference" required maxlength="255" class="input input-bordered input-sm w-full"></label>
        <div class="modal-action mt-4"><button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button><button class="btn btn-error btn-sm">Rút lại</button></div>
    </form>
</dialog>
@endif
<x-form-widgets />
@endsection

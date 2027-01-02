@extends('layouts.backend')
@section('title', 'Phiếu đồng ý ' . $consent->proof_reference)

@section('crumb', $consent->person->full_name)

@section('content')
@includeUnless($consent->purpose === \App\Enums\ConsentPurpose::CompetencyTwin, 'backend.partials.data-process')
@includeWhen($consent->purpose === \App\Enums\ConsentPurpose::CompetencyTwin, 'backend.partials.assessment-process')
@php
    use App\Enums\ConsentPurpose;
    use App\Enums\DataCategory;
    use App\Enums\LegalBasis;

    $next      = $consent->replacement();
    $allowed   = $consent->scopes->where('is_allowed', true);
    $labels    = collect(DataCategory::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]);
    $twin      = $consent->purpose === ConsentPurpose::CompetencyTwin;
    $back      = $twin ? route('backend.people.index') : route('backend.paper-consents.index', ['purpose' => $consent->purpose->value]);
    $byConsent = $consent->legal_basis === LegalBasis::Consent;
    $twinForm  = $consent->person->consents->first(fn ($other) => $other->purpose === ConsentPurpose::CompetencyTwin && $other->organization_id === $consent->organization_id && $other->isActive());
    $mayJoin   = ! $isMember && ! $twin && $consent->isActive() && $consent->person->user_id === null;
    $rows      = array_filter([
        'Đơn vị'         => $consent->organization->name,
        'Dùng để'        => $consent->purpose->label(),
        'Căn cứ'         => $byConsent ? null : $consent->legal_basis->label(),
        'Hiệu lực'       => 'Từ ' . $consent->granted_at->format('d/m/Y') . ($consent->expires_at ? ' đến ' . $consent->expires_at->format('d/m/Y') : ', không thời hạn'),
        'Bản điều khoản' => $consent->policy_version,
        'Ghi nhận'       => implode(', ', array_filter([$consent->recorder?->name, $consent->created_at?->format('H:i d/m/Y')])),
    ]);
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">{{ $consent->person->full_name }} @include('backend.paper-consents._status')</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Phiếu {{ $consent->proof_reference }}{{ $consent->person->merged_into_person_id ? ', dòng hồ sơ đã gộp, mã ' . $consent->person_id : '' }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ $back }}" class="btn btn-ghost btn-sm">Về danh sách</a>
        @if ($consent->isActive() && $byConsent)<button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('withdraw').showModal()">Rút lại đồng ý</button>@endif
        @if ($mayEnter)<a href="{{ route('backend.labor-profiles.create', ['consent' => $consent->id, 'period' => $period->id]) }}" class="btn btn-primary btn-sm">Nhập hồ sơ</a>@endif
    </div>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

<div class="grid gap-4 lg:grid-cols-3 items-start">
    <div class="grid gap-4 lg:col-span-2">
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-1">Dữ liệu được dùng</h2>
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($consent->purpose->categories() as $category)
                @php($scope = $consent->scopes->firstWhere('data_category', $category))
                <li class="flex items-center justify-between gap-3 py-2.5"><span>{{ $category->label() }}@if ($category === DataCategory::NationalId && $consent->allows($category)) <span class="text-base-content/70 tabular-nums">{{ $consent->person->identifiers->first()?->masked() }}</span>@endif</span>
                    @if ($consent->allows($category))<span class="badge badge-sm badge-success">Được dùng</span>
                    @else<span class="text-base-content/70">{{ $scope ? ($scope->is_allowed ? 'Hết hiệu lực' : 'Đã rút ' . $scope->updated_at->format('d/m/Y')) : 'Không đồng ý' }}</span>@endif</li>
                @endforeach
            </ul>
        </section>

        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-1">Hồ sơ và đơn vị</h2>
            <dl class="text-sm divide-y divide-base-200">
                @unless ($twin)
                <div class="grid sm:grid-cols-[9rem_1fr] gap-x-4 gap-y-1 py-2.5"><dt class="text-base-content/70">Hồ sơ lao động</dt>
                    <dd class="min-w-0">@if ($profiles === null)<span class="text-base-content/70">{{ auth()->user()->can('labor.view') ? 'Phiếu không còn cho dùng thông tin lao động' : 'Bạn chưa có quyền xem' }}</span>
                        @elseif ($profiles->isEmpty())<span class="text-base-content/70">Chưa có</span>
                        @else<ul class="grid gap-1">@foreach ($profiles as $profile)<li><a href="{{ route('backend.labor-profiles.show', $profile) }}" class="link">{{ $profile->period->name }}</a></li>@endforeach</ul>@endif</dd></div>
                @endunless
                <div class="grid sm:grid-cols-[9rem_1fr] gap-x-4 gap-y-1 py-2.5"><dt class="text-base-content/70">Thuộc đơn vị</dt>
                    <dd class="flex flex-wrap items-center justify-between gap-2"><span>{{ $isMember ? 'Đã thuộc' : 'Chưa thuộc' }} {{ $consent->organization->name }}</span>
                        @if ($mayJoin)<button type="button" class="btn btn-outline btn-xs" onclick="document.getElementById('join').showModal()">Thêm vào đơn vị</button>@endif</dd></div>
                @if (! $twin && $isMember)
                <div class="grid sm:grid-cols-[9rem_1fr] gap-x-4 gap-y-1 py-2.5"><dt class="text-base-content/70">Bản sao số</dt>
                    <dd class="flex flex-wrap items-center justify-between gap-2">@if ($twinForm)<a href="{{ route('backend.paper-consents.show', $twinForm) }}" class="link">Đã đồng ý, phiếu {{ $twinForm->proof_reference }}</a>
                        @else<span>Chưa có phiếu đồng ý</span><a href="{{ route('backend.paper-consents.create-twin', ['person' => $consent->person_id, 'organization_id' => $consent->organization_id]) }}" class="btn btn-outline btn-xs">Ghi phiếu Bản sao số</a>@endif</dd></div>
                @endif
            </dl>
        </section>
    </div>

    <div class="grid gap-4">
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Thông tin phiếu</h2>
            <dl class="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 text-sm">
                @foreach ($rows as $label => $value)<dt class="text-base-content/70">{{ $label }}</dt><dd class="wrap-anywhere">{{ $value }}</dd>@endforeach
            </dl>
        </section>

        @if ($withdrawals->isNotEmpty() || $next)
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-1">Thay đổi</h2>
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($withdrawals as $log)
                @php($parts = $log->context_map)
                <li class="py-2">{{ $log->created_at->format('d/m/Y') }}: rút lại {{ ($parts['categories'] ?? 'all') === 'all' ? 'toàn bộ' : mb_strtolower(collect(explode(',', $parts['categories']))->map(fn ($key) => $labels[$key] ?? $key)->join(', ')) }}{{ empty($parts['reference']) ? '' : ', phiếu yêu cầu ' . $parts['reference'] }}{{ $log->causer ? ', ' . $log->causer->name . ' ghi nhận' : '' }}</li>
                @endforeach
                @if ($next)<li class="py-2">{{ $next->granted_at->format('d/m/Y') }}: thay bằng phiếu {{ $next->proof_reference }}</li>@endif
            </ul>
        </section>
        @endif

        @if ($others->isNotEmpty())
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-1">Phiếu khác của người này</h2>
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($others as $other)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><a href="{{ route('backend.paper-consents.show', $other) }}" class="link">{{ $other->proof_reference }}</a> <span class="text-base-content/70">{{ $other->granted_at->format('d/m/Y') }}</span></span>@include('backend.paper-consents._status', ['consent' => $other])</li>@endforeach
            </ul>
        </section>
        @endif
    </div>
</div>

@if ($mayJoin)
<dialog id="join" class="modal" aria-labelledby="join-title">
    <form method="POST" action="{{ route('backend.paper-consents.add-member', $consent) }}" class="modal-box max-w-sm overflow-visible">@csrf
        <h3 id="join-title" class="font-semibold text-lg">Thêm vào đơn vị</h3>
        <p class="text-sm mt-1">Chỉ thêm khi {{ $consent->organization->name }} đã xác nhận bằng giấy.</p>
        <label class="flex flex-col mt-3"><span class="text-xs font-medium mb-1">Mã giấy xác nhận của đơn vị</span><input name="reference" required maxlength="255" class="input input-bordered input-sm w-full"></label>
        <div class="flex flex-col mt-3"><label for="position_id" class="text-xs font-medium mb-1">Vị trí việc làm (nếu có)</label>
            <select id="position_id" name="position_id" class="select select-bordered select-sm w-full ts-init"><option value="">Chưa xác định</option>
                @foreach ($positions as $position)<option value="{{ $position->id }}">{{ $position->name }}</option>@endforeach</select></div>
        <div class="modal-action mt-4"><button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button><button class="btn btn-primary btn-sm">Thêm</button></div>
    </form>
</dialog>
@endif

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

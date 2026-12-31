@extends('layouts.backend')
@section('title', 'Hồ sơ lao động')

@section('crumb', $profile->person->full_name)

@section('content')
@include('backend.partials.data-process')
<div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 mb-4">
    <div class="flex-1 basis-80 max-w-3xl">
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">{{ $profile->person->full_name }} <span class="badge badge-sm {{ $profile->status->badgeClass() }}">{{ $profile->status->label() }}</span> @if ($profile->is_synthetic)<span class="badge badge-sm badge-ghost">Dữ liệu giả lập</span>@endif</h1>
        <p class="mt-1">{{ $overview->sentence() ?: 'Hồ sơ chưa có thông tin nào.' }}</p>
    </div>
    @if ($mayManage)
    <div class="flex flex-wrap gap-2">
        @if ($mayConfirm && ! $blockers)
        <form method="POST" action="{{ route('backend.labor-profiles.confirm', $profile) }}">@csrf<button class="btn btn-primary btn-sm">Xác nhận hồ sơ</button></form>
        @endif
        <a href="{{ route('backend.labor-profiles.edit', $profile) }}" class="btn btn-outline btn-sm">Sửa hồ sơ</a>
        <a href="{{ \App\Support\Navigation::link('backend.paper-consents.index', auth()->user(), ['period' => $profile->period_id, 'state' => 'waiting']) ?? route('backend.labor-profiles.create', ['period' => $profile->period_id]) }}" class="btn btn-primary btn-sm">Nhập người tiếp theo</a>
    </div>
    @elseif ($mayConfirm && ! $blockers)
    <form method="POST" action="{{ route('backend.labor-profiles.confirm', $profile) }}">@csrf<button class="btn btn-primary btn-sm">Xác nhận hồ sơ</button></form>
    @endif
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@include('backend.labor-profiles._missing')

@if ($profile->status === \App\Enums\LaborProfileStatus::Pending && ($blockers || $warnings || $ownEntry || $overview->toReview()))
<div class="alert alert-warning items-start py-3 px-4 mb-4 text-sm"><div class="grid gap-1">
    @if ($blockers)<p><b>Chưa xác nhận được, còn thiếu:</b> {{ mb_strtolower(implode(', ', $blockers)) }}.</p>@endif
    @foreach ($warnings as $warning)<p><b>Cần xem lại:</b> {{ $warning }}</p>@endforeach
    @if ($overview->toReview())<p><b>Chép từ kỳ trước.</b> Hỏi lại những mục có nhãn "Cần rà lại" trước khi xác nhận.</p>@endif
    @if ($ownEntry)<p>Bạn là người nhập hồ sơ này nên người khác phải xác nhận.</p>@endif
</div></div>
@endif

@php
    $groups = $overview->groups();
    $yesNo  = fn (?bool $value) => match ($value) { true => 'Có', false => 'Không', null => 'Chưa có thông tin' };
    $dl     = 'grid grid-cols-[8.5rem_minmax(0,1fr)] sm:grid-cols-[12rem_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-sm';
@endphp
<div class="grid gap-4 grid-cols-[minmax(0,1fr)] lg:grid-cols-2 items-start">
    @foreach ([['Việc làm', 'Trình độ và nhu cầu học'], ['Cá nhân']] as $column)
    <div class="grid gap-4">
        @foreach ($column as $title)
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">{{ $title }}</h2>
            <dl class="{{ $dl }}">
                @if ($title === 'Cá nhân')<dt class="text-base-content/70">Số định danh</dt><dd>{{ $showsId ? ($profile->person->identifiers->first()?->masked() ?? 'Chưa có') : 'Không còn đồng ý cho dùng' }}</dd>@endif
                @foreach ($groups[$title] as $row)
                <dt class="text-base-content/70">{{ $row['label'] }}</dt>
                <dd>
                    @if ($row['value'] === null)<span class="whitespace-nowrap text-warning-content bg-warning/20 rounded px-1.5 py-0.5">Chưa có thông tin</span>@else<span class="font-medium">{{ $row['value'] }}</span>@endif
                    @if ($row['review'])<span class="badge badge-sm badge-warning whitespace-nowrap">Cần rà lại</span>@endif
                    @foreach ($row['notes'] as $note)<p class="text-xs text-base-content/70 mt-0.5">{{ $note }}</p>@endforeach
                    @if ($row['before'])<p class="text-xs text-primary mt-0.5">Kỳ trước: {{ $row['before'] }}</p>@endif
                </dd>
                @endforeach
            </dl>
        </section>
        @endforeach

        @if ($loop->last)
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Dân tộc, khuyết tật</h2>
            @if ($sensitive !== null)
            <dl class="{{ $dl }}">
                <dt class="text-base-content/70">Dân tộc (mã)</dt>
                <dd>{{ array_key_exists('ethnicity_code', $sensitive) ? ($sensitive['ethnicity_code'] ?? 'Chưa có thông tin') : 'Không có đồng ý' }}</dd>
                <dt class="text-base-content/70">Khuyết tật</dt>
                <dd>{{ array_key_exists('is_disabled', $sensitive) ? $yesNo($sensitive['is_disabled']) : 'Không có đồng ý' }}</dd>
            </dl>
            <p class="text-xs text-base-content/70 mt-2">Lần xem này đã được ghi nhật ký.</p>
            @elseif (! $mayReveal)
            <p class="text-sm text-base-content/70">Đây là dữ liệu nhạy cảm, bạn chưa được cấp quyền xem.</p>
            @elseif (! $sensitiveAllowed)
            <p class="text-sm text-base-content/70">Người này không đồng ý cho dùng thông tin dân tộc, khuyết tật.</p>
            @else
            <form method="POST" action="{{ route('backend.labor-profiles.reveal', $profile) }}" class="grid gap-2">@csrf
                <label class="flex flex-col"><span class="text-xs font-medium mb-1">Lý do cần xem (ít nhất 10 ký tự)</span>
                    <input name="reason" required minlength="10" maxlength="255" class="input input-bordered input-sm w-full"></label>
                <button class="btn btn-outline btn-sm justify-self-start">Xem và ghi nhật ký</button>
            </form>
            @endif
        </section>

        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Căn cứ và nguồn số liệu</h2>
            <dl class="{{ $dl }}">
                <dt class="text-base-content/70">Phiếu đồng ý</dt>
                <dd>@if ($consent && $mayOpenConsent)<a href="{{ route('backend.paper-consents.show', $consent) }}" class="link">{{ $consent->proof_reference }}</a>@else{{ $consent?->proof_reference ?? 'Không có' }}@endif
                    @if ($consent)<p class="text-xs text-base-content/70 mt-0.5">Ký {{ $consent->granted_at->format('d/m/Y') }}, {{ $consent->expires_at ? 'hết hạn ' . $consent->expires_at->format('d/m/Y') : 'không thời hạn' }}</p>@endif</dd>
                <dt class="text-base-content/70">Nguồn số liệu</dt><dd>{{ $profile->source?->name ?? 'Nhập trực tiếp trên hệ thống' }}</dd>
                <dt class="text-base-content/70">Nhập vào hệ thống</dt><dd>{{ $profile->created_at->format('H:i d/m/Y') }}{{ $created?->causer ? ', ' . $created->causer->name : '' }}</dd>
                @if ($updated)<dt class="text-base-content/70">Sửa gần nhất</dt><dd>{{ $updated->created_at->format('H:i d/m/Y') }}{{ $updated->causer ? ', ' . $updated->causer->name : '' }}</dd>@endif
                @if ($profile->confirmed_at)<dt class="text-base-content/70">Xác nhận</dt><dd>{{ $profile->confirmed_at->format('H:i d/m/Y') }}{{ $profile->confirmer ? ', ' . $profile->confirmer->name : '' }}</dd>@endif
                <dt class="text-base-content/70">Hồ sơ kỳ khác</dt>
                <dd>@forelse ($overview->others as $other)<p><a href="{{ route('backend.labor-profiles.show', $other) }}" class="link">{{ $other->period->name }}</a></p>@empty Chưa có @endforelse</dd>
            </dl>
        </section>
        @endif
    </div>
    @endforeach
</div>
@endsection

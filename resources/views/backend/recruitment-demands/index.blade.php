@extends('layouts.backend')
@section('title', 'Nhu cầu tuyển dụng')

@section('content')
@php
    use App\Enums\RecruitmentDemandStatus as Status;
    $canManage  = $editable && auth()->user()->can('demand.manage');
    $canConfirm = $editable && auth()->user()->can('demand.confirm');
    $number     = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Nhu cầu tuyển dụng</h1>
        <p class="text-sm text-base-content/50 mt-0.5">{{ $reviews ? 'Thẩm định nhu cầu do các tổ chức trong địa bàn của bạn khai báo.' : 'Số người tổ chức của bạn cần tuyển trong kỳ, theo nghề và xã nơi làm việc.' }}</p>
    </div>
    @if ($period)
    <form method="GET" class="flex items-end gap-2">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
            </select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trạng thái</span>
            <select name="status" class="select select-bordered select-sm" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach (Status::cases() as $case)<option value="{{ $case->value }}" @selected($status === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></label>
    </form>
    @endif
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/50">Chưa có kỳ báo cáo nào.</div>
@else
@if (! $editable)
<div class="alert py-2 px-4 mb-4 text-sm">Kỳ {{ $period->code }} đang ở trạng thái "{{ $period->status->label() }}" nên chỉ xem được.</div>
@endif

@if ($canManage)
<form method="POST" action="{{ route('backend.recruitment-demands.store') }}" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    @csrf
    <input type="hidden" name="period_id" value="{{ $period->id }}">
    <div class="card-body p-4 grid gap-3 items-end md:grid-cols-[2fr_1fr_8rem_auto]">
        @if ($organizations)
        <label class="flex flex-col md:col-span-4"><span class="label-text text-xs font-medium mb-1">Tổ chức</span>
            <select name="organization_id" required class="select select-bordered select-sm w-full"><option value="">Chọn tổ chức</option>
                @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
        <div class="flex flex-col min-w-0"><label for="job_category_id" class="label-text text-xs font-medium mb-1">Nghề cần tuyển</label>
            <select id="job_category_id" name="job_category_id" class="select select-bordered select-sm w-full ts-init">
                <option value="">Chọn nghề</option>
                @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
            </select></div>
        <div class="flex flex-col min-w-0"><label for="ward_code" class="label-text text-xs font-medium mb-1">Xã nơi làm việc</label>
            <select id="ward_code" name="ward_code" class="select select-bordered select-sm w-full ts-init">
                <option value="">Chọn xã</option>
                @foreach ($wards as $ward)<option value="{{ $ward->ward_code }}" @selected(old('ward_code') === $ward->ward_code)>{{ $ward->name }}</option>@endforeach
            </select></div>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Số lượng</span>
            <input type="number" name="quantity" value="{{ old('job_category_id') ? old('quantity') : '' }}" min="1" max="999999" required class="input input-bordered input-sm w-full"></label>
        <button class="btn btn-primary btn-sm">Thêm</button>
    </div>
</form>
@endif

<div class="flex flex-wrap items-center justify-between gap-3 mb-3">
    <p class="text-sm text-base-content/60">
        Dự kiến <b>{{ $number($totals[Status::Planned->value] ?? 0) }}</b> · Đã xác nhận <b>{{ $number($totals[Status::Confirmed->value] ?? 0) }}</b> người
    </p>
    @if ($canConfirm)
    <form id="confirm-form" method="POST" action="{{ route('backend.recruitment-demands.confirm') }}" class="flex items-center gap-3"
          onsubmit="return confirm('Xác nhận các dòng đã chọn?')">@csrf
        <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" class="checkbox checkbox-xs"
            onchange="document.querySelectorAll('[name=\'ids[]\']').forEach(box => box.checked = this.checked)"> Chọn tất cả trong trang</label>
        <button class="btn btn-success btn-sm">Xác nhận dòng đã chọn</button>
    </form>
    @endif
</div>

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr>@if ($canConfirm)<th></th>@endif @if ($reviews)<th>Tổ chức</th>@endif<th>Nghề</th><th>Xã, phường</th><th>Số lượng</th><th>Trạng thái</th><th>Nguồn</th><th></th></tr></thead>
        <tbody>
            @forelse ($demands as $demand)
            <tr>
                @if ($canConfirm)<td>@if ($demand->status === Status::Planned && $demand->entered_by !== auth()->id())<input type="checkbox" name="ids[]" value="{{ $demand->id }}" form="confirm-form" aria-label="Chọn dòng" class="checkbox checkbox-xs">@endif</td>@endif
                @if ($reviews)<td>{{ $demand->organization->name }}</td>@endif
                <td>{{ $demand->jobCategory->code }} – {{ $demand->jobCategory->name }}</td>
                <td>{{ $demand->ward->name }}</td>
                <td>
                    @if ($canManage && $demand->status === Status::Planned)
                    <form method="POST" action="{{ route('backend.recruitment-demands.update', $demand) }}" class="flex gap-1">@csrf @method('PUT')
                        <input type="number" name="quantity" value="{{ $demand->quantity }}" min="1" max="999999" required aria-label="Số lượng" class="input input-bordered input-xs w-20">
                        <button class="btn btn-ghost btn-xs">Lưu</button></form>
                    @else {{ $number($demand->quantity) }} @endif
                </td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $demand->status->badgeClass() }}">{{ $demand->status->label() }}</span>
                    @if ($canConfirm && $demand->status === Status::Planned && $demand->entered_by === auth()->id())<p class="text-xs text-base-content/50 mt-1">Bạn nhập, cần người khác xác nhận</p>@endif
                    @if ($demand->confirmed_at)<p class="text-xs text-base-content/50 mt-1">{{ $demand->confirmer?->name }} · {{ $demand->confirmed_at->format('d/m/Y') }}</p>@endif</td>
                <td class="text-xs">{{ $demand->dataSource->name }}</td>
                <td class="text-right whitespace-nowrap">
                    @if ($canConfirm && $demand->status !== Status::Planned)
                    <form method="POST" action="{{ route('backend.recruitment-demands.reopen', $demand) }}" class="inline">@csrf<button class="btn btn-ghost btn-xs">Đưa về dự kiến</button></form>
                    @endif
                    @if ($canManage && ($demand->status === Status::Planned || ($canConfirm && $demand->status === Status::Confirmed)))
                    <form method="POST" action="{{ route('backend.recruitment-demands.cancel', $demand) }}" class="inline" onsubmit="return confirm('Hủy nhu cầu này?')">@csrf<button class="btn btn-ghost btn-xs text-error">Hủy</button></form>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center text-base-content/50 py-8">Chưa có nhu cầu nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $demands->links() }}</div>
@endif
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

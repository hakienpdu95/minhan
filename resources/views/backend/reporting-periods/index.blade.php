@extends('layouts.backend')
@section('title', 'Kỳ báo cáo')

@section('content')
@include('backend.partials.data-process')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Kỳ báo cáo</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Nháp → Chờ duyệt → Đã chốt. Kỳ đã chốt không sửa được số liệu; người duyệt phải khác người gửi.</p>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@can('reporting_period.submit')
<form method="POST" action="{{ route('backend.reporting-periods.store') }}" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    @csrf
    <div class="card-body p-4 flex flex-row flex-wrap items-end gap-3">
        <label class="form-control flex flex-col"><span class="label-text text-xs font-medium mb-1">Mã kỳ</span>
            <input name="code" value="{{ old('code') }}" required maxlength="30" placeholder="2027-Q1" class="input input-bordered input-sm w-32"></label>
        <label class="form-control flex flex-col grow"><span class="label-text text-xs font-medium mb-1">Tên kỳ</span>
            <input name="name" value="{{ old('name') }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
        <label class="form-control flex flex-col"><span class="label-text text-xs font-medium mb-1">Từ ngày</span>
            <input type="date" name="starts_on" value="{{ old('starts_on') }}" required class="input input-bordered input-sm"></label>
        <label class="form-control flex flex-col"><span class="label-text text-xs font-medium mb-1">Đến ngày</span>
            <input type="date" name="ends_on" value="{{ old('ends_on') }}" required class="input input-bordered input-sm"></label>
        <button class="btn btn-primary btn-sm">Tạo kỳ</button>
    </div>
</form>
@endcan

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Kỳ</th><th>Thời gian</th><th>Hồ sơ</th><th>Trạng thái</th><th>Người gửi</th><th>Người duyệt</th><th></th></tr></thead>
        <tbody>
            @forelse ($periods as $period)
            <tr>
                <td><p class="font-medium">{{ $period->code }}</p><p class="text-xs text-base-content/50">{{ $period->name }}</p></td>
                <td class="text-xs whitespace-nowrap">{{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }}</td>
                <td>{{ $period->labor_profiles_count }}</td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $period->status->badgeClass() }}">{{ $period->status->label() }}</span></td>
                <td class="text-xs">{{ $period->submitter?->name ?? '—' }}</td>
                <td class="text-xs">{{ $period->approver?->name ?? '—' }}<br>{{ $period->locked_at?->format('d/m/Y H:i') }}</td>
                <td class="text-right">
                    @if ($period->status === \App\Enums\ReportingPeriodStatus::Draft)
                        @can('reporting_period.submit')
                        <form method="POST" action="{{ route('backend.reporting-periods.submit', $period) }}">@csrf
                            <button class="btn btn-primary btn-xs">Gửi duyệt</button></form>
                        @endcan
                    @elseif ($period->status === \App\Enums\ReportingPeriodStatus::Pending)
                        @can('reporting_period.approve')
                        <div class="flex flex-wrap justify-end gap-2">
                            <form method="POST" action="{{ route('backend.reporting-periods.return', $period) }}" class="flex gap-1">@csrf
                                <input name="reason" required minlength="5" maxlength="255" placeholder="Lý do trả lại" aria-label="Lý do trả lại" class="input input-bordered input-xs w-40">
                                <button class="btn btn-ghost btn-xs">Trả lại</button></form>
                            @if ($period->submitted_by !== auth()->id())
                            <form method="POST" action="{{ route('backend.reporting-periods.approve', $period) }}"
                                  onsubmit="return confirm('Chốt kỳ này? Số tổng hợp sẽ được lưu cố định và không thể mở lại.')">@csrf
                                <button class="btn btn-success btn-xs">Duyệt chốt</button></form>
                            @endif
                        </div>
                        @endcan
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/50 py-8">Chưa có kỳ báo cáo nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $periods->links() }}</div>
@endsection

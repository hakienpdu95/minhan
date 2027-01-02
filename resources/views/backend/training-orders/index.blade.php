@extends('layouts.backend')
@section('title', 'Đặt hàng đào tạo')

@section('content')
@php($number = fn ($n) => number_format((int) $n, 0, ',', '.'))
@if ($chosen)
@include('backend.training-orders._place')
@else
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Đặt hàng đào tạo</h1>
    </div>
    @if ($period)
    <form method="GET" class="flex flex-wrap items-end gap-2">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
            </select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trạng thái đơn</span>
            <select name="status" class="select select-bordered select-sm" onchange="this.form.submit()"><option value="">Tất cả</option>
                @foreach (\App\Enums\ExchangeStatus::cases() as $case)<option value="{{ $case->value }}" @selected($status === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></label>
    </form>
    @endif
</div>

@include('backend.training-orders._errors')

@includeWhen($overview !== null, 'backend.training-orders._overview')
@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 mb-5 text-center text-base-content/70">Chưa có kỳ báo cáo nào.</div>
@else
@includeWhen($progress !== null, 'backend.training-orders._progress')
{{-- Đơn đã có thì theo dõi trước, đặt thêm sau. --}}
@includeWhen($orders->isNotEmpty() || ! $canPlace, 'backend.training-orders._orders')
@includeWhen($canPlace, 'backend.training-orders._demands')
@endif
@includeWhen($upskilling->isNotEmpty() || $canUpskill, 'backend.training-orders._upskilling')

@if ($approvalMode)
<form method="POST" action="{{ route('backend.training-orders.approval-mode') }}" class="card bg-base-100 border border-base-200 p-4 flex-row flex-wrap items-end gap-2">
    @csrf @method('PUT')
    <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Cách gửi đơn của đơn vị</span>
        <select name="mode" class="select select-bordered select-sm">@foreach (\App\Support\OrderApproval::LABELS as $value => $label)<option value="{{ $value }}" @selected($approvalMode === $value)>{{ $label }}</option>@endforeach</select></label>
    <button class="btn btn-outline btn-sm">Lưu</button>
    <p class="text-xs text-base-content/70 self-end pb-2">Áp dụng cho đơn lập từ lúc lưu.</p>
</form>
@endif
@endif
<x-form-widgets />
@endsection

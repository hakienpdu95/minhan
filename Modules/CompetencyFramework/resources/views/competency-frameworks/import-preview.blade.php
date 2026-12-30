@extends('layouts.backend')
@section('title', 'Xem trước khung nhập')

@section('content')
<h1 class="text-2xl font-bold">Xem trước: {{ $report->reference }}</h1>
<p class="text-sm text-base-content/70 mt-1 mb-4">{{ $fileName }}. <b>Hệ thống chưa ghi gì.</b> {{ $report->isNew ? 'Xác nhận thì tạo khung mới ở dạng bản nháp.' : 'Xác nhận thì cập nhật bản nháp đang có của khung này.' }} Khung của: {{ $report->owner }}.</p>

@if ($report->errors)
<div class="alert alert-error py-3 px-4 mb-5 text-sm">File có {{ count($report->errors) }} lỗi nên không ghi được. Hãy sửa file rồi tải lại.</div>
@elseif (! $report->hasChanges())
<div class="alert py-3 px-4 mb-5 text-sm">File giống hệt nội dung đang lưu nên không có gì để ghi.</div>
@endif

<dl class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
    @foreach (['Bộ chuẩn thêm' => $report->created, 'Bộ chuẩn sửa' => $report->updated, 'Giữ nguyên' => $report->unchanged, 'Lỗi' => count($report->errors)] as $label => $count)
    <div class="card bg-base-100 border p-3 {{ $label === 'Lỗi' && $count ? 'border-error' : 'border-base-200' }}"><dt class="text-xs text-base-content/70">{{ $label }}</dt><dd class="text-xl font-bold">{{ $count }}</dd></div>
    @endforeach
</dl>

@if ($report->errors)
<h2 class="font-semibold mb-2">Lỗi{{ count($report->errors) > 200 ? ' (200 lỗi đầu)' : '' }}</h2>
<div class="card bg-base-100 shadow-sm border border-base-200 overflow-auto max-h-96 mb-5"><table class="table table-sm">
    <thead><tr><th>Vị trí</th><th>Lý do</th></tr></thead>
    <tbody>@foreach (array_slice($report->errors, 0, 200) as $error)<tr><td>{{ $error['where'] }}</td><td>{{ $error['message'] }}</td></tr>@endforeach</tbody>
</table></div>
@endif

@if ($report->warnings)
<div class="alert alert-warning py-3 px-4 mb-5 text-sm"><ul class="list-disc list-inside">@foreach ($report->warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>
@endif

@if ($report->changes && ! $report->errors)
<h2 class="font-semibold mb-2">Thay đổi{{ count($report->changes) > 200 ? ' (200 dòng đầu, tổng ' . count($report->changes) . ')' : '' }}</h2>
<div class="card bg-base-100 shadow-sm border border-base-200 overflow-auto max-h-96 mb-5"><ul class="p-4 text-sm space-y-1">@foreach (array_slice($report->changes, 0, 200) as $change)<li>{{ $change }}</li>@endforeach</ul></div>
@endif

<div class="flex flex-wrap gap-2">
    @if (! $report->errors && $report->hasChanges())
    <form method="POST" action="{{ route('backend.competency-frameworks.import.commit', [$token, ...request()->query->all()]) }}" onsubmit="this.querySelector('button').disabled = true">@csrf
        <button class="btn btn-primary btn-sm">Ghi vào bản nháp</button></form>
    @endif
    <form method="POST" action="{{ route('backend.competency-frameworks.import.discard', [$token, ...request()->query->all()]) }}">@csrf <button class="btn btn-ghost btn-sm">Hủy, chọn file khác</button></form>
</div>
@endsection

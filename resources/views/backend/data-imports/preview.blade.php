@extends('layouts.backend')
@section('title', 'Xem trước file nạp')

@section('content')
@include('backend.partials.data-process')
@php
    $route  = "backend.data-imports.{$type->value}";
    $writes = $batch->rows_created + $batch->rows_updated;
    $done   = ! $batch->wasChanged(); // lô này đã nạp trọn từ trước nên không chạy lại
@endphp
<h1 class="text-2xl font-bold text-base-content">Xem trước: {{ mb_strtolower($type->label()) }}</h1>
<p class="text-sm text-base-content/60 mt-0.5 mb-5">{{ $batch->file_name }} · kỳ {{ $period->code }} · <b>chưa ghi gì vào hệ thống</b></p>

@if ($done)
<div class="alert py-3 px-4 mb-5 text-sm">File giống hệt đã được nạp trọn vẹn lúc {{ $batch->finished_at->format('H:i d/m/Y') }} nên không có gì để ghi. Kết quả lần đó:</div>
@elseif ($writes === 0)
<div class="alert alert-warning py-3 px-4 mb-5 text-sm">Không có dòng nào để ghi. {{ $batch->rows_error ? 'Hãy sửa các dòng lỗi rồi tải lại file.' : 'Mọi dòng đều trùng với số đang lưu.' }}</div>
@elseif ($batch->rows_error)
<div class="alert alert-warning py-3 px-4 mb-5 text-sm">Có dòng lỗi. Bạn có thể ghi các dòng hợp lệ trước, hoặc hủy để sửa file rồi tải lại.</div>
@endif

@include('backend.data-imports._result')

<div class="flex flex-wrap gap-2">
    @if (! $done && $writes)
    <form method="POST" action="{{ route("{$route}.commit", $token) }}" onsubmit="this.querySelector('button').disabled = true">@csrf
        <button class="btn btn-primary btn-sm">Ghi {{ number_format($writes, 0, ',', '.') }} dòng{{ $batch->rows_error ? ', bỏ qua ' . number_format($batch->rows_error, 0, ',', '.') . ' dòng lỗi' : '' }}</button></form>
    @endif
    <form method="POST" action="{{ route("{$route}.discard", $token) }}">@csrf <button class="btn btn-ghost btn-sm">Hủy, chọn file khác</button></form>
</div>
@endsection

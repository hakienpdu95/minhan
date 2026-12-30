@extends('layouts.backend')
@section('title', 'Kết quả nạp file')

@section('crumb', 'Kết quả nạp')

@section('content')
@include('backend.partials.data-process')
<h1 class="text-2xl font-bold text-base-content">{{ $batch->status->label() }}</h1>
<p class="text-sm text-base-content/60 mt-0.5 mb-5">{{ $type->label() }} · {{ $batch->file_name }} · kỳ {{ $batch->period?->code ?? '–' }} · chốt {{ $batch->cutoff_date->format('d/m/Y') }} · nguồn: {{ $batch->dataSource->name }}<br>
    {{ $batch->importer?->name ?? 'Dòng lệnh' }}, {{ ($batch->finished_at ?? $batch->created_at)->format('H:i d/m/Y') }}{{ $batch->organization ? ' · ' . $batch->organization->name : '' }}</p>

@include('backend.data-imports._result')
@if ($batch->rows_error)<p class="text-sm mb-4">Sửa các dòng lỗi rồi nạp lại cả file: dòng đã ghi sẽ được tính là trùng, không bị nhân đôi.</p>@endif

<a href="{{ route("backend.data-imports.{$type->value}.index", ['period' => $batch->period_id]) }}" class="btn btn-ghost btn-sm">Về trang nạp file</a>
@endsection

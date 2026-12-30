@extends('layouts.backend')
@section('title', 'Cập nhật khung bằng file')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold">Cập nhật khung bằng file</h1>
        <p class="text-sm text-base-content/70 mt-1 max-w-prose">{{ $framework->name }}, {{ $framework->version }} ({{ mb_strtolower($framework->status->label()) }})</p>
    </div>
    <a href="{{ route('backend.competency-frameworks.edit', $framework) }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<section class="card bg-base-100 border border-base-200"><div class="card-body p-4 sm:p-6 gap-5">
    <div>
        <h2 class="font-semibold">1. Tải nội dung hiện tại của khung</h2>
        <p class="text-sm text-base-content/70 mb-2">Sửa hoặc thêm dòng trong file này, giữ nguyên mã khung và số phiên bản.</p>
        <a class="btn btn-outline btn-sm" href="{{ route('backend.competency-frameworks.export', [$framework, 'csv']) }}">Tải CSV</a>
        <a class="btn btn-ghost btn-sm" href="{{ route('backend.competency-frameworks.export', [$framework, 'json']) }}">Tải JSON</a>
    </div>
    <div class="space-y-2">
        <h2 class="font-semibold">2. Tải file đã sửa lên</h2>
        @include('competencyframework::competency-frameworks._upload')
    </div>
    @include('competencyframework::competency-frameworks._file_rules')
</div></section>
@endsection

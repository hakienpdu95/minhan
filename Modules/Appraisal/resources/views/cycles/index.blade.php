@extends('layouts.backend')
@section('title', 'Đợt đánh giá năng lực')

@section('content')
@include('backend.partials.assessment-process')
<div x-data="appraisalCycleList({{ Js::from(route('backend.api.appraisal-cycles')) }})">
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div class="max-w-3xl">
        <h1 class="text-2xl font-bold text-base-content">Đợt đánh giá năng lực</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Quản lý và chuyên gia chấm từng người theo yêu cầu của vị trí đang giữ. Phiếu đã chốt cập nhật Bản sao số, cho biết ai còn thiếu năng lực nào để đào tạo.</p>
    </div>
    @can('create', \Modules\Appraisal\Models\AppraisalCycle::class)
    <a href="{{ route('backend.appraisal-cycles.create') }}" class="btn btn-primary btn-sm">Tạo đợt đánh giá</a>
    @endcan
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4" role="group" aria-label="Lọc theo tình trạng">
    @foreach ($tabs as $key => [$name, $hint])
    <button type="button" @click="filters.status = '{{ $key }}'" x-bind:aria-pressed="filters.status === '{{ $key }}'" x-bind:class="filters.status === '{{ $key }}' ? 'border-primary' : 'border-base-200'"
            class="flex flex-col items-start bg-base-100 border rounded-box p-4 text-left cursor-pointer hover:border-primary">
        <span class="block text-sm font-semibold">{{ $name }}</span>
        <span class="block text-2xl font-bold my-0.5" x-text="{{ $key === '' ? 'total' : "counts.{$key} ?? 0" }}">0</span>
        <span class="block text-xs text-base-content/70">{{ $hint }}</span>
    </button>
    @endforeach
</div>

<div class="flex flex-wrap items-end gap-3 mb-4">
    <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-semibold mb-1">Tên đợt</span>
        <input type="search" x-model.debounce.350ms="filters.q" autocomplete="off" class="input input-bordered input-sm w-full"></label>
    @if ($organizations->isNotEmpty())
    <div class="flex flex-col w-72"><label for="filter-organization_id" class="text-xs font-semibold mb-1">Đơn vị</label>
        <select id="filter-organization_id"><option value="">Tất cả đơn vị</option>@foreach ($organizations as $organization)<option value="{{ $organization->id }}">{{ $organization->name }}</option>@endforeach</select></div>
    @endif
    <div class="flex flex-col w-36"><label for="filter-year" class="text-xs font-semibold mb-1">Năm bắt đầu</label>
        <select id="filter-year"><option value="">Mọi năm</option>@foreach ($years as $year)<option value="{{ $year }}">{{ $year }}</option>@endforeach</select></div>
    <button type="button" class="btn btn-ghost btn-sm" x-show="filtered" x-cloak @click="reset()">Bỏ lọc</button>
</div>

<p class="alert alert-error py-2 px-4 mb-4 text-sm" x-show="failed" x-cloak>Không tải được danh sách. Hãy tải lại trang.</p>
<div class="card bg-base-100 border border-base-200 overflow-hidden tabulator-daisy"><div id="appraisal-cycle-table"></div></div>
</div>
@endsection

@push('styles')
    <x-tabulator-theme />
    @vite(['Modules/Appraisal/resources/assets/sass/appraisal.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tabulator.js', 'resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js', 'Modules/Appraisal/resources/assets/js/appraisal.js'], 'build/backend')
@endpush

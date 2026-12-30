@extends('layouts.backend')
@section('title', 'Tạo khung năng lực')

@section('content')
<div class="max-w-2xl" x-data="{ way: @js($errors->any() && old('code') === null ? 'file' : 'hand') }">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div class="grow basis-60">
            <h1 class="text-2xl font-bold">Tạo khung năng lực</h1>
            <p class="text-sm text-base-content/70 mt-1">Khung là danh mục năng lực có phiên bản, mỗi năng lực gọi là một Bộ chuẩn. Muốn sửa khung đã có, mở khung đó từ <a class="link" href="{{ route('backend.competency-frameworks.index') }}">danh sách</a>.</p>
        </div>
        <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
    </div>

    @if ($errors->any())
    <div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="card bg-base-100 border border-base-200" aria-label="Tạo khung"><div class="card-body p-4 sm:p-6 gap-5">
        <fieldset class="grid gap-3 sm:grid-cols-2 text-sm">
            <legend class="font-medium mb-2">Bạn đã có sẵn file danh sách Bộ chuẩn chưa?</legend>
            @foreach (['hand' => ['Chưa, nhập tay', 'Tạo khung trước, thêm từng Bộ chuẩn sau.'], 'file' => ['Có, lấy từ file', 'Tạo khung và nạp mọi Bộ chuẩn một lần.']] as $value => [$label, $hint])
            <label class="flex gap-3 border rounded-box p-3 cursor-pointer" :class="way === '{{ $value }}' ? 'border-primary' : 'border-base-300'">
                <input type="radio" value="{{ $value }}" x-model="way" class="radio radio-primary radio-sm mt-0.5">
                <span><span class="font-medium">{{ $label }}</span><span class="block text-base-content/70">{{ $hint }}</span></span></label>
            @endforeach
        </fieldset>

        <form x-show="way === 'hand'" method="POST" action="{{ route('backend.competency-frameworks.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <div class="sm:col-span-3 min-w-0">@include('competencyframework::competency-frameworks._owner', ['id' => 'owner-hand', 'value' => old('owner'), 'required' => true, 'hint' => 'Khung của một tổ chức thì chỉ tổ chức đó chọn được cho hồ sơ vị trí.'])</div>
            <label class="flex flex-col sm:col-span-3"><span class="text-xs font-medium mb-1">Tên khung</span>
                <input name="name" value="{{ old('name') }}" required maxlength="255" placeholder="VD: Khung năng lực công chức cấp xã" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Mã khung (chữ không dấu, số, gạch ngang)</span>
                <input name="code" value="{{ old('code') }}" required maxlength="50" placeholder="VD: KNL-CAPXA" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Phiên bản</span>
                <input name="version" value="{{ old('version', 'v1.0') }}" required maxlength="20" class="input input-bordered input-sm w-full"></label>
            <div class="sm:col-span-3 flex flex-wrap items-center justify-between gap-3 mt-1">
                <p class="text-sm text-base-content/70">Tiếp theo: thêm Bộ chuẩn, rồi gửi duyệt.</p>
                <button class="btn btn-primary btn-sm">Tạo khung</button>
            </div>
        </form>

        <div x-show="way === 'file'" x-cloak class="space-y-3">
            <p class="text-sm">Chưa đúng mẫu? Tải file mẫu <a class="link" href="{{ route('backend.competency-frameworks.import.template', 'csv') }}">CSV</a> (mở bằng Excel) hoặc <a class="link" href="{{ route('backend.competency-frameworks.import.template', 'json') }}">JSON</a>.</p>
            @include('competencyframework::competency-frameworks._upload', ['framework' => null])
            @include('competencyframework::competency-frameworks._file_rules')
        </div>
    </div></section>
</div>
@endsection

@push('styles')
    @vite(['Modules/CompetencyFramework/resources/assets/sass/competencyframework.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

@extends('layouts.backend')
@section('title', 'Tạo hồ sơ vị trí')

@section('content')
<div class="max-w-2xl">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div class="grow basis-60">
            <h1 class="text-2xl font-bold">Tạo hồ sơ vị trí</h1>
            <p class="text-sm text-base-content/70 mt-1">Hồ sơ ghi nhiệm vụ và năng lực mà một vị trí cần có trong một tổ chức. Hồ sơ mới là bản nháp, sửa được cho đến khi ban hành.</p>
        </div>
        <a href="{{ route('backend.role-profiles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
    </div>

    @if ($errors->any())
    <div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('backend.role-profiles.store') }}" novalidate data-role-profile-form class="card bg-base-100 border border-base-200">
        @csrf
        <div class="card-body p-4 sm:p-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
            @if ($isGlobalManager)
            <div class="form-control min-w-0 sm:col-span-3">
                <label for="ts-organization_id" class="text-xs font-medium mb-1">Tổ chức</label>
                <select id="ts-organization_id" name="organization_id" required data-req="Chọn tổ chức" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chọn tổ chức</option>
                    @foreach ($organizations as $org)<option value="{{ $org->id }}" @selected(old('organization_id') == $org->id)>{{ $org->name }}</option>@endforeach
                </select>
            </div>
            @endif
            <div class="form-control min-w-0 sm:col-span-3">
                <label for="ts-job_position_id-ts-control" class="flex justify-between text-xs mb-1"><span class="font-medium">Vị trí việc làm</span></label>
                <select id="ts-job_position_id" name="job_position_id" data-req="Chọn vị trí việc làm" class="select select-bordered select-sm w-full"
                        data-url="{{ route('backend.api.job-positions.tree') }}" data-organization="{{ $isGlobalManager ? '' : auth()->user()->organization_id }}"
                        data-value="{{ old('job_position_id', request('job_position_id')) }}" data-restoring="{{ old('job_position_id') ? 1 : '' }}"></select>
                <div class="text-xs text-base-content/70 mt-1" data-position-hint aria-live="polite">Đang tải danh sách vị trí…</div>
                <p class="text-xs text-base-content/70 mt-1">Chưa có vị trí này? <a href="{{ route('backend.job-positions.create') }}" class="link">Tạo vị trí</a></p>
            </div>

            <div class="sm:col-span-3 border-t border-base-200 pt-4 text-sm" data-competency-sources data-url="{{ route('backend.api.role-profiles.competency-sources') }}" data-selected="{{ old('copy_from') }}">
                <h2 class="font-semibold">Năng lực</h2>
                <div class="form-control min-w-0 mt-2">
                    <label for="framework_code" class="text-xs font-medium mb-1">Khung năng lực</label>
                    <select id="framework_code" name="framework_code" data-req="Chọn khung năng lực" class="select select-bordered select-sm w-full ts-init">
                        <option value="">Chọn khung</option>
                        @foreach ($frameworks as $item)<option value="{{ $item->code }}" @selected(old('framework_code') === $item->code)>{{ \Modules\RoleProfile\Support\SelectableCompetencies::label($item) }}</option>@endforeach
                    </select>
                </div>
                <p class="text-xs text-base-content/70 mt-1" data-hint aria-live="polite"></p>
                <div class="mt-3" data-source hidden>
                    <label for="copy_from" class="text-xs font-medium mb-1 block">Chép năng lực từ vị trí tương tự (không bắt buộc)</label>
                    <select id="copy_from" name="copy_from" class="select select-bordered select-sm w-full ts-init"><option value="">Không chép, tự thêm sau</option></select>
                    <dl class="mt-3" data-preview></dl>
                </div>
            </div>

            <div class="sm:col-span-3 flex justify-end"><button class="btn btn-primary btn-sm">Tạo hồ sơ</button></div>
        </div>
    </form>
</div>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite([
        'resources/js/modules/tom-select.js',
        'Modules/RoleProfile/resources/assets/js/role-profile.js',
    ], 'build/backend')
@endpush

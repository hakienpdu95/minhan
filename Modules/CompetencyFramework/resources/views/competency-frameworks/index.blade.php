@extends('layouts.backend')
@section('title', 'Khung năng lực')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div class="min-w-0">
        <h1 class="text-2xl font-bold">Khung năng lực</h1>
        <p class="text-sm text-base-content/70 mt-1">Mỗi khung là một danh mục năng lực (Bộ chuẩn) có phiên bản. Hồ sơ vị trí chọn năng lực từ khung.</p>
    </div>
    @can('create', \Modules\CompetencyFramework\Models\CompetencyFramework::class)
    <a href="{{ route('backend.competency-frameworks.create') }}" class="btn btn-primary btn-sm">Tạo khung</a>
    @endcan
</div>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách khung">
    <div class="flex flex-wrap items-end gap-3 p-4">
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-medium mb-1">Tên, mã khung hoặc tổ chức</span>
            <input type="search" id="framework-search" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <div class="flex flex-col w-full sm:w-52"><label for="framework-status" class="text-xs font-medium mb-1">Trạng thái</label>
            <select id="framework-status" autocomplete="off" class="select select-bordered select-sm w-full ts-init">
                <option value="">Tất cả trạng thái</option>
                @foreach (\Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus::cases() as $status)<option value="{{ $status->value }}">{{ $status->label() }}</option>@endforeach
            </select></div>
    </div>
    <div class="tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-hidden"><div id="framework-table" data-rows="{{ $rows->toJson() }}"></div></div>
</section>

<dialog id="framework-delete" class="modal" aria-labelledby="framework-delete-title">
    <form method="POST" class="modal-box max-w-sm">
        @csrf @method('DELETE')
        <h3 id="framework-delete-title" class="font-semibold text-lg">Xóa bản nháp này?</h3>
        <p class="text-sm mt-2" data-name></p>
        <p class="text-sm text-error" data-used></p>
        <div class="modal-action mt-4">
            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button>
            <button class="btn btn-error btn-sm">Xóa</button>
        </div>
    </form>
    <form method="dialog" class="modal-backdrop"><button>Đóng</button></form>
</dialog>
@endsection

@push('styles')
    <x-tabulator-theme />
    @vite(['Modules/CompetencyFramework/resources/assets/sass/competencyframework.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tabulator.js', 'resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js', 'Modules/CompetencyFramework/resources/assets/js/competencyframework.js'], 'build/backend')
@endpush

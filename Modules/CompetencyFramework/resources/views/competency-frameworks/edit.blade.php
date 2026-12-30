@extends('layouts.backend')
@section('title', 'Khung năng lực — ' . $framework->code)

@section('crumb', $framework->name)

@section('content')
@php
    $canUpdate = auth()->user()->can('update', $framework);
    $example   = \Modules\CompetencyFramework\Models\CompetencyFramework::EXAMPLE_DEFINITION;
    $blank     = \Modules\CompetencyFramework\Models\CompetencyFramework::NO_DEFINITION;
    // Dữ liệu cho hộp nhập, theo mã bất biến.
    $rows = $editable ? $standards->getCollection()->mapWithKeys(fn ($standard) => [$standard['code'] => [
        'url'        => route('backend.competency-frameworks.standards.update', [$framework, $standard['code'], ...request()->query->all()]),
        'name'       => $standard['name'],
        'usage'      => $usage->lines($standard['code']),
        'definition' => $standard['definition'] === $blank ? '' : $standard['definition'],
        'levels'     => collect($standard['levels'])->mapWithKeys(fn ($level) => [substr($level['level'], 1) => $level['behavior'] === \Modules\CompetencyFramework\Enums\ProficiencyScale::from((int) substr($level['level'], 1))->defaults()['behavior'] ? '' : $level['behavior']]),
    ]]) : collect();
    $adding = $editable && $errors->any() && old('ref_code') !== null;
    $addGroup = (string) ($adding ? old('group') : ($filters['group'] ?? $groups->first()['code'] ?? ''));
    $todo     = $rows->filter(fn ($row) => $row['definition'] === '')->keys();
@endphp
<div x-data="{ info: @js($editable && ! $adding && ($errors->hasAny(['owner', 'name', 'legal_basis', 'effective_from', 'effective_to', 'description']))), rows: @js((object) $rows->all()), row: { levels: {} }, more: false,
        adding: @js($adding), next: @js((object) $nextRefs), group: @js($addGroup), ref: @js((string) old('ref_code')),
        write(code) { const row = this.rows[code]; if (! row) return; this.row = { ...row, levels: { ...row.levels } }; this.more = Object.values(row.levels).some(Boolean); this.$refs.write.showModal(); this.$nextTick(() => this.$refs.definition.focus()) } }"
    x-init="ref ||= next[group] ?? ''; $watch('group', value => ref = next[value] ?? ''); @if (session('open')) $nextTick(() => write(@js(session('open')))) @endif">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold">{{ $framework->name }}</h1>
            <p class="flex flex-wrap items-center gap-x-3 text-sm text-base-content/70 mt-1">
                <span class="badge badge-sm {{ $framework->status->badgeClass() }}">{{ $framework->status->label() }}</span>
                <span>Phiên bản {{ $framework->version }}</span><span>Mã {{ $framework->code }}</span><span>{{ $framework->ownerLabel() }}</span><span>{{ $usage->profiles ? "{$usage->profiles} hồ sơ vị trí đang dùng" : 'Chưa có hồ sơ vị trí nào dùng' }}</span>
            </p>
            @if ($editable && $framework->description)<p class="text-sm mt-1 max-w-prose">{{ $framework->description }}</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-1">
            <div class="dropdown sm:dropdown-end">
                <button type="button" tabindex="0" class="btn btn-ghost btn-sm">Nhập, xuất file</button>
                <ul tabindex="0" class="dropdown-content menu bg-base-100 border border-base-300 rounded-box shadow z-10 w-56 p-1">
                    <li><a href="{{ route('backend.competency-frameworks.export', [$framework, 'csv']) }}">Xuất CSV</a></li>
                    <li><a href="{{ route('backend.competency-frameworks.export', [$framework, 'json']) }}">Xuất JSON</a></li>
                    @if ($editable)<li><a href="{{ route('backend.competency-frameworks.import', ['framework' => $framework->id]) }}">Cập nhật bằng file</a></li>@endif
                </ul>
            </div>
            @if ($canUpdate && ! $editable)<button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('new-version').showModal()">Tạo phiên bản mới</button>@endif
            <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        </div>
    </div>

    @if ($errors->any())
    <div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @unless ($editable)
    <div class="alert py-2 px-4 mb-4 text-sm">{{ $canUpdate ? 'Khung ' . mb_strtolower($framework->status->label()) . ' nên chỉ để xem. Muốn đổi nội dung, hãy tạo phiên bản mới.' : 'Bạn chỉ có quyền xem khung này.' }}</div>
    @endunless

    @include('competencyframework::competency-frameworks._review')

    <section class="card bg-base-100 border border-base-200" aria-label="Bộ chuẩn"><div class="card-body p-4 sm:p-6 gap-0">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div>
                <h2 class="font-semibold text-lg">Bộ chuẩn <span class="font-normal text-sm text-base-content/70">({{ $standards->total() }})</span></h2>
                <p class="text-sm text-base-content/70">Mỗi Bộ chuẩn là một năng lực. Bấm vào tên để xem vị trí nào cần và cần ở mức nào.</p>
            </div>
            @if ($editable)<button type="button" class="btn btn-outline btn-sm" x-show="! adding" @click="adding = true">Thêm Bộ chuẩn</button>@endif
        </div>
        @if ($editable)
        <form x-show="adding" x-cloak x-ref="add" method="POST" action="{{ route('backend.competency-frameworks.standards.store', [$framework, ...request()->query->all()]) }}" class="grid gap-3 sm:grid-cols-6 border border-base-300 rounded-box p-4 mb-4">
            @csrf
            @if ($groups->isNotEmpty())
            <div class="flex flex-col min-w-0 sm:col-span-4"><label for="add-group" class="text-xs font-medium mb-1">Nhóm</label>
                <select id="add-group" name="group" x-model="group" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Nhóm mới</option>
                    @foreach ($groups as $group)<option value="{{ $group['code'] }}" @selected($addGroup === $group['code'])>{{ $group['name'] }}</option>@endforeach
                </select></div>
            @endif
            <template x-if="group === ''"><div class="grid gap-3 sm:grid-cols-6 sm:col-span-6">
                <label class="flex flex-col sm:col-span-4"><span class="text-xs font-medium mb-1">Tên nhóm mới</span>
                    <input name="group_name" value="{{ old('group_name') }}" required maxlength="255" placeholder="VD: Năng lực chuyên môn" class="input input-bordered input-sm w-full"></label>
                <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Mã nhóm mới</span>
                    <input name="group_code" value="{{ old('group_code') }}" required maxlength="50" placeholder="VD: NL-CM" class="input input-bordered input-sm w-full"></label>
            </div></template>
            <label class="flex flex-col sm:col-span-4"><span class="text-xs font-medium mb-1">Tên Bộ chuẩn</span>
                <input name="name" value="{{ $adding ? old('name') : '' }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Mã</span>
                <input name="ref_code" x-model="ref" required maxlength="50" placeholder="VD: NL-CM-01" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col sm:col-span-6"><span class="text-xs font-medium mb-1">Định nghĩa</span>
                <textarea name="definition" rows="3" required maxlength="5000" placeholder="VD: {{ $example }}" class="textarea textarea-bordered textarea-sm w-full">{{ $adding ? old('definition') : '' }}</textarea></label>
            <div class="sm:col-span-6 flex flex-wrap items-center justify-end gap-2">
                <a class="link text-sm mr-auto" href="{{ route('backend.competency-frameworks.import', ['framework' => $framework->id]) }}">Thêm nhiều cùng lúc bằng file</a>
                <button type="button" class="btn btn-ghost btn-sm" @click="adding = false">Hủy</button>
                <button class="btn btn-primary btn-sm">Thêm</button>
            </div>
        </form>
        @endif
        @if ($standards->total() > 20 || array_filter(\Illuminate\Support\Arr::only($filters, ['group', 'q'])))
        @include('competencyframework::competency-frameworks._filters', ['action' => route('backend.competency-frameworks.edit', $framework)])
        @endif
        @include('competencyframework::competency-frameworks._standards')
    </div></section>

    @if ($editable)
    <dialog x-ref="write" class="modal" aria-labelledby="write-title">
        <form method="POST" :action="row.url" class="modal-box max-w-2xl">
            @csrf @method('PUT')
            <h3 id="write-title" class="font-semibold text-lg" x-text="row.name"></h3>
            <ul class="text-sm text-base-content/70"><template x-for="line in row.usage ?? []"><li x-text="line"></li></template></ul>
            <label class="flex flex-col mt-3"><span class="text-xs font-medium mb-1">Người có năng lực này làm được việc gì?</span>
                <textarea x-ref="definition" name="definition" x-model="row.definition" rows="4" required maxlength="5000" placeholder="VD: {{ $example }}" class="textarea textarea-bordered textarea-sm w-full"></textarea></label>
            <button type="button" class="link text-sm mt-3" x-show="! more" @click="more = true">Mô tả riêng cho từng mức</button>
            <fieldset x-show="more" x-cloak class="mt-4 space-y-3">
                <legend class="text-sm text-base-content/70">Mức nào để trống thì dùng mô tả chung.</legend>
                @foreach (\Modules\CompetencyFramework\Enums\ProficiencyScale::cases() as $level)
                <label class="flex flex-col"><span class="text-xs font-medium mb-1">{{ $level->value }}. {{ $level->label() }}</span>
                    <textarea name="levels[{{ $level->value }}]" x-model="row.levels[{{ $level->value }}]" rows="2" maxlength="5000" placeholder="{{ $level->standard() }}" class="textarea textarea-bordered textarea-sm w-full"></textarea></label>
                @endforeach
            </fieldset>
            <div class="modal-action mt-4">
                <button type="button" class="btn btn-ghost btn-sm" @click="$refs.write.close()">Hủy</button>
                @if ($todo->count() > 1)
                <button class="btn btn-outline btn-sm">Lưu</button>
                <button name="next" value="1" class="btn btn-primary btn-sm">Lưu, nhập tiếp</button>
                @else
                <button class="btn btn-primary btn-sm">Lưu</button>
                @endif
            </div>
        </form>
        <div class="modal-backdrop" @click="$refs.write.close()"></div>
    </dialog>
    @endif
</div>

@if ($canUpdate && ! $editable)
<dialog id="new-version" class="modal">
    <div class="modal-box max-w-sm">
        <h3 class="font-bold text-lg">Tạo phiên bản mới</h3>
        <p class="py-2 text-sm">Bản nháp mới có cùng danh sách Bộ chuẩn. Phiên bản {{ $framework->version }} giữ nguyên.</p>
        <form method="POST" action="{{ route('backend.competency-frameworks.new-version', $framework) }}">@csrf
            <input name="version" aria-label="Số phiên bản" placeholder="VD: v1.1" maxlength="20" required class="input input-bordered input-sm w-full">
            <div class="modal-action mt-4">
                <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button>
                <button class="btn btn-primary btn-sm">Tạo</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>Đóng</button></form>
</dialog>
@endif
@endsection

@push('styles')
    @vite(['Modules/CompetencyFramework/resources/assets/sass/competencyframework.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/flatpickr.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

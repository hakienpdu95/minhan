@extends('layouts.backend')
@section('title', 'Họ quy tắc — ' . $family->code)

@section('content')

<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $family->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5 font-mono">{{ $family->code }}</p>
        @if($family->description)
        <p class="text-sm text-base-content/60 mt-1">{{ $family->description }}</p>
        @endif
    </div>
    <a href="{{ route('backend.scoring-rule-families.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="alert alert-error py-2 px-4 mb-4 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5"
     x-data="newRuleVersionForm({{ Js::from(['templates' => $templates]) }})">
    <div class="card-body p-4">
        <h2 class="card-title text-sm mb-3">1. Tạo phiên bản quy tắc</h2>
        <form method="POST" action="{{ route('backend.scoring-rule-families.versions.store', $family) }}" class="space-y-3">
            @csrf
            <div class="flex flex-wrap items-end gap-3">
                <div class="form-control">
                    <label class="label py-0 pb-1">
                        <span class="label-text text-xs">Số phiên bản</span>
                        <span class="label-text-alt text-xs text-base-content/40">Tự động cấp</span>
                    </label>
                    <input type="text" value="{{ $nextMajorVersion }}" readonly disabled
                           title="Hệ thống tự động cấp số phiên bản major mới nhất cho họ quy tắc này."
                           class="input input-bordered input-sm w-28 font-mono text-base-content/60 bg-base-200">
                </div>
                <div class="form-control">
                    <label class="label py-0 pb-1"><span class="label-text text-xs">Công thức tính điểm</span></label>
                    <select name="rule_template_code" x-model="selectedCode" class="select select-bordered select-sm" required>
                        <option value="" disabled selected>— Chọn công thức —</option>
                        @foreach($templates as $t)
                        <option value="{{ $t['value'] }}">{{ $t['text'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-control">
                    <label class="label py-0 pb-1"><span class="label-text text-xs">Hiệu lực từ</span></label>
                    <input type="date" name="effective_from" class="input input-bordered input-sm">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Tạo phiên bản</button>
            </div>

            <div x-show="selected" x-cloak class="alert bg-info/10 border border-info/30 text-info-content py-3 px-4 text-sm">
                <div>
                    <p class="font-semibold">📌 Công thức tính: <span x-text="selected?.formula"></span></p>
                    <p class="mt-1 text-xs opacity-80" x-text="selected?.description"></p>
                    <template x-if="selected && Object.keys(selected.variables).length > 0">
                        <p class="mt-1.5 text-xs">
                            Công thức này cần khai báo biến số:
                            <template x-for="(v, code) in (selected?.variables || {})" :key="code">
                                <span class="badge badge-xs badge-info badge-outline ml-1" x-text="code + ' — ' + v.name"></span>
                            </template>
                        </p>
                    </template>
                    <template x-if="selected && Object.keys(selected.variables).length === 0">
                        <p class="mt-1.5 text-xs">Công thức này không cần khai báo thêm biến số.</p>
                    </template>
                </div>
            </div>
        </form>
    </div>
</div>

<h2 class="text-sm font-semibold text-base-content/60 mb-2">2. Các phiên bản đã tạo</h2>

<div class="space-y-4">
    @forelse($family->versions as $version)
    @php
        $allowedVariables = $version->rule_template_code->requiredVariables();
        $definedCodes     = $version->definitions->pluck('variable_code')->all();
        $remaining        = array_diff_key($allowedVariables, array_flip($definedCodes));
    @endphp
    <div class="card bg-base-100 shadow-sm border border-base-200 border-l-4 border-l-primary">
        <div class="card-body p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="font-mono font-semibold">{{ $version->version_number }}</span>
                    <span class="badge badge-sm {{ $version->status->badgeClass() }}">{{ $version->status->label() }}</span>
                    <span class="badge badge-sm badge-ghost" title="{{ $version->rule_template_code->description() }}">{{ $version->rule_template_code->label() }}</span>
                    <span class="badge badge-sm badge-ghost">{{ $version->definitions->count() }} biến số</span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" class="btn btn-ghost btn-xs" onclick="document.getElementById('new-version-{{ $version->id }}').showModal()">
                        Tạo phiên bản mới
                    </button>
                    @if($version->status->isEditable())
                    <form method="POST" action="{{ route('backend.scoring-rule-families.versions.destroy', [$family, $version]) }}"
                          onsubmit="return confirm('Xóa phiên bản &quot;{{ $version->version_number }}&quot;?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                    </form>
                    @endif
                </div>
            </div>

            <div class="mt-2 rounded bg-base-200/40 px-3 py-2 text-xs">
                <span class="font-medium">📌 {{ $version->rule_template_code->formulaDisplay() }}</span>
                <span class="text-base-content/60"> — {{ $version->rule_template_code->description() }}</span>
            </div>

            <dialog id="new-version-{{ $version->id }}" class="modal">
                <div class="modal-box max-w-sm">
                    <h3 class="font-bold text-lg">Tạo phiên bản mới</h3>
                    <p class="py-2 text-sm text-base-content/70">
                        Nhân bản toàn bộ biến số từ <span class="font-mono font-semibold">{{ $version->version_number }}</span>
                        sang phiên bản <span class="font-mono font-semibold text-primary">{{ $version->nextMinorVersion() }}</span>
                        (số phiên bản tự động cấp — bản gốc giữ nguyên bất biến).
                    </p>
                    <form method="POST" action="{{ route('backend.scoring-rule-families.versions.new-version', [$family, $version]) }}">
                        @csrf
                        <div class="modal-action mt-4">
                            <button type="submit" class="btn btn-primary btn-sm">Tạo</button>
                            <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('new-version-{{ $version->id }}').close()">Hủy</button>
                        </div>
                    </form>
                </div>
                <form method="dialog" class="modal-backdrop"><button>close</button></form>
            </dialog>

            <div class="mt-3 pl-4 border-l-2 border-base-200">
                <p class="text-xs font-medium text-base-content/60 mb-1.5">3. Biến số của phiên bản này</p>

                @if(count($allowedVariables) > 0)
                <table class="table table-xs">
                    <thead>
                        <tr class="text-xs">
                            <th>Mã biến</th>
                            <th>Tên giải thích</th>
                            <th>Kiểu dữ liệu</th>
                            <th class="text-right">Giá trị</th>
                            <th class="text-center">Bắt buộc</th>
                            @if($version->status->isEditable())
                            <th></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($version->definitions as $definition)
                        <tr>
                            <td class="font-mono">{{ $definition->variable_code }}</td>
                            <td>{{ $definition->variable_name }}</td>
                            <td>{{ $definition->data_type }}</td>
                            <td class="text-right font-mono">{{ $definition->value === null ? '—' : (float) $definition->value }}</td>
                            <td class="text-center">{{ $definition->is_required ? 'Có' : 'Không' }}</td>
                            @if($version->status->isEditable())
                            <td class="text-right">
                                <form method="POST" action="{{ route('backend.scoring-rule-families.versions.definitions.destroy', [$family, $version, $definition]) }}"
                                      onsubmit="return confirm('Xóa biến số &quot;{{ $definition->variable_code }}&quot;?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @endforeach
                        @if(empty($definedCodes))
                        <tr><td colspan="6" class="text-center text-base-content/40 py-3">Chưa khai báo biến số nào.</td></tr>
                        @endif
                    </tbody>
                </table>

                @if($version->status->isEditable())
                    @if(count($remaining) > 0)
                    <form method="POST" action="{{ route('backend.scoring-rule-families.versions.definitions.store', [$family, $version]) }}"
                          x-data="addVariableForm({{ Js::from($remaining) }})"
                          @submit="submitting = true"
                          class="flex flex-wrap items-end gap-2 mt-2">
                        @csrf
                        <div class="form-control">
                            <label class="label py-0 pb-1"><span class="label-text text-xs">Biến số (bắt buộc theo công thức)</span></label>
                            <select name="variable_code" x-model="code" @change="onPick()" class="select select-bordered select-xs" required>
                                <option value="" disabled selected>— Chọn biến số —</option>
                                <template x-for="(v, c) in variables" :key="c">
                                    <option :value="c" x-text="c + ' — ' + v.name"></option>
                                </template>
                            </select>
                        </div>
                        <div class="form-control flex-1 min-w-40">
                            <label class="label py-0 pb-1"><span class="label-text text-xs">Tên giải thích</span></label>
                            <input type="text" name="variable_name" x-model="name" class="input input-bordered input-xs w-full" required>
                        </div>
                        <div class="form-control">
                            <label class="label py-0 pb-1"><span class="label-text text-xs">Kiểu dữ liệu</span></label>
                            <select name="data_type" x-model="dataType" class="select select-bordered select-xs" required>
                                <option value="decimal">decimal</option>
                                <option value="integer">integer</option>
                                <option value="boolean">boolean</option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label class="label py-0 pb-1" for="value-{{ $version->id }}"><span class="label-text text-xs">Giá trị</span></label>
                            <input type="number" id="value-{{ $version->id }}" name="value" min="0" max="999.9999" step="any" class="input input-bordered input-xs w-24 text-right" required>
                        </div>
                        <label class="label cursor-pointer gap-1.5 py-1">
                            <span class="label-text text-xs">Bắt buộc</span>
                            <input type="checkbox" name="is_required" value="1" checked class="checkbox checkbox-xs">
                        </label>
                        <button type="submit" class="btn btn-primary btn-xs" :disabled="!code">Thêm biến số</button>
                    </form>
                    @else
                    <p class="text-xs text-base-content/40 mt-2">Đã khai báo đủ tất cả biến số công thức này yêu cầu.</p>
                    @endif
                @endif
                @else
                <p class="text-xs text-base-content/40">Công thức "{{ $version->rule_template_code->label() }}" không cần khai báo biến số.</p>
                @endif
            </div>
        </div>
    </div>
    @empty
    <div class="text-center text-base-content/50 py-10 text-sm">Chưa có phiên bản nào — tạo phiên bản đầu tiên ở khối bên trên.</div>
    @endforelse
</div>

@endsection

@push('scripts')
<script>
function newRuleVersionForm(config) {
    return {
        templates: config.templates,
        selectedCode: '',
        get selected() {
            return this.templates.find(t => t.value === this.selectedCode) ?? null;
        },
    };
}

function addVariableForm(variables) {
    return {
        variables,
        code: '',
        name: '',
        dataType: 'decimal',
        onPick() {
            const v = this.variables[this.code];
            if (v) {
                this.name = v.name;
                this.dataType = v.data_type;
            }
        },
    };
}
</script>
@endpush

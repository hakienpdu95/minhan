@extends('layouts.backend')
@section('title', 'Khung năng lực — ' . $framework->code)

@section('content')

<div x-data="frameworkCompetencyPicker({{ Js::from([
        'treeUrl'      => route('backend.competency-frameworks.tree', $framework),
        'saveUrl'      => route('backend.competency-frameworks.tree.save', $framework),
        'availableUrl' => route('backend.competency-frameworks.available-competencies'),
        'ruleId'       => $framework->scoring_rule_version_id ?? '',
        'canEdit'      => $framework->status->isEditable() && auth()->user()->can('update', $framework),
        'csrfToken'    => csrf_token(),
    ]) }})" x-init="init()">

    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold text-base-content">{{ $framework->name }}</h1>
                <span class="badge badge-sm {{ $framework->status->badgeClass() }}">{{ $framework->status->label() }}</span>
            </div>
            <p class="text-sm text-base-content/50 mt-0.5 font-mono">{{ $framework->code }} · {{ $framework->version }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('backend.competency-frameworks.show', $framework) }}" class="btn btn-ghost btn-sm">Xem nội dung</a>
            <a href="{{ route('backend.competency-frameworks.export', [$framework, 'json']) }}" class="btn btn-ghost btn-sm">Xuất JSON</a>
            <a href="{{ route('backend.competency-frameworks.export', [$framework, 'csv']) }}" class="btn btn-ghost btn-sm">Xuất CSV</a>
            @can('update', $framework)
            <button type="button" class="btn btn-ghost btn-sm gap-1.5" @click="showVersionModal = true">
                Tạo phiên bản mới
            </button>
            @endcan
            <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
    @endif

    <template x-if="!canEdit">
        <div class="alert py-2 px-4 mb-4 text-sm">
            {{ $framework->status->isEditable() ? 'Bạn chỉ có quyền xem khung này.' : 'Khung ở trạng thái "' . $framework->status->label() . '" nên không sửa trực tiếp được. Muốn sửa hãy tạo phiên bản mới.' }}
        </div>
    </template>

    <div x-show="error" x-cloak class="alert alert-error py-2 px-4 mb-4 text-sm items-start">
        <ul class="list-disc list-inside space-y-0.5">
            <template x-for="(msg, i) in (Array.isArray(error) ? error : [error])" :key="i">
                <li x-text="msg"></li>
            </template>
        </ul>
    </div>

    @include('competencyframework::competency-frameworks._review')

    <div class="card bg-base-100 shadow-sm border border-base-200 mb-4">
        <label class="card-body p-4 flex-row flex-wrap items-center gap-3">
            <span class="text-sm font-semibold">Quy tắc chấm điểm</span>
            <select x-model="ruleId" :disabled="!canEdit" class="select select-bordered select-sm w-full sm:w-96">
                <option value="">Chưa gắn</option>
                @foreach($rules as $rule)
                <option value="{{ $rule->id }}">{{ $rule->family->name }} {{ $rule->version_number }} ({{ $rule->rule_template_code->label() }}, {{ $rule->status->label() }})</option>
                @endforeach
                @if($framework->scoringRuleVersion && ! $rules->contains($framework->scoringRuleVersion))
                <option value="{{ $framework->scoring_rule_version_id }}">{{ $framework->scoringRuleVersion->version_number }} ({{ $framework->scoringRuleVersion->status->label() }})</option>
                @endif
            </select>
            <span class="text-xs text-base-content/60">Mọi phiếu chấm theo khung này dùng đúng quy tắc đã chọn. Chưa gắn thì chưa giao đánh giá được; duyệt khung rồi thì không đổi quy tắc được nữa.</span>
        </label>
    </div>

    <div x-show="loading" class="text-center text-base-content/50 py-10">Đang tải...</div>

    <div x-show="!loading" x-cloak class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">

            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold text-base-content/70">Năng lực trong khung (<span x-text="items.length"></span>)</h2>
            </div>

            <div x-show="items.length === 0" class="text-center text-base-content/40 py-8 text-sm">
                Chưa có năng lực nào — thêm từ Từ điển bên dưới.
            </div>

            <div class="overflow-x-auto" x-show="items.length > 0">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Năng lực (Từ điển)</th>
                            <th>Miền</th>
                            <th class="w-32">Mức yêu cầu</th>
                            <th class="w-28 text-right">Trọng số</th>
                            <th class="w-20 text-center">Bắt buộc</th>
                            <th class="w-10"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(item, idx) in items" :key="item.competency_version_id">
                            <tr>
                                <td>
                                    <span class="font-medium" x-text="item.competency_name"></span>
                                    <span class="text-xs text-base-content/40 font-mono ml-1" x-text="'(' + item.competency_code + ' · v' + item.version_number + ')'"></span>
                                </td>
                                <td class="text-xs text-base-content/60" x-text="item.domain_name"></td>
                                <td>
                                    <select :disabled="!canEdit" x-model="item.required_level_id" class="select select-bordered select-xs w-full">
                                        <option value="">—</option>
                                        <template x-for="level in item.available_levels" :key="level.id">
                                            <option :value="level.id" x-text="level.level_code"></option>
                                        </template>
                                    </select>
                                </td>
                                <td>
                                    <input type="number" min="0" max="999.99" step="0.01" :disabled="!canEdit"
                                           x-model.number="item.weight" placeholder="—"
                                           class="input input-bordered input-xs w-full text-right"/>
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" :disabled="!canEdit" x-model="item.is_mandatory" class="checkbox checkbox-xs"/>
                                </td>
                                <td class="text-right">
                                    <button type="button" x-show="canEdit" @click="items.splice(idx, 1)"
                                            class="btn btn-ghost btn-xs btn-circle text-error/60 hover:text-error">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="canEdit" class="mt-4 pt-4 border-t border-base-200">
                <p class="text-xs font-medium text-base-content/60 mb-2">Thêm năng lực từ Từ điển</p>
                <div class="flex flex-wrap gap-2">
                    <select x-ref="addSelect" class="select select-bordered select-sm flex-1 min-w-64">
                        <option value="">— Tìm năng lực theo mã/tên —</option>
                        <template x-for="c in availableToAdd" :key="c.competency_version_id">
                            <option :value="c.competency_version_id" x-text="c.domain_name + ' — ' + c.name + ' (' + c.code + ' · v' + c.version_number + ')'"></option>
                        </template>
                    </select>
                    <button type="button" @click="addSelected()" class="btn btn-outline btn-sm">+ Thêm</button>
                </div>
            </div>

            <div x-show="canEdit" class="flex justify-end mt-4">
                <button type="button" @click="save()" :disabled="saving" class="btn btn-primary btn-sm gap-1.5">
                    <span x-show="saving" class="loading loading-spinner loading-xs"></span>
                    <span x-text="saving ? 'Đang lưu...' : 'Lưu khung'"></span>
                </button>
            </div>

        </div>
    </div>

    <dialog class="modal" :open="showVersionModal" x-cloak>
        <div class="modal-box max-w-sm">
            <h3 class="font-bold text-lg">Tạo phiên bản mới</h3>
            <p class="py-2 text-sm text-base-content/70">Nhân bản danh sách năng lực sang phiên bản mới (bản gốc giữ nguyên bất biến, Từ điển không bị nhân bản).</p>
            <form method="POST" action="{{ route('backend.competency-frameworks.new-version', $framework) }}">
                @csrf
                <input type="text" name="version" placeholder="VD: v1.1" maxlength="20" class="input input-bordered input-sm w-full" required autofocus>
                <div class="modal-action mt-4">
                    <button type="submit" class="btn btn-primary btn-sm">Tạo</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="showVersionModal = false">Hủy</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button @click="showVersionModal = false">close</button></form>
    </dialog>

</div>

@endsection

@push('scripts')
<script>
function frameworkCompetencyPicker(config) {
    return {
        treeUrl: config.treeUrl,
        saveUrl: config.saveUrl,
        availableUrl: config.availableUrl,
        ruleId: config.ruleId,
        canEdit: config.canEdit,
        csrfToken: config.csrfToken,
        loading: true,
        saving: false,
        error: null,
        showVersionModal: false,
        items: [],
        available: [],

        async init() {
            const [treeRes, availRes] = await Promise.all([
                fetch(this.treeUrl, { headers: { 'Accept': 'application/json' } }),
                fetch(this.availableUrl, { headers: { 'Accept': 'application/json' } }),
            ]);
            const tree = await treeRes.json();
            const avail = await availRes.json();

            this.items = (tree.items || []).map(i => ({ ...i, required_level_id: i.required_level_id || '' }));
            this.available = avail.competencies || [];
            this.loading = false;
        },

        get availableToAdd() {
            const usedIds = new Set(this.items.map(i => i.competency_version_id));
            return this.available.filter(c => !usedIds.has(c.competency_version_id));
        },

        addSelected() {
            const id = this.$refs.addSelect.value;
            if (!id) return;
            const found = this.available.find(c => c.competency_version_id === id);
            if (!found) return;

            this.items.push({
                competency_version_id: found.competency_version_id,
                competency_code: found.code,
                competency_name: found.name,
                domain_name: found.domain_name,
                version_number: found.version_number,
                weight: null,
                is_mandatory: true,
                required_level_id: '',
                available_levels: [],
            });
            this.$refs.addSelect.value = '';
        },

        async save() {
            this.saving = true;
            this.error = null;
            const payload = {
                scoring_rule_version_id: this.ruleId || null,
                items: this.items.map(i => ({
                    competency_version_id: i.competency_version_id,
                    required_level_id: i.required_level_id || null,
                    weight: i.weight === '' ? null : i.weight,
                    is_mandatory: !!i.is_mandatory,
                })),
            };

            try {
                const res = await fetch(this.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify(payload),
                });
                const json = await res.json();
                if (!res.ok) {
                    if (json.errors && typeof json.errors === 'object') {
                        this.error = Object.values(json.errors).flat();
                    } else {
                        this.error = [json.message || 'Có lỗi khi lưu.'];
                    }
                    return;
                }
                await this.init();
            } catch (e) {
                this.error = ['Không thể kết nối tới server.'];
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
@endpush

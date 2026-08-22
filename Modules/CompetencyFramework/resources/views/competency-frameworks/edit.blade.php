@extends('layouts.backend')
@section('title', 'Khung năng lực — ' . $framework->code)

@section('content')

<div x-data="competencyTreeEditor({{ Js::from([
        'treeUrl'    => route('backend.competency-frameworks.tree', $framework),
        'saveUrl'    => route('backend.competency-frameworks.tree.save', $framework),
        'canEdit'    => $framework->status->isEditable() && auth()->user()->can('update', $framework),
        'csrfToken'  => csrf_token(),
    ]) }})" x-init="init()">

    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold text-base-content">{{ $framework->name }}</h1>
                <span class="badge badge-sm {{ $framework->status->badgeClass() }}">{{ $framework->status->label() }}</span>
            </div>
            <p class="text-sm text-base-content/50 mt-0.5 font-mono">{{ $framework->code }} · {{ $framework->version }}</p>
        </div>
        <div class="flex items-center gap-2">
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
            Chỉ xem — khung đã "{{ $framework->status->label() }}" hoặc bạn không có quyền sửa. Tạo phiên bản mới để chỉnh sửa.
        </div>
    </template>

    <div x-show="error" x-cloak class="alert alert-error py-2 px-4 mb-4 text-sm items-start">
        <ul class="list-disc list-inside space-y-0.5">
            <template x-for="(msg, i) in (Array.isArray(error) ? error : [error])" :key="i">
                <li x-text="msg"></li>
            </template>
        </ul>
    </div>

    <div x-show="loading" class="text-center text-base-content/50 py-10">Đang tải...</div>

    <div x-show="!loading && domains.length > 0" x-cloak class="flex items-center gap-3 mb-2 text-xs">
        <span class="text-base-content/50" x-text="domains.length + ' miền'"></span>
        <button type="button" @click="expandAll()" class="text-primary hover:underline">Mở tất cả</button>
        <span class="text-base-content/30">·</span>
        <button type="button" @click="collapseAll()" class="text-primary hover:underline">Thu gọn tất cả</button>
    </div>

    <div x-show="!loading" x-cloak class="space-y-4">

        <template x-for="(domain, dIdx) in domains" :key="dIdx">
            <div class="card bg-base-100 shadow-sm border border-base-200 border-l-4 border-l-primary">
                <div class="card-body p-4">
                    <div class="flex items-start gap-3">
                        <button type="button" @click="domain._open = !domain._open" class="btn btn-ghost btn-xs btn-circle mt-1 shrink-0">
                            <svg class="w-3.5 h-3.5 transition-transform" :class="domain._open ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                        </button>
                        <div class="flex-1 flex flex-col sm:flex-row gap-3">
                            <input type="text" x-model="domain.code" :disabled="!canEdit" placeholder="Mã miền — VD: DEV, AIW" aria-label="Mã miền" title="Mã ngắn, viết hoa, dùng để tham chiếu trong Rule Engine — tránh đổi mã khi miền đã có năng lực con." class="input input-bordered input-sm font-mono w-full sm:w-40 shrink-0" />
                            <input type="text" x-model="domain.name" :disabled="!canEdit" placeholder="Tên miền — VD: Phát triển phần mềm" aria-label="Tên miền" title="Tên nhóm năng lực lớn, hiển thị cho người dùng cuối và trong báo cáo." class="input input-bordered input-sm w-full flex-1" />
                        </div>
                        <span class="badge badge-sm badge-ghost mt-1.5 shrink-0" x-text="domain.competencies.length + ' năng lực'"></span>
                        <button type="button" x-show="canEdit" @click="removeDomain(dIdx)" class="btn btn-ghost btn-xs btn-circle text-error/60 hover:text-error mt-1 shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div x-show="domain._open" class="mt-3 pl-8 border-l-2 border-base-200 space-y-3">
                        <input type="text" x-model="domain.focus_area" :disabled="!canEdit" placeholder="Trọng tâm (không bắt buộc) — VD: Xây dựng, kiểm thử và vận hành hệ thống phần mềm" aria-label="Trọng tâm của miền" title="Mô tả 1 câu phạm vi bao quát của miền — giúp phân biệt với miền khác, không dùng để tính điểm." class="input input-bordered input-xs w-full max-w-md" />

                        <template x-for="(competency, cIdx) in domain.competencies" :key="cIdx">
                            <div class="rounded-md bg-base-200/40 border border-base-200 border-l-4 border-l-secondary p-4">
                                <div class="flex items-start gap-2">
                                    <button type="button" @click="competency._open = !competency._open" class="btn btn-ghost btn-xs btn-circle shrink-0">
                                        <svg class="w-3 h-3 transition-transform" :class="competency._open ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                                    </button>
                                    <div class="flex-1 flex flex-col sm:flex-row gap-2">
                                        <input type="text" x-model="competency.code" :disabled="!canEdit" placeholder="Mã năng lực — VD: DEV-03" aria-label="Mã năng lực" title="Duy nhất trong phạm vi 1 miền — role_profile_competencies.competency_id sẽ trỏ đúng vào dòng này khi doanh nghiệp gán yêu cầu." class="input input-bordered input-xs font-mono w-full sm:w-36 shrink-0" />
                                        <input type="text" x-model="competency.name" :disabled="!canEdit" placeholder="Tên năng lực — VD: Lập trình Backend" aria-label="Tên năng lực" title="Tên cụ thể, hiển thị khi doanh nghiệp chọn gán vào Hồ sơ vị trí." class="input input-bordered input-xs w-full flex-1" />
                                    </div>
                                    <span class="badge badge-xs badge-ghost shrink-0" x-text="competency.levels.length + ' mức'"></span>
                                    <button type="button" x-show="canEdit" @click="removeCompetency(domain, cIdx)" class="btn btn-ghost btn-xs btn-circle text-error/60 hover:text-error shrink-0">
                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>

                                <div x-show="competency._open" class="mt-3 pl-7 space-y-2">
                                    <p class="text-xs text-base-content/40 font-mono" x-text="domain.code + ' ▸ ' + (competency.code || '(chưa đặt mã)')"></p>
                                    <textarea x-model="competency.definition" :disabled="!canEdit" rows="2" placeholder="Định nghĩa — VD: Thiết kế, xây dựng và bảo trì các dịch vụ phía máy chủ..." aria-label="Định nghĩa chi tiết" title="Định nghĩa đầy đủ về năng lực này — AI Orchestrator dùng chính đoạn text này làm ngữ cảnh khi đối chiếu minh chứng." class="textarea textarea-bordered textarea-xs w-full resize-y"></textarea>
                                    <textarea x-model="competency.scope_and_exclusion" :disabled="!canEdit" rows="1" placeholder="Phạm vi / Loại trừ (không bắt buộc) — VD: Không bao gồm thiết kế giao diện (Frontend)" aria-label="Phạm vi / Loại trừ" title="Nêu rõ ranh giới với năng lực dễ nhầm lẫn liền kề — tránh chấm sai phạm vi cho nhân sự." class="textarea textarea-bordered textarea-xs w-full resize-y"></textarea>

                                    <div class="hidden md:grid grid-cols-12 gap-2 px-2 text-xs text-base-content/40 font-medium">
                                        <div class="col-span-2" title="Số nguyên 0-5 dùng để tính toán (Rule Engine chạy MAX/MIN/AVG). 0 = &quot;Chưa đủ dữ liệu&quot;, không phải điểm 0 thật.">Mức</div>
                                        <div class="col-span-4" title="Bức tranh khái quát, định tính của cả mức này — KHÔNG phải điều kiện đạt/rớt cụ thể (đó là việc của Tiêu chí bên dưới).">Biểu hiện tổng quát</div>
                                        <div class="col-span-4" title="Ở mức này, người đó được giao quyền quyết định đến đâu và chịu trách nhiệm gì — khác 'biểu hiện' (làm được gì).">Tự chủ / trách nhiệm</div>
                                        <div class="col-span-2 text-right" title="Điều kiện cụ thể, có thể quan sát/chấm điểm được để xác nhận mức này thực sự đạt.">Tiêu chí</div>
                                    </div>

                                    <div class="space-y-2">
                                        <template x-for="(level, lIdx) in competency.levels" :key="lIdx">
                                            <div class="rounded border border-base-200 bg-base-100">
                                                <div class="grid grid-cols-12 gap-2 p-2 items-start">
                                                    <div class="col-span-12 md:col-span-2 flex gap-1.5 md:block">
                                                        <input type="number" min="0" max="5" step="1" x-model.number="level.level_value" @input="syncLevelCode(level)" :disabled="!canEdit" placeholder="0–5" aria-label="Mức" title="Số nguyên dùng để TÍNH TOÁN điểm số (Rule Engine dùng MAX/MIN/AVG trên cột này). 0 = &quot;Chưa đủ dữ liệu&quot;, KHÔNG phải điểm 0 — không đưa vào công thức trung bình." class="input input-bordered input-xs w-16 md:w-full" />
                                                        <input type="text" x-model="level.level_code" :disabled="!canEdit" placeholder="M1" aria-label="Nhãn mức" title="Nhãn hiển thị cho người dùng — tự sinh từ ô Mức, sửa tay được nếu cần đặt tên khác quy ước chuẩn." class="input input-bordered input-xs w-16 md:w-full md:mt-1 font-mono" />
                                                    </div>
                                                    <div class="col-span-12 md:col-span-4">
                                                        <textarea x-model="level.general_behavior" :disabled="!canEdit" rows="2" placeholder="Biểu hiện tổng quát — VD: Tự triển khai 1 module hoàn chỉnh theo đặc tả có sẵn, biết viết unit test cơ bản" aria-label="Biểu hiện tổng quát" title="Bức tranh khái quát, định tính của cả mức này — không phải điều kiện đạt/rớt cụ thể (đó là việc của Tiêu chí bên dưới)." class="textarea textarea-bordered textarea-xs w-full resize-y"></textarea>
                                                    </div>
                                                    <div class="col-span-12 md:col-span-4">
                                                        <textarea x-model="level.autonomy_responsibility" :disabled="!canEdit" rows="2" placeholder="Tự chủ / trách nhiệm — VD: Tự chủ toàn bộ 1 tính năng, chịu trách nhiệm về chất lượng code" aria-label="Mức độ tự chủ / trách nhiệm" title="Được giao quyền quyết định đến đâu và chịu trách nhiệm gì — khác 'biểu hiện tổng quát' (làm được gì)." class="textarea textarea-bordered textarea-xs w-full resize-y"></textarea>
                                                    </div>
                                                    <div class="col-span-12 md:col-span-2 flex md:flex-col items-center md:items-end justify-between md:justify-start gap-1">
                                                        <button type="button" @click="level._open = !level._open" class="btn btn-ghost btn-xs" x-text="level._open ? 'Ẩn TC' : (level.criteria.length + ' TC')"></button>
                                                        <button type="button" x-show="canEdit" @click="removeLevel(competency, lIdx)" class="btn btn-ghost btn-xs btn-circle text-error/60 hover:text-error">
                                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </div>
                                                </div>

                                                <div x-show="level._open" class="border-t border-base-200 bg-base-200/30 p-3 pl-6">
                                                    <p class="text-xs text-base-content/40 font-mono mb-0.5" x-text="domain.code + ' ▸ ' + competency.code + ' ▸ ' + level.level_code"></p>
                                                    <p class="text-xs font-medium text-base-content/60 mb-1.5">Tiêu chí / chỉ báo — mức <span x-text="level.level_code"></span></p>
                                                    <template x-for="(criterion, crIdx) in level.criteria" :key="crIdx">
                                                        <div class="rounded border border-base-200 bg-base-100 p-2 mb-2">
                                                            <div class="flex items-start gap-2">
                                                                <input type="text" x-model="criterion.name" :disabled="!canEdit" placeholder="Tên tiêu chí (không bắt buộc) — VD: Tối ưu truy vấn dữ liệu" aria-label="Tên tiêu chí" title="Đặt tên khi tiêu chí là 1 nhóm điều kiện có ý nghĩa riêng; để trống nếu chỉ là 1 chỉ báo hành vi đơn lẻ." class="input input-bordered input-xs flex-1" />
                                                                <label class="label cursor-pointer gap-1.5 py-0" title="Bật nếu KHÔNG đạt tiêu chí này = KHÔNG đạt cả mức (thất bại nghiêm trọng), dù các tiêu chí khác đều đạt. Dùng cho hành vi an toàn/tuân thủ, không thể bù trừ bằng điểm trung bình.">
                                                                    <span class="label-text text-xs">Trọng yếu</span>
                                                                    <input type="checkbox" x-model="criterion.is_critical" :disabled="!canEdit" aria-label="Tiêu chí trọng yếu (bắt buộc đạt)" class="checkbox checkbox-xs" />
                                                                </label>
                                                                <button type="button" x-show="canEdit" @click="removeCriterion(level, crIdx)" class="btn btn-ghost btn-xs btn-circle text-error/60 hover:text-error">
                                                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                                </button>
                                                            </div>
                                                            <textarea x-model="criterion.description" :disabled="!canEdit" rows="2" placeholder="Điều kiện đạt / Biểu hiện quan sát được — VD: Phát hiện và khắc phục được vấn đề N+1 query trong ít nhất 1 tính năng thực tế" aria-label="Điều kiện đạt / Biểu hiện quan sát được" title="Câu mô tả CÓ THỂ KIỂM CHỨNG bằng minh chứng thật — đây là phần AI/người chấm đối chiếu trực tiếp với hồ sơ minh chứng." class="textarea textarea-bordered textarea-xs w-full resize-y mt-1.5"></textarea>

                                                            <div class="mt-1.5 space-y-1">
                                                                <template x-for="(rule, rIdx) in criterion.evidence_rules" :key="rIdx">
                                                                    <div class="join w-full">
                                                                        <select x-model="rule.evidence_type" :disabled="!canEdit" aria-label="Loại minh chứng" title="Sản phẩm = sản phẩm/tài liệu thực tế đã làm ra · Chứng chỉ = chứng chỉ đã cấp · Nhật ký = nhật ký hệ thống/thao tác · Đánh giá 360° = phản hồi định tính từ đồng nghiệp/cấp trên." class="join-item select select-bordered select-xs w-36 shrink-0">
                                                                            <option value="product">Sản phẩm/Tài liệu</option>
                                                                            <option value="certificate">Chứng chỉ</option>
                                                                            <option value="log">Nhật ký hệ thống</option>
                                                                            <option value="360_review">Đánh giá 360°</option>
                                                                        </select>
                                                                        <input type="text" x-model="rule.description" :disabled="!canEdit" placeholder="Mô tả gợi ý — VD: Đoạn code trước/sau tối ưu kèm số liệu benchmark" aria-label="Mô tả gợi ý minh chứng" title="Gợi ý cụ thể loại tài liệu/bằng chứng nào là hợp lệ — giúp người nộp minh chứng biết chính xác cần chuẩn bị gì." class="join-item input input-bordered input-xs flex-1" />
                                                                        <button type="button" x-show="canEdit" @click="criterion.evidence_rules.splice(rIdx,1)" class="join-item btn btn-ghost btn-xs text-error/60 hover:text-error">
                                                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                                        </button>
                                                                    </div>
                                                                </template>
                                                                <button type="button" x-show="canEdit" @click="addEvidenceRule(criterion)" class="text-xs text-primary hover:underline">+ Minh chứng cơ sở</button>
                                                            </div>
                                                        </div>
                                                    </template>
                                                    <button type="button" x-show="canEdit" @click="addCriterion(level)" class="text-xs text-primary hover:underline">+ Thêm tiêu chí</button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                    <button type="button" x-show="canEdit" @click="addLevel(competency)" class="text-xs text-primary hover:underline">+ Thêm mức thành thạo</button>
                                </div>
                            </div>
                        </template>

                        <button type="button" x-show="canEdit" @click="addCompetency(domain)" class="text-sm text-primary hover:underline">+ Thêm năng lực</button>
                    </div>
                </div>
            </div>
        </template>

        <button type="button" x-show="canEdit" @click="addDomain()" class="btn btn-primary btn-sm gap-1.5">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Thêm miền năng lực
        </button>

        <div x-show="canEdit" class="sticky bottom-4 flex justify-end">
            <button type="button" @click="save()" :disabled="saving" class="btn btn-primary shadow-lg gap-1.5">
                <span x-show="saving" class="loading loading-spinner loading-xs"></span>
                <span x-text="saving ? 'Đang lưu...' : 'Lưu cây năng lực'"></span>
            </button>
        </div>
    </div>

    <dialog class="modal" :open="showVersionModal" x-cloak>
        <div class="modal-box max-w-sm">
            <h3 class="font-bold text-lg">Tạo phiên bản mới</h3>
            <p class="py-2 text-sm text-base-content/70">Nhân bản toàn bộ cây sang phiên bản mới (bản gốc giữ nguyên bất biến).</p>
            <form method="POST" action="{{ route('backend.competency-frameworks.new-version', $framework) }}">
                @csrf
                <input type="text" name="version" placeholder="VD: v1.1" class="input input-bordered input-sm w-full" required autofocus>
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
function competencyTreeEditor(config) {
    return {
        treeUrl: config.treeUrl,
        saveUrl: config.saveUrl,
        canEdit: config.canEdit,
        csrfToken: config.csrfToken,
        loading: true,
        saving: false,
        error: null,
        showVersionModal: false,
        domains: [],

        async init() {
            const res = await fetch(this.treeUrl, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            this.domains = (json.domains || []).map(d => ({
                ...d,
                _open: true,
                competencies: (d.competencies || []).map(c => ({
                    ...c,
                    _open: false,
                    levels: (c.levels || []).map(l => ({
                        ...l,
                        _open: false,
                        criteria: (l.criteria || []).map(cr => ({
                            ...cr,
                            evidence_rules: cr.evidence_rules || [],
                        })),
                    })),
                })),
            }));
            this.loading = false;
        },

        expandAll() {
            this.domains.forEach(d => {
                d._open = true;
                d.competencies.forEach(c => {
                    c._open = true;
                    c.levels.forEach(l => { l._open = true; });
                });
            });
        },
        collapseAll() {
            this.domains.forEach(d => {
                d._open = false;
                d.competencies.forEach(c => {
                    c._open = false;
                    c.levels.forEach(l => { l._open = false; });
                });
            });
        },

        addDomain() {
            this.domains.push({ code: '', name: '', focus_area: '', competencies: [], _open: true });
        },
        removeDomain(i) { this.domains.splice(i, 1); },

        addCompetency(domain) {
            domain.competencies.push({ code: '', name: '', definition: '', scope_and_exclusion: '', levels: [], _open: true });
        },
        removeCompetency(domain, i) { domain.competencies.splice(i, 1); },

        addLevel(competency) {
            competency.levels.push({
                level_value: 1, level_code: 'M1', general_behavior: '', autonomy_responsibility: '',
                criteria: [], _open: true,
            });
        },
        removeLevel(competency, i) { competency.levels.splice(i, 1); },

        // Gõ số ở "Mức" -> tự sinh nhãn M{n} (0 -> để trống, tùy đặt "Chưa đủ dữ liệu").
        // Vẫn sửa tay được sau khi tự sinh — không khóa cứng ô level_code.
        syncLevelCode(level) {
            const v = level.level_value;
            level.level_code = (v === '' || v === null || Number.isNaN(v)) ? '' : (v > 0 ? `M${v}` : '');
        },

        addCriterion(level) {
            level.criteria.push({ name: '', description: '', is_critical: false, sort_order: level.criteria.length + 1, evidence_rules: [] });
        },
        removeCriterion(level, i) { level.criteria.splice(i, 1); },

        addEvidenceRule(criterion) {
            criterion.evidence_rules.push({ evidence_type: 'product', description: '' });
        },

        stripUiState(obj) {
            return JSON.parse(JSON.stringify(obj, (k, v) => (k === '_open' ? undefined : v)));
        },

        async save() {
            this.saving = true;
            this.error = null;
            const payload = { domains: this.domains.map(d => this.stripUiState(d)) };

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
                    // Laravel gói lỗi validate theo field trong json.errors (đã dịch tiếng Việt
                    // qua $messages ở controller) — ưu tiên hiển thị danh sách chi tiết này thay
                    // vì json.message chỉ là 1 dòng tóm tắt và luôn có hậu tố tiếng Anh cứng
                    // "(and N more errors)" do chính framework Laravel sinh ra, không dịch được.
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

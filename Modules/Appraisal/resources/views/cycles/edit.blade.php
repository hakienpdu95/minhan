@extends('layouts.backend')
@section('title', 'Quản lý đợt đánh giá')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $cycle->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            <span class="badge badge-sm {{ $cycle->status->badgeClass() }}">{{ $cycle->status->label() }}</span>
        </p>
        @if($cycle->training_order_id)
        <p class="text-sm mt-1">Đánh giá lại sau đào tạo, mỗi phiếu chỉ chấm các năng lực đã học. <a href="{{ route('backend.training-orders.show', $cycle->training_order_id) }}" class="link">Mở đơn đào tạo</a></p>
        @endif
    </div>
    <div class="flex gap-2">
        <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        <a href="{{ route('backend.appraisal-cycles.dashboard', $cycle) }}" class="btn btn-outline btn-sm">Giám sát</a>
        @unless($cycle->training_order_id)<button type="button" class="btn btn-primary btn-sm" onclick="assignment_modal.showModal()">+ Thêm phân công</button>@endunless
    </div>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

{{-- Đợt đánh giá lại lấy học viên từ đơn đào tạo, không thêm tay được. --}}
@unless($cycle->training_order_id)
<dialog id="assignment_modal" class="modal">
    <div class="modal-box max-w-2xl">
        <h3 class="font-semibold text-lg mb-4">Thêm phân công đánh giá</h3>

        <form method="POST" action="{{ route('backend.appraisal-cycles.assignments.store', $cycle) }}" class="space-y-3" id="assignment-form">
            @csrf

            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Phương pháp</span></label>
                <select name="assessment_method" id="assessment_method" class="select select-bordered select-sm w-full">
                    @foreach(\Modules\Appraisal\Enums\AssessmentMethod::cases() as $method)
                    <option value="{{ $method->value }}">{{ $method->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Người được đánh giá</span></label>
                <select name="subject_person_id" id="subject_person_id" class="select select-bordered select-sm w-full">
                    <option value="">— Chọn —</option>
                    @foreach($eligibleSubjects as $subject)
                    <option value="{{ $subject['person_id'] }}">{{ $subject['name'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Người chấm</span></label>
                <select name="assessor_person_id" id="assessor_person_id" class="select select-bordered select-sm w-full">
                    <option value="">— Chọn —</option>
                    @foreach($eligibleSubjects as $subject)
                    <option value="{{ $subject['person_id'] }}">{{ $subject['name'] }}</option>
                    @endforeach
                </select>
                <input type="hidden" id="assessor_person_id_hidden">
                <p id="self-assessment-hint" class="text-xs text-base-content/40 mt-1 hidden">Tự đánh giá — Người chấm chính là Người được đánh giá, đã tự động khóa.</p>
            </div>

            <div id="autofill-status" class="text-xs text-base-content/50 hidden"></div>

            <div id="manual-fields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 hidden">
                <div class="form-control">
                    <label class="label py-0 pb-1"><span class="label-text text-xs">Hồ sơ vị trí</span></label>
                    <select name="role_profile_id" id="role_profile_id" class="select select-bordered select-sm w-full">
                        <option value="">— Chọn —</option>
                        @foreach($roleProfiles as $rp)
                        <option value="{{ $rp->id }}">{{ $rp->positionName() }} ({{ $rp->version }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-control">
                    <label class="label py-0 pb-1"><span class="label-text text-xs">Khung năng lực</span></label>
                    <select name="framework_version_id" id="framework_version_id" class="select select-bordered select-sm w-full">
                        <option value="">— Chọn —</option>
                        @foreach($frameworks as $fw)
                        <option value="{{ $fw->id }}">{{ $fw->name }} ({{ $fw->version }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div id="resolved-fields" class="hidden">
                <input type="hidden" name="role_profile_id" id="resolved_role_profile_id">
                <input type="hidden" name="framework_version_id" id="resolved_framework_version_id">
                <div class="alert alert-success py-2 px-3 text-xs" id="resolved-summary"></div>
            </div>

            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Hạn chót <span class="text-error">*</span></span></label>
                <input type="date" name="due_date" class="input input-bordered input-sm w-full"
                       min="{{ $cycle->start_date->format('Y-m-d') }}"
                       max="{{ $cycle->end_date?->format('Y-m-d') }}"
                       required>
                <p class="text-xs text-base-content/40 mt-1">
                    Trong khoảng {{ $cycle->start_date->format('d/m/Y') }}
                    @if($cycle->end_date) — {{ $cycle->end_date->format('d/m/Y') }} @endif
                    của đợt đánh giá.
                </p>
            </div>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost btn-sm" onclick="assignment_modal.close()">Hủy</button>
                <button type="submit" class="btn btn-primary btn-sm">Thêm phân công</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
@endunless

@php $bySubject = $cycle->assignments->groupBy('subject_person_id'); @endphp

<div class="space-y-3">
    @forelse($bySubject as $subjectAssignments)
        @php $subject = $subjectAssignments->first()->subject; @endphp
        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body p-4">
                <h3 class="font-semibold text-sm mb-2">{{ $cycle->training_order_id && ! \App\Support\TwinConsent::allows($subject->id, $cycle->organization_id) ? 'Học viên đã rút đồng ý' : $subject->full_name }}</h3>
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Người chấm</th>
                                <th>Phương pháp</th>
                                <th>Hồ sơ vị trí</th>
                                <th>Trạng thái phiếu</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($subjectAssignments as $assignment)
                            <tr>
                                <td>{{ $assignment->assessor->full_name }}</td>
                                <td><span class="badge badge-sm {{ $assignment->assessment_method->badgeClass() }}">{{ $assignment->assessment_method->label() }}</span></td>
                                <td class="text-xs">{{ $assignment->roleProfile->jobPosition->name ?? '—' }}</td>
                                <td>
                                    @if($assignment->form)
                                    <span class="badge badge-sm {{ $assignment->form->status->badgeClass() }}">{{ $assignment->form->status->label() }}</span>
                                    @else
                                    <span class="badge badge-sm badge-ghost">—</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if($assignment->form)
                                    <a href="{{ route('backend.appraisal-forms.show', $assignment->form) }}" class="btn btn-ghost btn-xs">Xem phiếu</a>
                                    @endif
                                    @if($assignment->form?->status !== \Modules\Appraisal\Enums\AppraisalFormStatus::Completed)
                                    <form method="POST" action="{{ route('backend.appraisal-cycles.assignments.destroy', [$cycle, $assignment]) }}" class="inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @empty
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="text-center text-base-content/40 py-10">Chưa có phân công nào. Bấm "+ Thêm phân công" để bắt đầu.</div>
    </div>
    @endforelse
</div>

@unless($cycle->training_order_id)
<script>
(function () {
    const subjectSelect   = document.getElementById('subject_person_id');
    const manualFields    = document.getElementById('manual-fields');
    const resolvedFields  = document.getElementById('resolved-fields');
    const resolvedSummary = document.getElementById('resolved-summary');
    const resolvedRoleProfile = document.getElementById('resolved_role_profile_id');
    const resolvedFramework   = document.getElementById('resolved_framework_version_id');
    const roleProfileSelect   = document.getElementById('role_profile_id');
    const frameworkSelect     = document.getElementById('framework_version_id');
    const status = document.getElementById('autofill-status');
    const resolveUrl = @json(route('backend.appraisal-cycles.resolve-subject', $cycle));

    function showManual() {
        manualFields.classList.remove('hidden');
        resolvedFields.classList.add('hidden');
        roleProfileSelect.name = 'role_profile_id';
        frameworkSelect.name = 'framework_version_id';
        resolvedRoleProfile.removeAttribute('name');
        resolvedFramework.removeAttribute('name');
    }

    function showResolved(resolved) {
        manualFields.classList.add('hidden');
        resolvedFields.classList.remove('hidden');
        roleProfileSelect.removeAttribute('name');
        frameworkSelect.removeAttribute('name');
        resolvedRoleProfile.setAttribute('name', 'role_profile_id');
        resolvedRoleProfile.value = resolved.role_profile_id;
        if (resolved.framework_version_id) {
            resolvedFramework.setAttribute('name', 'framework_version_id');
            resolvedFramework.value = resolved.framework_version_id;
        } else {
            resolvedFramework.removeAttribute('name');
        }
        resolvedSummary.textContent = 'Tự động: ' + resolved.role_profile_label + (resolved.framework_label ? ' · ' + resolved.framework_label : ' · (chưa xác định khung năng lực, vui lòng chọn thủ công nếu cần)');
    }

    const REASON_MESSAGES = {
        no_position: 'Nhân sự này chưa được gán Vị trí việc làm (chưa có trong Membership hoặc Chiến dịch Pilot nào) — vui lòng chọn thủ công.',
        no_role_profile: 'Vị trí việc làm của nhân sự này chưa có Hồ sơ vị trí đang hiệu lực — vui lòng chọn thủ công.',
    };

    subjectSelect?.addEventListener('change', function () {
        const personId = this.value;
        applySelfAssessment();

        if (!personId) {
            status.classList.add('hidden');
            showManual();
            return;
        }

        status.textContent = 'Đang tra cứu Hồ sơ vị trí...';
        status.classList.remove('hidden');

        fetch(resolveUrl + '?person_id=' + encodeURIComponent(personId), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((data) => {
                status.classList.add('hidden');
                if (data.resolved) {
                    showResolved(data.resolved);
                } else {
                    status.textContent = REASON_MESSAGES[data.reason] || 'Không tự xác định được Hồ sơ vị trí — vui lòng chọn thủ công.';
                    status.classList.remove('hidden');
                    showManual();
                }
            })
            .catch(() => {
                status.textContent = 'Lỗi kết nối khi tra cứu Hồ sơ vị trí — vui lòng chọn thủ công.';
                status.classList.remove('hidden');
                showManual();
            });
    });

    const assessorSelect = document.getElementById('assessor_person_id');
    const assessorHidden = document.getElementById('assessor_person_id_hidden');
    const methodSelect    = document.getElementById('assessment_method');
    const selfHint        = document.getElementById('self-assessment-hint');

    function applySelfAssessment() {
        const isSelf = methodSelect.value === 'self';

        if (isSelf) {
            assessorSelect.value = subjectSelect.value;
            assessorSelect.disabled = true;
            assessorSelect.removeAttribute('name');
            assessorHidden.setAttribute('name', 'assessor_person_id');
            assessorHidden.value = subjectSelect.value;
            selfHint.classList.remove('hidden');
        } else {
            assessorSelect.disabled = false;
            assessorSelect.setAttribute('name', 'assessor_person_id');
            assessorHidden.removeAttribute('name');
            selfHint.classList.add('hidden');
            if (assessorSelect.value && assessorSelect.value === subjectSelect.value) {
                assessorSelect.value = '';
            }
        }
    }

    methodSelect?.addEventListener('change', applySelfAssessment);

    showManual();
    applySelfAssessment();
})();
</script>
@endunless

@endsection

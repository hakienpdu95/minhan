@extends('layouts.backend')
@section('title', 'Hàng chờ xác minh minh chứng')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Hàng chờ xác minh minh chứng</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Minh chứng đã qua kiểm tra kỹ thuật (Intake) — đang chờ xác minh nghiệp vụ</p>
    </div>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ session('error') }}</div>
@endif
@if($errors->any())
<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ $errors->first() }}</div>
@endif

<div class="space-y-4">
    @forelse($evidences as $evidence)
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body">
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">

                <div class="lg:col-span-3 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="card-title text-base">{{ $evidence->title }}</h2>
                            <p class="text-xs text-base-content/50 mt-0.5">
                                {{ $evidence->evidence_category->label() }} — Chủ sở hữu: {{ $evidence->person->full_name }}
                            </p>
                        </div>
                        <span class="badge badge-sm {{ $evidence->verification->verification_status->badgeClass() }}">
                            {{ $evidence->verification->verification_status->label() }}
                        </span>
                    </div>

                    <div class="rounded border border-info/30 bg-info/10 px-3 py-2.5">
                        <p class="text-xs font-semibold text-info-content/80 mb-1.5">🎯 Ngữ cảnh đánh giá — đang xét duyệt cho</p>
                        @if($evidence->criterionMappings->isEmpty())
                        <p class="text-xs text-base-content/50">Chưa được ánh xạ vào tiêu chí năng lực nào.</p>
                        @else
                        <div class="space-y-1">
                            @foreach($evidence->criterionMappings as $mapping)
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                <span class="badge badge-xs {{ $mapping->status->badgeClass() }}">{{ $mapping->status->label() }}</span>
                                <span class="font-medium">
                                    {{ $mapping->criterion->proficiencyLevel->competencyVersion->competency->name }}
                                    ({{ $mapping->criterion->proficiencyLevel->competencyVersion->competency->code }})
                                    — Mức {{ $mapping->criterion->proficiencyLevel->level_code }}
                                </span>
                                <span class="text-base-content/50">— {{ $mapping->criterion->name ?: \Illuminate\Support\Str::limit($mapping->criterion->description, 30) }}</span>
                                @can('updateStatus', $mapping)
                                @if($mapping->status->value === 'draft')
                                <form method="POST" action="{{ route('backend.criterion-mappings.confirm', $mapping) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-success" title="Xác nhận">✓</button>
                                </form>
                                <form method="POST" action="{{ route('backend.criterion-mappings.reject', $mapping) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-error" title="Bác bỏ">✕</button>
                                </form>
                                @endif
                                @endcan
                            </div>
                            @endforeach
                        </div>
                        @endif

                        @can('mapToCriteria', $evidence)
                        <details class="mt-2">
                            <summary class="text-xs text-info-content/70 cursor-pointer">+ Ánh xạ thêm tiêu chí</summary>
                            <form method="POST" action="{{ route('backend.evidences.criterion-mappings.store', $evidence) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="form-control flex-1 min-w-48">
                                    <select name="criterion_id" class="select select-bordered select-xs w-full" required>
                                        <option value="" disabled selected>— Chọn tiêu chí —</option>
                                        @foreach($criteriaGroups as $competencyLabel => $criteria)
                                        <optgroup label="{{ $competencyLabel }}">
                                            @foreach($criteria as $c)
                                            <option value="{{ $c['id'] }}">{{ $c['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <input type="number" step="0.01" name="relevance_score" placeholder="Mức liên quan" class="input input-bordered input-xs w-28">
                                <button type="submit" class="btn btn-ghost btn-xs">Ánh xạ</button>
                            </form>
                        </details>
                        @endcan
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @foreach($evidence->files as $file)
                        <a href="{{ route('backend.evidences.files.download', [$evidence, $file]) }}"
                           class="badge badge-ghost badge-sm gap-1" title="{{ $file->checksum }}">
                            {{ \Illuminate\Support\Str::limit($file->original_file_name, 20) }}
                            <span class="text-base-content/40">({{ number_format($file->file_size_bytes / 1024, 1) }} KB)</span>
                        </a>
                        @endforeach
                    </div>
                </div>

                <div class="lg:col-span-2 lg:border-l lg:border-base-200 lg:pl-5 space-y-4">

                    @can('verify', $evidence)
                    <div>
                        <p class="text-xs font-medium text-base-content/60 mb-2">Ra quyết định</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn btn-success btn-sm flex-1" onclick="document.getElementById('approve-modal-{{ $evidence->id }}').showModal()">
                                ✅ Phê duyệt
                            </button>
                            <button type="button" class="btn btn-error btn-sm flex-1" onclick="document.getElementById('reject-modal-{{ $evidence->id }}').showModal()">
                                ❌ Từ chối / Thu hồi
                            </button>
                        </div>
                        <button type="button" class="btn btn-warning btn-outline btn-sm w-full mt-2" onclick="document.getElementById('clarify-modal-{{ $evidence->id }}').showModal()">
                            💬 Yêu cầu làm rõ
                        </button>
                    </div>
                    @endcan

                    <div>
                        <p class="text-xs font-medium text-base-content/60 mb-2">Lịch sử hoạt động</p>
                        <div class="space-y-2 max-h-64 overflow-y-auto pr-1">
                            @forelse($evidence->stateTransitions as $transition)
                            <div class="text-xs border-l-2 border-base-300 pl-2">
                                <p class="text-base-content/40">{{ $transition->transitioned_at->format('d/m/Y H:i') }} — {{ $transition->transitionedByUser->name ?? 'Hệ thống' }}</p>
                                <p>
                                    @if($transition->from_status)
                                    <span class="font-mono">{{ $transition->from_status }}</span> →
                                    @endif
                                    <span class="font-mono font-medium">{{ $transition->to_status }}</span>
                                </p>
                                @if($transition->transition_reason)
                                <p class="text-base-content/60 italic">"{{ $transition->transition_reason }}"</p>
                                @endif
                            </div>
                            @empty
                            <p class="text-xs text-base-content/40">Chưa có lịch sử chuyển trạng thái.</p>
                            @endforelse

                            @foreach($evidence->clarificationRequests as $request)
                            <div class="text-xs border-l-2 border-warning/40 pl-2">
                                <p class="flex items-center gap-1.5">
                                    <span class="badge badge-xs {{ $request->status->badgeClass() }}">{{ $request->status->label() }}</span>
                                    <span class="font-medium">{{ $request->title }}</span>
                                </p>
                                <p class="text-base-content/50">{{ $request->request_type->label() }}</p>
                                @foreach($request->replies as $reply)
                                <p class="pl-2 border-l border-base-300 mt-1">{{ $reply->content }}
                                    @if($reply->attachedFile)
                                    <span class="text-base-content/40">(đính kèm: {{ $reply->attachedFile->original_file_name }})</span>
                                    @endif
                                </p>
                                @endforeach
                                @can('reply', $request)
                                <form method="POST" action="{{ route('backend.clarification-requests.replies.store', $request) }}" enctype="multipart/form-data" class="mt-1 flex items-end gap-1">
                                    @csrf
                                    <input type="text" name="content" class="input input-bordered input-xs flex-1" placeholder="Phản hồi..." required>
                                    <button type="submit" class="btn btn-ghost btn-xs">Gửi</button>
                                </form>
                                @endcan
                                @can('resolve', $request)
                                @if(! in_array($request->status->value, ['resolved', 'closed'], true))
                                <form method="POST" action="{{ route('backend.clarification-requests.resolve', $request) }}" class="mt-1">
                                    @csrf
                                    <button type="submit" class="btn btn-ghost btn-xs">Đánh dấu đã xử lý</button>
                                </form>
                                @endif
                                @endcan
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @can('verify', $evidence)
        <dialog id="approve-modal-{{ $evidence->id }}" class="modal">
            <div class="modal-box max-w-sm">
                <h3 class="font-bold text-lg">Phê duyệt minh chứng</h3>
                <form method="POST" action="{{ route('backend.evidences.verification.store', $evidence) }}" class="mt-3 space-y-3">
                    @csrf
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Mức độ xác minh</span></label>
                        <select name="verification_status" class="select select-bordered select-sm w-full" required>
                            <option value="verified">Xác minh toàn phần</option>
                            <option value="partially_verified">Xác minh một phần</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Phương pháp</span></label>
                        <select name="verification_method" class="select select-bordered select-sm w-full" required>
                            <option value="manual_review">Người duyệt thủ công</option>
                            <option value="system_auto">Hệ thống tự duyệt</option>
                            <option value="ai_assisted">AI hỗ trợ gợi ý</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Ngày hết hạn (nếu có)</span></label>
                        <input type="date" name="expiry_date" class="input input-bordered input-sm w-full">
                    </div>
                    <div class="modal-action mt-4">
                        <button type="submit" class="btn btn-success btn-sm">Xác nhận phê duyệt</button>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('approve-modal-{{ $evidence->id }}').close()">Hủy</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>

        <dialog id="reject-modal-{{ $evidence->id }}" class="modal">
            <div class="modal-box max-w-sm">
                <h3 class="font-bold text-lg">Từ chối / Thu hồi minh chứng</h3>
                <form method="POST" action="{{ route('backend.evidences.verification.store', $evidence) }}" class="mt-3 space-y-3">
                    @csrf
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Quyết định</span></label>
                        <select name="verification_status" class="select select-bordered select-sm w-full" required>
                            <option value="rejected">Từ chối</option>
                            <option value="revoked">Thu hồi</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Phương pháp</span></label>
                        <select name="verification_method" class="select select-bordered select-sm w-full" required>
                            <option value="manual_review">Người duyệt thủ công</option>
                            <option value="system_auto">Hệ thống tự duyệt</option>
                            <option value="ai_assisted">AI hỗ trợ gợi ý</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Lý do <span class="text-error">*</span></span></label>
                        <textarea name="transition_reason" rows="2" class="textarea textarea-bordered textarea-sm w-full" required></textarea>
                    </div>
                    <div class="modal-action mt-4">
                        <button type="submit" class="btn btn-error btn-sm">Xác nhận</button>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('reject-modal-{{ $evidence->id }}').close()">Hủy</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>

        <dialog id="clarify-modal-{{ $evidence->id }}" class="modal">
            <div class="modal-box max-w-sm">
                <h3 class="font-bold text-lg">Yêu cầu làm rõ / bổ sung</h3>
                <form method="POST" action="{{ route('backend.evidences.clarification-requests.store', $evidence) }}" class="mt-3 space-y-3">
                    @csrf
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Loại yêu cầu</span></label>
                        <select name="request_type" class="select select-bordered select-sm w-full" required>
                            <option value="missing_file">Thiếu tài liệu đính kèm</option>
                            <option value="unreadable">Ảnh mờ/không đọc được</option>
                            <option value="need_more_context">Cần giải thích thêm bối cảnh</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Tiêu đề</span></label>
                        <input type="text" name="title" class="input input-bordered input-sm w-full" required>
                    </div>
                    <div class="form-control">
                        <label class="label py-0 pb-1"><span class="label-text text-xs">Hạn phản hồi (nếu có)</span></label>
                        <input type="date" name="due_date" class="input input-bordered input-sm w-full">
                    </div>
                    <div class="modal-action mt-4">
                        <button type="submit" class="btn btn-warning btn-sm">Gửi yêu cầu</button>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('clarify-modal-{{ $evidence->id }}').close()">Hủy</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>
        @endcan
    </div>
    @empty
    <div class="text-center text-base-content/50 py-10 text-sm">Không có minh chứng nào đang chờ xác minh.</div>
    @endforelse
</div>

@if($evidences->hasPages())
<div class="mt-4">{{ $evidences->links() }}</div>
@endif

@endsection

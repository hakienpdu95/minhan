@extends('layouts.backend')
@section('title', $evidence->title)

@section('content')

<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $evidence->title }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $evidence->evidence_category->label() }} — {{ $evidence->source->source_category->label() }}. Nộp cho {{ $evidence->organization->name }}
        </p>
        @if($evidence->resubmittedFrom)
        <p class="text-xs text-info mt-1">
            🔁 Bản nộp lại của
            <a href="{{ route('backend.evidences.show', $evidence->resubmittedFrom) }}" class="link">"{{ $evidence->resubmittedFrom->title }}"</a>
        </p>
        @endif
        @if($evidence->resubmissions->isNotEmpty())
        <p class="text-xs text-info mt-1">
            🔁 Đã được nộp lại:
            @foreach($evidence->resubmissions as $resubmission)
            <a href="{{ route('backend.evidences.show', $resubmission) }}" class="link">"{{ $resubmission->title }}"</a>@if(!$loop->last), @endif
            @endforeach
        </p>
        @endif
    </div>
    <a href="{{ route('backend.evidences.index') }}" class="btn btn-ghost btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Quay lại
    </a>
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

<div class="grid grid-cols-1 lg:grid-cols-5 gap-5">

    <div class="lg:col-span-3 space-y-4">

        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-medium text-base-content/50">Trạng thái hệ thống (Intake):</span>
                    <span class="badge badge-sm gap-1 {{ $evidence->intakeBadge() }}">
                        @if($evidence->intake_status->isProcessing())
                        <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        @endif
                        {{ $evidence->intakeLabel() }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2 mt-1.5">
                    <span class="text-xs font-medium text-base-content/50">Trạng thái phê duyệt:</span>
                    @if($evidence->verification)
                    <span class="badge badge-sm {{ $evidence->verification->verification_status->badgeClass() }}">
                        {{ $evidence->verification->verification_status->label() }}
                    </span>
                    @if($evidence->verification->expiry_date)
                    <span class="text-xs text-base-content/40">Hết hạn: {{ $evidence->verification->expiry_date->format('d/m/Y') }}</span>
                    @endif
                    @can('create', \Modules\Evidence\Models\Evidence::class)
                    @if(in_array($evidence->verification->verification_status->value, ['rejected', 'revoked'], true)
                        && auth()->user()->person?->owns($evidence->person_id)
                        && $evidence->resubmissions->isEmpty())
                    <a href="{{ route('backend.evidences.create', ['resubmit_of' => $evidence->id]) }}" class="btn btn-warning btn-xs gap-1">
                        🔁 Nộp lại minh chứng
                    </a>
                    @endif
                    @endcan
                    @else
                    <span class="text-xs text-base-content/30">Chưa xác minh</span>
                    @endif
                </div>

                @if($evidence->isWithdrawnByOwner())
                <p class="mt-1.5 text-xs text-base-content/60">Chủ minh chứng đã thu hồi. Minh chứng này không xác minh lại được; muốn dùng lại phải nộp bản mới.</p>
                @endif

                @if($evidence->verification?->verification_status->isWithdrawable() && auth()->user()->can('withdraw', $evidence))
                <details class="mt-2 text-xs">
                    <summary class="cursor-pointer text-error">Thu hồi minh chứng</summary>
                    <form method="POST" action="{{ route('backend.evidences.withdraw', $evidence) }}" class="mt-2 space-y-1.5">
                        @csrf
                        <p class="text-base-content/60">Minh chứng thu hồi không dùng để chấm điểm nữa. Kết quả đã chấm dựa vào nó sẽ được gắn cảnh báo.</p>
                        <input type="text" name="reason" value="{{ old('reason') }}" maxlength="255" class="input input-bordered input-xs w-full" placeholder="Lý do thu hồi" aria-label="Lý do thu hồi" required>
                        <button type="submit" class="btn btn-error btn-outline btn-xs">Thu hồi</button>
                    </form>
                </details>
                @endif

                @if($evidence->criterionMappings->isNotEmpty())
                <div class="mt-3 pt-3 border-t border-base-200">
                    <p class="text-xs font-medium text-base-content/50 mb-1.5">Dùng để chứng minh năng lực</p>
                    <div class="space-y-1">
                        @foreach($evidence->criterionMappings as $mapping)
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="badge badge-xs {{ $mapping->status->badgeClass() }}">{{ $mapping->status->label() }}</span>
                            <span class="font-medium">
                                {{ $mapping->criterion->proficiencyLevel->competencyVersion->competency->name }}
                                ({{ $mapping->criterion->proficiencyLevel->competencyVersion->competency->code }})
                                — Mức {{ $mapping->criterion->proficiencyLevel->level_code }}
                            </span>
                            @if($mapping->status === \Modules\Evidence\Enums\EvidenceCriterionMappingStatus::Draft && auth()->user()->can('delete', $mapping))
                            <form method="POST" action="{{ route('backend.criterion-mappings.destroy', $mapping) }}" class="inline">@csrf @method('DELETE')<button type="submit" class="btn btn-ghost btn-xs text-error">Gỡ</button></form>
                            @endif
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
        </div>

        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">
                <h2 class="card-title text-sm mb-2">Tệp đính kèm</h2>
                <table class="table table-xs">
                    <thead>
                        <tr class="text-xs">
                            <th>Tên tệp</th>
                            <th>Dung lượng</th>
                            <th>Trạng thái</th>
                            <th>Checksum</th>
                            <th class="text-right">Tải xuống</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($evidence->files as $file)
                        <tr>
                            <td title="{{ $file->original_file_name }}">{{ \Illuminate\Support\Str::limit($file->original_file_name, 28) }}</td>
                            <td class="text-base-content/60">{{ number_format($file->file_size_bytes / 1024, 1) }} KB</td>
                            <td>
                                @if(!$file->isChecked())
                                <span class="badge badge-xs badge-warning gap-1">
                                    <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                    Chờ quét
                                </span>
                                @elseif($file->isValid())
                                <span class="badge badge-xs {{ $file->latestScan->scan_result === \Modules\Evidence\Enums\EvidenceScanResult::Clean ? 'badge-success' : 'badge-warning' }}">{{ $file->latestScan->scan_result->label() }}</span>
                                @else
                                <span class="badge badge-xs badge-error">{{ \Modules\Evidence\Support\AllowedMimeTypes::isAllowed($file->mime_type) ? ($file->latestScan?->scan_result->label() ?? 'Chưa quét mã độc') : 'Sai định dạng' }}</span>
                                @endif
                            </td>
                            <td class="font-mono text-xs" title="{{ $file->checksum }}">
                                {{ $file->checksum ? substr($file->checksum, 0, 8) . '...' . substr($file->checksum, -4) : '—' }}
                            </td>
                            <td class="text-right">
                                @if($file->isValid())
                                <a href="{{ route('backend.evidences.files.download', [$evidence, $file]) }}" class="btn btn-ghost btn-xs">Tải xuống</a>
                                @else
                                <span class="text-base-content/30 text-xs">Không khả dụng</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-4">

        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">
                <h2 class="card-title text-sm mb-2">Lịch sử trạng thái</h2>
                <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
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
                </div>
            </div>
        </div>

        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">
                <h2 class="card-title text-sm mb-2">Yêu cầu làm rõ / bổ sung</h2>

                @forelse($evidence->clarificationRequests as $request)
                <div class="text-xs border-l-2 border-warning/40 pl-2 mb-3">
                    <p class="flex items-center gap-1.5">
                        <span class="badge badge-xs {{ $request->status->badgeClass() }}">{{ $request->status->label() }}</span>
                        <span class="font-medium">{{ $request->title }}</span>
                    </p>
                    <p class="text-base-content/50">{{ $request->request_type->label() }}</p>

                    @foreach($request->replies as $reply)
                    <p class="pl-2 border-l border-base-300 mt-1">
                        {{ $reply->content }}
                        @if($reply->attachedFile)
                        <span class="text-base-content/40">(đính kèm: {{ $reply->attachedFile->original_file_name }})</span>
                        @endif
                    </p>
                    @endforeach

                    @can('reply', $request)
                    <form method="POST" action="{{ route('backend.clarification-requests.replies.store', $request) }}" enctype="multipart/form-data" class="mt-2 space-y-1.5">
                        @csrf
                        <input type="text" name="content" class="input input-bordered input-xs w-full" placeholder="Nội dung phản hồi..." required>
                        <input type="file" name="file" class="file-input file-input-bordered file-input-xs w-full">
                        <button type="submit" class="btn btn-ghost btn-xs">Gửi phản hồi</button>
                    </form>
                    @endcan
                </div>
                @empty
                <p class="text-xs text-base-content/40">Chưa có yêu cầu làm rõ nào.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

@endsection

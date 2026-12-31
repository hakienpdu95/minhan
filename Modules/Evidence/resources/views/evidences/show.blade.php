@extends('layouts.backend')
@section('title', $evidence->title)

@section('content')
@php
    use Modules\Evidence\Enums\EvidenceCriterionMappingStatus as MappingStatus;
    use Modules\Evidence\Enums\EvidenceVerificationStatus as Status;

    $check    = $evidence->verification;
    $verified = $evidence->isUsableForScoring();
    $byOther  = $evidence->submitter !== null && ! $evidence->submitter->person?->owns($evidence->person_id);
    $position = $guide->pluck('position')->join(', ');
    $border   = ['success' => 'border-l-success', 'warning' => 'border-l-warning', 'error' => 'border-l-error'][$standing->tone];
    $linked   = $evidence->criterionMappings->pluck('criterion_id');
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $evidence->title }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $evidence->evidence_category->label() }} của {{ $isOwner ? 'bạn' : $evidence->person->full_name }}{{ $position !== '' ? ", {$position}" : '' }}@if ($evidence->is_synthetic) <span class="badge badge-sm badge-outline">Dữ liệu giả lập</span>@endif</p>
    </div>
    @if ($isOwner || auth()->user()->cannot('evidence.verify'))
    <a href="{{ route('backend.evidences.index') }}" class="btn btn-ghost btn-sm">Về danh sách minh chứng</a>
    @else
    <a href="{{ route('backend.evidence-verifications.index') }}" class="btn btn-ghost btn-sm">Về hàng chờ xác minh</a>
    @endif
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ $errors->first() }}</div>@endif

<section class="card bg-base-100 border border-base-200 border-l-4 {{ $border }} p-5 mb-4" aria-label="Tình trạng">
    <p class="text-lg font-semibold">{{ $standing->headline }}</p>
    @if ($standing->next)<p class="text-sm mt-1"><strong>Việc tiếp theo:</strong> {{ $standing->next }}</p>@endif
    @if ($stale = $usage->where('stale', true)->count())
    <p class="text-sm mt-1"><strong>Ảnh hưởng:</strong> {{ $stale }} kết quả Bản sao số dựa vào minh chứng này cần chấm lại trong một đợt đánh giá mới.</p>
    @endif

    @if ($evidence->resubmittedFrom)
    <p class="text-sm mt-1">Thay cho bản cũ: <a href="{{ route('backend.evidences.show', $evidence->resubmittedFrom) }}" class="link">{{ $evidence->resubmittedFrom->title }}</a></p>
    @endif
    @if ($evidence->resubmissions->isNotEmpty())
    <p class="text-sm mt-1">Bản thay thế: @foreach ($evidence->resubmissions as $newer)<a href="{{ route('backend.evidences.show', $newer) }}" class="link">{{ $newer->title }}</a> ({{ $newer->received_at->format('d/m/Y') }}){{ $loop->last ? '' : ', ' }}@endforeach</p>
    @elseif ($isOwner && $evidence->isReplaceable())
    @can('create', \Modules\Evidence\Models\Evidence::class)
    <div class="mt-3"><a href="{{ route('backend.evidences.create', ['resubmit_of' => $evidence->id]) }}" class="btn btn-primary btn-sm">Nộp bản thay thế</a></div>
    @endcan
    @endif

    <ol class="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-4 text-sm" aria-label="Các bước của minh chứng">
        @foreach ($steps as [$name, $state, $note])
        <li class="border-t-4 pt-2 {{ ['done' => 'border-success', 'now' => 'border-warning', 'fail' => 'border-error', 'todo' => 'border-base-300'][$state] }}">
            <p class="font-semibold">{{ $loop->iteration }}. {{ $name }}</p>
            <p class="text-base-content/70">{{ $note }}</p>
        </li>
        @endforeach
    </ol>
</section>

<section class="card bg-base-100 border border-base-200 p-5 mb-4" aria-labelledby="about">
    <h2 id="about" class="font-semibold">Minh chứng này cho thấy điều gì</h2>
    <p class="mt-1 {{ $evidence->description ? 'whitespace-pre-line' : 'text-base-content/70' }}">{{ $evidence->description ?? 'Người nộp chưa mô tả. Chỉ có tên và tệp để xem xét.' }}</p>
    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-3 mt-4 pt-4 border-t border-base-200 text-sm">
        <div><dt class="text-base-content/70">Nộp cho</dt><dd class="font-medium">{{ $evidence->organization->name }}</dd></div>
        <div><dt class="text-base-content/70">Ngày nộp</dt><dd class="font-medium">{{ $evidence->received_at->format('d/m/Y') }}{{ $byOther ? ", {$evidence->submitter->name} nộp thay" : '' }}</dd></div>
        <div><dt class="text-base-content/70">Nguồn</dt><dd class="font-medium" title="{{ $evidence->source->source_category->hint() }}">{{ $evidence->source->source_category->label() }}</dd></div>
        <div><dt class="text-base-content/70">Người xác minh</dt><dd class="font-medium">{{ $check?->verified_at ? ($check->verifier?->full_name ?? 'Không rõ') . ', ' . $check->verified_at->format('d/m/Y') : 'Chưa có' }}</dd></div>
    </dl>
</section>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 space-y-4">
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="proves">
            <h2 id="proves" class="font-semibold">Chứng minh cho năng lực nào</h2>
            <p class="text-sm text-base-content/70">Chỉ tiêu chí đã được người xác minh đồng ý mới dùng để chấm.</p>
            <ul class="mt-3 space-y-3">
                @forelse ($evidence->criterionMappings as $mapping)
                @php $step = $mapping->criterion->proficiencyLevel; @endphp
                <li class="border border-base-200 rounded-lg p-3 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong>{{ $step->competencyVersion->competency->name }}, cấp {{ $step->level_code }}</strong>
                        <span class="badge badge-sm {{ $mapping->status->badgeClass() }}">{{ $mapping->status->label() }}</span>
                    </div>
                    <x-criterion-text :text="$mapping->criterion->description" class="mt-1" />
                    <div class="flex flex-wrap gap-2 mt-2 empty:hidden">
                        @can('updateStatus', $mapping)
                        @if ($mapping->status === MappingStatus::Draft)
                        <form method="POST" action="{{ route('backend.criterion-mappings.confirm', $mapping) }}">@csrf<button class="btn btn-success btn-xs">Đồng ý</button></form>
                        @endif
                        @if ($mapping->status !== MappingStatus::Rejected)
                        <form method="POST" action="{{ route('backend.criterion-mappings.reject', $mapping) }}" @if ($mapping->status === MappingStatus::Confirmed) onsubmit="return confirm('Kết quả đã chấm dựa vào tiêu chí này sẽ phải chấm lại. Bác bỏ?')" @endif>@csrf<button class="btn btn-ghost btn-xs text-error">Bác bỏ</button></form>
                        @endif
                        @endcan
                        @if ($mapping->status === MappingStatus::Draft && auth()->user()->can('delete', $mapping))
                        <form method="POST" action="{{ route('backend.criterion-mappings.destroy', $mapping) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs">Gỡ</button></form>
                        @endif
                    </div>
                </li>
                @empty
                <li class="text-sm">Chưa gắn với năng lực nào nên chưa dùng để chấm được.</li>
                @endforelse
            </ul>
            @can('mapToCriteria', $evidence)
            @if (! $evidence->isReplaceable())
            @if ($guide->isEmpty())
            <p class="text-sm text-base-content/70 mt-3">Không gắn thêm được: {{ $isOwner ? 'bạn' : 'người này' }} chưa giữ vị trí nào có hồ sơ yêu cầu năng lực đang hiệu lực tại đơn vị.</p>
            @else
            <details class="mt-3 text-sm">
                <summary class="cursor-pointer w-fit link">{{ $canVerify ? 'Gắn thêm tiêu chí' : 'Đề xuất thêm tiêu chí' }}</summary>
                <form method="POST" action="{{ route('backend.evidences.criterion-mappings.store', $evidence) }}" class="space-y-2 mt-2">
                    @csrf
                    <select name="criterion_id" class="select select-bordered select-sm w-full ts-init" aria-label="Tiêu chí vị trí yêu cầu" required>
                        <option value="">Chọn tiêu chí vị trí yêu cầu</option>
                        @foreach ($guide->flatMap(fn ($p) => $p['competencies']) as $competency)
                        <optgroup label="{{ $competency['name'] }}">
                            @foreach ($competency['criteria'] as $criterion)
                            @if (! $linked->contains($criterion['id']))<option value="{{ $criterion['id'] }}">{{ $criterion['label'] }}</option>@endif
                            @endforeach
                        </optgroup>
                        @endforeach
                    </select>
                    <button class="btn btn-outline btn-sm">Gắn</button>
                </form>
            </details>
            @endif
            @endif
            @endcan
        </section>

        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="used">
            <h2 id="used" class="font-semibold">Đã dùng cho kết quả nào</h2>
            <ul class="mt-2 divide-y divide-base-200 text-sm">
                @forelse ($usage as $used)
                <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                    <span><strong>{{ $used->name }}.</strong> {{ $used->status }}</span>
                    @if ($used->node)<a href="{{ route('backend.twin.nodes.show', $used->node) }}" class="link whitespace-nowrap">Xem kết quả</a>@endif
                </li>
                @empty
                <li>Chưa có phiếu đánh giá đã chốt nào dùng minh chứng này.</li>
                @endforelse
            </ul>
        </section>

        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="files">
            <h2 id="files" class="font-semibold">Tệp minh chứng</h2>
            <ul class="mt-2 divide-y divide-base-200 text-sm">
                @forelse ($evidence->files as $file)
                <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium break-all">{{ $file->original_file_name }}</p>
                        <p class="text-base-content/70">{{ number_format($file->file_size_bytes / 1024, 1, ',', '.') }} KB ·
                            @if (! $file->isChecked()) Đang kiểm tra
                            @elseif (! \Modules\Evidence\Support\AllowedMimeTypes::isAllowed($file->mime_type)) Sai định dạng
                            @else {{ $file->latestScan?->scan_result->label() ?? 'Chưa quét mã độc' }}
                            @endif
                            @if ($file->checksum) · <span title="{{ $file->checksum }}">Mã đối chiếu tệp <code>{{ substr($file->checksum, 0, 8) }}</code></span>@endif
                        </p>
                    </div>
                    @if ($file->isValid())<a href="{{ route('backend.evidences.files.download', [$evidence, $file]) }}" class="btn btn-outline btn-sm">Tải xuống</a>@else<span class="text-base-content/70">Không tải được</span>@endif
                </li>
                @empty
                <li>Không có tệp nào. Người xác minh không có gì để đối chiếu.</li>
                @endforelse
            </ul>
        </section>

        @if ($evidence->clarificationRequests->isNotEmpty())
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="questions">
            <h2 id="questions" class="font-semibold">Yêu cầu làm rõ, bổ sung</h2>
            <ul class="mt-2 space-y-3 text-sm">
                @foreach ($evidence->clarificationRequests as $request)
                @php $isOpen = ! in_array($request->status->value, ['resolved', 'closed'], true); @endphp
                <li class="border border-base-200 rounded-lg p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong>{{ $request->title }}</strong>
                        <span class="badge badge-sm {{ $request->status->badgeClass() }}">{{ $request->status->label() }}</span>
                    </div>
                    <p class="text-base-content/70">{{ $request->request_type->label() }}{{ $request->due_date ? ', cần trả lời trước ' . \Illuminate\Support\Carbon::parse($request->due_date)->format('d/m/Y') : '' }}</p>
                    @foreach ($request->replies as $reply)
                    <p class="mt-2 pl-3 border-l-2 border-base-300">{{ $reply->content }}{{ $reply->attachedFile ? " (kèm tệp {$reply->attachedFile->original_file_name})" : '' }}</p>
                    @endforeach
                    @if ($isOpen)
                    @can('reply', $request)
                    <form method="POST" action="{{ route('backend.clarification-requests.replies.store', $request) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <input type="text" name="content" class="input input-bordered input-sm grow" placeholder="Nội dung trả lời" aria-label="Nội dung trả lời" required>
                        <input type="file" name="file" class="file-input file-input-bordered file-input-sm" aria-label="Tệp bổ sung">
                        <button class="btn btn-primary btn-sm">Trả lời</button>
                    </form>
                    @endcan
                    @can('resolve', $request)
                    <form method="POST" action="{{ route('backend.clarification-requests.resolve', $request) }}" class="mt-2">@csrf<button class="btn btn-ghost btn-xs">Đánh dấu đã xong</button></form>
                    @endcan
                    @endif
                </li>
                @endforeach
            </ul>
        </section>
        @endif
    </div>

    <div class="space-y-4">
        @if ($canVerify)
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="decide">
            <h2 id="decide" class="font-semibold">{{ $check === null || $check->verification_status === Status::Pending ? 'Ra quyết định' : 'Đổi quyết định' }}</h2>
            <form method="POST" action="{{ route('backend.evidences.verification.store', $evidence) }}" class="mt-2 space-y-3 text-sm">
                @csrf
                <fieldset class="space-y-1.5">
                    <legend class="sr-only">Kết quả xác minh</legend>
                    @foreach ([[Status::Verified, 'Xác minh toàn phần', 'Nội dung đúng và đủ.'], [Status::PartiallyVerified, 'Xác minh một phần', 'Đúng nhưng chưa đủ; vẫn dùng để chấm được.'],
                        $verified ? [Status::Revoked, 'Thu hồi', 'Kết quả đã chấm dựa vào đây sẽ phải chấm lại.'] : [Status::Rejected, 'Không chấp nhận', 'Người nộp có thể nộp bản khác.']] as [$choice, $label, $hint])
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="radio" name="verification_status" value="{{ $choice->value }}" class="radio radio-sm mt-0.5" required @checked(old('verification_status') === $choice->value)>
                        <span><span class="font-medium">{{ $label }}</span><span class="block text-base-content/70">{{ $hint }}</span></span>
                    </label>
                    @endforeach
                </fieldset>
                <label class="block"><span class="font-medium">Có hiệu lực đến</span>
                    <input name="expiry_date" placeholder="Chọn ngày" data-min-date="{{ today()->toDateString() }}" value="{{ old('expiry_date', $check?->expiry_date?->isFuture() ? $check->expiry_date->toDateString() : '') }}" class="input input-bordered input-sm w-full mt-1 fp-init">
                    <span class="text-base-content/70">Để trống nếu không có hạn.</span></label>
                <label class="block"><span class="font-medium">Lý do</span>
                    <textarea name="transition_reason" rows="2" maxlength="255" class="textarea textarea-bordered textarea-sm w-full mt-1">{{ old('transition_reason') }}</textarea>
                    <span class="text-base-content/70">Bắt buộc khi {{ $verified ? 'thu hồi' : 'không chấp nhận' }}. Người nộp đọc được.</span></label>
                <button class="btn btn-primary btn-sm w-full">Lưu quyết định</button>
            </form>
            @if ($check === null || $check->verification_status === Status::Pending)
            @can('requestClarification', $evidence)
            <details class="mt-3 text-sm">
                <summary class="cursor-pointer w-fit link">Chưa đủ căn cứ: hỏi thêm người nộp</summary>
                <form method="POST" action="{{ route('backend.evidences.clarification-requests.store', $evidence) }}" class="mt-2 space-y-2">
                    @csrf
                    <select name="request_type" class="select select-bordered select-sm w-full ts-init" aria-label="Loại yêu cầu" required>
                        @foreach (\Modules\Evidence\Enums\ClarificationRequestType::cases() as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach
                    </select>
                    <input type="text" name="title" maxlength="255" class="input input-bordered input-sm w-full" placeholder="Cần bổ sung gì" aria-label="Cần bổ sung gì" required>
                    <label class="block">Trả lời trước ngày (nếu có)<input name="due_date" placeholder="Chọn ngày" data-min-date="{{ today()->toDateString() }}" class="input input-bordered input-sm w-full mt-1 fp-init"></label>
                    <button class="btn btn-outline btn-sm w-full">Gửi yêu cầu</button>
                </form>
            </details>
            @endcan
            @endif
        </section>
        @endif

        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="process">
            <h2 id="process" class="font-semibold">Quá trình xử lý</h2>
            <ol class="mt-2 space-y-3 text-sm">
                @forelse ($evidence->stateTransitions as $transition)
                <li class="border-l-2 border-base-300 pl-3">
                    <p class="font-medium">{{ $transition->to_status === Status::Pending->value ? 'Đã tiếp nhận, chờ xác minh' : (Status::tryFrom($transition->to_status)?->label() ?? $transition->to_status) }}</p>
                    <p class="text-base-content/70">{{ $transition->transitioned_at->format('d/m/Y H:i') }}, {{ $transition->transitionedByUser->name ?? 'hệ thống tự ghi' }}</p>
                    @if ($transition->transition_reason)<p>Lý do: {{ $transition->transition_reason }}</p>@endif
                </li>
                @empty
                <li>Mới nộp, chưa qua bước nào.</li>
                @endforelse
            </ol>
        </section>

        @if ($check?->verification_status->isWithdrawable() && auth()->user()->can('withdraw', $evidence))
        <details class="card bg-base-100 border border-base-200 p-5 text-sm" @if ($errors->has('reason')) open @endif>
            <summary class="cursor-pointer w-fit text-error">Thu hồi minh chứng</summary>
            <form method="POST" action="{{ route('backend.evidences.withdraw', $evidence) }}" class="mt-2 space-y-2">
                @csrf
                <p>Minh chứng thu hồi không dùng để chấm nữa và không khôi phục được. Kết quả đã chấm dựa vào nó sẽ phải chấm lại.</p>
                <input type="text" name="reason" value="{{ old('reason') }}" maxlength="255" class="input input-bordered input-sm w-full" placeholder="Lý do thu hồi" aria-label="Lý do thu hồi" required>
                <button class="btn btn-error btn-outline btn-sm">Thu hồi</button>
            </form>
        </details>
        @endif
    </div>
</div>
@endsection

@push('styles')
@vite(['Modules/Evidence/resources/assets/sass/evidence.scss'], 'build/backend')
@endpush
<x-form-widgets />

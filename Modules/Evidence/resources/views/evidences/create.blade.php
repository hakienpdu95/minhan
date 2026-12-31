@extends('layouts.backend')
@section('title', 'Tải lên minh chứng')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tải lên minh chứng mới</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Một minh chứng có thể gồm nhiều tệp — mỗi tệp được kiểm tra định dạng và sinh checksum riêng</p>
    </div>
    <a href="{{ route('backend.evidences.index') }}" class="btn btn-ghost btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Quay lại
    </a>
</div>

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 flex items-start gap-3 text-sm">
    <div>
        <p class="font-semibold">Có {{ $errors->count() }} lỗi cần kiểm tra:</p>
        <ul class="mt-1.5 list-disc list-inside space-y-0.5 text-xs opacity-90">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
</div>
@endif

@if($resubmitOf)
<div class="alert bg-warning/10 border border-warning/30 py-3 px-4 mb-5 text-sm">
    <div>
        <p class="font-semibold">🔁 Đang nộp lại cho minh chứng bị từ chối: "{{ $resubmitOf->title }}"</p>
        @if($resubmitOf->verification->verification_status->value === 'rejected')
        <p class="mt-1 text-xs opacity-80">Lý do từ chối: "{{ $resubmitOf->stateTransitions()->latest('transitioned_at')->first()?->transition_reason }}"</p>
        @endif
        <p class="mt-1 text-xs opacity-80">Bản gốc vẫn được giữ nguyên trong lịch sử — minh chứng bạn nộp ở đây sẽ là một bản ghi mới, liên kết tới bản gốc.</p>
    </div>
</div>
@endif

<form method="POST" action="{{ route('backend.evidences.store') }}" enctype="multipart/form-data">
    @csrf
    @if($resubmitOf)
    <input type="hidden" name="resubmitted_from_evidence_id" value="{{ $resubmitOf->id }}">
    @endif

    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body">
            <h2 class="card-title text-base mb-3">Thông tin minh chứng</h2>
            <p class="alert alert-warning py-2 px-3 mb-4 text-sm block"><strong>Chỉ tải tệp giả lập.</strong> Hệ thống chưa nhận dữ liệu thật và không tự nhận ra nội dung thật trong tệp: không tải giấy tờ, ảnh, chữ ký hay số định danh của người có thật.</p>

            <div class="space-y-4">
                @if ($onBehalfOf !== null)
                <div class="form-control">
                    <label for="person_id" class="label py-0 pb-1.5"><span class="label-text font-medium">Nộp cho ai</span></label>
                    <select id="person_id" name="person_id" class="select select-bordered select-sm w-full ts-init">
                        <option value="">Của tôi</option>
                        @foreach ($onBehalfOf as $owner)<option value="{{ $owner->id }}" @selected(old('person_id', request('person_id')) === $owner->id)>{{ $owner->full_name }}</option>@endforeach
                    </select>
                    @error('person_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-base-content/70">Đơn vị của bạn cho cán bộ nộp thay. Người nộp thay không được xác minh minh chứng đó.</p>
                </div>
                @endif
                @if ($organizations->count() > 1)
                <div class="form-control">
                    <label for="organization_id" class="label py-0 pb-1.5"><span class="label-text font-medium">Nộp cho đơn vị <span class="text-error">*</span></span></label>
                    <select id="organization_id" name="organization_id" @required($onBehalfOf === null) class="select select-bordered select-sm w-full">
                        <option value="">Chọn đơn vị</option>
                        @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
                    </select>
                    <p class="mt-1 text-xs text-base-content/70">Đơn vị khác không thấy và không dùng được minh chứng này. Muốn dùng ở cả hai nơi thì nộp hai lần.</p>
                </div>
                @elseif ($organizations->isNotEmpty())
                <p class="text-sm">Nộp cho đơn vị: <strong>{{ $organizations->first()->name }}</strong></p>
                @if ($resubmitOf)<input type="hidden" name="organization_id" value="{{ $organizations->first()->id }}">@endif
                @elseif ($onBehalfOf === null)
                <p class="text-sm text-error">Bạn chưa thuộc đơn vị nào nên chưa nộp minh chứng được.</p>
                @endif
                <div class="form-control">
                    <label class="label py-0 pb-1.5">
                        <span class="label-text font-medium">Tên minh chứng <span class="text-error">*</span></span>
                    </label>
                    <input type="text" name="title" value="{{ old('title') }}"
                           class="input input-bordered input-sm w-full @error('title') input-error @enderror"
                           placeholder="VD: Hoàn thành dự án phần mềm A" required>
                    @error('title')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-control">
                        <label class="label py-0 pb-1.5">
                            <span class="label-text font-medium">Loại minh chứng <span class="text-error">*</span></span>
                        </label>
                        <select name="evidence_category" class="select select-bordered select-sm w-full @error('evidence_category') select-error @enderror" required>
                            <option value="" disabled selected>— Chọn loại minh chứng —</option>
                            @foreach($evidenceCategories as $c)
                            <option value="{{ $c['value'] }}" @selected(old('evidence_category') === $c['value'])>{{ $c['text'] }}</option>
                            @endforeach
                        </select>
                        @error('evidence_category')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-base-content/40">Dùng để đối chiếu với yêu cầu minh chứng của từng tiêu chí năng lực.</p>
                    </div>

                    <div class="form-control">
                        <label class="label py-0 pb-1.5">
                            <span class="label-text font-medium">Nguồn gốc <span class="text-error">*</span></span>
                        </label>
                        <select name="source_category" class="select select-bordered select-sm w-full @error('source_category') select-error @enderror" required
                                title="Tự khai báo (tự nộp) hoặc do tổ chức chứng nhận cấp.">
                            <option value="" disabled selected>— Chọn nguồn gốc —</option>
                            @foreach($sourceCategories as $c)
                            <option value="{{ $c['value'] }}" @selected(old('source_category') === $c['value'])>{{ $c['text'] }}</option>
                            @endforeach
                        </select>
                        @error('source_category')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-base-content/40">Tự khai báo (tự nộp) hoặc do tổ chức chứng nhận cấp.</p>
                    </div>
                </div>

                <div class="form-control">
                    <label class="label py-0 pb-1.5">
                        <span class="label-text font-medium">Tệp minh chứng <span class="text-error">*</span></span>
                        <span class="label-text-alt text-xs text-base-content/40">Tối đa 50MB/tệp — có thể chọn nhiều tệp cho cùng 1 minh chứng</span>
                    </label>
                    <input type="file" id="evidence-files" name="files[]" multiple>
                    @error('files')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                    @error('files.*')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2 mt-5">
        <a href="{{ route('backend.evidences.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button type="submit" class="btn btn-primary btn-sm">Tải lên</button>
    </div>
</form>

@endsection

@push('scripts')
@vite(['resources/js/modules/filepond.js'], 'build/backend')
<script>
document.addEventListener('DOMContentLoaded', () => {
    window.initFilePond('#evidence-files', {
        allowMultiple: true,
        maxFiles: 10,
        maxFileSize: '50MB',
        storeAsFile: true,
        labelIdle: 'Kéo thả tệp minh chứng vào đây hoặc <span class="filepond--label-action">Chọn tệp</span>',
    });
});
</script>
@endpush

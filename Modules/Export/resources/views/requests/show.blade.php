@extends('layouts.backend')
@section('title', 'Export Request — ' . $request->scope_label)

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('backend.export-requests.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Export Request</a>

    <div class="flex items-center gap-2 mb-5">
        <h1 class="text-2xl font-bold text-base-content">{{ $request->scope_type->label() }} — {{ $request->scope_label }}</h1>
        <span class="badge {{ $request->status->badgeClass() }}">{{ $request->status->label() }}</span>
    </div>

    @error('status')<div class="alert alert-error text-sm mb-4">{{ $message }}</div>@enderror
    @error('approver')<div class="alert alert-error text-sm mb-4">{{ $message }}</div>@enderror

    <div class="bg-base-100 border border-base-200 rounded-xl p-4 mb-4">
        <dl class="text-sm space-y-1.5">
            <div class="flex justify-between"><dt class="text-base-content/50">Người yêu cầu</dt><dd>{{ $request->requestedBy?->name }} ({{ $request->requestedBy?->email }})</dd></div>
            <div class="flex justify-between"><dt class="text-base-content/50">Số cột đã chọn</dt><dd>{{ count($request->selected_sources) }}</dd></div>
            @if($request->reason)
            <div class="flex justify-between"><dt class="text-base-content/50">Lý do</dt><dd class="text-right">{{ $request->reason }}</dd></div>
            @endif
            @if($request->approvedBy)
            <div class="flex justify-between"><dt class="text-base-content/50">Người duyệt</dt><dd>{{ $request->approvedBy->name }} lúc {{ $request->approved_at->format('d/m/Y H:i') }}</dd></div>
            @endif
            @if($request->rejection_reason)
            <div class="flex justify-between"><dt class="text-base-content/50">Lý do từ chối</dt><dd class="text-right text-error">{{ $request->rejection_reason }}</dd></div>
            @endif
            @if($request->expires_at)
            <div class="flex justify-between"><dt class="text-base-content/50">Link tải hết hạn</dt><dd>{{ $request->expires_at->format('d/m/Y H:i') }}</dd></div>
            @endif
            @if($request->download_count > 0)
            <div class="flex justify-between"><dt class="text-base-content/50">Đã tải</dt><dd>{{ $request->download_count }} lần</dd></div>
            @endif
        </dl>
    </div>

    @if($request->status->value === 'requested')
        @can('approve', $request)
        <div class="flex gap-2 mb-4">
            <form method="POST" action="{{ route('backend.export-requests.approve', $request) }}" onsubmit="return confirm('Phê duyệt export này? File sẽ được tạo ngay và có hiệu lực tải trong 72 giờ.')">
                @csrf
                <button type="submit" class="btn btn-success btn-sm">Phê duyệt &amp; tạo file</button>
            </form>
            <button type="button" class="btn btn-error btn-outline btn-sm" onclick="document.getElementById('reject-form').classList.toggle('hidden')">Từ chối</button>
        </div>
        <form id="reject-form" method="POST" action="{{ route('backend.export-requests.reject', $request) }}" class="hidden bg-base-100 border border-base-200 rounded-xl p-4 mb-4 space-y-2">
            @csrf
            <label class="label label-text text-sm">Lý do từ chối <span class="text-error">*</span></label>
            <textarea name="reason" required class="textarea textarea-bordered textarea-sm w-full" rows="2"></textarea>
            @error('reason')<span class="text-error text-xs">{{ $message }}</span>@enderror
            <button type="submit" class="btn btn-error btn-sm">Xác nhận từ chối</button>
        </form>
        @else
        <p class="text-sm text-base-content/50">Đang chờ người có quyền phê duyệt (khác người yêu cầu) xử lý.</p>
        @endcan
    @endif

    @if($downloadUrl)
    <a href="{{ $downloadUrl }}" class="btn btn-primary btn-sm">Tải file (hết hạn {{ $request->expires_at->format('d/m/Y H:i') }})</a>
    @endif
</div>
@endsection

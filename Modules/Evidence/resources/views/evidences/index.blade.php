@extends('layouts.backend')
@section('title', 'Minh chứng')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Minh chứng của tôi</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Tài liệu, chứng chỉ minh chứng năng lực — được kiểm tra định dạng và sinh checksum trước khi công nhận hợp lệ</p>
    </div>
    @can('create', \Modules\Evidence\Models\Evidence::class)
    <a href="{{ route('backend.evidences.create') }}" class="btn btn-primary btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Tải lên minh chứng
    </a>
    @endcan
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ session('error') }}</div>
@endif

<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <span class="text-xs text-base-content/50">Tổng minh chứng</span>
            <span class="text-2xl font-bold">{{ $stats['total'] }}</span>
        </div>
    </div>
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <span class="text-xs text-base-content/50">Đã xác minh</span>
            <span class="text-2xl font-bold text-success">{{ $stats['verified'] }}</span>
        </div>
    </div>
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <span class="text-xs text-base-content/50">Chờ xác minh</span>
            <span class="text-2xl font-bold text-warning">{{ $stats['pending'] }}</span>
        </div>
    </div>
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <span class="text-xs text-base-content/50">Từ chối / Thu hồi</span>
            <span class="text-2xl font-bold text-error">{{ $stats['rejected'] }}</span>
        </div>
    </div>
</div>

<div class="text-xs text-base-content/50 mb-5">
    Dung lượng lưu trữ đã dùng: <span class="font-semibold text-base-content/70">{{ number_format($stats['storage_used_bytes'] / 1048576, 1) }} MB</span>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="card-body p-0 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Tên minh chứng</th>
                    <th>Loại</th>
                    <th>Nguồn gốc</th>
                    <th>Trạng thái hệ thống (Intake)</th>
                    <th>Trạng thái phê duyệt</th>
                    <th>Tệp đính kèm</th>
                    <th class="text-right">Hành động</th>
                </tr>
            </thead>
            @forelse($evidences as $evidence)
            <tbody x-data="{ open: false }" class="border-b border-base-200 last:border-0">
                <tr>
                    <td>
                        <a href="{{ route('backend.evidences.show', $evidence) }}" class="link link-hover">{{ $evidence->title }}</a>
                    </td>
                    <td class="text-base-content/60">{{ $evidence->evidence_category->label() }}</td>
                    <td class="text-base-content/60">{{ $evidence->source->source_category->label() }}</td>
                    <td>
                        <span class="badge badge-sm gap-1 {{ $evidence->intake_status->badgeClass() }}">
                            @if($evidence->intake_status->isProcessing())
                            <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            @endif
                            {{ $evidence->intake_status->label() }}
                        </span>
                    </td>
                    <td>
                        @if($evidence->verification)
                        <span class="badge badge-sm {{ $evidence->verification->verification_status->badgeClass() }}">
                            {{ $evidence->verification->verification_status->label() }}
                        </span>
                        @else
                        <span class="text-base-content/30 text-xs">—</span>
                        @endif
                    </td>
                    <td>
                        <button type="button" @click="open = !open" class="link link-hover text-sm inline-flex items-center gap-1">
                            {{ $evidence->files->count() }} tệp đính kèm
                            <svg class="w-3.5 h-3.5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7"/></svg>
                        </button>
                    </td>
                    <td class="text-right">
                        <div class="flex items-center justify-end gap-1">
                            @if($evidence->files->contains(fn ($f) => $f->isValid()))
                            <a href="{{ route('backend.evidences.download-all', $evidence) }}" class="btn btn-ghost btn-xs" title="Tải xuống toàn bộ tệp hợp lệ">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                            </a>
                            @endif
                            @can('delete', $evidence)
                            <form method="POST" action="{{ route('backend.evidences.destroy', $evidence) }}"
                                  onsubmit="return confirm('Xóa minh chứng &quot;{{ $evidence->title }}&quot;?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-ghost btn-xs text-error" title="Xóa minh chứng">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </form>
                            @endcan
                        </div>
                    </td>
                </tr>
                <tr x-show="open" x-cloak>
                    <td colspan="7" class="bg-base-200/40 p-0">
                        <table class="table table-xs">
                            <thead>
                                <tr class="text-xs">
                                    <th>Tên tệp</th>
                                    <th>Dung lượng</th>
                                    <th>Trạng thái</th>
                                    <th>Dấu vân tay (Checksum SHA-256)</th>
                                    <th class="text-right">Tải xuống</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($evidence->files as $file)
                                <tr>
                                    <td title="{{ $file->original_file_name }}">
                                        @if($file->isValid())
                                        <button type="button" class="link link-hover text-left evidence-preview-trigger"
                                                data-name="{{ $file->original_file_name }}"
                                                data-url="{{ route('backend.evidences.files.preview', [$evidence, $file]) }}"
                                                data-mime="{{ $file->mime_type }}">
                                            {{ \Illuminate\Support\Str::limit($file->original_file_name, 32) }}
                                        </button>
                                        @else
                                        {{ \Illuminate\Support\Str::limit($file->original_file_name, 32) }}
                                        @endif
                                    </td>
                                    <td class="text-base-content/60">{{ number_format($file->file_size_bytes / 1024, 1) }} KB</td>
                                    <td>
                                        @if(!$file->isChecked())
                                        <span class="badge badge-xs badge-warning gap-1">
                                            <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                            Đang kiểm tra
                                        </span>
                                        @elseif($file->isValid())
                                        <span class="badge badge-xs badge-success">Hợp lệ</span>
                                        @else
                                        <span class="badge badge-xs badge-error">Bị từ chối</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($file->checksum)
                                        <span x-data="{ copied: false }" class="inline-flex items-center gap-1 font-mono text-xs" title="{{ $file->checksum }}">
                                            {{ substr($file->checksum, 0, 8) }}...{{ substr($file->checksum, -4) }}
                                            <button type="button"
                                                    @click="navigator.clipboard.writeText('{{ $file->checksum }}'); copied = true; setTimeout(() => copied = false, 1500)"
                                                    class="btn btn-ghost btn-xs px-1" title="Sao chép mã băm đầy đủ">
                                                <svg x-show="!copied" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                                <span x-show="copied" x-cloak class="text-success text-xs">✓</span>
                                            </button>
                                        </span>
                                        @else
                                        <span class="text-base-content/30 text-xs">—</span>
                                        @endif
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
                    </td>
                </tr>
            </tbody>
            @empty
            <tbody>
                <tr><td colspan="7" class="text-center text-base-content/50 py-8">Chưa có minh chứng nào.</td></tr>
            </tbody>
            @endforelse
        </table>
    </div>
</div>

@if($evidences->hasPages())
<div class="mt-4">{{ $evidences->links() }}</div>
@endif

<dialog id="evidence_preview_modal" class="modal">
    <div class="modal-box max-w-3xl h-[80vh] flex flex-col">
        <h3 id="evidence_preview_modal_title" class="font-semibold text-base mb-2 truncate"></h3>
        <div id="evidence_preview_modal_body" class="flex-1 min-h-0 bg-base-200 rounded-lg overflow-hidden"></div>
        <div class="modal-action">
            <form method="dialog"><button class="btn btn-sm">Đóng</button></form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<script>
(function () {
    document.querySelectorAll('.evidence-preview-trigger').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const url = btn.dataset.url;
            const mime = btn.dataset.mime || '';
            const body = document.getElementById('evidence_preview_modal_body');

            document.getElementById('evidence_preview_modal_title').textContent = btn.dataset.name;

            if (mime.startsWith('image/')) {
                body.innerHTML = '<img src="' + url + '" class="w-full h-full object-contain" alt="' + btn.dataset.name + '">';
            } else if (mime === 'application/pdf') {
                body.innerHTML = '<iframe src="' + url + '" class="w-full h-full border-0"></iframe>';
            } else {
                body.innerHTML = '<div class="flex items-center justify-center h-full text-sm text-base-content/50">Không thể xem trước loại tệp này — vui lòng tải xuống.</div>';
            }

            evidence_preview_modal.showModal();
        });
    });
})();
</script>

@endsection

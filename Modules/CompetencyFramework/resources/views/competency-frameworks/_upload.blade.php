{{-- Tải file lên để xem trước. $framework: khung đang cập nhật, trống là tạo khung mới. --}}
<form method="POST" action="{{ route('backend.competency-frameworks.import.store', array_filter(['framework' => $framework?->id])) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3" onsubmit="this.querySelector('button').disabled = true">
    @csrf
    @if (! $framework)<div class="w-full min-w-0">@include('competencyframework::competency-frameworks._owner', ['id' => 'owner-file', 'value' => old('owner'), 'required' => false, 'hint' => 'File là phiên bản mới của khung đã có thì để trống, hệ thống giữ tổ chức cũ.'])</div>@endif
    <label class="flex flex-col grow"><span class="text-xs font-medium mb-1">File CSV hoặc JSON, tối đa 2 MB</span>
        <input type="file" name="file" accept=".json,.csv" required class="file-input file-input-bordered file-input-sm w-full"></label>
    <button class="btn btn-primary btn-sm">Xem trước</button>
</form>
<p class="text-sm text-base-content/70">Bước xem trước cho biết sẽ thêm, sửa, gỡ những gì. Bạn xác nhận thì mới ghi.</p>

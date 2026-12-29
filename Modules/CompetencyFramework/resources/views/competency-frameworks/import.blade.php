@extends('layouts.backend')
@section('title', 'Nhập khung năng lực')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold">Nhập khung từ file</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Tải file lên để xem trước. Chưa có gì được ghi cho đến khi bạn xác nhận.</p>
    </div>
    <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if ($errors->any())
<div role="alert" class="alert alert-error py-3 px-4 mb-5 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5"><div class="card-body p-4 gap-4">
    <form method="POST" action="{{ route('backend.competency-frameworks.import.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3" onsubmit="this.querySelector('button').disabled = true">
        @csrf
        <label class="flex flex-col grow"><span class="text-xs font-medium mb-1">File JSON hoặc CSV, tối đa 2 MB</span>
            <input type="file" name="file" accept=".json,.csv" required class="file-input file-input-bordered file-input-sm w-full"></label>
        <button class="btn btn-primary btn-sm">Xem trước</button>
    </form>
    <p class="text-sm">Tải file mẫu:
        <a class="link" href="{{ route('backend.competency-frameworks.import.template', 'csv') }}">CSV</a>,
        <a class="link" href="{{ route('backend.competency-frameworks.import.template', 'json') }}">JSON</a>.
        Muốn sửa một khung đang có, hãy xuất khung đó ra file, sửa rồi nhập lại.</p>
</div></div>

<div class="card bg-base-100 shadow-sm border border-base-200"><div class="card-body p-4 text-sm">
    <h2 class="font-semibold">Quy tắc nhập</h2>
    <ul class="list-disc list-inside space-y-1">
        <li>Chỉ ghi vào bản nháp. Phiên bản chờ duyệt, đang hiệu lực hoặc đã hết hiệu lực không ghi đè được: đổi số phiên bản để tạo bản nháp mới.</li>
        <li>Ô trống giữ nguyên nội dung đang có. Bộ chuẩn không có trong file cũng giữ nguyên.</li>
        <li>Danh sách kỹ năng hoặc tiêu chí có trong file thay toàn bộ danh sách cũ. Phần bị gỡ được liệt kê ở bước xem trước.</li>
        <li>Mã bất biến (<code>BC-…</code>, <code>KN-…</code>) do hệ thống cấp; để trống khi thêm mới và không đổi được sau đó. Mã tham chiếu như <code>PT-1.01</code> chỉ để hiển thị.</li>
        <li>Bỏ một kỹ năng đã ban hành: giữ dòng đó và điền <code>replaced_by_code</code> bằng mã kỹ năng thay thế.</li>
        <li>Có một lỗi thì không ghi gì.</li>
    </ul>
    <h2 class="font-semibold mt-3">Các loại dòng trong CSV (cột <code>row_type</code>)</h2>
    <div class="overflow-x-auto"><table class="table table-xs">
        <tbody>
            <tr><th>khung</th><td>Một dòng: <code>framework_code</code>, <code>version</code>, <code>name</code>, <code>legal_basis</code>, <code>effective_from</code> (năm-tháng-ngày); mô tả ở cột <code>content</code>.</td></tr>
            <tr><th>bo_chuan</th><td><code>group_code</code>, <code>group_name</code>, <code>standard_ref</code>, <code>name</code>; định nghĩa ở cột <code>content</code>.</td></tr>
            <tr><th>cap_do</th><td>Không bắt buộc. <code>standard_ref</code>, <code>level</code> (L1–L5), <code>content</code>, <code>autonomy</code>. Bỏ qua thì dùng mô tả cấp độ chung.</td></tr>
            <tr><th>ky_nang</th><td><code>standard_ref</code>, <code>skill_ref</code>, <code>name</code>, <code>content</code>.</td></tr>
            <tr><th>tieu_chi</th><td><code>standard_ref</code>, <code>level</code>, <code>content</code>, <code>is_critical</code> (1 hoặc 0). Thêm <code>skill_ref</code> nếu là tiêu chí của một kỹ năng.</td></tr>
        </tbody>
    </table></div>
</div></div>
@endsection

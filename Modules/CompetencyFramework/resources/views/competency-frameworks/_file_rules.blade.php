<details class="text-sm">
    <summary class="cursor-pointer text-base-content/70">Quy tắc và cấu trúc file</summary>
    <div class="mt-2">
    <ul class="list-disc list-inside space-y-1">
        <li>Chỉ ghi vào bản nháp, không ghi đè phiên bản đã gửi duyệt hoặc đã ban hành.</li>
        <li>Ô trống giữ nguyên nội dung đang có. Bộ chuẩn không có trong file cũng giữ nguyên.</li>
        <li>Danh sách kỹ năng hoặc tiêu chí có trong file thay toàn bộ danh sách cũ. Phần bị gỡ được liệt kê ở bước xem trước.</li>
        <li>Mã bất biến (<code>BC-…</code>, <code>KN-…</code>) do hệ thống cấp; để trống khi thêm mới và không đổi được sau đó. Mã tham chiếu như <code>PT-1.01</code> chỉ để hiển thị.</li>
        <li>Bỏ một kỹ năng đã ban hành: giữ dòng đó và điền <code>replaced_by_code</code> bằng mã kỹ năng thay thế.</li>
        <li>Có một lỗi thì không ghi gì.</li>
    </ul>
    <h3 class="font-semibold mt-3 mb-1">Các loại dòng trong CSV (cột <code>row_type</code>)</h3>
    <div class="overflow-x-auto"><table class="table table-xs">
        <tbody>
            <tr><th>khung</th><td>Một dòng: <code>framework_code</code>, <code>version</code>, <code>name</code>, <code>legal_basis</code>, <code>effective_from</code> (năm-tháng-ngày); mô tả ở cột <code>content</code>.</td></tr>
            <tr><th>bo_chuan</th><td><code>group_code</code>, <code>group_name</code>, <code>standard_ref</code>, <code>name</code>; định nghĩa ở cột <code>content</code>.</td></tr>
            <tr><th>cap_do</th><td>Không bắt buộc. <code>standard_ref</code>, <code>level</code> (L1–L5), <code>content</code>, <code>autonomy</code>. Bỏ qua thì dùng mô tả cấp độ chung.</td></tr>
            <tr><th>ky_nang</th><td><code>standard_ref</code>, <code>skill_ref</code>, <code>name</code>, <code>content</code>.</td></tr>
            <tr><th>tieu_chi</th><td><code>standard_ref</code>, <code>level</code>, <code>content</code>, <code>is_critical</code> (1 hoặc 0). Thêm <code>skill_ref</code> nếu là tiêu chí của một kỹ năng.</td></tr>
        </tbody>
    </table></div>
    </div>
</details>

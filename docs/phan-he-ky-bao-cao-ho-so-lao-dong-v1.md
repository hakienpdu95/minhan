# Phân hệ Kỳ báo cáo – Định danh – Hồ sơ lao động (v1)

Trạng thái (29/12/2026): đã có schema và cơ chế bảo vệ; **chưa được nhập dữ liệu thật**.

## Quyết định đã chốt

| Bảng | Vai trò |
|---|---|
| `reporting_periods` | `nhap → cho_duyet → da_chot`; `cho_duyet` trả về `nhap` được, `da_chot` là cuối. Người duyệt phải khác người gửi. Chỉ kỳ nháp được sửa. |
| `person_identifiers` | Số định danh 12 số: `value_encrypted` (APP_KEY) + `value_hash` (HMAC, `IDENTIFIER_HASH_KEY`). Trùng số là lỗi. |
| `persons.user_id` | Nullable: người được điều tra có thể không có tài khoản. |
| `labor_profiles` | Thuộc tính theo kỳ, `unique(person_id, period_id)`. Dân tộc và khuyết tật nằm trong `$hidden`. |

## Rào chắn dữ liệu thật

`App\Support\RealDataGate` chỉ nhận số định danh bắt đầu bằng `9999` (không thể là số thật). `is_synthetic`
do model tự tính, không nhận từ người nhập. CSDL có thêm `CHECK (is_synthetic = 1)` trên hai bảng.

Đã có consent và phân quyền xem (bên dưới). Trước khi mở còn cần: mẫu điều khoản được duyệt, quyết định ai được
xem dữ liệu nhạy cảm, cách xử lý dữ liệu đã lưu khi người dân rút đồng ý, và **xác nhận của Sở hoặc
pháp chế cho quy tắc "số đã chốt vẫn tính cả người rút đồng ý sau đó"**. Cách mở: xem `RealDataGate`.

## Đồng ý và quyền xem

- `consents` + `consent_scopes`: căn cứ theo mục đích, từng nhóm dữ liệu (số định danh, lao động, dân tộc, khuyết
  tật). Thiếu căn cứ còn hiệu lực thì model từ chối ghi.
- Rút đồng ý có hiệu lực ngay với việc ghi và xem (hồ sơ ẩn khỏi danh sách); dữ liệu đã lưu chưa bị xóa vật lý,
  chờ quy định về ẩn danh/xóa.
- Dân tộc, khuyết tật chỉ đọc qua `SensitiveLaborDataReader`: cần quyền `labor.sensitive_view` (chưa gán cho vai
  trò nào), lý do, căn cứ còn hiệu lực. Không ghi được nhật ký thì không trả dữ liệu.
- Màn hình: `/dashboard/reporting-periods` (gửi: `business_admin`, duyệt: `regulator`), `/dashboard/my-consents`,
  `/dashboard/paper-consents` (`consent.record`), `/dashboard/labor-profiles` (`labor.view`) — hai quyền sau gán cho
  `business_admin`; chỉ thấy người đã đồng ý cho tổ chức mình.
- Nhập/sửa hồ sơ: `/dashboard/labor-profiles/create` hoặc `php artisan import:labor-profiles` (CSV), quyền
  `labor.manage`. Người lao động phải có đồng ý trước. Ô trống trong CSV = giữ nguyên giá trị cũ. Chưa nhận dân tộc
  vì chưa có danh mục.
- Các quyền lao động/kỳ báo cáo không tự động vào vai trò owner/admin/manager (`EXPLICIT_GRANT_ONLY`).
- Hồ sơ có nghề (đang làm, hoặc đang tìm nếu thất nghiệp) và xã nơi ở.
- `/dashboard/supply-demand`: cung – cầu theo nhóm nghề và theo xã. `labor.statistics` (`regulator`) xem toàn tỉnh,
  `labor.view` xem trong tổ chức mình. Nhóm dưới 5 người bị ẩn (`SmallCellGuard`, ngưỡng ở `config/reporting.php`);
  đừng thêm bộ lọc chéo nghề × xã vì sẽ trừ ngược ra được nhóm bị ẩn. Kỳ chưa chốt tính lúc xem.
- Chốt kỳ lưu luôn số tổng hợp (toàn tỉnh và từng tổ chức) vào `reporting_period_snapshots` + `_values`, trong cùng
  giao dịch. Chỉ lưu số đã ẩn nhóm nhỏ, không có dữ liệu cá nhân; không sửa, không xóa. Kỳ đã chốt luôn đọc bản này,
  nên vẫn tính cả người rút đồng ý sau khi chốt (quy tắc chờ Sở/pháp chế xác nhận trước khi mở rào `9999`).
- `/dashboard/recruitment-demands`: nhập nhu cầu tuyển dụng của tổ chức mình (`demand.manage`: `business_admin`,
  `org_manager`) và xác nhận (`demand.confirm`: `business_admin`). Người xác nhận phải khác người nhập
  hoặc sửa số lượng gần nhất (`entered_by`); dòng nạp bằng lệnh không có người nhập nên ai có quyền cũng xác nhận được.
- Phiếu giấy: chỉ cho người không có tài khoản; phiếu ký trước lần thay đổi gần nhất bị từ chối. Phiên bản điều
  khoản lấy từ `config/identity.php`, đang là `mau-tam-chua-duyet`, chờ Sở Nội vụ/pháp chế duyệt mẫu.

## Giới hạn đã biết

- Khóa kỳ nằm ở model. Câu `DB::table(...)->update()` hoặc SQL thẳng không bị chặn; code ghi hàng loạt phải tự
  gọi `ReportingPeriod::assertEditable()`.
- `campaign_participants.consented_at` chưa di dời sang `consents`.
- `ethnicity_code` chưa có danh mục dân tộc.
- `labor_profile_groups` chưa tạo: chưa có danh sách nhóm đối tượng chính thức.

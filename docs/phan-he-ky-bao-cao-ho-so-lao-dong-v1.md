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
xem dữ liệu nhạy cảm, và cách xử lý dữ liệu đã lưu khi người dân rút đồng ý. Cách mở: xem `RealDataGate`.

## Đồng ý và quyền xem

- `consents` + `consent_scopes`: căn cứ theo mục đích, từng nhóm dữ liệu (số định danh, lao động, dân tộc, khuyết
  tật). Thiếu căn cứ còn hiệu lực thì model từ chối ghi.
- Rút đồng ý có hiệu lực ngay với việc ghi và xem; dữ liệu đã lưu chưa bị xóa.
- Dân tộc, khuyết tật chỉ đọc qua `SensitiveLaborDataReader`: cần quyền `labor.sensitive_view` (chưa gán cho vai
  trò nào), lý do, căn cứ còn hiệu lực. Không ghi được nhật ký thì không trả dữ liệu.
- Màn hình: `/dashboard/reporting-periods` (gửi: `business_admin`, duyệt: `regulator`), `/dashboard/my-consents`.

## Giới hạn đã biết

- Khóa kỳ nằm ở model. Câu `DB::table(...)->update()` hoặc SQL thẳng không bị chặn; code ghi hàng loạt phải tự
  gọi `ReportingPeriod::assertEditable()`.
- Chưa có màn hình ghi nhận đồng ý cho người không có tài khoản, và chưa có màn hình xem hồ sơ lao động.
- `campaign_participants.consented_at` chưa di dời sang `consents`.
- `ethnicity_code` chưa có danh mục dân tộc.
- `labor_profile_groups` chưa tạo: chưa có danh sách nhóm đối tượng chính thức.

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

Điều kiện mở: có consent (`consents`/`consent_scopes`), có phân quyền xem trường nhạy cảm và nhật ký truy cập
kèm mục đích. Cách mở: xem chú thích trong `RealDataGate`.

## Giới hạn đã biết

- Khóa kỳ nằm ở model. Câu `DB::table(...)->update()` hoặc SQL thẳng không bị chặn; code ghi hàng loạt phải tự
  gọi `ReportingPeriod::assertEditable()`.
- Chưa có màn hình, route hay quyền riêng cho việc duyệt kỳ.
- `source_id` chưa có khóa ngoại (chờ `data_sources`); `ethnicity_code` chưa có danh mục dân tộc.
- `labor_profile_groups` chưa tạo: chưa có danh sách nhóm đối tượng chính thức.

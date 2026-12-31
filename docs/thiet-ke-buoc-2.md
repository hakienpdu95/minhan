# Thiết kế CSDL bước 2

Trạng thái 31/12/2026: chờ duyệt, chưa viết migration. Luật gộp người: `docs/noi-ban-sao-so-ho-so-lao-dong.md`.

## Migration

| # | Bảng | Thay đổi |
|---|---|---|
| 1 | `persons` | + `gender` varchar(20) NULL: `male`, `female`, `undisclosed`; NULL là chưa hỏi |
| | `labor_profiles` | + `gender` NULL, + `area_type` NULL (`urban`, `rural`): bản chụp. + `trade_experience_years` tinyint NULL, + `is_skilled_uncertified` bool NULL |
| | `area_classifications` | Không đổi cột. Thêm loại `urban_rural`; nạp ban đầu: phường là `urban`, xã là `rural`, đặc khu để trống |
| 2 | **`ownership_types`** (mới) | `code` duy nhất, `name`, `parent_group` NULL, `is_active`, `order_column` (thứ tự sắp xếp) |
| | `organizations` | + `ownership_type_id` NULL, khóa ngoại RESTRICT |
| | `recruitment_demands` | + `ownership_type_code` NULL, + `ownership_group` NULL: bản chụp dạng chữ, không phải khóa ngoại |
| 3 | `persons` | + `merged_into_person_id` NULL, khóa ngoại RESTRICT, `CHECK` khác `id`; 2 trigger. Khóa ngoại `user_id` đổi `CASCADE` thành `SET NULL` |
| | **`person_merges`** (mới) | `source_person_id`, `target_person_id`, `merged_by`, `merged_at`, `reason`, `verification_ref`, `moved_refs` JSON, `duplicate_periods` JSON NULL, `unmerged_by`, `unmerged_at`, `unmerge_reason` |
| | `evidences` | + `submitted_by` NULL, khóa ngoại `users`; dòng cũ lấy tài khoản của chủ minh chứng |
| 4 (C1, C4) | `labor_profiles` | + `status` (`cho_xac_nhan`, `da_xac_nhan`), `entered_by`, `confirmed_by`, `confirmed_at`, `carried_from_id` NULL; `CHECK` người xác nhận khác người nhập |
| 5 (C2) | `reporting_periods` | + `due_on` date NULL |
| | **`period_submissions`** (mới) | `period_id`, `organization_id`, `ward_code` NULL, `stream`, `scope_key`, `status`, `submitted_by`, `submitted_at`, `reopened_by`, `reopened_at`, `reopen_reason`; duy nhất theo kỳ + luồng + `scope_key`; trigger khóa kỳ đã chốt |
| 6 (C6) | **`period_corrections`** (mới) | `period_id`, `number`, `status`, `reason`, `reference`, `created_by`, `submitted_at`, `approved_by`, `approved_at`; `CHECK` người duyệt khác người lập |
| | **`period_correction_items`** (mới) | `correction_id`, `scope_key`, `dimension`, `item_key`, `metric`, `old_value`, `new_value`; trigger khóa khi đã duyệt |
| C3 | `notifications` | Đã có, không đổi |

`consents`, `consent_scopes`, `twin_*`, `appraisal_*` không đổi cột.

## Luật

- **Bản chụp** (giới tính, địa bàn, loại hình sở hữu) ghi khi lưu và ghi lại lần cuối lúc **gửi duyệt**, để người duyệt thấy đúng số sẽ chốt. Địa bàn lấy phân loại hiệu lực tại ngày cuối kỳ. Chốt xong thì trigger sẵn có khóa.
- **C1**: chỉ hồ sơ đã xác nhận mới vào số tổng hợp; số chờ xác nhận hiện riêng. Sửa hồ sơ đã xác nhận thì về chờ xác nhận. Có xác nhận hàng loạt theo xã.
- **C4**: chép từ kỳ gần nhất, chỉ người còn đồng ý và chưa có hồ sơ trong kỳ; luôn ở trạng thái chờ xác nhận. Thâm niên để trống, phải hỏi lại.
- **C2**: nộp rồi thì đơn vị không sửa được phần của mình cho tới khi bấm mở lại kèm lý do. Quá hạn chỉ đánh dấu trễ, không khóa.
- **C6**: đính chính **số tổng hợp đã công bố**, không sửa hồ sơ gốc hay bản đóng băng. `old_value` hệ thống tự lấy. Số mới vẫn qua luật ẩn nhóm nhỏ. Báo cáo hiện số đính chính kèm dấu và xem được số gốc.
- **C3**: thông báo khi mở kỳ, sắp tới hạn, bị trả lại, chờ duyệt, đã chốt, có đơn đặt hàng, có đính chính. Không kèm dữ liệu cá nhân.
- `down` của migration 3 dừng lại nếu còn cặp đang gộp.

## Đã thử

Trên CSDL tạm rỗng, MariaDB 10.6.23: chặn tự trỏ, chặn vòng A→B→A, chặn trỏ vào dòng đã gộp, chặn dòng phụ giữ tài khoản, phẳng hóa A→B→C trong giao dịch, chuyển `user_id`, xóa tài khoản không xóa người. Đều đúng.

# Thiết kế CSDL bước 2

Trạng thái 31/12/2026: đã duyệt có điều kiện và đã làm trên nhánh `feature/buoc-2-van-hanh-ky`. Luật gộp người: `docs/noi-ban-sao-so-ho-so-lao-dong.md`.

## Migration

Nằm ở `Modules/Organization/database/migrations/`, tên bắt đầu bằng `2027_01_01_0101` đến `0106`, đúng thứ tự dưới đây.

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
| | **`period_submissions`** (mới) | `period_id`, `organization_id`, `ward_code` NULL, `stream`, `scope_key`, `status` (`submitted`, `returned`, `accepted`), `submitted_by`, `submitted_at`, `is_late`, `unconfirmed_count` (số dòng chờ xác nhận lúc bấm nộp), `returned_by`, `returned_at`, `return_reason`, `is_self_reopened`, `accepted_by`, `accepted_at`; duy nhất theo kỳ + luồng + `scope_key`; trigger khóa kỳ đã chốt |
| 6 (C6) | **`period_corrections`** (mới) | `period_id`, `number`, `status`, `reason`, `reference`, `merge_ids` JSON (lần gộp mà bản này xử lý), `created_by`, `submitted_at`, `returned_reason`, `approved_by`, `approved_at`; `CHECK` người duyệt khác người lập |
| | **`period_correction_items`** (mới) | `correction_id`, `scope_key`, `dimension`, `item_key`, `metric`, `original_value`, `corrected_value` decimal(18,4), `evidence_ref`; trigger khóa khi đã duyệt |
| C3 | `notifications` | Đã có, không đổi |

`consents`, `consent_scopes`, `twin_*`, `appraisal_*` không đổi cột.

## Luật

- **Bản chụp** (giới tính, địa bàn, loại hình sở hữu) ghi khi lưu và ghi lại lần cuối lúc **gửi duyệt**, để người duyệt thấy đúng số sẽ chốt. Địa bàn lấy phân loại hiệu lực tại ngày cuối kỳ. Chốt xong thì trigger sẵn có khóa.
- **C1**: chỉ hồ sơ đã xác nhận mới vào số tổng hợp; số chờ xác nhận hiện riêng. Sửa hồ sơ đã xác nhận thì về chờ xác nhận. Người xác nhận khác người nhập hoặc sửa gần nhất. Xác nhận hàng loạt theo đơn vị chỉ lấy dòng đủ trường bắt buộc và không có điểm bất thường (`LaborProfileCheck`); nhật ký ghi `confirmation_mode` là `individual` hoặc `bulk`. Mọi màn hình vận hành hiện "Đã xác nhận: X / Tổng đã nhập: Y (Z chờ xác nhận)".
- **C4**: chép từ kỳ gần nhất, chỉ người còn đồng ý và chưa có hồ sơ trong kỳ; luôn ở trạng thái chờ xác nhận. Thâm niên tính tại **ngày cuối kỳ** nên để trống, phải hỏi lại; `is_skilled_uncertified` chép sang và gắn nhãn "Cần rà lại". Bấm hai lần không trùng. `carried_from_id` là `ON DELETE SET NULL`.
- **C2**: nộp rồi thì đơn vị không sửa được phần của mình cho tới khi tự mở lại kèm lý do (nơi nhận chưa nhận), hoặc nơi nhận trả lại kèm lý do. Quá hạn chỉ đánh dấu trễ, không khóa.
- **C6**: đính chính **số tổng hợp đã công bố**, không sửa hồ sơ gốc hay bản đóng băng. `original_value` hệ thống tự lấy. Báo cáo của kỳ đã chốt chỉ đọc bản đóng băng cộng đính chính đã duyệt (`PublishedFigures`), không tính lại từ hồ sơ. Gộp người làm trùng hồ sơ ở kỳ đã chốt thì hiện việc "Chờ lập đính chính". Sai thông tin của một người thì sửa cả ở kỳ đang mở kế tiếp, nếu không lần chép sau lặp lại chỗ sai. Số mới vẫn qua luật ẩn nhóm nhỏ. Báo cáo hiện số đính chính kèm dấu và xem được số gốc.
- **C3**: thông báo khi mở kỳ, sắp tới hạn, bị trả lại, chờ duyệt, đã chốt, có đơn đặt hàng, có đính chính. Nội dung chỉ có mã, đơn vị và số lượng tổng hợp, không có họ tên, email, số định danh; lý do trả lại chỉ xem trên trang.
- **Số định danh ở form Thêm tài khoản** (quyền `person.link`, mặc định chỉ quản trị hệ thống): không bắt buộc, tách khỏi request trước khi kiểm tra dữ liệu, chỉ băm trong bộ nhớ để so. Giới hạn 20 lần mỗi giờ, chỉ tìm người thuộc tổ chức hoặc còn đồng ý với tổ chức, ghi nhật ký cả khi không khớp.
- **Loại hình sở hữu không có trong `labor_profiles`**, là chủ đích: đó là thuộc tính của doanh nghiệp. Hồ sơ lao động không ghi người đó làm ở doanh nghiệp nào nên không có gì để chụp; số theo loại hình sở hữu lấy từ nhu cầu tuyển dụng.
- `down` của migration 3 dừng lại nếu còn cặp đang gộp.

## Quyền

| Quyền | Mặc định | Việc |
|---|---|---|
| `labor.confirm` | Quản trị nghiệp vụ, cán bộ xã (trong địa bàn) | Xác nhận hồ sơ lao động |
| `person.link` | Quản trị hệ thống | Tra số định danh khi thêm tài khoản |

Nộp dùng quyền nhập của từng luồng; nhận và trả lại dùng quyền xác nhận của luồng đó (hồ sơ lao động: `reporting_period.submit`). Đính chính: lập `reporting_period.submit`, duyệt `reporting_period.approve`.

## Đã thử

Migration `up → down → up` trên bản sao tạm của CSDL, MariaDB 10.6.23: cấu trúc và dữ liệu sau `down` giống ban đầu, sau `up` lần hai giống lần một. Test: `PersonMergeTest`, `AccountLinkTest`, `MergedPersonAccessTest`, `LaborProfileConfirmationTest`, `SubmissionAndCorrectionTest`.


Trên CSDL tạm rỗng, MariaDB 10.6.23: chặn tự trỏ, chặn vòng A→B→A, chặn trỏ vào dòng đã gộp, chặn dòng phụ giữ tài khoản, phẳng hóa A→B→C trong giao dịch, chuyển `user_id`, xóa tài khoản không xóa người. Đều đúng.

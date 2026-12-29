# Khung năng lực của Đề án và luồng tính điểm

Bước 1 và 2 của Phân hệ 5 (Giai đoạn 2). Toàn bộ còn ẩn khỏi menu, bật bằng `SHOW_PHASE_TWO_MENU=true`. Đường dẫn và quyền không đổi.

## Danh mục 56 bộ chuẩn

- Nguồn: Phụ biểu 6 của Đề án, chép vào `datafiles/competency_standards.json`. Nạp: `php artisan import:competency-standards` (đã nằm trong `db:seed`).
- Kết quả: khung `PT-KNL` v0.1 ở trạng thái **nháp**, 8 nhóm × 7 bộ chuẩn, mỗi bộ có 5 cấp độ chung (`ProficiencyScale`, L1–L5).
- Chạy lại không ghi đè trọng số, mức yêu cầu đã nhập. Khung không còn là nháp thì lệnh không sửa gì.
- Bộ chuẩn nháp không hiện ở các chỗ chọn năng lực đang hiệu lực, và khung nháp không dùng để giao đánh giá được.
- Thang cũ M1–M5 đổi thành L1–L5. M0 không phải một cấp độ, nay hiện là "Chưa đủ dữ liệu".

Hai chỗ khác bản gốc: Đề án không cho mã nên `PT-x.yy` là **mã tạm**; tên Nhóm 3 trong bản gốc bị lặp chữ ("Năng lực số, STEM và AI Chuyển đổi số, AI"), ở đây ghi "Năng lực số, STEM và AI".

## Luồng tính điểm

`minh chứng → phiếu đánh giá → Bản sao số → khoảng cách`

| Bước | Quy tắc |
|---|---|
| Giao đánh giá | Khung phải đang hiệu lực, có quy tắc đang hiệu lực và đủ năng lực bắt buộc của hồ sơ vị trí |
| Chấm | Tiêu chí phải thuộc khung của phiếu. Chỉ viện dẫn minh chứng của chính người được đánh giá, đúng năng lực, đã xác minh |
| Tổng hợp | `CompetencyScorer`: dùng quy tắc của khung (`competency_frameworks.scoring_rule_version_id`), làm tròn 2 số lẻ rồi xếp cấp độ theo mức thấp hơn |
| Hủy phiếu đã chốt | Tính lại Bản sao số đang dựa vào phiếu đó; snapshot cũ giữ nguyên trong lịch sử |
| Thu hồi minh chứng | Bản sao số bị đánh dấu "cần xác minh lại". Chấm thêm phiếu không xóa dấu này; hủy phiếu dùng minh chứng đó thì hết |

**Trung bình có trọng số:** trọng số theo nguồn chấm `w_self`, `w_manager`, `w_expert`, nhập trên phiên bản quy tắc nháp. Nhiều người cùng nguồn thì lấy
trung bình trước. Nguồn chưa chấm thì không tính. Trọng số 0 là chỉ ghi nhận. Thiếu trọng số thì báo lỗi, không tự đoán. Quy tắc không còn là nháp thì không sửa
trọng số được.

Phiếu theo khung khác nhau không trộn chung điểm.

## Chờ Sở quyết định (chưa viết vào code)

- Mã chính thức và nội dung 56 bộ chuẩn; tiêu chí từng cấp độ.
- Trọng số từng nguồn chấm, và quy tắc gắn với khung `PT-KNL`.

Chưa có nút phê duyệt để chuyển khung và quy tắc từ nháp sang hiệu lực; làm khi Sở chốt ai là người duyệt.

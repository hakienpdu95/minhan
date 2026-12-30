# Khung năng lực của Đề án và luồng tính điểm

Bước 1 đến 4 của Phân hệ 5 (Giai đoạn 2). Quy tắc chấm điểm và các màn hình điểm số còn ẩn khỏi menu, bật bằng `SHOW_PHASE_TWO_MENU=true`. Đường dẫn và quyền không đổi.

## Danh mục 56 bộ chuẩn

- Nguồn: Phụ biểu 6 của Đề án, chép vào `datafiles/competency_standards.json`. Nạp: `php artisan import:competency-standards` (đã nằm trong `db:seed`).
- Kết quả: khung `PT-KNL` v0.1 ở trạng thái **nháp**, 8 nhóm × 7 bộ chuẩn, mỗi bộ có 5 cấp độ chung (`ProficiencyScale`, L1–L5).
- Khung không còn là nháp thì lệnh không sửa gì.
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

## Vị trí thí điểm (dữ liệu mẫu)

`php artisan sample:pilot-positions` nạp 8 vị trí từ `datafiles/pilot_positions.json`; thêm `--remove` để gỡ. Lệnh nằm trong `DemoDataSeeder` và không chạy trên production.

| Mã | Vị trí | Nghề |
|---|---|---|
| MAU-01 | Kỹ sư thiết kế vi mạch bán dẫn | 2152 |
| MAU-02 | Kỹ thuật viên quy trình sản xuất bán dẫn | 3114 |
| MAU-03 | Kỹ sư phát triển ứng dụng trí tuệ nhân tạo | 2512 |
| MAU-04 | Kỹ sư tự động hóa dây chuyền sản xuất | 2151 |
| MAU-05 | Kỹ thuật viên bảo trì robot và thiết bị tự động | 3115 |
| MAU-06 | Thợ lắp ráp, sửa chữa thiết bị điện tử | 7421 |
| MAU-07 | Nhân viên điều phối kho thông minh | 4321 |
| MAU-08 | Nhân viên thủ tục hải quan và vận tải quốc tế | 3331 |

- Danh sách vị trí, bộ chuẩn, cấp độ, số lượng và mức lương đều là **giả định**, không lấy từ Đề án.
- Nhận biết: thuộc tổ chức demo, mã `MAU-`, tên có "(dữ liệu mẫu)", hồ sơ vị trí ở dạng nháp. Nhu cầu nằm trong kỳ `MOCK-2027`, nguồn `MOCK`, trạng thái dự kiến.
- Kèm 161 người lao động giả lập thuộc 8 nghề này: số định danh bắt đầu bằng `99998`, phiếu đồng ý `PHIEU-MAU-THI-DIEM`.
- Bộ chuẩn nháp không được gợi ý khi nhập nhu cầu; hồ sơ nháp không dùng để giao đánh giá.
- Chạy lại không ghi đè dòng đã có. Muốn đổi theo file mới: gỡ rồi nạp lại. Lệnh gỡ từ chối nếu dữ liệu mẫu đang được dùng hoặc đã xác nhận; dòng người dùng đã sửa mang nguồn khác nên không bị gỡ.

Ở màn hình Hồ sơ vị trí, yêu cầu năng lực chọn từ khung nháp hoặc đang hiệu lực. Vẫn nhập tay được tên chưa có trong khung, nhưng dòng đó không dùng để chấm điểm.

## So khớp cung – cầu

Nằm trong trang Cung – cầu lao động (`SupplyDemandReport`), đóng băng cùng kỳ khi chốt.

- **Theo nghề:** nghề cấp 4 đang có nhu cầu tuyển, so người đang tìm việc với số cần tuyển.
- **Theo xã, phường:** người lao động tính theo nơi ở, nhu cầu tính theo nơi làm việc.
- **Đáp ứng** = người đang tìm việc / số cần tuyển, tối đa 100%.
- **Năng lực được yêu cầu:** chỉ có phía cầu. Hồ sơ lao động không lưu năng lực, nên chưa so được năng lực giữa hai phía.
- **Ẩn nhóm ít người:** nhóm nghề bị ẩn thì mọi nghề bên trong cũng ẩn. Nhóm nghề đang hiện thì các nghề bên trong được ẩn sao cho không lấy tổng trừ ra được nhóm dưới ngưỡng,
  kể cả nghề không có nhu cầu nên không lên bảng. Không có bảng chéo nghề × xã.

## Chờ Sở quyết định (chưa viết vào code)

- Mã chính thức và nội dung 56 bộ chuẩn; tiêu chí từng cấp độ.
- Trọng số từng nguồn chấm. Trang khung không còn mục chọn quy tắc: khi gửi duyệt, khung tự gắn quy tắc mặc định `RULE-DEFAULT` (trung bình cộng, chưa phân biệt nguồn chấm).
- Danh sách vị trí thí điểm chính thức, bộ chuẩn và cấp độ yêu cầu của từng vị trí.

Khung đã có luồng duyệt hai người, xem `docs/phan-he-khung-nang-luc-mo-v1.md`; `PT-KNL` vẫn giữ ở nháp cho tới khi Sở ban hành. Quy tắc chấm điểm chưa có luồng duyệt.

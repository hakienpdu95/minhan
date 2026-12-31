# Các điểm chờ Sở quyết định

Tổng hợp ngày 31/12/2026 từ các file `docs/phan-he-*` và `docs/phan-nhom-chuc-nang.md`. Có quyết định thì ghi vào file của phân hệ và bỏ dòng ở đây.

Đây là bản kỹ thuật, dùng nội bộ, cùng số thứ tự với bản gửi Sở: `docs/xin-y-kien-so.md`.

**Câu trả lời của Sở là cấu hình cho đơn vị thí điểm, không phải luật chung.** Không viết cứng vào code cho mọi tỉnh hay doanh nghiệp. Hiện đổi được mà không sửa logic:
phiên bản mẫu đồng ý (`config/identity.php`), ngưỡng ẩn nhóm nhỏ và mã tỉnh (`config/reporting.php`), vai trò nào có quyền gì (`config/permissions.php`), các danh mục.
Các file này áp dụng cho cả bản cài đặt, chưa tách theo từng đơn vị. Điểm 3, 5, 6, 7, 9 đang là hành vi cố định trong code: khi có câu trả lời khác hiện trạng thì đưa thành
cấu hình, giá trị mặc định là hiện trạng.

## A. Phải có trước khi nhập dữ liệu thật của người lao động

| # | Cần quyết định | Hiện phần mềm đang làm |
|---|---|---|
| 1 | Duyệt mẫu phiếu đồng ý, nêu rõ cả trình độ, bằng cấp, kỹ năng số, BHXH, nhu cầu học nghề | Mẫu tạm, chưa duyệt |
| 2 | Người dân rút đồng ý thì dữ liệu đã lưu được xóa hay ẩn danh, trong bao lâu | Ẩn ngay. Lệnh xóa họ tên, số định danh đã có nhưng đang tắt, chờ duyệt số ngày (`IDENTITY_ERASE_AFTER_DAYS`) |
| 3 | Số của kỳ đã chốt có vẫn tính người rút đồng ý sau đó không | Vẫn tính, vì số đã chốt không đổi |
| 4 | Ai được xem dữ liệu nhạy cảm (dân tộc, khuyết tật) | Chưa vai trò nào có quyền |

## B. Quy trình thu thập và báo cáo

| # | Cần quyết định | Hiện phần mềm đang làm |
|---|---|---|
| 5 | Danh sách đơn vị phải nộp số liệu mỗi kỳ | Mọi xã, và mọi tổ chức có tài khoản đang hoạt động |
| 6 | Có chặn chốt kỳ khi thiếu cung, cầu hoặc đào tạo không | Chỉ cảnh báo |
| 7 | Mẫu số của tỷ lệ qua đào tạo | Người đã khai trình độ |
| 8 | Công thức các chỉ tiêu HPI | Chưa tính; trang điều hành ghi rõ không phải HPI |
| 9 | Sở có duyệt đơn đặt hàng đào tạo không | Sở chỉ xem |
| 10 | Hỗ trợ chi phí, hợp đồng và mẫu đơn đặt hàng chính thức | Chưa có |

## C. Danh mục Sở cung cấp

| # | Cần có | Đang ảnh hưởng |
|---|---|---|
| 11 | Danh sách khu công nghiệp | Chưa gán được Ban quản lý KCN |
| 12 | Danh mục dân tộc, danh sách nhóm đối tượng | Chưa thu thập hai loại này |

## D. Khung năng lực

| # | Cần quyết định | Hiện phần mềm đang làm |
|---|---|---|
| 13 | Ai duyệt khung năng lực | Quyền `cfm.approve` gán tạm, đổi vai trò không phải sửa code |
| 14 | Kỹ năng và tiêu chí của 56 Bộ chuẩn, mã tham chiếu chính thức | Khung PT-KNL giữ ở bản nháp |
| 15 | Có thu thập kỹ năng của người lao động không | Chưa thu thập; nếu có phải thêm vào phiếu đồng ý |
| 16 | Trọng số từng nguồn chấm (tự đánh giá, quản lý, chuyên gia) | Trung bình cộng, không phân biệt nguồn |
| 17 | Danh sách vị trí thí điểm, bộ chuẩn và cấp độ yêu cầu của từng vị trí | Chỉ có dữ liệu mẫu và bản nháp |

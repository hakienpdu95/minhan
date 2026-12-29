# Chuẩn hóa vị trí việc làm và khung năng lực từ Quyết định 1089/QĐ-UBND

Nguồn: `spec/PhulucI.signed-2.pdf` (6 vị trí lãnh đạo) và `spec/PhulucII.signed.pdf` (33 vị trí chuyên môn), xã Hàm Giang, tỉnh Vĩnh Long. Đây không phải dữ liệu của Đề án Phú Thọ.

## Quy trình

| Bước | Lệnh hoặc người làm | Kết quả trong `spec/normalized/` |
|---|---|---|
| 1. Trích | `python3 docs/chuan_hoa_vtvl_qd1089.py trich` (cần `pip install pdfplumber`) | `qd1089-goc.json`: nguyên văn, số trang, danh sách lỗi. Không sửa tay. |
| 2. Rà soát | Người phụ trách điền 5 cột cuối của CSV | `qd1089-ra-soat.csv` |
| 3. Áp dụng | `python3 docs/chuan_hoa_vtvl_qd1089.py ap-dung` | `qd1089-chuan-hoa.json`: đã áp quyết định, có người duyệt, ngày, giá trị cũ và mới |
| 4. Nạp vào phần mềm | `php artisan import:job-descriptions` | Vị trí, hồ sơ và khung ở dạng nháp; điểm chưa quyết định hiện trong từng hồ sơ |

Chạy lại bước 1 không làm mất quyết định đã điền. `ready` trong bản chuẩn hóa chỉ là `true` khi mọi lỗi đã có quyết định và không còn trùng mã.

## Cách điền bảng rà soát

- `quyet_dinh`: `GIU` (giữ nguyên văn) hoặc `SUA`. Bắt buộc có `nguoi_duyet` và `ngay_duyet`; `can_cu` ghi số văn bản nếu có.
- `SUA` mà để trống `noi_dung_moi` thì dùng cột `goi_y`. Chỉ đoạn ở `noi_dung_goc` được thay, phần còn lại của trường giữ nguyên.
- Cấp độ ghi `2 đến 3`, không ghi `2-3`: Excel tự đổi thành ngày tháng.
- Sửa chỗ chưa có trong bảng: thêm dòng mới, để trống `ma_loi`, ghi `id_vi_tri` (nhiều vị trí thì cách nhau bằng dấu cách), `truong`, `noi_dung_goc`.
- Có dòng sai thì lệnh báo số dòng và không ghi gì.

## Trong phần mềm

Nạp ngày 29/12/2026, tổ chức "Ủy ban nhân dân xã Hàm Giang, tỉnh Vĩnh Long". Từ đây rà soát trên web là chính, CSV chỉ dùng trước khi nạp: nạp lại bỏ qua hồ sơ đã có, nên quyết định ghi thêm vào CSV sau khi nạp không vào hệ thống.

| Nội dung | Chỗ xem và sửa |
|---|---|
| 39 vị trí | Vị trí việc làm |
| 39 hồ sơ, 245 nhiệm vụ, 497 yêu cầu năng lực | Hồ sơ vị trí, tìm theo tên hoặc mã `UBNDXHG` |
| Trình độ, phẩm chất, quyền hạn, quan hệ, điều kiện làm việc… | Mục "Bản mô tả công việc" trong hồ sơ (`role_profiles.job_description`) |
| 79 điểm rà soát (142 dòng vì có điểm lặp ở nhiều hồ sơ) | Mục "Điểm cần rà soát" đầu hồ sơ (`role_profile_issues`) |
| 17 năng lực | Khung năng lực `QD1089-HAMGIANG` v0.1 |

- "Sửa" thay đúng đoạn nguyên văn; "Giữ như hiện tại" chỉ ghi nhận. Cả hai lưu người, thời điểm, căn cứ và ghi nhật ký.
- Hồ sơ còn điểm chưa xử lý thì không chuyển sang có hiệu lực được; tạo phiên bản mới thì điểm đó đi theo.
- Khung chưa có định nghĩa thì không gửi duyệt được.
- Kế toán viên giữ mã `CMNV-33`, Cán sự thủ quỹ tạm mang mã có ghi chú "(trùng, trang 160)". Xử lý mã của Kế toán viên trước.
- "2-3" được nạp là mức tối thiểu 2, mục tiêu 3. Cách hiểu này cần được xác nhận.

Quyết định không có mã nghề và tiêu chí chấm từng cấp độ, nên vị trí chưa gắn danh mục nghề và chưa chấm điểm được.

# Đối chiếu Thông tư 18/2025/TT-BNV

Đối chiếu ngày 31/12/2026 với bản gốc trên cổng Chính phủ (Phụ lục I, II), để chốt trường dữ liệu. Chưa sửa schema, chưa làm xuất biểu.
Nguồn: <https://chinhphu.vn/?pageid=27160&docid=215601>

## Kết luận

- Thông tư quy định **biểu tổng hợp cấp tỉnh**, kỳ năm (01/01–31/12), nộp trước 28/02 năm sau. Không quy định mẫu hồ sơ từng người.
- Chỉ **một biểu** tính được từ hồ sơ lao động: `0203.N.QG` Tỷ lệ lao động đã qua đào tạo. Các biểu nhóm 06 lấy từ nguồn khác.
- **Không biểu nào** lấy số từ nhu cầu tuyển dụng hay dữ liệu cơ sở đào tạo. Hai phần này không thiếu trường nào theo Thông tư.

## Trường thiếu cho `0203.N.QG`

Biểu yêu cầu: tổng số; nam, nữ; thành thị, nông thôn.

| # | Thiếu | Hiện trạng | Đề xuất |
|---|---|---|---|
| 1 | **Giới tính** | Không bảng nào có | Thêm `labor_profiles.gender` (nam, nữ), để trống được cho dòng cũ. Bắt buộc khi xác nhận hồ sơ của kỳ mới |
| 2 | **Công nhân kỹ thuật không bằng**: tự học hoặc được truyền nghề, tay nghề tương đương bậc 1, đã làm nghề từ 3 năm | Chỉ có `trained_uncertified` "Đã qua đào tạo, không có bằng cấp, chứng chỉ", nghĩa khác | Thêm một lựa chọn trình độ `skilled_uncertified`. Không tự đổi các dòng `trained_uncertified` cũ |
| 3 | **Thành thị, nông thôn** | Chưa có quy tắc; `wards.place_type` có phường, xã | Không thêm cột. Suy ra từ loại xã/phường bằng cấu hình: phường là thành thị |

Hai quy ước cần ghi trong cấu hình khi làm biểu:

- `vocational_secondary` (Trung học nghề) không có trong danh sách bằng cấp của Thông tư; cần chọn cách xếp.
- `trained_uncertified` cũ không khớp định nghĩa nên mặc định không tính là đã qua đào tạo.

Mẫu số của biểu là **toàn bộ lực lượng lao động**. Số tính từ hồ sơ chỉ gồm người đã được thu thập, nên chỉ thay được số chính thức khi đã phủ đủ địa bàn.

## Các biểu nhóm 06

| Biểu | Nội dung | Phần mềm có số? | Nguồn thật |
|---|---|---|---|
| 0601 | Trợ cấp thất nghiệp, hỗ trợ học nghề, tư vấn việc làm; theo giới, 5 nhóm tuổi | Không | Trung tâm Dịch vụ việc làm |
| 0602 | Người sử dụng lao động được hỗ trợ kinh phí đào tạo | Không; khác với đơn đặt hàng đào tạo | Quyết định của UBND tỉnh |
| 0603 | Lao động nước ngoài được cấp phép | Không | Hồ sơ cấp phép |
| 0604 | Tìm được việc qua Trung tâm Dịch vụ việc làm; theo giới, 5 nhóm tuổi | Không; C7 (theo dõi sau đào tạo) không thay được | Trung tâm Dịch vụ việc làm |
| 0605, 0607 | Quỹ quốc gia về việc làm; doanh nghiệp đưa lao động đi nước ngoài | Không cần: Bộ tự thu thập | Bộ Nội vụ |
| 0606 | Doanh nghiệp dịch vụ việc làm được cấp phép | Không | Hồ sơ cấp phép |
| 0608, 0609 | Đi làm việc ở nước ngoài và về nước | Không | Doanh nghiệp, tổ chức đưa đi |
| 0610–0612 | Tai nạn lao động, nghề nặng nhọc, người làm an toàn lao động | Không | Doanh nghiệp báo cáo |
| 0613, 0616–0620 | Đình công, nội quy, thỏa ước, tổ chức đại diện, tranh chấp, đối thoại | Không | Doanh nghiệp, cơ quan quản lý lao động |
| 0614 | Tiền lương bình quân tháng | Không; mức lương trong nhu cầu tuyển dụng là lương **chào tuyển**, không dùng thay | Điều tra lao động, tiền lương hằng năm |
| 0615a, b | Cho thuê lại lao động | Không | Hồ sơ cấp phép, doanh nghiệp |

Nếu sau này cần nộp các biểu này, nên nhập số tổng hợp theo dòng, cột của biểu, không thêm trường vào hồ sơ từng người.

Nhiều biểu chia theo **loại hình doanh nghiệp** (nhà nước, ngoài nhà nước, vốn nước ngoài) và **trong hay ngoài khu công nghiệp**. `organizations` chưa có loại hình
sở hữu; `industrial_zone_id` đã có nhưng danh mục trống. Thêm `ownership_type` cùng lúc với danh mục khu công nghiệp (D2).

Nhóm tuổi của Thông tư (đến 30, 31–40, 41–50, 51–60, trên 60) tính được từ `birth_year`.

## Cần quyết

1. Thêm `gender` và `skilled_uncertified` ngay đầu bước 2, trước chức năng chép kỳ trước. Đề xuất: có.
2. Thêm `organizations.ownership_type` cùng D2. Đề xuất: có.

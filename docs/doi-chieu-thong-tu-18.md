# Đối chiếu Thông tư 18/2025/TT-BNV

Đối chiếu ngày 31/12/2026 với bản gốc trên cổng Chính phủ (Phụ lục I, II), để chốt trường dữ liệu. Chưa làm xuất biểu.
Nguồn: <https://chinhphu.vn/?pageid=27160&docid=215601>

## Kết luận

- Thông tư quy định **biểu tổng hợp cấp tỉnh**, kỳ năm (01/01–31/12), nộp trước 28/02 năm sau. Không quy định mẫu hồ sơ từng người.
- Chỉ **một biểu** tính được từ hồ sơ lao động: `0203.N.QG` Tỷ lệ lao động đã qua đào tạo. Các biểu nhóm 06 lấy từ nguồn khác.
- **Không biểu nào** lấy số từ nhu cầu tuyển dụng hay dữ liệu cơ sở đào tạo. Hai phần này không thiếu trường nào theo Thông tư.

## Trường cho `0203.N.QG` (chốt 31/12/2026)

Biểu yêu cầu: tổng số; nam, nữ; thành thị, nông thôn. Cột cụ thể: `docs/thiet-ke-buoc-2.md`.

| Thông tin | Nơi lưu gốc | Bản chụp trong hồ sơ kỳ |
|---|---|---|
| Giới tính | `persons.gender`, để trống được, có lựa chọn "Không xác định / Chưa cung cấp" | `labor_profiles.gender` |
| Thành thị, nông thôn | `area_classifications`, loại mới `urban_rural`, có ngày hiệu lực và căn cứ | `labor_profiles.area_type` |
| Thâm niên nghề | `labor_profiles.trade_experience_years` | chính nó, vì ghi theo kỳ |
| Tay nghề tương đương bậc 1 mà không có bằng | `labor_profiles.is_skilled_uncertified` | chính nó |

- Danh mục trình độ (`qualification_level`) không thêm giá trị nào. Thâm niên không phải văn bằng.
- Báo cáo tự tính "công nhân kỹ thuật không bằng" = không có bằng, chứng chỉ **và** có tay nghề bậc 1 **và** thâm niên từ số năm cấu hình (mặc định 3).
  Chỉ dựa vào số năm thì sai: lao động giản đơn làm 3 năm không thuộc nhóm này.
- Không suy thành thị, nông thôn từ tên hay loại xã, phường lúc xuất báo cáo. Dữ liệu ban đầu nạp một lần, sau đó sửa bằng dòng phân loại mới.
- Người chưa rõ giới tính hoặc địa bàn vẫn nằm trong tổng số và hiện thành dòng "Chưa rõ", không chia vào nhóm nào.
- `vocational_secondary` (Trung học nghề) không có trong danh sách bằng cấp của Thông tư: cách xếp là cấu hình.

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

**Các biểu này nằm ngoài phạm vi thu thập** (chốt 31/12/2026): không tạo trường, không tạo form nhập.

Loại hình sở hữu doanh nghiệp là bảng danh mục `ownership_types` cấu hình được, không phải enum. Ba nhóm của Thông tư (nhà nước, ngoài nhà nước, vốn nước ngoài) chỉ là dữ liệu ban đầu.

Nhóm tuổi của Thông tư (đến 30, 31–40, 41–50, 51–60, trên 60) tính được từ `birth_year`.

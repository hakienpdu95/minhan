# Đối chiếu phân hệ với Đề án

Đọc file này trước khi thêm phân hệ. Đề án là **khung tham khảo**, không đóng cứng phần mềm theo một tỉnh: tên nhóm, số nhóm, mã tỉnh, mốc thời gian
là dữ liệu hoặc cấu hình. Phân hệ không gắn được với nhiệm vụ nào thì vẫn phải hỏi chủ dự án trước khi làm.

Số nhiệm vụ (NV) lấy theo mục "Thuyết minh 15 nhiệm vụ" trong Phụ lục Đề án.

## Đang giữ

| Phần | Phục vụ trong Đề án |
|---|---|
| Kỳ báo cáo, hồ sơ lao động, đồng ý | NV4 điều tra người lao động; Hồ sơ năng lực số |
| Nhu cầu tuyển dụng | NV5 nhu cầu doanh nghiệp |
| Dữ liệu đào tạo, đặt hàng đào tạo | Cơ chế đặt hàng đào tạo (giải pháp 3.2, 3.3) và chỉ tiêu đào tạo lại lao động. Không thuộc riêng nhiệm vụ nào |
| Cung – cầu, trang điều hành, tiến độ thu thập | NV14 dashboard; đối sánh cung – cầu của NV4, NV5 |
| Danh mục nghề, ngành, trường, địa bàn; `RoleProfile` | NV12 bộ chuẩn nhân lực, vị trí việc làm |
| `CompetencyFramework`, `RulesEngine` | NV12 nhóm năng lực, cấp độ, trọng số; khung chuẩn năng lực mở (`docs/phan-he-khung-nang-luc-mo-v1.md`) |
| `Evidence`, `Appraisal`, `Twin`, `GapAnalysis` | NV12 đánh giá năng lực hiện có, khoảng cách kỹ năng; Hồ sơ năng lực số (ẩn khỏi menu tới Giai đoạn 2) |
| `Organization`, `User`, `Auth`, `ActivityLog` | Nền tảng chung |

## Nhiệm vụ chưa có trong phần mềm

Bản trước của file này ghi nhầm NV7 là dữ liệu đào tạo và NV8 là cung – cầu, nên hai nhiệm vụ này trông như đã có. Đã sửa ngày 31/12/2026.

| Nhiệm vụ | Nội dung | Quyết định 31/12/2026 |
|---|---|---|
| NV1 | Cổng thông tin việc làm | Tạm gác |
| NV7 | Tư vấn, giới thiệu việc làm | Tạm gác |
| NV8 | Kiểm tra việc thực hiện quy định về lao động tại doanh nghiệp | Tạm gác |
| NV10 | Phiên giao dịch việc làm | Tạm gác |
| NV11 | Quản trị mục tiêu theo PDCA | Không làm |
| NV13 | OKR/KPI, HR-Index | Làm rút gọn 5–8 chỉ số vận hành cốt lõi |
| NV14, phần dự báo và AI | Dự báo, cảnh báo sớm | Tạm gác |
| NV15 | Thư viện mở | Tạm gác |
| NV2, 3, 6, 9 | Tập huấn, truyền thông, điều phối | Việc tổ chức, không cần phần mềm |

Cũng tạm gác: kết nối VNeID và CSDL quốc gia, mở rộng dữ liệu mở, người lao động tự khai.

## Số nhóm năng lực là dữ liệu, không phải hằng số

Đề án không thống nhất: NV12 ghi 16 nhóm; phần nội dung ghi 8 nhóm; Phụ biểu 6 có 56 bộ chuẩn, có đoạn ghi 48 bộ. Không chờ chốt con số:

- Mỗi khung (`competency_frameworks`, theo mã và phiên bản) tự chứa số nhóm và số bộ chuẩn của nó. Không chỗ nào trong code kiểm tra 8, 16, 48 hay 56.
- `PT-KNL` (8 nhóm, 56 bộ) là **một gói dữ liệu** nạp từ Phụ biểu 6. Nếu dùng 16 nhóm thì nhập phiên bản mới hoặc khung mới bằng file, không sửa code.
- Tỉnh hoặc doanh nghiệp khác nhập khung riêng (`organization_id`), không đụng tới `PT-KNL`.
- Không viết điều kiện, giao diện hay test dựa vào số nhóm.

## Đã bỏ (29/12/2026)

| Phần | Vì sao |
|---|---|
| Kế hoạch học tập cá nhân | Đề án giao đào tạo theo nghề và đơn đặt hàng, không có lộ trình riêng từng người |
| Module `Assessment` (khảo sát mức trưởng thành doanh nghiệp) | Sản phẩm cũ, Đề án không có |
| Module `Campaign` (chiến dịch Pilot) | Của kế hoạch thử nghiệm trước Đề án; Đề án thu thập theo kỳ báo cáo |
| Bảng theo dõi 15 nhiệm vụ và chỉ tiêu của Đề án | Chủ dự án quyết định không làm |
| Trang trống sản phẩm, đơn hàng, khách hàng, danh mục, cài đặt, báo cáo; gói thuê bao; quy trình phê duyệt cũ | Còn sót của hệ thống bán hàng cũ |

- `MembershipSyncService` và hai lệnh `passport:*` chuyển từ `Assessment` sang `Organization`, không đổi cách chạy.
- Vị trí từng gán qua chiến dịch được chuyển vào `memberships.position_id`. Đánh giá và phân tích khoảng cách nay chỉ lấy vị trí từ đó.
- Migration `2026_12_30_100100_drop_out_of_scope_tables` xóa bảng. Nó dừng lại nếu bảng có kết quả khảo sát, gói thuê bao hoặc dữ liệu người dùng nhập.
- Các file `docs/phan-he-*` cũ có thể còn nhắc `Campaign` hoặc `Assessment`; coi là lịch sử.

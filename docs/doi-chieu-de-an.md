# Đối chiếu phân hệ với Đề án

Đọc file này trước khi thêm phân hệ. Phân hệ không gắn được với nhiệm vụ nào trong Đề án thì không làm.

## Đang giữ

| Phần | Phục vụ trong Đề án |
|---|---|
| Kỳ báo cáo, hồ sơ lao động, đồng ý | NV4 điều tra người lao động; Hồ sơ năng lực số |
| Nhu cầu tuyển dụng | NV5 nhu cầu doanh nghiệp |
| Dữ liệu đào tạo, đặt hàng đào tạo | NV7 và chỉ tiêu đào tạo lại lao động |
| Cung – cầu, trang điều hành, tiến độ thu thập | NV8 kiểm tra giám sát, NV14 dashboard |
| Danh mục nghề, ngành, trường, địa bàn; `RoleProfile` | NV12 bộ chuẩn nhân lực, vị trí việc làm |
| `CompetencyFramework`, `RulesEngine` | NV12 nhóm năng lực, cấp độ, trọng số; khung chuẩn năng lực mở (`docs/phan-he-khung-nang-luc-mo-v1.md`) |
| `Evidence`, `Appraisal`, `Twin`, `GapAnalysis` | NV12 đánh giá năng lực hiện có, khoảng cách kỹ năng; Hồ sơ năng lực số (ẩn khỏi menu tới Giai đoạn 2) |
| `Organization`, `User`, `Auth`, `ActivityLog` | Nền tảng chung |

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

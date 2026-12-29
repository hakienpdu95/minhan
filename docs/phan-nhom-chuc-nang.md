# Phân nhóm chức năng và quy trình

Nguồn duy nhất của menu là `config/navigation.php`; `App\Support\Navigation` đọc file này. Menu chỉ ẩn/hiện, quyền thật do route và
policy chặn. Đổi nhóm không đổi đường dẫn, tên route, quyền hay vị trí code của module.

| Nhóm | Mục | Module / code |
|---|---|---|
| Tổng quan | Dashboard, Trang điều hành (`docs/phan-he-trang-dieu-hanh-v1.md`), Thông báo | `app/` |
| Của tôi | Đồng ý của tôi; Bản sao số của tôi, Phiếu đánh giá của tôi, Lời mời chiến dịch (GĐ2) | `app/`, `Twin`, `Appraisal`, `Campaign` |
| Thu thập số liệu theo kỳ | Kỳ báo cáo, Phiếu đồng ý giấy, Hồ sơ lao động, Nhu cầu tuyển dụng, Dữ liệu đào tạo, Nạp từ file CSV, Tiến độ thu thập, Cung – cầu lao động | `app/` |
| Kết nối đào tạo | Đặt hàng đào tạo (`docs/phan-he-ket-noi-dao-tao-v1.md`) | `app/` |
| Vị trí & khung năng lực | Vị trí việc làm, Từ điển năng lực (GĐ2), Hồ sơ vị trí, Phiên bản & Quy tắc (GĐ2) | `RoleProfile`, `CompetencyFramework`, `RulesEngine` |
| Đánh giá & phát triển | (GĐ2) Chiến dịch Pilot, Minh chứng, Hàng chờ xác minh, Đợt đánh giá, Bản sao số toàn hệ thống, Phân tích khoảng cách, Kế hoạch học tập (`docs/phan-he-ke-hoach-hoc-tap-v1.md`) | `Campaign`, `Evidence`, `Appraisal`, `Twin`, `GapAnalysis` |
| Khảo sát doanh nghiệp | Mức độ trưởng thành | `Assessment` (sản phẩm cũ, không thuộc Bản sao số) |
| Danh mục dùng chung | Nghề nghiệp, Kinh tế ngành, Ngành đào tạo, Trường, Chứng chỉ ngoại ngữ | `RoleProfile`, `app/` |
| Quản trị hệ thống | Tổ chức & Quan hệ, Tài khoản, Nhật ký hoạt động | `Organization`, `User`, `ActivityLog` |

(GĐ2) = Giai đoạn 2 của Đề án, chỉ hiện khi đặt `SHOW_PHASE_TWO_MENU=true`.

## Quy trình một kỳ số liệu

Thanh quy trình nằm ở đầu sáu trang của nhóm "Thu thập số liệu theo kỳ". Bước người khác làm thì hiện mờ, không bấm được.

| Bước | Ai làm |
|---|---|
| 1. Lập kỳ | `business_admin` |
| 2. Ghi nhận đồng ý | `business_admin`, `ward_officer` |
| 3. Nhập cung | `business_admin`, `ward_officer` |
| 4. Nhập, xác nhận cầu | Nhập: `org_manager`, `business_admin`. Xác nhận: `zone_manager`, `labor_department` |
| 5. Nhập, xác nhận đào tạo | Nhập: `training_center`, `business_admin`. Xác nhận: `labor_department` |
| 6. Đối chiếu số liệu | `labor_department`, `regulator`, `business_admin` (chỉ tổ chức mình) |
| 7. Duyệt, chốt kỳ | Gửi: `business_admin`. Duyệt: `regulator`, khác người gửi |

Bước 2 bắt buộc trước bước 3. Bước 3, 4, 5 làm song song được, nhập tay hoặc nạp file CSV.

## Theo dõi tiến độ

`/dashboard/collection-progress` (`App\Services\CollectionProgress`) cho biết xã, doanh nghiệp, cơ sở đào tạo nào đã nộp số liệu của kỳ. Quyền:
`labor.statistics` hoặc `reporting_period.submit`; số toàn tỉnh.

- Phải nộp: mọi xã đang hoạt động; tổ chức có tài khoản `org_manager` (nhu cầu) hoặc `training_center` (đào tạo) đang hoạt động. Đây là quy ước tạm,
  **chờ Sở ban hành danh sách đơn vị phải nộp**.
- Với xã chỉ hiện "đã có / chưa nộp", không hiện số hồ sơ để tránh lộ nhóm nhỏ.
- Mục "Cần xử lý" ở Dashboard (`App\Services\Dashboard\CollectionTodos`) lấy việc theo quyền của từng người trong hai kỳ nháp mới nhất và các kỳ chờ duyệt.

## Kiểm tra trước khi gửi duyệt

Trang Kỳ báo cáo hiện bảng kiểm tra cho mỗi kỳ nháp hoặc chờ duyệt (`App\Services\PeriodChecklist`), và nhắc lại cảnh báo trong hộp xác nhận khi
bấm gửi duyệt hoặc chốt. Số đếm là của toàn tỉnh, không nêu tên tổ chức.

| Luồng | Cảnh báo khi |
|---|---|
| Cung | Chưa có hồ sơ, hoặc có hồ sơ nhưng không ai còn đồng ý |
| Cầu | Chưa có nhu cầu, hoặc còn nhu cầu chưa xác nhận |
| Đào tạo | Chưa có ngành, ngành hoặc thiết bị chưa xác nhận, ngành chưa gắn nghề, hoặc ngành không còn trong danh mục đang hiệu lực |

Chỉ cảnh báo, không chặn. **Chờ Sở quyết định** (chưa viết vào code):

- Có chặn chốt kỳ khi thiếu một trong ba luồng hay không.
- Mẫu số của tỷ lệ qua đào tạo. Hiện tính trên người đã khai trình độ, chỉ để theo dõi.

## Thêm một chức năng

1. Chọn nhóm theo việc người dùng làm, không theo tên module.
2. Thêm một mục vào `config/navigation.php`, đúng chỗ theo thứ tự làm việc. Mục là một bước của quy trình trong nhóm `data` thì thêm `step`.
3. Chạy `php artisan config:clear` nếu máy đang lưu cache cấu hình.

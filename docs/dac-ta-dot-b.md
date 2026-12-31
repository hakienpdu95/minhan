# Đặc tả Đợt B: từ khoảng cách tới đào tạo nâng cao và đánh giá lại

Duyệt có điều kiện ngày 31/12/2026, chia hai nhịp. Nhịp 1 (vá Đợt A) đã làm; Nhịp 2 chưa bắt đầu, chờ duyệt Nhịp 1.

## 1. Quyết định đã chốt

| | Quyết định |
|---|---|
| Q1 | `business_admin` chỉ làm việc trong đơn vị mình: vị trí, hồ sơ vị trí, ứng viên, đợt đánh giá, Bản sao số, khoảng cách. Khung dùng chung chỉ super-admin sửa và duyệt |
| Q2 | Chưa khóa 10 tài khoản mẫu trên `minhan`; người dùng quyết thời điểm sau Đợt B |
| Q3 | Được đặt đơn dưới 5 người. Người có quyền trong đơn vị thấy số thật; cơ sở đào tạo chỉ thấy số lượng đặt |
| Q4 | Mặc định `direct_send`; `require_approval` đặt theo từng đơn vị |
| Q5 | Số đã đào tạo do cơ sở khai, `CHECK trained_quantity <= quantity`; lệch với số học viên hoàn thành ở đơn vị thì cảnh báo |
| Q6 | Hủy phiếu T1 duy nhất thì về T0 chỉ khi T0 chưa hết hạn, chưa thu hồi, không cần xác minh lại; còn lại là "Chưa đủ dữ liệu" |

Chỉ đơn vị đặt hàng thấy danh tính học viên. Không đóng cứng vai trò của Sở.

## 2. Nhịp 1: vá Đợt A

| Mục | Đã làm |
|---|---|
| A1 | `User::managesOrganization()` cho mọi policy liên quan; danh sách, API, tạo mới theo đơn vị nhà. Là thành viên đơn vị khác, gửi `X-Organization-ID` hay được mời chấm hộ đều không thành quyền quản lý ở đó. Super-admin nêu lý do trước khi mở phiếu, khoảng cách, kết quả đợt |
| A3 | `DemoData::blocksLogin()` ở mọi đường đăng nhập và mọi yêu cầu; `accounts:lock-demo`; seeder mẫu và `UserSeeder` từ chối production |
| A4 | Nhóm `api` có kiểm tra tài khoản khóa và MFA, trả 403. API nội bộ `backend/api` vốn nằm ở nhóm `web` nên đã có MFA |
| A5 | Migration `2027_01_02_010700`: trigger khóa `scoring_rule_versions`, `rule_version_definitions` khi rời bản nháp |

Test: `BusinessAdminScopeTest`, `DemoAccountsAndMfaTest`, `ScoringRuleLockTest`.

## 3. Nhịp 2: quy tắc bắt buộc

- **B1.** Năm cột là phân hoạch, `CHECK` tổng bằng số người; kèm số người theo cấp 0…n. Lưu số thật, ẩn ở server trước khi ra JSON. Bảng 5 cột và bảng cấp phải ẩn khớp nhau để không trừ ngược được. Khi công bố, ẩn biến động 1–4 giữa hai bản. Bản đã chốt không đổi.
- **B2.** Trần đặt đơn = `at_min_below_target + below_min`, trừ (i) đơn đang mở và (ii) phần đã hoàn thành sau mốc chốt của bản hiện hành mà học viên chưa được đánh giá lại. Không trừ người đã nằm trong kết quả của bản tổng hợp mới. `order.quantity >= max(line.quantity)`. Đổi mã `cho_duyet` thành `sent`; duyệt nội bộ là `pending_internal_approval`. `overdue` chỉ tính khi hiển thị.
- **B3.** `CHECK entry_level < exit_level`, `from_level < to_level`. Khớp khi `entry_level <= from_level` và `exit_level >= to_level`, theo phiên bản khung. Rà K4, K6 theo mức thật của người mẫu; khóa cố ý để thử chặn thì ghi rõ.
- **B4.** Học viên phải có cấp hiện tại trong `[from_level, to_level)`; số học viên mỗi năng lực không vượt `quantity` của dòng. Đợt đánh giá lại loại sẵn người rút đồng ý, bỏ học, không đạt. Tên người rút đồng ý bị che, và cơ sở đào tạo không suy ra được qua hiệu số.
- **A6.** Theo Q6. Năng lực không học giữ nguyên T0 trong HPI14 và HPI31.

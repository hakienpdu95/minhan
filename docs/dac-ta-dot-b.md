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

## 4. Nhịp 2: đã làm

| Phần | Nơi chính |
|---|---|
| B1 | `gap_summaries`, `gap_summary_items`, `gap_summary_item_levels`; đếm ở `GapSummaryBuilder`, đưa số ra ngoài chỉ qua `GapSummaryTable` |
| B2 | `training_orders` (loại `upskilling`), `training_order_competencies`; hạn mức và khớp khóa ở `UpskillingOrders`; cách gửi theo đơn vị ở `OrderApproval` |
| B3 | `training_offering_competencies`; cơ sở tự khai ở trang chi tiết ngành |
| B4 | `training_order_participants`, `training_order_participant_lines`, `appraisal_assignment_competencies`; luật ở `OrderParticipants` |
| A6 | `RestorePreviousSnapshotAction`: tạo bản chụp mới, không sửa bản cũ |

Migration: `2027_01_02_020100`, `2027_01_02_020200`, `2027_01_02_020300`. Lùi `020200` bị từ chối khi còn đơn nâng cao hoặc đơn đang duyệt nội bộ, đang học.

Cách hiểu đã chọn khi viết:

- Bản tổng hợp chỉ đếm người đang giữ vị trí và đã đồng ý cho dùng Bản sao số với đơn vị đó.
- Chỉ người quản lý của đúng đơn vị thấy số thật. Super-admin thấy bản đã ẩn và không thấy học viên. API luôn trả bản đã ẩn.
- Quyền `training_order.oversee` (mặc định: `labor_department`) xem đơn nâng cao đã gửi của mọi đơn vị qua `UpskillingOverview`: trạng thái từng đơn, số người chỉ ở mức tổng và đã ẩn nhóm ít người. Super-admin xem cùng bảng đó. Không ai ngoài hai bên mở được trang chi tiết đơn.
- Mọi mã trạng thái đơn đổi sang tiếng Anh, không riêng `cho_duyet`.
- Đơn giữ cách gửi (gửi thẳng hoặc duyệt nội bộ) của lúc lập, đổi cài đặt không ảnh hưởng đơn cũ. Giá trị cài đặt lạ được coi là cần duyệt.
- Học viên thôi học: dòng giữ nguyên ở trạng thái `dropped_out`, bắt buộc có lý do và thời điểm (`CHECK`), trả chỗ cho người khác. Không xóa học viên khỏi đơn được, và người đã thôi học không vào lại chính đơn đó.
- Bản tổng hợp lỗi thời thì không lập đơn mới theo nó được (`UpskillingOrders::staleReason`): có kết quả đánh giá mới hơn ở vị trí đó, hoặc hồ sơ vị trí đã đổi phiên bản hay hết hiệu lực. Đơn đã lập vẫn đi tiếp. Trang bản tổng hợp có nút lập bản mới.
- Đợt đánh giá lại không thêm phân công bằng tay được.

### Khóa mẫu K1–K8 so với mức của người mẫu

| Khóa | Dạy (từ → tới) | Kết quả với dữ liệu mẫu |
|---|---|---|
| K1 | 01, 02, 03, 05: chưa đạt L1 → L3 | Khớp mọi người kho cần học 01; đang có đơn 5 người |
| K2 | 01, 06: L2 → L4 | Khớp người kho đang ở L2; chặn đơn nhận người dưới L2 |
| K3 | 01: L1 → L2; 02, 05: L1 → L3 | Khớp đơn 01 từ L1 tới L2; chặn đơn 01 tới L3 |
| K4 | 01, 06: L2 → L4; 02, 03, 04: L1 → L3 | Khớp đúng P03 (01, 06 ở L2; 02, 03, 04 ở L1); chặn đơn nhận người dưới L2 ở 01 |
| K5 | 05: L2 → L3 | Khớp đơn chỉ học 05; chặn đơn có 01 |
| K6 | 02, 03, 04, 07, 08: L3 → L4 | Khớp nhóm Trưởng phòng đã ở L3. **Cố ý** chặn khi đơn có 01 (khóa không dạy) hoặc nhận người dưới L3 |
| K7 | 04: chưa đạt L1 → L3 | **Cố ý** chưa xác nhận nên không hiện để chọn |
| K8 | Không khai năng lực | **Cố ý** để thử chặn khóa chưa khai |

### Gỡ dữ liệu mẫu

`sample:upskilling --remove` bỏ cả các phân tích khoảng cách phát sinh khi lập bản tổng hợp cho người của `sample:core-twin`, rồi trả phân tích trước đó về hiện hành.
Người đã có kết quả đánh giá mới trong lúc thử thì giữ phân tích mới nhất.

Test: `GapSummaryTest`, `UpskillingOrderTest`, `ReassessmentTest`.

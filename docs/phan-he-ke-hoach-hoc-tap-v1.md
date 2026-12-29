# Kế hoạch học tập cho từng người (Module 5 – DEV) v1

> Trạng thái: đã có phần khung, chỉ chạy với người giả lập, ẩn khỏi menu (`phase = 2`). Theo thiết kế ở `mvp.md`, mục Phân hệ Kế hoạch phát triển.

Nằm trong module `GapAnalysis`. Luồng: báo cáo khoảng cách → kế hoạch → mục tiêu theo năng lực → hoạt động → minh chứng → đánh giá lại.

| Bảng | Nội dung |
|---|---|
| `development_plans` | Người học, báo cáo khoảng cách làm căn cứ, thời gian, trạng thái, người lập, người sửa gần nhất, người duyệt |
| `development_plan_goals` | Năng lực cần nâng, mức lúc lập kế hoạch (T0), mức mục tiêu L1–L5 |
| `development_activities` | Loại, tên, cơ sở đào tạo, ngành hoặc đơn đặt hàng, kết quả cần đạt, minh chứng cần nộp, thời gian, trạng thái |

## Quy tắc

- Mỗi năng lực "Cần củng cố" hoặc "Chưa đáp ứng" thành một mục tiêu. Năng lực chưa đủ dữ liệu hoặc cần xác minh lại thì phải đánh giá trước.
- Mỗi người chỉ có một kế hoạch đang mở cho một vị trí.
- Chỉ sửa khi còn nháp. Kế hoạch đã duyệt muốn sửa thì đưa về nháp và duyệt lại.
- Người duyệt khác người lập, người sửa gần nhất và người học. CSDL chặn hai trường hợp đầu bằng `CHECK`.
- Duyệt khi mỗi mục tiêu có ít nhất một hoạt động; kết thúc khi mỗi mục tiêu có ít nhất một hoạt động hoàn thành và không còn việc dở.
- **Học xong không làm tăng mức năng lực.** Phân hệ này không ghi vào Bản sao số. Trang chi tiết chỉ đọc mức mới nếu đã có đánh giá lại.
- Khóa học gợi ý theo nghề của vị trí: ngành đã được Sở xác nhận, hoặc đơn đặt hàng cơ sở đã nhận. Mỗi người chiếm một chỗ trong đơn, không vượt số người của đơn.
- Quyền dùng lại `gap_dev.manage` (lập, sửa, duyệt) và `gap_dev.view_own` (người học chỉ xem của mình), cùng phạm vi với báo cáo khoảng cách.

## Rào dữ liệu thật

`DevelopmentPlan` gọi `RealDataGate`, và CSDL có `CHECK (is_synthetic = 1)`. Trước khi mở cho người thật cần thêm: mục đích đồng ý riêng cho kế hoạch
học tập, vì hiện chỉ có mục đích "Thống kê, dự báo nguồn nhân lực".

## Khác với `mvp.md`

- Mức mục tiêu lưu số 1–5 như `role_profile_competencies`, không trỏ tới `proficiency_levels`.
- Chưa có người hướng dẫn và bảng `development_activity_outcomes` (gắn minh chứng thật đã nộp). Mới ghi loại minh chứng cần nộp; làm khi mở module Minh chứng.
- Chưa có nhắc hạn tự động và gợi ý bằng AI.

## Chờ Sở

- Bảng nối ngành đào tạo hoặc mô-đun với từng bộ chuẩn năng lực. Hiện chỉ lọc được theo nghề.
- Ai duyệt kế hoạch: đơn vị quản lý người học hay Sở.

## Dữ liệu mẫu

`php artisan sample:learning-plans` nạp 5 báo cáo khoảng cách và 4 kế hoạch cho người mẫu thí điểm; `--remove` để gỡ, từ chối gỡ nếu có kế hoạch hoặc
hoạt động do người dùng thêm. Mức hiện tại là số giả lập ghi trong báo cáo khoảng cách, không tạo Bản sao số.

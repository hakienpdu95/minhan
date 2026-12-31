# Chặng 1: an toàn và toàn vẹn dữ liệu

Không thêm tính năng, không mở menu Giai đoạn 2. Test nghiệm thu: `tests/Feature/OrganizationIsolationTest.php`, `CompetencyScoringTest.php`, `CandidateTest.php`.

## Quy tắc

- **Minh chứng**: người đánh giá chỉ xem, xác minh, ánh xạ, yêu cầu làm rõ với người đang thuộc đơn vị mình hoặc người mình được giao chấm (phiếu chưa hủy).
  Một chỗ quyết định duy nhất: `Evidence::scopeReviewableBy()`. Người không thuộc đơn vị nào thì phải được giao chấm mới có ai xem được.
- **Giao đánh giá**: người được đánh giá và hồ sơ vị trí phải thuộc đơn vị của đợt, hồ sơ phải đang hiệu lực. Người chấm cũng thuộc đơn vị, trừ
  phương pháp "Chuyên gia thẩm định": mời được từ đơn vị khác nếu có vai trò Người đánh giá. Ô chọn trên màn hình hiện vẫn chỉ liệt kê người trong đơn vị.
- **Ứng viên**: chỉ thêm vào hồ sơ đang hiệu lực. Ứng viên mẫu đang gắn với bản nháp MAU-01 vẫn xem được.
- **Bản chụp Bản sao số**: trigger chặn sửa và xóa ở `twin_snapshots`, `twin_snapshot_inputs`, `twin_snapshot_contexts`; chỉ được chuyển `active` sang `superseded`.
  Mã băm (`SnapshotHash`, `hash_version = 2`) gồm điểm, cấp độ, độ tin cậy, trọng số, cảnh báo và mã băm bản trước. Bản cũ giữ `hash_version = 1`, không băm lại.
- **Minh chứng hết hạn**: tác vụ 01:00 chuyển trạng thái, tạo bản chụp mới có cảnh báo và ghi nhật ký, mỗi minh chứng một giao dịch.
- **Nhật ký**: mọi thao tác đổi dữ liệu ở `Appraisal`, `Evidence`, `Twin`, `GapAnalysis`, `RulesEngine` ghi bằng `ActivityLogger::record()` trong cùng giao dịch. Người khác
  mở hoặc tải minh chứng cũng được ghi. Email trong nhật ký luôn bị che (`App\Support\EmailMask`).
- **API** `v1/users` và `v1/roleprofiles` đã gỡ; giữ `v1/users/options`.

## Còn lại, chưa làm

- Chủ minh chứng vẫn xóa được minh chứng hoặc ánh xạ đã dùng để chấm điểm, và Bản sao số không gắn cảnh báo khi đó.
- Xóa phân công hoặc đợt đánh giá đã có phiếu chốt không làm tính lại Bản sao số.
- Các dòng nhật ký cũ còn email đầy đủ.
- `api/v1/rulesengines` là khung rỗng do công cụ sinh, có thể gỡ.

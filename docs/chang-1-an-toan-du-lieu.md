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
- **Xóa minh chứng, ánh xạ**: đã được viện dẫn trong bất kỳ phiếu nào (kể cả phiếu đã hủy, vì bản chụp cũ vẫn dựa vào đó) thì không xóa được. Chủ minh chứng dùng
  **Thu hồi** kèm lý do ở trang chi tiết: minh chứng và file vẫn còn, Bản sao số được gắn cảnh báo. Người đánh giá có thể bác bỏ ánh xạ.
- **Thu hồi khi đã dùng để chấm**: được phép, kể cả khi phiếu đã chốt. Bản chụp hiện hành đang dựa vào minh chứng đó sinh ra bản mới có cảnh báo, phân tích khoảng cách
  báo "hết hiệu lực". **Điểm không tự tính lại**: phải hủy phiếu hoặc chấm lại ở đợt mới. Điểm hiện hành lấy từ đợt khác thì không bị cảnh báo. Phiếu chốt sau khi
  minh chứng bị thu hồi cũng ra bản chụp có cảnh báo.
- **Chính chủ đã thu hồi là quyết định cuối**: mọi yêu cầu xác minh lại bị từ chối (422 với JSON, báo lỗi trên trang với form). Muốn dùng lại thì nộp bản mới, nối với bản cũ
  bằng cột `resubmitted_from_evidence_id` có sẵn. Ai thu hồi đọc từ `evidence_state_transitions`, không thêm cột. Người đánh giá tự thu hồi nhầm thì vẫn sửa lại được.
- **Xóa phân công, đợt đánh giá**: còn phiếu đã chốt thì không xóa được. Hủy phiếu trước để Bản sao số tính lại.
- **Nhật ký cũ**: migration `2026_12_31_110100_mask_emails_in_old_activity_logs` che email đầy đủ còn sót; không lùi lại được.
- **API** `v1/users`, `v1/roleprofiles`, `v1/rulesengines` đã gỡ. `v1/users/options` gỡ nốt ngày 31/12/2026: không màn hình nào gọi, và đang lỗi vì đọc cột `is_active` đã xóa.

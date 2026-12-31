# Phân hệ Kỳ báo cáo – Định danh – Hồ sơ lao động (v1)

Trạng thái (29/12/2026): đã có schema và cơ chế bảo vệ; **chưa được nhập dữ liệu thật**.

## Quyết định đã chốt

| Bảng | Vai trò |
|---|---|
| `reporting_periods` | `nhap → cho_duyet → da_chot`; `cho_duyet` trả về `nhap` được, `da_chot` là cuối. Người duyệt phải khác người gửi. Chỉ kỳ nháp được sửa. |
| `person_identifiers` | Số định danh 12 số: `value_encrypted` (APP_KEY) + `value_hash` (HMAC, `IDENTIFIER_HASH_KEY`). Trùng số là lỗi. |
| `persons.user_id` | Nullable: người được điều tra có thể không có tài khoản. |
| `labor_profiles` | Thuộc tính theo kỳ, `unique(person_id, period_id)`. Dân tộc và khuyết tật nằm trong `$hidden`. |

## Rào chắn dữ liệu thật

`App\Support\RealDataGate` chỉ nhận số định danh bắt đầu bằng `9999` (không thể là số thật). `is_synthetic`
do model tự tính, không nhận từ người nhập. CSDL có thêm `CHECK (is_synthetic = 1)` trên hai bảng.

Đã có consent và phân quyền xem (bên dưới). Trước khi mở còn cần: mẫu điều khoản được duyệt, quyết định ai được
xem dữ liệu nhạy cảm, cách xử lý dữ liệu đã lưu khi người dân rút đồng ý, và **xác nhận của Sở hoặc
pháp chế cho quy tắc "số đã chốt vẫn tính cả người rút đồng ý sau đó"**. Cách mở: xem `RealDataGate`.

## Đồng ý và quyền xem

- `consents` + `consent_scopes`: căn cứ theo mục đích, từng nhóm dữ liệu (số định danh, lao động, dân tộc, khuyết
  tật). Thiếu căn cứ còn hiệu lực thì model từ chối ghi.
- Rút đồng ý có hiệu lực ngay với việc ghi và xem (hồ sơ ẩn khỏi danh sách); họ tên và số định danh
  xóa sau một thời hạn, xem "Xóa danh tính" bên dưới.
- Dân tộc, khuyết tật chỉ đọc qua `SensitiveLaborDataReader`: cần quyền `labor.sensitive_view` (chưa gán cho vai
  trò nào), lý do, căn cứ còn hiệu lực. Không ghi được nhật ký thì không trả dữ liệu.
- Màn hình: `/dashboard/reporting-periods` (gửi: `business_admin`, duyệt: `regulator`), `/dashboard/my-consents`,
  `/dashboard/paper-consents` (`consent.record`), `/dashboard/labor-profiles` (`labor.view`) — hai quyền sau gán cho
  `business_admin`; chỉ thấy người đã đồng ý cho tổ chức mình.
- Nhập/sửa hồ sơ: `/dashboard/labor-profiles/create` hoặc nạp CSV (`/dashboard/data-imports/labor`, `php artisan import:labor-profiles`), quyền
  `labor.manage`. Người lao động phải có đồng ý trước. Ô trống trong CSV = giữ nguyên giá trị cũ. Chưa nhận dân tộc
  vì chưa có danh mục.
- Các quyền lao động/kỳ báo cáo không tự động vào vai trò owner/admin/manager (`EXPLICIT_GRANT_ONLY`).
- Hồ sơ có nghề (đang làm, hoặc đang tìm nếu thất nghiệp) và xã nơi ở.
- `/dashboard/supply-demand`: cung – cầu theo nhóm nghề và theo xã. `labor.statistics` (`regulator`) xem toàn tỉnh,
  `labor.view` xem trong tổ chức mình. Nhóm dưới 5 người bị ẩn (`SmallCellGuard`, ngưỡng ở `config/reporting.php`);
  đừng thêm bộ lọc chéo nghề × xã vì sẽ trừ ngược ra được nhóm bị ẩn. Kỳ chưa chốt tính lúc xem.
- Chốt kỳ lưu luôn số tổng hợp (toàn tỉnh và từng tổ chức) vào `reporting_period_snapshots` + `_values`, trong cùng
  giao dịch. Chỉ lưu số đã ẩn nhóm nhỏ, không có dữ liệu cá nhân; không sửa, không xóa. Kỳ đã chốt luôn đọc bản này,
  nên vẫn tính cả người rút đồng ý sau khi chốt (quy tắc chờ Sở/pháp chế xác nhận trước khi mở rào `9999`).
- `/dashboard/recruitment-demands`: nhập nhu cầu tuyển dụng của tổ chức mình (`demand.manage`: `business_admin`,
  `org_manager`) và thẩm định (`demand.confirm`: `zone_manager`, `labor_department`). Người xác nhận phải khác người nhập
  hoặc sửa số lượng gần nhất (`entered_by`); dòng nạp bằng lệnh không có người nhập nên ai có quyền cũng xác nhận được.
- Phiếu giấy: chỉ cho người không có tài khoản; phiếu ký trước lần thay đổi gần nhất bị từ chối. Phiên bản điều
  khoản lấy từ `config/identity.php`, đang là `mau-tam-chua-duyet`, chờ Sở Nội vụ/pháp chế duyệt mẫu.

## Xóa danh tính sau khi rút đồng ý

`App\Services\IdentityEraser`, lệnh `identity:erase-withdrawn`, chạy 02:30 hằng đêm. **Đang tắt**: bật bằng `IDENTITY_ERASE_AFTER_DAYS` (số ngày chờ) sau khi đơn vị
triển khai duyệt thời hạn. Xem trước, không xóa gì: `php artisan identity:erase-withdrawn --dry-run --days=30`.

- Xóa: họ tên, ảnh, số định danh (cả bản mã hóa và mã băm). Giữ: phiếu đồng ý, yêu cầu rút, nhật ký, dòng hồ sơ lao động, số tổng hợp đã chốt.
- Chỉ xóa khi phiếu sau cùng đã bị rút, không còn căn cứ nào hiệu lực, và lần rút gần nhất đã quá số ngày chờ. Phiếu hết hạn, phiếu được thay hay rút một phần thì không tính.
- Bỏ qua người có tài khoản, người thuộc tổ chức, người có minh chứng, đánh giá hoặc Bản sao số. Lệnh có báo số người bị bỏ qua.
- Dòng hồ sơ còn năm sinh, xã, nghề nên ở xã nhỏ vẫn có thể đoán ra người. Hồ sơ kỳ đã chốt bị trigger khóa, muốn xóa cả phần này phải làm riêng.
- Xóa xong thì hệ thống không nhận ra người cũ: phiếu giấy ký **trước** ngày rút nếu nộp lại sẽ được nhận như phiếu của người mới. Cán bộ phải kiểm tra ngày trên phiếu.
- Bản sao lưu CSDL vẫn còn danh tính cho tới khi bản đó hết hạn lưu. Khôi phục bản cũ thì phải chạy lại lệnh này.

## Giới hạn đã biết

- Khóa kỳ nằm ở model. Câu `DB::table(...)->update()` hoặc SQL thẳng không bị chặn; code ghi hàng loạt phải tự
  gọi `ReportingPeriod::assertEditable()`.
- `campaign_participants.consented_at` chưa di dời sang `consents`.
- `ethnicity_code` chưa có danh mục dân tộc.
- `labor_profile_groups` chưa tạo: chưa có danh sách nhóm đối tượng chính thức.

## Trình độ, BHXH, nhu cầu học nghề

Các trường này nằm trong nhóm đồng ý "Thông tin lao động, việc làm". Mẫu điều khoản trình duyệt phải nêu rõ trình độ, bằng cấp, kỹ năng số,
BHXH và nhu cầu học nghề; đây là một phần của điều kiện mở rào `9999`.

## Vai trò theo địa bàn

| Vai trò | Thấy gì | Gán ở đâu |
|---|---|---|
| `ward_officer` (cán bộ xã) | Hồ sơ lao động có xã nơi ở thuộc xã được gán; phiếu đồng ý do mình ghi hoặc của người có hồ sơ trong xã | `user_wards` |
| `zone_manager` (BQL KCN) | Nhu cầu của tổ chức có `organizations.industrial_zone_id` thuộc KCN được gán | `user_industrial_zones` |
| `labor_department` (Sở Nội vụ) | Nhu cầu và số tổng hợp toàn tỉnh | không cần gán |

- `super-admin` không bị giới hạn theo tổ chức hay địa bàn. Dữ liệu nhạy cảm vẫn phải nêu lý do (break-glass, 30 phút) để có nhật ký; các quy tắc
  dữ liệu (rào `9999`, đồng ý, hai người khác nhau, kỳ đã chốt) áp dụng cho mọi tài khoản.
- Chưa được gán địa bàn thì không thấy gì. Mọi giới hạn nằm ở `App\Support\AreaScope`; màn hình mới có dữ liệu theo xã phải đi qua lớp này.
- Địa bàn thu hẹp thêm chứ không thay điều kiện đồng ý: cán bộ xã vẫn chỉ thấy người đã đồng ý cho tổ chức của mình.
- Chỉ quản trị hệ thống gán được các vai trò này; thay đổi địa bàn được ghi nhật ký (`user.areas_changed`). Cả ba phải bật MFA.
- Cán bộ xã chưa xem được bảng cung – cầu, vì bảng này chưa tách theo xã.
- Danh mục `industrial_zones` đang trống: chưa gán được BQL KCN cho tới khi có danh sách KCN chính thức.
- Menu Giai đoạn 2 (khung năng lực, quy tắc, chiến dịch, minh chứng, đợt đánh giá) ẩn bằng `config/navigation.php`; bật lại bằng `SHOW_PHASE_TWO_MENU=true`.

## Khóa kỳ đã chốt ở CSDL

- Trigger `*_closed_insert/update/delete` (migration `2026_12_30_120200`) chặn cả lệnh SQL ghi thẳng: kỳ báo cáo, hồ sơ lao động, nhu cầu và năng lực yêu cầu, ngành và thiết bị đào tạo, giá trị chỉ tiêu, bản đóng băng.
- Bảng mới có `period_id` thì thêm vào danh sách `tables()` bằng một migration mới.
- Không khóa `training_orders`: đơn đặt hàng còn chạy tiếp sau khi chốt. `import_batches` là nhật ký nạp file, cũng không khóa.
- Kỳ `MOCK-*` được miễn để gỡ được dữ liệu mẫu; màn hình không cho tạo mã này.
- Trigger không chặn được `TRUNCATE`, `DROP` hay người có quyền gỡ trigger. Quyền CSDL trên máy chủ thật phải giới hạn riêng.

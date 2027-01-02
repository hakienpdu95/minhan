# Chặng D: sẵn sàng vận hành, C7 và C8 (D0 đã code, D1 và D2 chưa)

Lập ngày 31/12/2026, sau khi đóng Đợt C (`9c08666`). Số đo dưới đây lấy trên bản sao tạm của `minhan`, MariaDB 10.6.23, máy phát triển, một người dùng.

## 0. Nhịp D0: vá trước khi thử tải (đã xong)

| Việc | Cách làm | Kiểm ở |
|---|---|---|
| Mật khẩu super-admin ghi trong seeder | Seeder chỉ tạo tài khoản đầu tiên từ `SYSTEM_ADMIN_EMAIL`, `SYSTEM_ADMIN_PASSWORD`; hoặc chạy `user:create-admin`. Production từ chối đăng nhập bằng mật khẩu mặc định (`DefaultPassword`, lưu dạng băm) | `SystemAdminAccountTest` |
| 4 tài khoản thử ngoài `@demo.test` | `DemoData::isSample()` dùng chung cho lớp chặn production và `accounts:lock-demo --all` | `SystemAdminAccountTest` |
| Kỳ `MOCK-*` đã chốt vẫn sửa được | Migration `2027_01_02_040100`: trigger khóa cả kỳ `MOCK-*`, chỉ mở trong lệnh gỡ dữ liệu mẫu (`SamplePeriods::unlocked`), từ chối trên production; production không tạo được kỳ `MOCK-*` | `SamplePeriodLockTest` |
| Nhãn "Đã xác thực an toàn" khi chưa quét | `FileScannerInterface`, hiện dùng `NoScanner`; nhãn "Đúng định dạng, chưa quét mã độc". Quét hỏng thì tệp nằm lại khu cách ly | `EvidenceScanTest` |
| Trang Chỉ số thiếu số chờ xác nhận | Dùng cùng câu với trang Cung – cầu | `OpenPeriodEstimateTest` |
| Đơn chưa tới hạn hiện 0% | Đơn chưa tới ngày cần và chưa xong thì chưa vào mẫu số; chỉ có đơn như vậy thì ghi "Chưa có đơn tới hạn (N đơn hạn trong kỳ)" | `CompetencyIndicatorTest` |
| Dò người qua chênh lệch ở kỳ chưa chốt | Làm tròn đến 5, xem 0.1 | `OpenPeriodEstimateTest` |
| Chép kỳ, xác nhận hàng loạt chờ nhau | `PeriodLock`, xem 0.2 | `PeriodConcurrencyTest` |

MFA đã gỡ hẳn theo quyết định của chủ dự án. Hệ quả: super-admin và các vai trò nhạy cảm chỉ còn mật khẩu và giới hạn số lần thử bảo vệ. Các cột `two_factor_*` trong `users` giữ nguyên, không dùng.

### 0.1 Làm tròn ở kỳ chưa chốt

Người xem ngoài đơn vị thấy số **người** làm tròn tới bội gần nhất của 5, kèm nhãn "≈ Ước tính, làm tròn đến 5"; tỷ lệ và phần còn thiếu tính từ số đã làm tròn. Nhóm dưới 5 vẫn ẩn trước khi làm tròn. Số cần tuyển, chỉ tiêu, số người trong đơn tuyển dụng do tổ chức khai nên giữ nguyên. Đơn vị xem số của mình và kỳ đã chốt vẫn là số đúng. Hạn mức đặt đơn cũng theo số đã làm tròn, để thông báo lỗi không làm lộ số thật.

Giới hạn phải chấp nhận:

- Ranh giới làm tròn cố định (7 thành 5, 8 thành 10). Ai xem liên tục và thấy số nhảy thì biết số thật vừa qua ranh giới, tức có thể suy ra một thay đổi 1 người đúng lúc đó.
- Số công bố lúc chốt là số đúng, nên so với lần xem cuối trước khi chốt vẫn biết phần lệch.
- Các ô làm tròn riêng nên cộng lại có thể lệch tổng vài đơn vị.

### 0.2 Khóa khi nhập liệu

Người nhập giữ khóa chia sẻ trên dòng kỳ. Chép kỳ và xác nhận hàng loạt giữ thêm khóa theo cặp kỳ và đơn vị (kèm xã, nếu người làm chỉ phụ trách một số xã), chờ tối đa 10 giây. Gửi duyệt, chốt kỳ, nộp phần của đơn vị và đặt đơn đào tạo vẫn khóa độc quyền dòng kỳ.

### 0.3 Đo chốt kỳ với 150 đơn vị

CSDL tạm trên máy phát triển, MariaDB 10.6.23, 150 đơn vị thêm, 15.717 hồ sơ, 6.664 nhu cầu tuyển.

| | Trước | Sau khi sửa |
|---|---|---|
| Dựng số của 1 đơn vị | 1,3 s | 0,05 s |
| Chốt kỳ | **202 s** (27.271 truy vấn) | **14,7 s** |

Ngưỡng: nginx trong `deploy.md` cắt ở 120 s, `max_execution_time` 30 s không tính thời gian chờ CSDL (PHP dùng 4 đến 6 s CPU), CSDL chờ khóa 50 s. Vậy bản cũ sẽ bị cắt ở quy mô này, và ai nhập liệu trong lúc đó bị lỗi chờ khóa.

Nguyên nhân: trước đây mỗi đơn vị đọc lại toàn bộ hồ sơ của kỳ hơn mười lần để lọc theo phiếu đồng ý. Nay `SupplyDemandReport::build` lấy danh sách người đã đồng ý cho đơn vị một lần rồi chỉ đếm trên đó; đơn vị quá 10.000 người vẫn lọc trong câu truy vấn như cũ. Đo lại với 75.000 hồ sơ ở D1; chỉ chuyển sang hàng đợi kèm trạng thái "đang chốt" nếu vẫn quá 30 giây.

## 1. D1: Vận hành và chịu tải

### 1.1 Thử tải 150 đơn vị

- **Công cụ:** k6 (chưa cài), gọi vào nginx + php-fpm, không dùng `artisan serve`. CSDL riêng `minhan_load_test`, dữ liệu giả lập do một lệnh sinh ra.
- **Dữ liệu:** 150 đơn vị × 500 hồ sơ = 75.000 hồ sơ mỗi kỳ, 2 kỳ; 50 đơn vị có bản tổng hợp khoảng cách, mỗi bản 100 người.

Số nền hiện tại:

| Thao tác | Khối lượng | Thời gian | Truy vấn |
|---|---|---|---|
| Chép kỳ trước (C4) | 279 hồ sơ | 1,54 s | 5.373 |
| Xác nhận hàng loạt | 231 hồ sơ | 0,29 s | 930 |
| Báo cáo cung – cầu | 1 phạm vi | 0,27 s | 36 |
| Tính 8 chỉ số | toàn hệ thống | 0,01 s | 7 |
| Lập `gap_summaries` | 20 người | 0,30 s | 834 |
| Chốt kỳ | 1 đơn vị có số | 1,37 s | 1.167 |

Nút thắt dự kiến (suy từ số nền, chưa đo ở quy mô lớn):

| # | Nút thắt | Vì sao | Hướng xử lý nếu đo đúng như vậy |
|---|---|---|---|
| T1 | ~~Chép kỳ và xác nhận xếp hàng~~ | Đã xử lý ở D0 (0.2) | Đo lại ở K2, K3 |
| T2 | Chép kỳ tốn khoảng 19 truy vấn mỗi hồ sơ | Kiểm đồng ý và ghi nhật ký từng dòng | Nạp trước đồng ý theo lô, nhật ký vẫn mỗi hồ sơ một dòng nhưng ghi gộp |
| T3 | Chốt kỳ trong một request | Đã sửa ở D0: 202 s còn 14,7 s với 150 đơn vị (0.3) | Đo lại ở K5; còn chậm mới dùng hàng đợi |
| T4 | Lập `gap_summaries` tốn khoảng 42 truy vấn mỗi người | Phân tích từng người | Nạp trước theo lô, hoặc hàng đợi khi quá 100 người |
| T5 | Bộ đệm InnoDB 128 MB, tối đa 151 kết nối | Cấu hình mặc định của máy này | Chỉnh theo RAM máy chủ thật, số tiến trình php-fpm phải nhỏ hơn số kết nối |

| Kịch bản | Tải | Đạt khi |
|---|---|---|
| K1 Nhập tay | 150 người, 10 phút | p95 dưới 1 s, lỗi dưới 0,1% |
| K2 Chép kỳ C4 | 150 đơn vị trong 2 phút, 500 hồ sơ mỗi lượt | p95 dưới 10 s; không lỗi chờ khóa; không hồ sơ trùng |
| K3 Xác nhận hàng loạt | 150 đơn vị trong 2 phút | p95 dưới 5 s; người nhập không tự xác nhận được |
| K4 Lập và chốt tổng hợp | 50 đơn vị cùng lúc | p95 dưới 10 s; không bản nào trùng phiên bản |
| K5 Chốt kỳ và 8 chỉ số | 1 lượt, trong khi 20 người đang nhập | Xong dưới 2 phút; lượt nhập sau khi chốt bị từ chối; tổng khớp truy vấn đối chiếu độc lập |
| K6 Xem trang điều hành, Chỉ số | 50 người, 10 phút | p95 dưới 2 s |

Đo trước, chỉ sửa nút thắt nào không đạt.

### 1.2 Kiểm thử bảo mật bằng request thật

Chạy trên máy chủ thử, đăng nhập thật (có CSRF, phiên), 2 đơn vị A và B. Kết quả là một bảng vai trò × đường dẫn, kiểm mã trả về **và** nội dung.

| Nhóm | Kiểm gì | Đạt khi |
|---|---|---|
| Quyền chéo đơn vị | `regulator`, `business_admin`, `org_manager`, `training_center` của A mở mọi trang và API có mã của B; đổi mã trên URL, trong thân request và `X-Organization-ID` | 403 hoặc 404, không lộ tên trong lỗi |
| Super-admin | Xem được mọi đơn vị, nhưng vẫn không qua được luật người gửi khác người duyệt, kỳ đã chốt, đồng ý | Bị từ chối ở tầng nghiệp vụ |
| Khóa tài khoản | Khóa giữa phiên, rồi dùng lại phiên, "ghi nhớ đăng nhập", token | Mất quyền ngay ở request kế tiếp |
| `SmallCellGuard` | Trang, API, Excel, PDF: thử trừ tổng cho từng ô, giữa các trang, giữa toàn hệ thống và từng dòng | Không suy ra nhóm 1–4 người |
| Cơ sở đào tạo | Đơn, thông báo, nhật ký, nội dung xuất file | Không có danh tính học viên |
| Tải file | Đường dẫn trực tiếp, mã file của minh chứng khác | 403 hoặc 404 |

**Chênh lệch dưới 5 người giữa hai lần xem.** Rủi ro lớn nhất là kỳ chưa chốt: xem trước và sau khi một người được xác nhận là biết người đó thuộc nhóm nào. Chỉ cho người xem ngoài đơn vị:

1. (Đã làm ở D0) Kỳ chưa chốt: số người làm tròn đến 5, tỷ lệ tính từ số đã làm tròn. Số đúng chỉ hiện sau khi chốt.
2. Hai kỳ đã chốt: giữ số đúng của từng kỳ; trang so sánh không in mức thay đổi 1–4 người mà ghi "thay đổi dưới 5".
3. Phần còn lại phải chấp nhận: người có cả hai báo cáo vẫn tự trừ được. Muốn chặn hẳn thì phải làm tròn cả số đã chốt, khi đó số công bố không khớp từng người.

### 1.3 Quét mã độc cho minh chứng

> **Đã quyết lại ngày 02/01/2027: không cài, không dùng ClamAV.** Thay bằng kiểm tệp trực tiếp (`AllowedMimeTypes`, `SafeEvidenceFile`): phần mở rộng trong danh sách và khớp định dạng thật, chặn html, svg, js, php, tệp chạy, macro; tên lưu là UUID ngoài thư mục public; tải xuống luôn kiểm quyền, kèm `attachment` và `nosniff`. Nhãn "Chưa quét virus tự động" giữ nguyên. Phần đề xuất dưới đây chỉ để tra cứu.

Hiện trạng: `ScanEvidenceFileJob` chỉ kiểm MIME từ nội dung, ghi kết quả "chưa quét" và giao diện nói đúng như vậy (từ D0). File đã nằm ngoài webroot (`storage/app/private`) và chỉ tải được qua kiểm quyền. Chưa giới hạn đuôi file lúc tải lên. Máy này chưa cài ClamAV.

Đề xuất: thêm `ClamAvScanner` cài `FileScannerInterface` đã có, khai ở `EvidenceServiceProvider`, chọn bằng `EVIDENCE_SCANNER`. Khi bật, bỏ `SkippedInPhase0` khỏi `EvidenceScanResult::allowsAccess()` trên production để tệp cũ chưa quét cũng bị giữ lại.

| | `clamav` (production) | `none` (phát triển) |
|---|---|---|
| Kết quả | `clean`, `infected`, `error` | `skipped`, nhãn "Chưa quét mã độc" |
| Tải, xem file | Chỉ khi `clean` | Chỉ với dữ liệu mẫu |
| Máy quét hỏng | Giữ ở khu cách ly, thử lại, báo quản trị; **không** cho qua | – |

Lớp bổ sung cho cả hai cách: MIME và đuôi phải khớp nhau; chỉ PDF, JPG, PNG, WebP, DOCX, bỏ `.doc` cũ; tối đa 20 MB mỗi file, 10 file mỗi lần; tên lưu ngẫu nhiên; thêm `X-Content-Type-Options: nosniff`; chỉ xem trước PDF và ảnh. File đã nhận trước đây về trạng thái chờ và quét lại. Giới hạn kích thước của clamd phải lớn hơn mức 20 MB.

**Đạt khi:** file thử EICAR bị chặn và không tải được; tắt ClamAV thì file nằm chờ; file đổi đuôi bị từ chối; production cấu hình `none` thì không cho tải lên.

### 1.4 Diễn tập khôi phục và cấu hình giống production

- [ ] Sao lưu CSDL **và** `storage/app/private` cùng thời điểm; `APP_KEY` cất riêng (mất khóa thì không giải mã được trường mã hóa)
- [ ] Khôi phục sang máy khác; ghi thời gian khôi phục (đề xuất dưới 1 giờ) và dữ liệu mất tối đa (24 giờ nếu sao lưu ngày, 15 phút nếu có binlog)
- [ ] So checksum từng bảng, đủ 82 trigger, mã băm Bản sao số 112/112
- [ ] Bật binlog rồi chạy lại cài mới và migration. Hiện binlog tắt; khi bật mà `log_bin_trust_function_creators` tắt, tài khoản thường không tạo được trigger, nên migration có thể dừng giữa chừng
- [ ] Khôi phục tới một thời điểm bằng binlog
- [ ] Thử sửa và xóa số của một kỳ đã chốt có mã thật: CSDL phải chặn, kể cả kỳ mã `MOCK-*`
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, cookie an toàn; mọi lệnh `sample:*` và seeder mẫu từ chối chạy
- [ ] Không còn tài khoản mẫu, mật khẩu mặc định, dữ liệu mẫu; tạo CSDL mới thay vì chép `minhan`
- [ ] `RealDataGate` vẫn đóng: nhập một số định danh thật dạng thử và bị từ chối, giá trị không xuất hiện trong log
- [ ] Hàng đợi, lịch chạy hằng ngày và cảnh báo khi hỏng đều hoạt động

**Đạt khi:** một người khác làm theo checklist, không cần hỏi, và mọi ô đều đạt.

## 2. D2: C7 và C8

### 2.1 C7: "Giữ việc & áp dụng kỹ năng sau đào tạo nâng cao"

Một bảng mới `training_followups`, mỗi học viên một dòng cho mỗi mốc:

| Cột | Ghi chú |
|---|---|
| `participant_id` | Khóa ngoại tới `training_order_participants` |
| `milestone_months` | Lấy từ `config('training.followup_months')`, mặc định 3, 6, 12; duy nhất theo học viên và mốc |
| `due_on` | Ngày hoàn thành đơn cộng số tháng; lưu lại để đổi cấu hình không làm đổi mốc cũ |
| `employment_state` | `same_unit`, `other_unit`, `not_working`, `unknown`; trống khi chưa ghi |
| `skill_applied` | `regular`, `partial`, `none`; chỉ có khi còn làm ở đơn vị |
| `recorded_by`, `recorded_at` | Cùng có hoặc cùng trống với `employment_state` |
| `is_synthetic` | `CHECK` chỉ nhận dữ liệu mẫu, như bảng học viên |

- Hoàn thành đơn thì sinh dòng cho học viên `completed`. Người thôi học, không đạt không theo dõi.
- Chỉ người quản lý của đơn vị đặt hàng ghi và xem. Đến hạn thì nhắc trong "Cần xử lý", thông báo chỉ có số lượng.
- Cơ sở đào tạo không thấy từng dòng; chỉ thấy tỷ lệ của cơ sở mình khi có từ 5 người và không trừ ngược được.
- Người rút đồng ý: không ghi thêm và không tính vào số tổng hợp.
- Số tổng hợp ở mỗi mốc: còn làm việc / đã ghi; áp dụng thường xuyên hoặc một phần / đã ghi; kèm độ phủ đã ghi / đến hạn. Xếp kỳ theo `due_on`.

**Giới hạn:** đơn tuyển dụng hiện chỉ có số lượng, không có danh sách học viên, nên C7 chỉ phủ đơn nâng cao. Vì học viên nâng cao đang có việc sẵn, số này đo **giữ việc và áp dụng kỹ năng**, không phải "tìm được việc sau đào tạo".

### 2.2 C8: mức hài lòng của đơn vị đặt hàng

Không thêm bảng, thêm 4 cột vào `training_orders`: `satisfaction_score` (1–5), `satisfaction_note` (tối đa 500 ký tự, không bắt buộc), `rated_by`, `rated_at`.

- Chỉ chấm khi đơn `completed`, mỗi đơn một điểm; sửa được và mỗi lần sửa ghi nhật ký. Dùng cho cả hai loại đơn.
- Người chấm thuộc đơn vị đặt hàng. Cơ sở đào tạo thấy điểm trung bình khi có từ 5 đơn đã chấm; **không** thấy ghi chú vì có thể chứa tên học viên.
- Số tổng hợp: điểm trung bình, tỷ lệ 4–5 điểm, số mẫu `n` (đơn đã chấm) và độ phủ đã chấm / đã hoàn thành. Xếp kỳ theo ngày cần như chỉ số hoàn thành đơn.
- Chấm theo đơn, không thêm phiếu theo kỳ: theo đơn đã đủ để cộng lên kỳ.
- Danh mục chỉ số hiện không có mã nào về hài lòng, nên C8 dùng mã tự đặt như `DON-DT`, ở trạng thái `tracking`.

**Đạt khi (C7 và C8):** `up -> down -> up` trên bản sao; test đổi mốc cấu hình, rút đồng ý, gộp người, cơ sở đào tạo không thấy danh tính, ẩn nhóm dưới 5, kỳ chốt không đổi số; cả hai có dữ liệu mẫu và lệnh gỡ.

## 3. Thứ tự

1. D0 (mục 0), đã xong.
2. D1.3 quét file và D1.2 kiểm bảo mật.
3. D1.1 đo tải, rồi sửa nút thắt không đạt.
4. D2 C7 và C8, sau đó chạy lại phần đo tải và quyền bị ảnh hưởng.
5. D1.4 diễn tập khôi phục, làm cuối trên đúng bản sẽ triển khai.

## 4. Đã chốt (31/12/2026)

| # | Quyết định |
|---|---|
| Q1 | Làm tròn đến 5 cho người xem ngoài đơn vị khi kỳ chưa chốt, có nhãn, vẫn ẩn nhóm dưới 5 |
| Q2 | **Không làm MFA**, gỡ phần đang có |
| Q3 | ~~ClamAV trên máy chủ~~ không dùng ClamAV (02/01/2027, xem 1.3); k6 chỉ trên máy thử; thu hẹp khóa trước khi đo |
| Q4 | C7 bản đầu chỉ cho đơn nâng cao |
| Q5 | C8 chấm 1–5 theo từng đơn `completed`, chỉ đơn vị đặt hàng chấm; cộng lên kỳ và cơ sở kèm số mẫu `n` |

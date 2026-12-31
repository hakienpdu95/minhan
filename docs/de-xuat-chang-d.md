# Chặng D: sẵn sàng vận hành, C7 và C8 (đề xuất, chưa code)

Lập ngày 31/12/2026, sau khi đóng Đợt C (`9c08666`). Số đo dưới đây lấy trên bản sao tạm của `minhan`, MariaDB 10.6.23, máy phát triển, một người dùng.

## 0. Vá trước khi thử tải (D0)

Tìm thấy khi kiểm Đợt C bằng request thật.

| # | Vấn đề | Đề xuất |
|---|---|---|
| V1 | `admin@system.local`, `super-admin@system.local` (super-admin) còn dùng mật khẩu ghi trong seeder, không bị chặn ở production, được miễn MFA | Production từ chối đăng nhập khi còn mật khẩu mặc định; tạo super-admin bằng lệnh nhập mật khẩu riêng; bắt buộc MFA, kèm mã khôi phục cho tình huống khẩn cấp |
| V2 | 3 tài khoản `@agroviet.test` và 1 tài khoản `nhanvien_test@…` có mật khẩu phổ biến, nằm ngoài `accounts:lock-demo --all` và ngoài lớp chặn production | Nhận diện tài khoản mẫu bằng danh sách đuôi email cộng danh sách tài khoản, dùng chung cho cả hai lớp |
| V3 | `regulator` phê duyệt công thức và chốt kỳ nhưng không thuộc nhóm bắt buộc MFA | Thêm vào `SENSITIVE_ROLES` |
| V4 | Trang Chỉ số không ghi số hồ sơ chờ xác nhận | Dùng lại câu của trang Cung – cầu (`ConfirmationTally::published`) |
| V5 | Đơn chưa tới ngày cần vẫn hiện 0% | Ghi thêm "N đơn chưa tới hạn"; khi mọi đơn chưa tới hạn thì hiện "Chưa tới hạn" thay cho 0% |

**Đạt khi:** mỗi dòng có test; trên `APP_ENV=production` không tài khoản mẫu hay mật khẩu mặc định nào đăng nhập được.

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
| T1 | Chép kỳ và xác nhận xếp hàng | Cả hai khóa **dòng kỳ** suốt giao dịch. 500 hồ sơ ước 2,8 s, 150 đơn vị cùng bấm ước 7 phút, trong khi CSDL chỉ chờ khóa 50 s, nên một số lượt sẽ lỗi | Đổi khóa kỳ sang khóa chia sẻ (chỉ chốt kỳ mới khóa độc quyền), thêm khóa theo đơn vị; chép theo lô 100 |
| T2 | Chép kỳ tốn khoảng 19 truy vấn mỗi hồ sơ | Kiểm đồng ý và ghi nhật ký từng dòng | Nạp trước đồng ý theo lô, nhật ký vẫn mỗi hồ sơ một dòng nhưng ghi gộp |
| T3 | Chốt kỳ trong một request | Lập bản chụp cho từng đơn vị: 150 × 0,27 s ước 41 s | Chạy bằng hàng đợi, có trạng thái "đang chốt", giữ nguyên một giao dịch |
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

Chạy trên máy chủ thử, đăng nhập thật (có CSRF, phiên, MFA), 2 đơn vị A và B. Kết quả là một bảng vai trò × đường dẫn, kiểm mã trả về **và** nội dung.

| Nhóm | Kiểm gì | Đạt khi |
|---|---|---|
| Quyền chéo đơn vị | `regulator`, `business_admin`, `org_manager`, `training_center` của A mở mọi trang và API có mã của B; đổi mã trên URL, trong thân request và `X-Organization-ID` | 403 hoặc 404, không lộ tên trong lỗi |
| Super-admin | Xem được mọi đơn vị, nhưng vẫn không qua được luật người gửi khác người duyệt, kỳ đã chốt, đồng ý | Bị từ chối ở tầng nghiệp vụ |
| MFA | Mọi route web và API với tài khoản nhạy cảm chưa bật MFA, gồm phiên cũ và token Sanctum | 403, trừ các trang dùng để bật MFA |
| Khóa tài khoản | Khóa giữa phiên, rồi dùng lại phiên, "ghi nhớ đăng nhập", token | Mất quyền ngay ở request kế tiếp |
| `SmallCellGuard` | Trang, API, Excel, PDF: thử trừ tổng cho từng ô, giữa các trang, giữa toàn hệ thống và từng dòng | Không suy ra nhóm 1–4 người |
| Cơ sở đào tạo | Đơn, thông báo, nhật ký, nội dung xuất file | Không có danh tính học viên |
| Tải file | Đường dẫn trực tiếp, mã file của minh chứng khác | 403 hoặc 404 |

**Chênh lệch dưới 5 người giữa hai lần xem.** Rủi ro lớn nhất là kỳ chưa chốt: xem trước và sau khi một người được xác nhận là biết người đó thuộc nhóm nào. Đề xuất, chỉ cho người xem ngoài đơn vị:

1. Kỳ chưa chốt: số người làm tròn đến 5, tỷ lệ tính từ số đã làm tròn. Số đúng chỉ hiện sau khi chốt.
2. Hai kỳ đã chốt: giữ số đúng của từng kỳ; trang so sánh không in mức thay đổi 1–4 người mà ghi "thay đổi dưới 5".
3. Phần còn lại phải chấp nhận: người có cả hai báo cáo vẫn tự trừ được. Muốn chặn hẳn thì phải làm tròn cả số đã chốt, khi đó số công bố không khớp từng người.

### 1.3 Quét mã độc cho minh chứng

Hiện trạng: `ScanEvidenceFileJob` chỉ kiểm MIME từ nội dung, ghi kết quả "bỏ qua", nhưng giao diện hiện **"Đã xác thực an toàn"**. File đã nằm ngoài webroot (`storage/app/private`) và chỉ tải được qua kiểm quyền. Chưa giới hạn đuôi file lúc tải lên. Máy này chưa cài ClamAV.

Đề xuất: một giao diện quét với hai cách chạy, chọn bằng `EVIDENCE_SCANNER`.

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
- [ ] Thử sửa và xóa số của một kỳ đã chốt có mã thật: CSDL phải chặn (mã `MOCK-*` được miễn để gỡ mẫu, nên production không được có kỳ `MOCK-*`)
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, cookie an toàn; mọi lệnh `sample:*` và seeder mẫu từ chối chạy
- [ ] Không còn tài khoản mẫu, mật khẩu mặc định, dữ liệu mẫu; tạo CSDL mới thay vì chép `minhan`
- [ ] `RealDataGate` vẫn đóng: nhập một số định danh thật dạng thử và bị từ chối, giá trị không xuất hiện trong log
- [ ] Hàng đợi, lịch chạy hằng ngày và cảnh báo khi hỏng đều hoạt động

**Đạt khi:** một người khác làm theo checklist, không cần hỏi, và mọi ô đều đạt.

## 2. D2: C7 và C8

### 2.1 C7: theo dõi sau đào tạo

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

- Chỉ chấm khi đơn `completed`, một lần, sửa được tới khi kỳ chốt. Dùng cho cả hai loại đơn.
- Người chấm thuộc đơn vị đặt hàng. Cơ sở đào tạo thấy điểm trung bình khi có từ 5 đơn đã chấm; **không** thấy ghi chú vì có thể chứa tên học viên.
- Số tổng hợp: điểm trung bình, tỷ lệ 4–5 điểm, độ phủ đã chấm / đã hoàn thành. Xếp kỳ theo ngày cần như chỉ số hoàn thành đơn.
- Chấm theo đơn, không thêm phiếu theo kỳ: theo đơn đã đủ để cộng lên kỳ.
- Danh mục chỉ số hiện không có mã nào về hài lòng, nên C8 dùng mã tự đặt như `DON-DT`, ở trạng thái `tracking`.

**Đạt khi (C7 và C8):** `up -> down -> up` trên bản sao; test đổi mốc cấu hình, rút đồng ý, gộp người, cơ sở đào tạo không thấy danh tính, ẩn nhóm dưới 5, kỳ chốt không đổi số; cả hai có dữ liệu mẫu và lệnh gỡ.

## 3. Thứ tự

1. D0 vá năm điểm.
2. D1.3 quét file và D1.2 kiểm bảo mật.
3. D1.1 đo tải, rồi sửa nút thắt không đạt.
4. D2 C7 và C8, sau đó chạy lại phần đo tải và quyền bị ảnh hưởng.
5. D1.4 diễn tập khôi phục, làm cuối trên đúng bản sẽ triển khai.

## 4. Cần quyết

| # | Câu hỏi | Đề xuất |
|---|---|---|
| Q1 | Làm tròn đến 5 với người xem ngoài đơn vị khi kỳ chưa chốt? | Có |
| Q2 | Super-admin bắt buộc MFA? | Có, kèm mã khôi phục |
| Q3 | ClamAV trên máy chủ, và cài k6 trên máy thử? | Có cả hai |
| Q4 | C7 chỉ cho đơn nâng cao ở v1? | Có; đơn tuyển dụng cần danh sách học viên và mục đích đồng ý riêng, để sau |
| Q5 | C8 chấm theo đơn, không theo kỳ? | Có |

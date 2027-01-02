# Phân nhóm chức năng và quy trình

Nguồn duy nhất của menu là `config/navigation.php`; `App\Support\Navigation` đọc file này. Menu chỉ ẩn/hiện, quyền thật do route và
policy chặn. Đổi nhóm không đổi đường dẫn, tên route, quyền hay vị trí code của module.

| Nhóm | Mục | Module / code |
|---|---|---|
| Tổng quan | Trang chủ, Trang điều hành (`docs/phan-he-trang-dieu-hanh-v1.md`), Chỉ số (`docs/de-xuat-dot-c.md`), Thông báo | `app/` |
| Của tôi | Đồng ý của tôi; Bản sao số của tôi, Phiếu đánh giá của tôi (GĐ2) | `app/`, `Twin`, `Appraisal` |
| Thu thập số liệu theo kỳ | Kỳ báo cáo, Phiếu đồng ý giấy, Hồ sơ lao động, Nhu cầu tuyển dụng, Dữ liệu đào tạo, Nạp từ file CSV, Nộp số liệu, Tiến độ thu thập, Đính chính số liệu, Cung – cầu lao động | `app/` |
| Kết nối đào tạo | Đặt hàng đào tạo (`docs/phan-he-ket-noi-dao-tao-v1.md`) | `app/` |
| Vị trí & khung năng lực | Vị trí việc làm, Tra cứu khung năng lực (công khai), Khung năng lực (danh sách, tạo khung bằng tay hoặc file, duyệt), Hồ sơ vị trí, Ứng viên (`docs/phan-he-ung-vien-v1.md`) | `RoleProfile`, `CompetencyFramework`, `app/` |
| Đánh giá & phát triển | (GĐ2) Nhân sự và vị trí, Minh chứng, Hàng chờ xác minh, Đợt đánh giá, Bản sao số trong đơn vị, Tổng hợp khoảng cách (xếp theo quy trình) | `Evidence`, `Appraisal`, `Twin`, `GapAnalysis` |
| Danh mục dùng chung | Nghề nghiệp, Kinh tế ngành, Ngành đào tạo, Trường, Chứng chỉ ngoại ngữ | `RoleProfile`, `app/` |
| Quản trị hệ thống | Tổ chức & Quan hệ, Tài khoản, Nhật ký hoạt động, Cài đặt đơn vị (GĐ2) | `Organization`, `User`, `ActivityLog` |

(GĐ2) = Giai đoạn 2 của Đề án, chỉ hiện khi đặt `SHOW_PHASE_TWO_MENU=true`.

Nhóm "Danh mục dùng chung" thu gọn, tự mở khi đang ở một trang của nhóm. Nhóm "Của tôi" ẩn với super-admin.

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

## Quy trình đánh giá và phát triển (GĐ2)

Thanh quy trình (`App\Services\AssessmentFlow`) nằm đầu các trang danh sách của quy trình, cùng ẩn hiện với menu Giai đoạn 2.

| Bước | Ai làm |
|---|---|
| 1. Đồng ý cho dùng Bản sao số | Người lao động ký hoặc tự đồng ý ở "Đồng ý của tôi"; `org_manager` ghi phiếu giấy của đơn vị mình |
| 2. Nộp minh chứng | Người lao động; `org_manager`, `assessor` nộp thay khi "Cài đặt đơn vị" cho phép |
| 3. Xác minh | `assessor` |
| 4. Đợt đánh giá: giao việc, chốt phiếu | `org_manager` |
| 5. Chấm phiếu | Người được giao |
| 6. Bản sao số | `org_manager`; người lao động xem của mình |
| 7. Tổng hợp khoảng cách: lập, chốt | `org_manager` |
| 8. Đặt đào tạo; học xong thì đánh giá lại (về bước 4) | `org_manager` |

Chấm vàng là việc của chính người đang xem; `AssessmentFlow::todos()` đưa đúng các việc đó vào "Cần xử lý" ở trang chủ, mỗi việc dẫn tới danh sách đã lọc. Super-admin không thấy số vì dữ liệu từng người phải nêu lý do mới mở được.

**Nhân sự và vị trí** (`/dashboard/people`, `App\Support\UnitPeople`): mọi người của đơn vị, kể cả người không có tài khoản. Lọc theo bước đầu tiên
còn thiếu (chưa có vị trí, chưa đồng ý, chưa nộp minh chứng); trang đợt đánh giá dẫn từng lý do vướng tới đúng bộ lọc. Ai có `consent.record_twin` xem được;
gán vị trí cho nhiều người cần thêm `users.manage`. Đổi vị trí chỉ ghi qua `MembershipSyncService::assignPosition()`: không đụng kết quả, phiếu, bản tổng hợp, đơn đã có; vị trí cũ nằm trong nhật ký.

**Thông báo** (`App\Services\AssessmentNotifier`, gọi từ controller): được giao phiếu, minh chứng cần bổ sung, có phiếu chờ chốt. Không ghi tên người, tên minh chứng hay điểm.

## Theo dõi tiến độ

`/dashboard/collection-progress` (`App\Services\CollectionProgress`) cho biết xã, doanh nghiệp, cơ sở đào tạo nào đã nộp số liệu của kỳ. Quyền:
`labor.statistics` hoặc `reporting_period.submit`; số toàn tỉnh.

- Phải nộp: mọi xã đang hoạt động; tổ chức có tài khoản `org_manager` (nhu cầu) hoặc `training_center` (đào tạo) đang hoạt động. Đây là quy ước tạm,
  **chờ Sở ban hành danh sách đơn vị phải nộp**.
- Với xã chỉ hiện "đã có / chưa nộp", không hiện số hồ sơ để tránh lộ nhóm nhỏ.
- Mục "Cần xử lý" ở Trang chủ (`App\Services\Dashboard\CollectionTodos`) lấy việc theo quyền của từng người trong hai kỳ đang nhập mới nhất và các kỳ chờ duyệt.

## Các trang nối với nhau thế nào

- **Kỳ đang làm** (`App\Support\CurrentPeriod`) dùng chung cho mọi trang của quy trình: chọn ở thanh quy trình hoặc theo `?period=`, được nhớ trong phiên.
  Chưa chọn thì lấy kỳ đang nhập đã bắt đầu gần nhất. Biểu mẫu ghi dữ liệu luôn gửi `period_id` của chính nó, không dựa vào kỳ đang nhớ.
- **Thanh quy trình** (`App\Services\PeriodFlow`) ghi mỗi bước còn việc gì, đếm đúng phạm vi người xem, và dẫn tới danh sách đã lọc sẵn.
- **Tỉnh và xã** luôn đi cùng nhau: dùng `<x-address-picker>` và `App\Rules\ProvinceOfWard`, hiển thị bằng `Ward::fullName()`. Chỉ lưu `ward_code`, vì mã xã đã xác định tỉnh.
- **Đường dẫn đầu trang** lấy tên và nhóm từ `config/navigation.php` (`App\Support\Breadcrumbs`); trang chi tiết đặt tên bản ghi bằng `@section('crumb', …)`.
- **Phiếu đồng ý** có ba trang: danh sách (`index`), ghi nhận (`create`), chi tiết (`show`, ghi nhật ký mỗi lần mở; rút lại đồng ý chỉ làm ở đây).
- **Phiếu đồng ý → hồ sơ lao động**: danh sách phiếu cho biết ai chưa có hồ sơ trong kỳ; nhập hồ sơ từ phiếu (`?consent=`) nên không gõ lại số định danh và số
  này không nằm trên đường dẫn. Lưu xong có nút sang người tiếp theo.
- **Nhu cầu tuyển dụng** có bốn trang: danh sách (`index`, xác nhận nhiều dòng), thêm (`create`), sửa (`edit`), chi tiết (`show`: xác nhận, hủy, đưa về dự
  kiến, lịch sử, sang đặt hàng đào tạo). Danh sách chỉ ghi tóm tắt, yêu cầu đầy đủ nằm ở trang chi tiết.
- **Dữ liệu đào tạo** (ngành đang dạy, thiết bị) cũng có bốn trang như nhu cầu tuyển dụng; xóa và mở lại chỉ làm ở trang chi tiết. Khối nguồn số liệu và
  lịch sử dùng chung: `partials/record-source`, `partials/record-history`.
- **Bản sao số** (`Modules\Twin\Support\TwinOverview`) nhìn theo người: danh sách mỗi người một dòng, chia ba nhóm (còn thiếu, chưa kết luận được, đáp ứng
  đủ); trang chi tiết đặt một năng lực cạnh các năng lực khác của người đó. Trang "Lịch sử phiên bản" riêng đã gỡ, lịch sử nằm ở trang chi tiết.
  Trang "Phân tích khoảng cách" từng người cũng đã gỡ vì trùng; phần tính toán giữ lại cho "Tổng hợp khoảng cách".
- **Danh sách** dùng Tabulator (`resources/js/pages/list-table.js`): máy chủ dựng từng trang, tìm và sắp xếp trên toàn bộ dữ liệu
  (`Concerns\ListsRecords`), nhớ trang và bộ lọc trên đường dẫn.
- **Cung – cầu → Đặt hàng đào tạo** giữ nguyên kỳ đang xem.

## Kiểm tra trước khi gửi duyệt

Trang Kỳ báo cáo (`App\Services\PeriodOverview`) là một bảng cho mọi kỳ, tìm theo tên hoặc mã, lọc theo năm và trạng thái; kỳ người xem phải xử lý xếp
trên cùng. Bấm vào một kỳ để mở trang chi tiết. Kỳ chưa chốt: từng loại số liệu đã thu bao nhiêu, bao nhiêu đơn vị đã nộp, còn cảnh báo gì
(`App\Services\PeriodChecklist`); gửi duyệt, trả lại và chốt làm ở đây, hộp xác nhận nhắc lại các điểm còn thiếu. Kỳ đã chốt: số toàn tỉnh lấy từ bản đã
lưu cố định, kèm liên kết xem và tải báo cáo. Số đếm là của toàn tỉnh, không nêu tên tổ chức; dưới ngưỡng nhóm nhỏ thì không nêu số người.
Trạng thái `nhap` hiển thị là "Đang nhập". Khi lập kỳ, chọn sẵn quý, nửa năm hoặc cả năm; kỳ đã có thì không gợi ý nữa.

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

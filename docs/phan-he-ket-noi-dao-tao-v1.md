# Kết nối đào tạo: đặt hàng

Bước 5 của Giai đoạn 2. Không gắn với người lao động cụ thể, nên không đụng rào dữ liệu thật `9999`.

## Đặt hàng đào tạo (`training_orders`)

Luồng: doanh nghiệp gửi → cơ sở đào tạo nhận hoặc từ chối (nêu lý do) → cơ sở ghi số người đã đào tạo khi hoàn thành.

| Quy tắc | Chi tiết |
|---|---|
| Căn cứ | Một nhu cầu tuyển dụng **đã xác nhận** của chính doanh nghiệp |
| Số người tối đa | Không quá phần nhu cầu chưa đặt, và không quá phần nghề đó còn thiếu trên toàn tỉnh sau khi trừ các đơn đã đặt |
| Nghề không thiếu | Không đặt được |
| Số toàn tỉnh bị ẩn vì ít người | Ghi "Không công bố", chỉ giới hạn theo nhu cầu của doanh nghiệp |
| Cơ sở nhận | Tổ chức khác, có ngành **đã được Sở xác nhận** dạy ra đúng nghề trong cùng kỳ |
| Lúc nhận đơn | Kiểm tra lại nhu cầu còn hiệu lực và chưa giảm |

"Còn thiếu" lấy từ bảng So khớp theo nghề của `SupplyDemandReport`. Kỳ đã chốt vẫn đặt hàng được, vì đó là lúc số liệu ổn định nhất.

Đơn hoàn thành chỉ chiếm số người thực sự đã đào tạo. Đặt 10 mà dạy được 3 thì đặt lại được 7.

Cơ sở đã nhận đơn thì nhu cầu làm căn cứ không đưa về dự kiến hay hủy được; phải hủy đơn trước.

## Đơn đào tạo nâng cao

Cho người đang làm, căn cứ là bản tổng hợp khoảng cách đã chốt chứ không phải nhu cầu tuyển dụng. Không theo kỳ, không tính vào "còn thiếu" toàn tỉnh.
Luồng: lập đơn → (duyệt nội bộ nếu đơn vị chọn) → cơ sở nhận → đang học → hoàn thành → tạo đợt đánh giá lại. Quy tắc: `docs/dac-ta-dot-b.md`.

- Cơ sở đào tạo chỉ thấy số người và năng lực cần học. Danh sách học viên chỉ đơn vị đặt hàng thấy.
- Cấp trên có quyền `training_order.oversee` thấy trạng thái từng đơn và số người ở mức tổng (ẩn nhóm ít người), không thấy số của từng đơn, ghi chú hay học viên.
- Học viên thôi học vẫn còn dòng kèm lý do, chỗ trả cho người khác.
- Số đã đào tạo do cơ sở khai. Lệch với số học viên hoàn thành thì trang đơn cảnh báo cho đơn vị đặt hàng.

| Mã trạng thái | Nghĩa |
|---|---|
| `draft`, `pending_internal_approval` | Nháp, chờ duyệt nội bộ: chỉ đơn vị đặt hàng thấy |
| `sent` | Chờ cơ sở trả lời |
| `accepted`, `in_progress` | Đã nhận, đang học |
| `completed`, `rejected`, `cancelled` | Hoàn thành, bị từ chối, đã hủy |

## Bảng theo dõi theo nghề

Ở đầu trang Đặt hàng đào tạo, chỉ hiện với người có `training_data.view` (Sở Nội vụ, super-admin). Tính bằng `TrainingOrderProgress`, không lưu bảng riêng.

| Cột | Cách tính |
|---|---|
| Còn thiếu | Cần tuyển (dự kiến và đã xác nhận) trừ người đang tìm việc, lấy từ bảng So khớp theo nghề; nhóm ít người ghi "Không công bố" |
| Đã đặt | Đơn chờ trả lời, đã nhận, hoàn thành |
| Cơ sở đã nhận | Đơn đã nhận, hoàn thành |
| Đã đào tạo | Số cơ sở ghi khi hoàn thành đơn |
| Vẫn còn thiếu | Còn thiếu trừ đã đào tạo, không xuống dưới 0 |

Kỳ chưa chốt: nếu người học xong lại khai là đang tìm việc thì có thể bị trừ hai lần, vì đơn không gắn với từng người.

## Quy tắc chung

- Người trả lời phải khác người gửi, và hai bên phải là hai tổ chức khác nhau. Chặn ở model và ở `CHECK` trong CSDL.
- Nội dung đã gửi thì không sửa. Chưa trả lời: bên gửi hủy được. Đã nhận: một trong hai bên hủy được, phải nêu lý do.
- Đơn chỉ hai bên và Sở Nội vụ (`training_data.view`) xem được.
- Đơn chờ trả lời hiện ở mục "Cần xử lý" trên Dashboard.

| Quyền | Vai trò |
|---|---|
| `training_order.place` | `org_manager`, `business_admin` |
| `training_order.approve` (duyệt nội bộ, khác người lập) | `org_manager`, `business_admin` |
| `training_order.oversee` (xem tổng hợp đơn nâng cao mọi đơn vị) | `labor_department` |
| `training_order.respond` | `training_center`, `business_admin` |

## Dữ liệu mẫu

`php artisan sample:training-exchange` (`--remove` để gỡ, gỡ trước `sample:pilot-positions`). Tạo 2 cơ sở đào tạo có tên kèm "(dữ liệu mẫu)", tài khoản
`training_center1@demo.test`, `training_center2@demo.test`, số liệu mang nguồn `MOCK`. Không chạy trên production.

`php artisan sample:upskilling` (chạy sau và gỡ trước `sample:core-twin`): 12 người kho, 3 cơ sở bồi dưỡng, khóa K1–K8, 1 bản tổng hợp, 2 đơn nâng cao.

## Chờ Sở quyết định (chưa viết vào code)

- Sở có phải duyệt đơn đặt hàng hay không. Hiện Sở chỉ xem.
- Hỗ trợ chi phí đào tạo, hợp đồng và mẫu đơn chính thức.

## Đã bỏ

Chia sẻ thiết bị thực hành giữa các cơ sở: đã làm thử rồi gỡ ngày 29/12/2026 theo quyết định của chủ dự án.

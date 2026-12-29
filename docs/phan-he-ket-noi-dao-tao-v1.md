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

## Quy tắc chung

- Người trả lời phải khác người gửi, và hai bên phải là hai tổ chức khác nhau. Chặn ở model và ở `CHECK` trong CSDL.
- Nội dung đã gửi thì không sửa. Chưa trả lời: bên gửi hủy được. Đã nhận: một trong hai bên hủy được, phải nêu lý do.
- Đơn chỉ hai bên và Sở Nội vụ (`training_data.view`) xem được.
- Đơn chờ trả lời hiện ở mục "Cần xử lý" trên Dashboard.

| Quyền | Vai trò |
|---|---|
| `training_order.place` | `org_manager`, `business_admin` |
| `training_order.respond` | `training_center`, `business_admin` |

## Dữ liệu mẫu

`php artisan sample:training-exchange` (`--remove` để gỡ, gỡ trước `sample:pilot-positions`). Tạo 2 cơ sở đào tạo có tên kèm "(dữ liệu mẫu)", tài khoản
`training_center1@demo.test`, `training_center2@demo.test`, số liệu mang nguồn `MOCK`. Không chạy trên production.

## Chờ Sở quyết định (chưa viết vào code)

- Sở có phải duyệt đơn đặt hàng hay không. Hiện Sở chỉ xem.
- Hỗ trợ chi phí đào tạo, hợp đồng và mẫu đơn chính thức.

## Đã bỏ

Chia sẻ thiết bị thực hành giữa các cơ sở: đã làm thử rồi gỡ ngày 29/12/2026 theo quyết định của chủ dự án.

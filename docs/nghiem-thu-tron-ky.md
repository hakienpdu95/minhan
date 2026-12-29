# Biên bản nghiệm thu trọn một kỳ số liệu

Ngày 29/12/2026, dữ liệu giả lập (`9999…`), kỳ thử riêng, đã xóa sau khi chạy. Kết quả: **đạt**, sau khi sửa 3 lỗi quy trình.

Chạy hai lớp: test tự động `tests/Feature/FullPeriodAcceptanceTest.php` (4 kịch bản, 484 phép kiểm) và chạy thật trên trình duyệt với 6 tài khoản (27 bước).

## Số liệu đối chiếu

21 hồ sơ (1 nhập tay, 20 nạp file), cần tuyển 24 (20 + 4), chỉ tiêu đào tạo 30.

| Chỉ số | Tính tay | Hệ thống |
|---|---|---|
| Đang làm việc / đang tìm việc | 7 / 14 | 7 / 14 |
| Tỷ lệ tìm việc | 66,7% | 66,7% |
| Nghề 7421: cần 20, tìm việc 8 | thiếu 12 | thiếu 12 |
| Nghề 2511: cần 4, tìm việc 6 | thừa 2 | thừa 2 |
| Đặt 12, dạy được 9 | còn thiếu 3 | còn thiếu 3 |

## Các bước

| Bước | Vai trò | Đã kiểm tra | Kết quả |
|---|---|---|---|
| 1. Lập kỳ | `business_admin` | Tạo được; trùng mã bị chặn; vai trò khác không tạo được | Đạt |
| 2. Đồng ý | `ward_officer` | 21 phiếu; số định danh thật bị chặn | Đạt |
| 3. Cung | `ward_officer` | Chưa đồng ý, xã khác, trùng người đều bị chặn | Đạt |
| 4. Cầu | `org_manager`, `labor_department` | Dòng của đơn vị khác bị loại; người nhập không tự xác nhận được | Đạt |
| 5. Đào tạo | `training_center`, `labor_department` | Đã xác nhận thì cơ sở không tự sửa | Đạt |
| 6. Đối chiếu | `labor_department`, `regulator` | Khớp số tính tay; doanh nghiệp không xem được | Đạt |
| 7. Gửi, trả lại, gửi lại, chốt | `business_admin`, `regulator` | Chờ duyệt và đã chốt thì mọi luồng nhập đều khóa; người gửi không tự chốt; rút đồng ý sau khi chốt không đổi số | Đạt sau khi sửa L3 |
| 8. Đặt hàng, kết quả | `org_manager`, `training_center`, `labor_department` | Không đặt quá phần thiếu; bấm gửi 3 lần cùng lúc chỉ ra một đơn | Đạt sau khi sửa L1, L2 |

## Lỗi tìm thấy, đã sửa

| Mã | Lỗi | Cách sửa |
|---|---|---|
| L1 | Lập kỳ mới xong, trang Đặt hàng đào tạo mở ra kỳ mới trống, đơn đang chờ của kỳ trước như biến mất | Mở kỳ mới nhất có đơn hoặc có nhu cầu đặt hàng được |
| L2 | Nhu cầu vẫn bị mở lại, hủy được dù cơ sở đã nhận dạy theo nhu cầu đó | Phải hủy đơn trước |
| L3 | Lý do trả lại kỳ chỉ nằm trong nhật ký, người gửi không đọc được và không được nhắc | Hiện ở trang Kỳ báo cáo và mục Cần xử lý |
| L4 | `php artisan test` không chạy được: `phpunit.xml` có mật khẩu CSDL cũ và thư mục module đã gỡ | Bỏ các dòng đó, đọc mật khẩu từ `.env` |

## Chưa kiểm tra

- Vai trò `zone_manager` và super-admin trong chuỗi này (có test riêng, không chạy liền chuỗi).
- Bước tự bật xác thực hai lớp lần đầu: tài khoản thử được bật sẵn.
- Tải lớn và nhiều người nhập cùng lúc, ngoài phép thử gửi đơn.
- Dữ liệu thật: rào chắn vẫn đóng.

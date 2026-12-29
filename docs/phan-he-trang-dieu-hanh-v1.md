# Trang điều hành cho lãnh đạo Sở và tỉnh (Module 7)

`/dashboard/executive-dashboard`, chỉ đọc. Quyền `labor.statistics` (`labor_department`, `regulator`) và super-admin.

`App\Services\ExecutiveOverview` chỉ ghép số mà các bảng khác đã công bố, không có bảng CSDL riêng:

| Phần | Nguồn |
|---|---|
| Bốn số chính, nghề thiếu nhiều nhất | `SupplyDemandReport` |
| Tiến độ thu thập | `CollectionProgress`, luôn tính tại thời điểm xem |
| Đặt hàng đào tạo | `TrainingOrderProgress`, chỉ tổng số, không nêu tên tổ chức |
| So sánh giữa các kỳ | Kỳ đang xem và tối đa 5 kỳ trước đó có số liệu; kỳ đã chốt đọc bản đóng băng |

Quy ước:

- Mặc định mở kỳ mới nhất **đã có số liệu**; kỳ vừa lập còn trống không hiện trong danh sách.
- "Còn thiếu" là tổng của các nghề đang thiếu. Không lấy nghề thừa bù nghề thiếu; nghề bị ẩn số thì không cộng và có ghi rõ.
- Số bị ẩn ở kỳ này hoặc kỳ trước thì không hiện mức tăng giảm.
- Số hồ sơ phụ thuộc mức độ thu thập, nên trang nhắc người xem dùng cả tỷ lệ khi so sánh.
- Không phải chỉ tiêu HPI. Công thức HPI chờ Sở chốt.

Dữ liệu mẫu: `php artisan sample:previous-period` tạo kỳ giả lập `MOCK-2026` đã chốt (`--remove` để gỡ).

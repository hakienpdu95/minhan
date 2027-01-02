# Thử tải 150 đơn vị

Chạy trên máy thử, không chạy trên máy chủ đang phục vụ. CSDL đang dùng chỉ được đọc; mọi thao tác ghi nằm ở `minhan_load_test`.

Cần: MariaDB, php-fpm 8.5, [k6](https://github.com/grafana/k6/releases), [caddy](https://github.com/caddyserver/caddy/releases), dữ liệu mẫu đã nạp (`DemoDataSeeder`, `sample:core-twin`, `sample:upskilling`).

```bash
tests/load/run.sh up          # dựng CSDL tạm: 150 đơn vị x 500 hồ sơ, 50 đơn vị x 100 người có Bản sao số
tests/load/run.sh carry       # 150 đơn vị chép kỳ trước trong 2 phút (-e SPREAD=60 để dồn vào 1 phút)
tests/load/run.sh confirm     # 150 đơn vị xác nhận hàng loạt (chạy sau carry)
tests/load/run.sh summaries   # 50 đơn vị lập bản tổng hợp cùng lúc
tests/load/run.sh views       # 50 người xem Chỉ số, Trang điều hành, Cung – cầu; lần đầu gồm cả lúc chưa ai tính số
tests/load/run.sh close       # gửi duyệt rồi chốt kỳ trong khi 20 người đang xem (chạy cuối, không lùi lại được)
tests/load/run.sh down        # tắt và xóa CSDL tạm
```

Chỉ đường dẫn công cụ bằng `K6=`, `CADDY=`, `PHP_FPM=`; số tiến trình PHP bằng `WORKERS=` (mặc định 20). Kết quả các lần đo: `docs/deploy.md`, mục "Thử tải và khôi phục sao lưu".

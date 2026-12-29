# Phân hệ Nguồn dữ liệu – Nhu cầu tuyển dụng – Chỉ tiêu (v1)

Trạng thái (29/12/2026): đã có schema, lệnh nạp và 31 mã HPI. Chưa có số liệu thật, chưa có màn hình.

## Bảng

| Bảng | Vai trò |
|---|---|
| `data_sources` | Ai cung cấp số liệu. |
| `import_batches` | Mỗi file nạp là một lô: checksum, ngày chốt, số dòng nhận/mới/cập nhật/trùng/lỗi. |
| `recruitment_demands` | Cầu theo tổ chức + nghề cấp 4-5 + xã + kỳ; `du_kien`/`da_xac_nhan`/`huy`. |
| `indicators`, `indicator_values` | Từ điển HPI; tử số/mẫu số gốc theo kỳ, tỉnh và chiều phân tổ. |

## Quy tắc nạp

- Cùng nguồn + kỳ + nội dung file đã nạp xong thì trả lại lô cũ. Lô còn dòng lỗi thì chạy lại được.
- Dòng lỗi bị bỏ qua và ghi số dòng + lý do; lỗi hệ thống hủy cả lô.
- Không tự chọn khi mâu thuẫn: nhu cầu đã xác nhận, hoặc nguồn khác báo số khác, thì dòng mới bị tính là lỗi.

```bash
php artisan import:recruitment-demands file.csv --source=MA_NGUON --period=MA_KY --cutoff=2027-06-30
```

CSV UTF-8, cột `tax_code,job_category_code,ward_code,quantity`. Mã xã đủ 5 số, kể cả số 0 ở đầu.

## Chỉ tiêu

- Hiện trạng và mục tiêu chép nguyên văn từ Đề án. Đề án không định nghĩa tử số/mẫu số, năm nền hay cơ quan
  chủ trì từng chỉ tiêu nên các cột này để trống.
- `indicator_values` chỉ ghi được sau `Indicator::approveFormula()` kèm văn bản phê duyệt. Đã có giá trị thì
  công thức bị khóa; đổi cách tính phải dùng mã mới. Áp dụng cho mọi mã, gồm HPI31.

## Lưu ý

- `RecruitmentDemand` bị giới hạn theo tổ chức; tổng hợp toàn tỉnh phải dùng `withoutTenant()`.
- Khóa kỳ nằm ở model (`BelongsToReportingPeriod`); câu SQL ghi hàng loạt không bị chặn.

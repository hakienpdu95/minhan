# Phân hệ Nguồn dữ liệu – Nhu cầu tuyển dụng – Chỉ tiêu (v1)

Trạng thái (29/12/2026): đã có schema, lệnh nạp, 31 mã HPI, màn hình nhu cầu tuyển dụng và dữ liệu đào tạo. Chưa có số liệu thật.

## Bảng

| Bảng | Vai trò |
|---|---|
| `data_sources` | Ai cung cấp số liệu. |
| `import_batches` | Mỗi file nạp là một lô: checksum, ngày chốt, số dòng nhận/mới/cập nhật/trùng/lỗi. |
| `recruitment_demands` | Cầu theo tổ chức + nghề cấp 4-5 + xã + kỳ; `du_kien`/`da_xac_nhan`/`huy`. |
| `training_offerings` | Ngành đang dạy theo tổ chức + kỳ: chỉ tiêu tuyển sinh, số tốt nghiệp, nghề ra làm (nếu xác định được). |
| `training_equipment` | Thiết bị thực hành theo tổ chức + kỳ: số lượng, số còn dùng được. |
| `indicators`, `indicator_values` | Từ điển HPI; tử số/mẫu số gốc theo kỳ, tỉnh và chiều phân tổ. |

## Quy tắc nạp

- Cùng nguồn + kỳ + nội dung file đã nạp xong thì trả lại lô cũ. Lô còn dòng lỗi thì chạy lại được.
- Dòng lỗi bị bỏ qua và ghi số dòng + lý do; lỗi hệ thống hủy cả lô.
- Không tự chọn khi mâu thuẫn: nhu cầu đã xác nhận, hoặc nguồn khác báo số khác, thì dòng mới bị tính là lỗi.

```bash
php artisan import:recruitment-demands file.csv --source=MA_NGUON --period=MA_KY --cutoff=2027-06-30
```

CSV UTF-8. File mẫu: `docs/mau-nap-csv/nhu-cau-tuyen-dung.csv`, `docs/mau-nap-csv/ho-so-lao-dong.csv` (số `9999…` là giả lập).
Mã xã đủ 5 số, kể cả số 0 ở đầu. Cột chi tiết (lương, trình độ, kỹ năng…) có thể bỏ; ô trống = giữ nguyên giá trị đang lưu;
tên cột lạ thì từ chối cả file.

### Nạp trên web

`/dashboard/data-imports/{demands|offerings|equipment|labor}`: tải file mẫu → chọn kỳ nháp và file → xem trước → ghi → xem lịch sử.

- Xem trước chạy đúng phần nạp thật trong một transaction rồi hủy (`App\Services\Import\WebImport`), nên không lệch với luật khi ghi.
- File chờ ghi được mã hóa ở `storage/app/private/imports`, chỉ người tải lên mở được, xóa khi ghi, khi hủy hoặc sau 60 phút.
- Tối đa 2.000 dòng mỗi file. File lớn hơn thì tách ra hoặc dùng lệnh `import:*`.
- Nhận cả dấu phẩy và dấu chấm phẩy (Excel cài tiếng Việt lưu bằng dấu chấm phẩy).

| Loại file | Quyền | Phạm vi |
|---|---|---|
| Nhu cầu tuyển dụng | `demand.manage` | Mọi dòng phải mang mã số thuế của tổ chức mình |
| Ngành đang dạy, thiết bị | `training_data.manage` | Mọi dòng phải mang mã số thuế của tổ chức mình |
| Hồ sơ lao động | `labor.manage` | Người đã đồng ý cho tổ chức mình; cán bộ xã chỉ ghi hồ sơ của xã được gán |

- Super-admin nạp được cho mọi tổ chức và chọn được nguồn số liệu; hồ sơ lao động vẫn phải nêu lý do truy cập trước.
- Lịch sử: tổ chức thấy lô của mình (`import_batches.organization_id`), cán bộ xã chỉ thấy lô do mình nạp. Lô không gắn tổ chức chỉ super-admin thấy.
- Rào `9999`: file có số định danh thật bị từ chối ngay khi tải lên, không lưu tạm.
- Hồ sơ lao động đã nhập tay mà file mang số khác thì tính là dòng lỗi, không ghi đè.

## Trường chi tiết và nơi lấy dữ liệu

| Trường | Lấy từ / đối chiếu với |
|---|---|
| Cung: `qualification_level` | `EducationLevel` của danh mục ngành, thêm "chưa qua đào tạo" và "qua đào tạo, không bằng cấp" vì Đề án tính riêng hai tỷ lệ |
| Cung: `academic_major_id`, `training_major_id` | `academic_majors` (ngành cấp 3; nghề muốn học từ sơ cấp đến cao đẳng) |
| Cung: `digital_skill_level` | Tự khai. Không lấy từ Bản sao số: `twin_state_nodes` cần tài khoản và minh chứng đã xác minh |
| Cầu: `min_qualification_level` | Gợi ý từ `job_categories.administrative_skill_level` (QĐ 34/2020), người nhập sửa được |
| Cầu: năng lực (`recruitment_demand_competencies`) | `competencies` đang hiệu lực; gợi ý và mức tối thiểu chép từ hồ sơ vị trí (`role_profile_competencies`) của nghề |
| Cầu: `required_skills` | Chữ tự do, cho phần chưa có trong khung năng lực |

- Không dùng `user_credentials` cho bằng cấp: bảng này bắt buộc có tài khoản đăng nhập, còn người được điều tra thường không có.
  Khi làm phần nộp văn bằng, có thể lấy từ đó sang hồ sơ vì cùng trỏ về `academic_majors`.
- Danh mục năng lực hiện chỉ có dữ liệu demo; khung kỹ năng chính thức chờ Sở duyệt.
- Mỗi tổ chức + nghề + xã + kỳ chỉ có một dòng nhu cầu, nên một mức lương và một thời điểm cần người.
- `/dashboard/supply-demand` hiện trình độ, kỹ năng số, BHXH, nhu cầu học nghề, và so đào tạo với nhu cầu. Lương, năng lực và thời điểm cần người chưa lên bảng.
- Tỷ lệ qua đào tạo và có bằng cấp tính trên lực lượng lao động đã khai trình độ, cùng công thức HPI06, HPI07 (`docs/de-xuat-dot-c.md`). Cần ô đang bị ẩn thì không công bố.
- Các số này được lưu khi chốt kỳ (`dimension`: `qualification`, `digital`, `insurance`, `wants`, `training_jobs`, `training_fields`).
  Ở hai bảng đào tạo, `value` null của `quota`, `graduates` nghĩa là chưa có số liệu, không phải bị ẩn.

## Dữ liệu cơ sở đào tạo (`/dashboard/training-data`)

```bash
php artisan import:training-data offerings docs/mau-nap-csv/nganh-dang-day.csv --source=MA_NGUON --period=MA_KY --cutoff=2027-06-30
php artisan import:training-data equipment docs/mau-nap-csv/thiet-bi-thuc-hanh.csv --source=MA_NGUON --period=MA_KY --cutoff=2027-06-30
```

- Ngành là FK tới `academic_majors` cấp 3. Trình độ đã nằm trong ngành nên không lưu riêng; cùng tên ngành ở hai trình độ là hai dòng.
- Số trống nghĩa là chưa có số liệu, khác với 0. Số tốt nghiệp được phép lớn hơn chỉ tiêu vì thuộc khóa tuyển trước.
- Một ngành có thể ra nhiều nghề, nhưng mỗi dòng chỉ gắn một nghề chính. Dòng chưa gắn nghề không so được với nhu cầu tuyển dụng.
- Chưa có danh mục thiết bị chuẩn nên tên thiết bị là chữ tự do, phân biệt dấu, bỏ qua khác biệt khoảng trắng và chữ đầu.
- Quyền: `training_data.manage` (`training_center`, `business_admin`) nhập và sửa trong tổ chức mình; `training_data.view` (`labor_department`)
  xem toàn tỉnh; `training_data.confirm` (`labor_department`) xác nhận và mở lại. Super-admin làm được tất cả, trừ xác nhận dòng do chính mình nhập. Không giới hạn loại tổ chức vì Đề án có cả cơ sở đào tạo nội bộ của doanh nghiệp.
- Mỗi dòng ở trạng thái `cho_xac_nhan` hoặc `da_xac_nhan`. Người xác nhận phải khác người nhập hoặc sửa gần nhất (model và `CHECK` trong CSDL).
  Dòng đã xác nhận không sửa, xóa hay nạp đè được cho đến khi Sở Nội vụ mở lại.
- Bảng cung – cầu chỉ tính ngành đã xác nhận và ghi rõ đã tính bao nhiêu ngành. Kỳ chốt trước khi có bước này vẫn hiện số tự khai, có ghi chú.
- Kỳ đã gửi duyệt hoặc chốt thì không sửa, xóa được.
- Đây là số tổng hợp của tổ chức, không có dữ liệu cá nhân, nên không thuộc phạm vi rào `9999`.

## Chỉ tiêu

- Hiện trạng và mục tiêu chép nguyên văn từ Đề án. Đề án không định nghĩa tử số/mẫu số, năm nền hay cơ quan
  chủ trì từng chỉ tiêu nên các cột này để trống.
- `indicator_values`: tám chỉ số hệ thống tự tính được lưu lúc chốt kỳ, dạng `tracking` khi công thức chưa duyệt (`docs/de-xuat-dot-c.md`).
  Mã khác chỉ ghi được sau `Indicator::approveFormula()` kèm văn bản phê duyệt. Đã có giá trị theo công thức được duyệt thì
  công thức bị khóa; đổi cách tính phải dùng mã mới. Áp dụng cho mọi mã, gồm HPI31.

## Lưu ý

- `RecruitmentDemand` bị giới hạn theo tổ chức; tổng hợp toàn tỉnh phải dùng `withoutTenant()`.
- Khóa kỳ nằm ở model (`BelongsToReportingPeriod`); câu SQL ghi hàng loạt không bị chặn.

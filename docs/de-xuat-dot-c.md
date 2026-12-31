# Đề xuất Đợt C: 8 chỉ số ưu tiên

Trạng thái: chờ duyệt, chưa viết code. Bổ sung cho `docs/dac-ta-dot-a.md` mục 8 theo cấu trúc bảng và mã trạng thái sau Đợt B.

## 1. Công thức

"Hồ sơ" là `labor_profiles` lấy qua `LaborProfile::counted()`: đã xác nhận, mỗi người một lần. "Lực lượng lao động" (LLLĐ) là hồ sơ có `employment_status` là `employed` hoặc `unemployed`.

| Chỉ số | Tử số | Mẫu số | Nguồn |
|---|---|---|---|
| HPI06 Qua đào tạo | LLLĐ có `qualification_level` khác `untrained` | LLLĐ đã khai `qualification_level` | `labor_profiles` |
| HPI07 Có bằng cấp, chứng chỉ | Như HPI06, bỏ thêm `trained_uncertified` | Như HPI06 | `labor_profiles` |
| HPI09 Kỹ năng số cơ bản, tự khai | LLLĐ có `digital_skill_level` là `basic` hoặc `advanced` | LLLĐ đã khai `digital_skill_level` | `labor_profiles` |
| HPI23 Thất nghiệp | `unemployed` | `employed` + `unemployed` | `labor_profiles` |
| HPI25 Cân bằng cung – cầu | Σ `quantity` của nhu cầu `da_xac_nhan` | Số người `unemployed` | `recruitment_demands`, `labor_profiles` |
| HPI14 Đạt mức tối thiểu | Người có mọi năng lực bắt buộc từ `min_level` | Người đã có kết quả ở mọi năng lực bắt buộc | Lúc chốt `gap_summaries` |
| HPI31 Khoảng cách kỹ năng | Σ `MAX(0, target_level − level_value) × people_count` | Σ `target_level × people_count` | `gap_summary_items`, `gap_summary_item_levels` |
| Hoàn thành đơn đào tạo | Σ `MIN(trained_quantity, quantity)` của đơn `completed` | Σ `quantity` của đơn `accepted`, `in_progress`, `completed` | `training_orders`, `needed_by` nằm trong kỳ |

- **HPI25** là tỷ số, không phải %: 1 là cân bằng, trên 1 là thiếu người. Đề án không ghi đơn vị. Số chung có thể cân bằng trong khi từng nghề lệch, nên luôn kèm bảng So khớp theo nghề.
- **HPI14, HPI31** lấy bản tổng hợp `finalized` mới nhất của mỗi vị trí có `finalized_at` không sau ngày cuối kỳ. Bản này bất biến nên tính lại lúc nào cũng ra cùng số. Người giữ hai vị trí được tính ở cả hai.
- **HPI31** không gồm người chưa đủ dữ liệu hoặc cần xác minh lại, vì bảng cấp đã bỏ họ.
- **Hoàn thành đơn** tách hai dòng `recruitment` và `upskilling`, không cộng chung. Đơn đã nhận nhưng quá hạn chưa xong tính 0 người đã đào tạo. Hiện riêng: số đơn `cancelled` sau khi nhận (`responded_at` có giá trị), và đơn tuyển dụng không ghi `needed_by`. Không tính `draft`, `pending_internal_approval`, `sent`, `rejected`.

Thử trên bản sao tạm của CSDL, toàn dữ liệu giả lập, chỉ để kiểm công thức tính được:

| Chỉ số | MOCK-2027 |
|---|---|
| HPI06 | 219/245 = 89,4% (nếu mẫu số là mọi hồ sơ: 249/279 = 89,2%) |
| HPI07 | 193/245 = 78,8% |
| HPI09 | 191/245 = 78,0% |
| HPI23 | 30/245 = 12,2% |
| HPI25 | 122/30 = 4,07 (nếu tính cả nhu cầu dự kiến: 422/30 = 14,07) |
| HPI14, vị trí kho | 10/16 = 62,5% |
| HPI31, vị trí kho | 21/219 = 9,6% |
| Hoàn thành đơn | Tuyển dụng 0/15, nâng cao 0/5, chưa đơn nào xong |

## 2. Độ phủ, hiện cạnh từng số

| Chỉ số | Độ phủ |
|---|---|
| HPI06, 07, 09 | Người đã khai trên LLLĐ |
| HPI23 | Hồ sơ đã khai tình trạng việc làm trên hồ sơ đã xác nhận, và hồ sơ đã xác nhận trên hồ sơ đã nhập |
| HPI25 | Nhu cầu đã xác nhận trên tổng nhu cầu (dự kiến và đã xác nhận) |
| HPI14 | Người đủ kết quả trên người trong bản tổng hợp; số vị trí có bản tổng hợp trên số vị trí có hồ sơ đang hiệu lực |
| HPI31 | Cặp (người, năng lực) có kết quả trên tổng số cặp |
| Hoàn thành đơn | Đơn có ngày cần trên đơn đã nhận |

Độ phủ thấp thì ghi rõ "chưa đại diện", ngưỡng đặt trong `config/reporting.php`. Bản tổng hợp chỉ đếm người đã đồng ý, nên HPI14 và HPI31 không đại diện cho người chưa đồng ý.

## 3. Ẩn nhóm dưới 5

- Mỗi tỷ lệ là một cột chia hai phần (tử, mẫu trừ tử), đưa qua `SmallCellGuard`. Một phần có 1–4 người thì ghi "Không công bố" và ẩn cả tỷ lệ, vì mẫu số cộng tỷ lệ là suy ra được.
- HPI06 và HPI07 chung mẫu số, hiệu của chúng là số người học mà không có bằng. Ẩn chung một cột ba phần: chưa qua đào tạo, không bằng, có bằng.
- Khi chia theo xã hoặc theo đơn vị thì ẩn bổ sung theo cả cột, như bảng cung – cầu.
- HPI25: số người tìm việc dưới 5 thì ẩn cả tỷ số.
- HPI31 không phải số người, nên ẩn khi vị trí có dưới 5 người, hoặc khi số người dưới mục tiêu là 1–4.
- Lưu số thật, ẩn ở máy chủ trước khi ra trang, JSON hoặc file.

## 4. Sửa schema hay chỉ cần truy vấn

| Chỉ số | Schema | Việc |
|---|---|---|
| HPI06, 07, 09, 23, 25 | Không | Service và giao diện |
| HPI31 | Không | Service và giao diện |
| Hoàn thành đơn | Không | Service và giao diện. Đề án không có mã cho chỉ số này nên thêm một dòng vào `indicators` (file JSON nguồn) |
| HPI14 | **Có** | Bảng cấp đếm theo từng năng lực, không biết một người có đạt đủ mọi năng lực hay không. Thêm vào `gap_summaries` hai cột `people_assessed`, `people_meeting_min`, đếm lúc chốt. Bản chốt trước đó để trống và hiện "chưa tính" |
| Lưu kết quả khi chốt kỳ | **Có, nhỏ** | `indicator_values` đã có tử, mẫu, kỳ, tỉnh và chiều chia (đơn vị dùng `dimension_type = organization`). Thêm hai cột độ phủ |

**Kỳ đã chốt trước Đợt C:** bản đóng băng chỉ lưu từng chiều riêng, không lưu trình độ hay kỹ năng số của riêng LLLĐ. Vì vậy HPI06, 07, 09 của kỳ đó không tính lại được đúng công thức; HPI23 và HPI25 thì được nếu ô cần dùng không bị ẩn. Không tính lại từ hồ sơ.

**Chặn sẵn có:** `indicator_values` không nhận giá trị khi chỉ số chưa có văn bản duyệt công thức (`Indicator::approveFormula`). Trước khi có văn bản, trang chỉ tính trực tiếp và ghi "Số theo dõi, chưa phải HPI chính thức", không lưu.

## 5. Màn hình và quyền

Một trang "Chỉ số" cạnh Trang điều hành, mỗi chỉ số một dòng: số, độ phủ, mục tiêu Đề án, công thức. Cấp trên (`labor.statistics`) xem toàn bộ; đơn vị xem HPI14, HPI31 và hoàn thành đơn của chính mình bằng số thật.

## 6. Cần quyết

1. **Mẫu số HPI06, 07, 09:** đề xuất LLLĐ. Trang cung – cầu đang tính trên mọi hồ sơ đã khai, nên hai nơi sẽ lệch nhau; đề xuất đổi trang đó theo.
2. **HPI25:** đề xuất chỉ tính nhu cầu đã xác nhận.
3. **HPI14 toàn tỉnh:** đề xuất cộng tử và mẫu của mọi vị trí, không lấy trung bình các tỷ lệ.
4. **Hoàn thành đơn:** đề xuất xếp kỳ theo ngày cần, không theo ngày hoàn thành, để đơn trễ hạn không biến mất khỏi mẫu số.
5. **Công thức chính thức:** ai ký văn bản duyệt để mở `approveFormula`.

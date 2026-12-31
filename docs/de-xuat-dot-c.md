# Đợt C: 8 chỉ số ưu tiên

Trạng thái: đã chốt quyết định ngày 31/12/2026 (mục 6) và đã làm trên nhánh `feature/dot-c-chi-so` (mục 7); mục 1–5 là bản đề xuất ban đầu. Bổ sung cho `docs/dac-ta-dot-a.md` mục 8 theo cấu trúc bảng và mã trạng thái sau Đợt B.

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
| Hoàn thành đơn đào tạo | Σ `MIN(trained_quantity, quantity)` của đơn `completed` | Σ `quantity` của đơn `accepted`, `in_progress`, `completed` | `training_orders`, `needed_by` nằm trong kỳ. Từ D0: đơn chưa tới `needed_by` mà chưa xong thì chưa vào mẫu số |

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

## 6. Quyết định đã chốt (31/12/2026)

Chỗ nào ở các mục trên khác với mục này thì theo mục này.

1. **HPI06, 07, 09:** mẫu số là lực lượng lao động; trang cung – cầu đổi theo cùng mẫu số. Chỉ hồ sơ đã xác nhận, người đã gộp tính một lần. Hiện độ phủ: số chưa khai trên tổng lực lượng lao động.
2. **HPI25:** chỉ nhu cầu đã xác nhận. Nhu cầu dự kiến là dòng tham khảo riêng. Không có người tìm việc thì ghi `N/A`. Giao diện ghi cách đọc: 4,07 là khoảng 4 chỗ cần tuyển cho mỗi người đang tìm việc.
3. **HPI14, HPI31 toàn hệ thống:** cộng tử và cộng mẫu, từ bản tổng hợp chốt mới nhất của mỗi đơn vị và vị trí. Người "cần xác minh lại" không vào mẫu số, chỉ vào độ phủ. Ghi nhãn "tính theo lượt đánh giá vị trí". Ẩn sao cho không lấy tổng trừ các dòng đang hiện ra được nhóm dưới 5.
4. **Hoàn thành đơn:** xếp kỳ theo ngày cần. Loại đơn chờ duyệt, từ chối, hủy; số hủy ghi riêng. Tách hoàn thành đúng hạn và sau hạn. Kiểm trường hợp học viên `dropped_out` trên đơn đã hoàn thành.
5. **Lưu khi chốt kỳ:** luôn lưu giá trị và hai cột độ phủ vào `indicator_values`, kèm trạng thái công thức: `tracking` ("Số theo dõi, công thức chưa phê duyệt chính thức") hoặc `approved` (có người duyệt và `approval_ref`). Vai trò duyệt cấu hình được. Báo cáo chính thức mặc định chỉ lấy `approved`; màn hình điều hành xem được `tracking` kèm nhãn. Thay cho việc chặn lưu ở mục 4. Kỳ chốt trước Đợt C không điền bù, ghi "Chưa lưu đủ chi tiết để tính".
6. **Nhãn:** dùng "Toàn hệ thống", "Toàn đơn vị", "Toàn tỉnh" theo ngữ cảnh; tách số đã kiểm chứng và số mẫu.

## 7. Đã làm

| Việc | Ở đâu |
|---|---|
| Câu chữ công thức, cách đọc, tên độ phủ | `App\Support\IndicatorFormulas`, nguồn duy nhất |
| Tính số thật | `App\Services\IndicatorCalculator` |
| Lưu lúc chốt kỳ, ghi nhận phê duyệt | `App\Services\IndicatorRecorder`, gọi trong `ReportingPeriod::approve()` trước khi đổi trạng thái |
| Ẩn nhóm ít người, đưa ra trang và file | `App\Services\IndicatorBoard`, nơi duy nhất |
| Trang **Chỉ số**, nhóm Tổng quan | `backend.indicators.index` |

**Schema**

- `gap_summaries`: `people_assessed`, `people_meeting_min` (HPI14). `CHECK` bắt hai cột cùng có hoặc cùng trống, và đạt ≤ đủ kết quả ≤ số người. Bản chốt trước đó để trống, trang ghi rõ số bản chưa tính.
- `indicator_values`: `covered_count`, `population_count`, `formula_status`, `approval_ref`, `approved_by`, `is_synthetic`, `details` (số thành phần). `indicators`: `formula_approved_by`, `formula_approved_at`. `CHECK` bắt `approved` phải có đủ văn bản và người duyệt.
- Danh mục thêm chỉ tiêu `DON-DT` và nguồn `HE-THONG`. Quyền mới `indicator.approve`, mặc định cho `regulator` vì vai trò này đang duyệt chốt kỳ; đổi vai trò trong `config/permissions.php`.
- `down()` từ chối lùi khi đã có giá trị kèm độ phủ, vì bỏ cột là mất số không dựng lại được.

**Luật cần nhớ**

- Trang Cung – cầu: hai bảng Trình độ và Kỹ năng số chuyển hẳn sang lực lượng lao động, lưu dưới tên `lf_qualification`, `lf_digital`. Không công bố cùng lúc cả hai kiểu chia, vì trừ nhau là ra nhóm nhỏ ngoài lực lượng lao động. Năm chỉ số HPI06, 07, 09, 23, 25 lấy từ đúng các ô trang này đang hiện (gồm cả đính chính), nên hai trang không lệch.
- HPI14, HPI31: mỗi vị trí hiện hoặc ẩn cả dòng (`SmallCellGuard::protectRows`): tổng trừ các dòng đang hiện luôn là số gộp của ít nhất hai dòng và không có ô 1–4 người. HPI31 chỉ biết số người theo từng năng lực, nên xét năng lực có nhiều người thiếu nhất.
- Chưa chặn việc so hai lần xem hay hai kỳ để thấy chênh lệch dưới 5 người ở số tổng, giống các bảng thống kê lao động khác.
- Phê duyệt áp dụng cho kỳ chốt từ sau lúc ghi nhận. Kỳ đã chốt giữ trạng thái cũ vì CSDL khóa. Sửa câu chữ công thức trong mã nguồn thì phê duyệt cũ hết hiệu lực.
- Đơn đào tạo lấy `trained_quantity` do cơ sở khai, không đếm học viên, nên người thôi học không gây tính trùng. Học viên đã có kết quả học thì không ghi thôi học được nữa.
- Báo cáo Excel/PDF chỉ lấy chỉ số `approved` lúc chốt kỳ.

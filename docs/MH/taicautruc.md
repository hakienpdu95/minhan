Để quá trình tái cấu trúc (Refactoring) giao diện được diễn ra trơn tru và đồng bộ giữa Frontend và Backend, dưới đây là **Tài liệu Đặc tả Kỹ thuật Giao diện (UI/UX Technical Specification)** chi tiết. Tài liệu này đối chiếu trực tiếp các bản thiết kế (MH1 - MH11) với cấu trúc cơ sở dữ liệu và luồng nghiệp vụ cốt lõi của hệ thống Laravel.

> **Cập nhật (2026-08-23):** Đã đối chiếu lại toàn bộ route trong tài liệu gốc với `php artisan route:list` thực tế. Nhiều route ở bản đặc tả đầu tiên **không tồn tại** trong codebase hoặc trỏ sai module. Xem §0 để biết tình trạng thật trước khi triển khai bất kỳ màn hình nào.

---

## 0. Đối chiếu Route — Tình trạng thực tế (trước khi triển khai)

| MH | Màn hình | Route trong bản đặc tả gốc | Route thực tế trong codebase | Trạng thái | Vấn đề |
|----|----------|------------------------------|-------------------------------|:---:|--------|
| MH1 | Hồ sơ & bối cảnh (Wizard bước 1) | `/onboarding/profile` | *(không có)* | ❌ Chưa tồn tại | Không có module `Onboarding`, không có bảng lưu tiến trình wizard |
| MH2 | Đường cơ sở (Wizard bước 2) | `/onboarding/baseline` | *(không có)* | ❌ Chưa tồn tại | Như trên |
| MH3 | Ghi nhận minh chứng (Wizard bước 3) | *(gộp chung `/evidences`)* | `dashboard/evidences` (`backend.evidences.index`) | ⚠️ Sai ngữ cảnh | Route `evidences.index` có thật nhưng là trang **độc lập** (MH7), không phải bước 3 của wizard — cần route wizard riêng nếu giữ luồng 5 bước |
| MH4 | Đánh giá năng lực — hình thành T0 (Wizard bước 4) | *(gộp chung `/appraisal-forms/{id}`)* | *(không có route tương ứng)* | ❌ Chưa tồn tại | `appraisal-forms/{form}` (MH8) là chấm điểm đa nguồn cho **chiến dịch đang chạy**, khác bản chất với "tự chấm để hình thành T0 lần đầu" ở MH4 |
| MH5 | Bản sao số — T0 (Wizard bước 5, dạng chứng nhận) | *(gộp chung `/twin/my`)* | `dashboard/twin` (`backend.twin.my`) | ⚠️ Sai granularity | `twin.my` hiện là **bảng danh sách nhiều năng lực** (`nodes/my.blade.php`), không phải màn "chứng nhận" 1-trang cho riêng phiên bản T0. Gần với `twin/nodes/{node}` hơn nhưng cũng không khớp 100% |
| MH6 | Khoảng cách năng lực & Kế hoạch phát triển | `/gap-analyses/{id}` | `dashboard/gap-analyses/{gap_analysis}` (`backend.gap-analyses.show`) | ✅ Route đúng | Route đúng và **đã build xong Zone 1 (radar) + Zone 2 (grid) + Zone 3 (deep-dive)** trong phiên trước. Tab "2. Kế hoạch phát triển" và "3. Lộ trình & Mục tiêu" trong MH6 **chưa có** — phụ thuộc bảng `development_plans` chưa tồn tại |
| MH7 | Minh chứng — Dashboard | `/evidences` | `dashboard/evidences` (`backend.evidences.index`) | ✅ Route đúng, ⚠️ UI chưa khớp | Route đúng, nhưng view hiện tại (`evidences/index.blade.php`) là list đơn giản, thiếu các stat-card (Tổng/Đã xác minh/Chờ/Từ chối), khối "Dung lượng lưu trữ", khối "Minh chứng theo năng lực" như MH7 |
| MH8 | Đánh giá năng lực — chi tiết đa nguồn | `/appraisal-forms/{id}` | `dashboard/appraisal-forms/{form}` (`backend.appraisal-forms.show`) | ✅ Route đúng, ⚠️ data mapping sai | Route đúng. **Lỗi trong bản đặc tả gốc:** cột `assessment_method` nằm ở bảng `appraisal_assignments`, KHÔNG nằm ở `appraisal_criterion_results` như tài liệu gốc ghi. Đường truy vấn đúng phải đi qua `appraisal_criterion_results.form.assignment.assessment_method` |
| MH9 | Báo cáo & Thống kê | `/reports/dashboard` | `dashboard/reports` (`backend.reports.index`) | ❌ Chưa tồn tại | Route thật là `dashboard/reports` (không phải `/reports/dashboard`) và hiện là **stub `abort(503, 'Module đang phát triển')`** — chưa có module `Report`, controller, hay view nào. Đây là khoảng trống lớn nhất |
| MH10 | Khả năng chuyển tiếp (Career Pathing) | `/twin/snapshots` (suy ra) | *(không có)* | ❌ Chưa tồn tại | Không có route, controller, hay bảng lưu "career target" / đối chiếu đa bối cảnh (đa tổ chức, đa vị trí theo thời gian) |
| MH11 | Lịch sử phiên bản (Immutable History) | `/twin/snapshots` (suy ra) | *(không có)* | ❌ Chưa tồn tại | Timeline dọc/ngang so sánh T0..Tn theo từng năng lực **đã có một phần** ở `twin/nodes/{node}` (show.blade.php, đã build phiên trước — nhưng chỉ scope 1 năng lực, không phải toàn bộ hồ sơ theo layout tra-cứu độc lập như MH11) |

**Tóm tắt phân loại:**
- ✅ Route đúng, chỉ cần chỉnh UI để khớp mockup: **MH6 (một phần), MH7, MH8**
- ⚠️ Route có nhưng sai ngữ cảnh/granularity, cần quyết định gộp hay tách: **MH3, MH5**
- ❌ Chưa có gì (route/controller/bảng), cần xây mới: **MH1, MH2, MH4, MH9, MH10, MH11**, và tab Kế hoạch phát triển trong MH6

---

## 1. Nguyên tắc Thiết kế & Component Dùng chung (Global UI Library)

Trước khi đi vào từng màn hình, Frontend Team cần xây dựng các Component tái sử dụng sau để đảm bảo tính đồng bộ:

* **Radar Chart Component:** Bắt buộc sử dụng cho mọi màn hình so sánh năng lực. Yêu cầu hiển thị 2 layer: `Target` (Mức yêu cầu, viền đứt nét/màu xám) và `Current` (Mức hiện tại, màu xanh/fill mờ). *(Đã có 1 bản triển khai inline-SVG trong `gapanalysis::reports.show` — có thể tách thành partial dùng chung thay vì viết lại cho MH4/MH5/MH8/MH9.)*
* **Progress Bar & Donut Chart:** Không dùng thư viện ngoài (Chart.js/ApexCharts) — codebase hiện tại **chủ trương inline SVG/CSS thuần** (xem cách làm ở Gap Analysis sparkline). Đề xuất giữ nguyên chủ trương này để tránh thêm dependency, không đúng như bản đặc tả gốc đề xuất "Chart.js/ApexCharts".
* **Status Badge (Huy hiệu trạng thái):**
  * *Verification:* Xanh lá (`Đã xác minh`), Vàng (`Chờ xác minh`), Đỏ (`Từ chối`).
  * *Gap Category:* đối chiếu với enum thật `GapCategory` (Met/NeedsReinforcement/Unmet/InsufficientData/Expired) — **5 trạng thái**, không phải 4 như liệt kê gốc ("Đạt/Vượt/Cần cải thiện/Cần ưu tiên"). Cần thống nhất lại bảng màu cho đúng 5 case.
* **Evidence Preview Modal:** Mọi text hiển thị "Tên file minh chứng" đều phải được wrap trong một button/link. Khi click, mở Slide-over panel (từ cạnh phải) để xem trước file PDF/ảnh mà không chuyển trang. *(Hiện tại `twin::nodes.show` đang dùng `<dialog>` modal trung tâm cho việc xem lý do biện luận — cần quyết định slide-over hay dialog là chuẩn chung.)*

---

## 2. Phân hệ 1: Khởi tạo & Đường cơ sở (Onboarding Wizard)

**Routes liên quan (đề xuất mới — chưa tồn tại):** `dashboard/onboarding/profile`, `dashboard/onboarding/baseline`, `dashboard/onboarding/evidences`, `dashboard/onboarding/assessment`, `dashboard/onboarding/t0`
**Màn hình tham chiếu:** MH1, MH2, MH3 (bước 3), MH4 (bước 4), MH5 (bước 5)
**Trạng thái:** ❌ Toàn bộ module chưa tồn tại — đây là module mới hoàn toàn, không phải chỉnh sửa.

### A. MH1: Hồ sơ & Bối cảnh (Profile & Context)

* **Layout:** Wizard Step 1 (Form nhập liệu chia 2 cột).
* **Data Mapping:**
  * *Khối Thông tin cá nhân:* Map vào bảng `persons` (Họ tên, Email, SĐT, Mã hồ sơ tự sinh).
  * *Khối Bối cảnh (Loại người dùng):* Radio button quyết định việc tạo `memberships`. Nếu chọn "Cá nhân thuộc tổ chức", frontend gọi API hiển thị dropdown chọn Tổ chức (Organization) và Vị trí (Job Position) — **cần dùng `RoleProfile`/`job_positions` đã có sẵn**, không tạo bảng mới. Nếu "Độc lập", bỏ qua liên kết tổ chức.

### B. MH2: Thiết lập Đường cơ sở (Baseline)

* **Layout:** Wizard Step 2 (Dashboard tổng quan tiến độ).
* **Data Mapping & Logic:**
  * *Donut Chart (Mức độ đầy đủ):* Tính toán dựa trên số lượng field đã điền ở MH1 và số lượng minh chứng ban đầu. Tỷ lệ % = `(Số mục hoàn thành / Tổng số mục bắt buộc) * 100`.
  * *Khối Dữ liệu hiện có:* Table hiển thị các nhóm dữ liệu. Nút "Bổ sung ngay" sẽ route người dùng đến form tương ứng.
  * **Chưa rõ nguồn dữ liệu:** "Hoạt động đào tạo" trong bảng baseline — codebase hiện không có module đào tạo/training riêng, cần xác nhận đây là dữ liệu nhập tay hay bỏ qua ở Phase này.

---

## 3. Phân hệ 2: Thu thập Minh chứng (EVM Module)

**Routes liên quan (đã tồn tại):** `dashboard/evidences` (`backend.evidences.index`), `dashboard/evidences/create` (`backend.evidences.create`), `dashboard/evidence-verifications` (`backend.evidence-verifications.index`)
**Màn hình tham chiếu:** MH3 (khi dùng ngoài wizard), MH7
**Trạng thái:** ✅ Route đúng — chỉ cần nâng cấp UI của `evidences/index.blade.php` để khớp MH7.

### A. MH3 & MH7: Quản lý & Ghi nhận Minh chứng

* **Layout:** Dashboard + Data Grid (Bảng dữ liệu).
* **Data Mapping (MH7 - Dashboard Minh chứng):**
  * *Dung lượng lưu trữ:* Query tổng dung lượng file từ storage của `person_id` đang đăng nhập — cần xác nhận cột lưu file size trên bảng `evidence_files` (nếu có) hay phải tính từ filesystem.
  * *Thống kê trạng thái:* `COUNT(evidences.id)` group theo `verification_status` (Đã xác minh, Chờ, Từ chối).
  * *Minh chứng theo năng lực (Tiến độ):* Query bảng `evidence_criterion_mappings`. Thanh progress bar hiển thị: `Số minh chứng đã nộp / Số tiêu chí yêu cầu`.
* **Tương tác (Actionable UI):**
  * Khu vực Drag & Drop Upload: Xử lý file, tạo bản ghi `evidences`, trigger Job quét virus (**cần xác nhận** — chưa thấy Job quét virus nào trong `Modules/Evidence/app/Jobs` hiện tại, cần kiểm tra trước khi ghi vào đặc tả như đã có).
  * Nút con mắt (Preview) ở mỗi dòng: Mở **Evidence Preview Modal**.

---

## 4. Phân hệ 3: Đánh giá Đa nguồn (Appraisal Module)

**Routes liên quan (đã tồn tại):** `dashboard/appraisal-forms/{form}` (`backend.appraisal-forms.show`)
**Màn hình tham chiếu:** MH4 (khi dùng trong onboarding — xem §2), MH8
**Trạng thái:** ✅ Route đúng cho MH8 — chỉ cần nâng cấp UI + sửa data mapping sai.

### A. MH8: Chi tiết Đánh giá Đa nguồn

* **Layout:** Radar Chart + Ma trận điểm số (Cốt lõi của Phân hệ Đánh giá).
* **Data Mapping (Bảng Kết quả đánh giá chi tiết):**
  * *Mức yêu cầu:* Lấy từ `role_profile_competencies.target_level`.
  * *Tự đánh giá / Đánh giá viên:* **Sửa lỗi bản đặc tả gốc** — `assessment_method` không nằm trên `appraisal_criterion_results`, mà nằm trên `appraisal_assignments`. Truy vấn đúng: `AppraisalCriterionResult::whereHas('form.assignment', fn($q) => $q->where('assessment_method', AssessmentMethod::Self))`.
  * *Điểm cuối cùng & Khoảng cách (Gap):* Trả về từ thuật toán `RuleExecutor` (`Modules/RulesEngine/app/Engine/RuleExecutor.php`).
* **Logic Trực quan hóa:**
  * Nếu `is_insufficient_data = true` (cột có thật trên `appraisal_criterion_results`), ô điểm hiển thị "Cảnh báo đỏ" (Không tự động gán điểm thấp).
  * Cột "Nhận xét của đánh giá viên": Lấy từ trường `assessor_notes`, hiển thị ngay trên UI để giải trình điểm số.

---

## 5. Phân hệ 4: Bản sao số Bất biến (Twin Engine)

**Routes liên quan (đã tồn tại, granularity khác mockup):** `dashboard/twin` (`backend.twin.my`), `dashboard/twin/nodes` (`backend.twin.nodes.index`), `dashboard/twin/nodes/{node}` (`backend.twin.nodes.show`)
**Routes cần bổ sung (chưa tồn tại):** route cho "Lịch sử phiên bản" toàn hồ sơ (MH11) và "Khả năng chuyển tiếp" (MH10) — đề xuất `dashboard/twin/history` và `dashboard/twin/career-path`
**Màn hình tham chiếu:** MH5 (wizard), MH10, MH11
**Trạng thái:** ⚠️ MH5 sai granularity so với route hiện có; MH10/MH11 hoàn toàn chưa xây.

### A. MH5: Chứng nhận Bản sao số (T0/Tn Snapshot)

* **Layout:** Digital Certificate View (Read-only, mang tính pháp lý/chứng nhận).
* **Data Mapping:**
  * Query bảng `twin_snapshots`.
  * *Thông tin phiên bản:* Hiển thị `version_number` (T0, T1), `framework_version_id`, và đặc biệt là chuỗi `snapshot_hash` ở góc dưới/header để minh chứng tính bất biến.
  * Không có bất kỳ nút "Chỉnh sửa" (Edit) nào trên màn hình này.
* **Vấn đề route:** MH5 là 1 "chứng nhận" cho **một state_node cụ thể tại một version cụ thể**. Route gần nhất hiện có là `twin/nodes/{node}` (đã build phiên trước, có timeline + evidence citations) nhưng đó là trang **toàn bộ lịch sử của 1 node**, không phải trang "chứng nhận 1 phiên bản duy nhất". Cần quyết định: (a) thêm route con `twin/nodes/{node}/snapshots/{snapshot}` cho view chứng nhận riêng, hay (b) tái dùng `twin/nodes/{node}` với anchor/tab tới đúng snapshot.

### B. MH10: Khả năng Chuyển tiếp (Career Pathing / Context Node)

* **Layout:** Horizontal Timeline (Trục thời gian ngang).
* **Data Mapping:**
  * Mỗi Node (T0, T1, T2...) đại diện cho một bản ghi trong `twin_snapshots` được nối với `twin_state_nodes`.
  * *Context Box:* Hiển thị sự thay đổi về Tổ chức (`memberships.organization_id`), Vị trí (`role_profiles`) giữa các phiên bản.
* **Chưa có:** không có cơ chế nào lưu "mục tiêu nghề nghiệp" (career target) hay đối chiếu đa bối cảnh theo thời gian như mockup mô tả — cần xác nhận đây có nằm trong Phase hiện tại hay để sau (tương tự cách `development_plans` đã được gác lại ở MH6).

### C. MH11: Lịch sử Phiên bản (Immutable History)

* **Layout:** Card-based Vertical/Horizontal Timeline.
* **Data Mapping:**
  * Bảng "So sánh năng lực qua các phiên bản": Lấy dữ liệu mảng các `twin_snapshots` của 1 user, transpose (xoay trục) để so sánh điểm số từng năng lực giữa T0, T1, T2.
  * *Trực quan hóa xu hướng:* Cột "Xu hướng" sử dụng icon mũi tên (Tăng/Giảm/Đi ngang) dựa trên delta giữa T_n và T_{n-1}.
* **Khác biệt với `twin/nodes/{node}` hiện có:** MH11 tra cứu theo **toàn bộ hồ sơ 1 người** (nhiều năng lực cùng lúc, dạng bảng transpose), còn `twin/nodes/{node}` hiện tại chỉ scope **1 năng lực**. Đây là 2 loại truy vấn khác nhau — cần route/controller mới, không thể tái dùng `TwinNodeController::show`.

---

## 6. Phân hệ 5: Phân tích Khoảng cách (Gap Analysis & DEV)

**Routes liên quan (đã tồn tại):** `dashboard/gap-analyses` (`backend.gap-analyses.index`), `dashboard/gap-analyses/run` (`backend.gap-analyses.run`), `dashboard/gap-analyses/{gap_analysis}` (`backend.gap-analyses.show`)
**Routes chưa tồn tại:** không có route cho `/reports/dashboard` như bản gốc ghi ở phân hệ này lẫn ở MH9 — 2 nơi bị trùng route ảo, cần tách rõ Gap Analysis khỏi Report.
**Màn hình tham chiếu:** MH6, MH9
**Trạng thái:** ✅ Route Gap Analysis đúng và **đã build xong** (Zone 1/2/3) trong phiên trước; ❌ MH9 (Report) hoàn toàn chưa có.

### A. MH6: Báo cáo & Kế hoạch Phát triển (trong phạm vi GapAnalysis module)

* **Layout:** Dashboard Thống kê (Progressive Disclosure) — **đã build**: Zone 1 (Radar tổng quan), Zone 2 (Grid 5-ô vuông theo mức độ), Zone 3 (Accordion chi tiết tiêu chí chưa đạt).
* **Data Mapping (Top Kỹ năng cần cải thiện):**
  * Query bảng `gap_analysis_items` lọc theo `gap_category` = `unmet` hoặc `needs_reinforcement`, order by `numeric_gap` ASC (âm nhiều nhất lên đầu).
* **Tương tác (Actionable Kế hoạch phát triển) — CHƯA BUILD:**
  * Tab "2. Kế hoạch phát triển" và "3. Lộ trình & Mục tiêu" trong MH6 phụ thuộc bảng `development_plans` — bảng này **không tồn tại** trong schema hiện tại. Đã xác nhận ở phiên trước: đây là "ngoài phạm vi Phase 0, UI cần giữ chỗ" — giữ nguyên quyết định này, chỉ hiển thị CTA placeholder (không xây route/controller thật cho đến khi module Development Plan được duyệt).

### B. MH9: Báo cáo & Thống kê (Report module — KHÔNG thuộc GapAnalysis)

* **Route thật:** `dashboard/reports` hiện là stub `abort(503, 'Module đang phát triển')` trong `routes/web.php:61`. **Không có module `Report` nào tồn tại trong `Modules/`.**
* Đây là khoảng trống lớn nhất trong toàn bộ tài liệu — MH9 tổng hợp dữ liệu từ **4 module khác nhau** (Appraisal, Evidence, GapAnalysis, Twin) theo nhiều tab (Tổng quan/Cá nhân/Nhóm/Tổ chức/So sánh thời gian). Đề xuất: xây như một module `Report` mới hoàn toàn, đọc dữ liệu qua CQRS Query từ các module khác (không đặt logic nghiệp vụ mới), tương tự cách `GapAnalysis` module đã dùng lại `AppraisalAssignment`/`RoleProfile` mà không sửa các module đó.

---

## 7. Lộ trình triển khai đề xuất (chưa code, chờ chốt phương án)

| Giai đoạn | Nội dung | Rủi ro/Effort | Vì sao ưu tiên |
|---|---|---|---|
| **Phase A** | Nâng cấp UI cho 3 route đã đúng & đã có dữ liệu: MH7 (Evidence dashboard), MH8 (Appraisal detail — kèm sửa lỗi `assessment_method`) | Thấp — chỉ sửa view + query, không migration | Route/data đã sẵn, rủi ro thấp nhất, thấy kết quả ngay |
| **Phase B** | MH11 Lịch sử phiên bản toàn hồ sơ (route mới `twin/history`, controller mới, tái dùng `twin_snapshots` đã có) | Trung bình — cần query transpose mới, không cần migration | Dữ liệu đã có sẵn trong `twin_snapshots`, chỉ thiếu tầng trình bày |
| **Phase C** | Module `Report` mới cho MH9 | Cao — nhiều nguồn dữ liệu, nhiều tab, cần thiết kế Query riêng cho từng widget | Khối lượng lớn nhất, nên làm sau khi Phase A/B ổn định |
| **Phase D** | Module `Onboarding` (wizard MH1-MH5) | Cao — cần bảng lưu tiến trình wizard, ảnh hưởng luồng tạo `persons`/`memberships`/`twin_state_nodes` lần đầu | Thay đổi luồng khởi tạo dữ liệu gốc — cần thống nhất kỹ trước khi động vào |
| **Phase E** | MH10 Career Pathing + module `Development Plan` (placeholder trong MH6) | Cao — khái niệm nghiệp vụ mới (career target), bảng mới | Ngoài phạm vi Phase 0 đã chốt trước đó, để cuối cùng |

---

## 8. Câu hỏi cần chốt trước khi triển khai — ĐÃ PHÊ DUYỆT (2026-08-23)

1. **MH5 (chứng nhận T0):** ✅ Chốt — xây route con `twin/nodes/{node}/snapshots/{snapshot}`. *(Chưa code — thuộc Phase D, không nằm trong Phase A/B đã triển khai đợt này.)*
2. **MH3 trong wizard vs MH7 độc lập:** ✅ Chốt — dùng redirect có tham số (`?from=onboarding&step=3`), không tạo bảng minh chứng thứ hai. *(Chưa code — thuộc Phase D.)*
3. **Thứ tự triển khai:** ✅ Chốt — đi theo Phase A → B → C → D → E.
4. **MH10 Career Pathing:** ✅ Chốt — loại khỏi Phase 0, gác lại cùng Phase E.
5. **Global component:** ✅ Chốt — inline SVG/CSS thuần, bỏ Chart.js/ApexCharts, dùng `<dialog>` trung tâm.

---

## 9. Nhật ký triển khai Phase A & B (2026-08-23)

**Phát hiện thêm khi bắt tay code MH8 (quan trọng — thay đổi phạm vi so với §0):** `appraisal-forms/{form}` không hề có lỗi map cột như audit ban đầu nghi ngờ — đây thực chất là **form nhập điểm cho 1 người chấm/1 phương pháp**, không phải trang tổng hợp đa nguồn. Không có endpoint nào trong codebase từng tổng hợp self+assessor+final+gap cho 1 subject. Đã thống nhất lại với người dùng: xây **route mới hoàn toàn** thay vì "sửa 1 dòng query".

**Đã triển khai:**

| Hạng mục | Route mới | File chính |
|---|---|---|
| MH8 — Bảng tổng hợp đa nguồn (radar + grid self/assessor/final/gap) | `GET dashboard/appraisal-cycles/{appraisal_cycle}/subjects/{person}` (`backend.appraisal-cycles.subjects.show`) | `AppraisalCycleController::subjectDashboard()`, `GetSubjectCycleScoreMatrixQuery/Handler`, `cycles/subject-dashboard.blade.php`. Link vào từ `cycles/dashboard.blade.php` (tên subject trong ma trận đa nguồn). |
| MH11 — Lịch sử phiên bản (transpose T0..Tn) | `GET dashboard/twin/history` (`backend.twin.history`) | `TwinNodeController::history()`, `GetTwinHistoryMatrixQuery/Handler`, `nodes/history.blade.php`. Link vào từ `nodes/my.blade.php`. **(Đã gỡ: lịch sử xem ở trang chi tiết từng năng lực)** |
| MH7 — Stat cards Evidence dashboard | *(route cũ, không đổi)* `dashboard/evidences` | `EvidenceController::index()` bổ sung `$stats` (tổng/đã xác minh/chờ/từ chối/dung lượng), `evidences/index.blade.php` thêm 4 stat-card + dòng dung lượng. |
| MH7 — Evidence Preview Modal (§1 Global Component) | `GET dashboard/evidences/{evidence}/files/{file}/preview` (`backend.evidences.files.preview`) | `EvidenceController::preview()` — stream file qua `Storage::response()` (inline, khác `download()` vốn ép tải xuống). View: click tên tệp mở `<dialog id="evidence_preview_modal">`, render `<img>` cho `image/*`, `<iframe>` cho `application/pdf`, fallback "tải xuống" cho loại khác — đúng quyết định §8.5 (dialog trung tâm, không Slide-over). |

**Sai lệch dữ liệu phát hiện thêm khi code (đã tự xử lý, không cần đổi schema):**
- `TwinSnapshot.version_number` trong `RecalculateSnapshotAction` bắt đầu từ **1**, không phải **0** như toàn bộ thuật ngữ nghiệp vụ (T0 = baseline) giả định. Không sửa Action gốc (rủi ro lan sang chỗ khác ngoài phạm vi UI) — `GetTwinHistoryMatrixHandler` rebase version hiển thị về 0 chỉ ở tầng trình bày.
- MH7 "Dung lượng lưu trữ X/5GB": không có cấu hình quota nào trong hệ thống — hiển thị dung lượng đã dùng (MB), bỏ phần "/5GB" thay vì bịa hạn mức.
- MH8 áp dụng 4 trạng thái (Đạt yêu cầu/Gần đạt/Chưa đạt/Không đủ dữ liệu) thay vì đúng 5 trạng thái như `GapCategory` — trạng thái "Expired" (minh chứng bị thu hồi) là khái niệm của tầng Twin/GapAnalysis, không có ý nghĩa ở tầng chấm điểm thô trong 1 cycle.

**Còn lại trong Phase A/B (chưa làm):** MH6 tab "Kế hoạch phát triển"/"Lộ trình & Mục tiêu" (giữ nguyên placeholder, đúng quyết định cũ); MH5 route chứng nhận T0 riêng (đã chốt phương án ở §8.1 nhưng thuộc Phase D).

---

## 10. Nhật ký Phân quyền Sidebar (2026-08-23)

**Hiện trạng đã xác nhận:** `resources/views/layouts/partials/sidebar.blade.php` đã dynamic hóa đầy đủ — mọi mục đều bọc `@can('viewAny'/'viewSelf', Model::class)` hoặc `hasAnyPermission([...])` gắn trực tiếp với Policy thật, chia theo Module 1 (IAM) → Module 5 (DEV) + Hệ thống. Không dùng `RoleEnum::visibleModules()` (method này lỗi thời — chỉ liệt kê 5 key `dashboard/organization/users/activity_log/assessment`, không khớp cấu trúc module hiện tại, khả năng là code sót lại từ giai đoạn đầu dự án). Không cần thêm package ngoài (`spatie/laravel-menu` không phù hợp — ngừng bảo trì, đi ngược chủ trương gọn nhẹ của dự án).

**8 role thật (`app/Enums/RoleEnum.php`), đối chiếu quyền sidebar:**

| Role | Vai trò thật | Có mục sidebar tương ứng? |
|---|---|---|
| `Individual` | Cá nhân (thuộc tổ chức hoặc độc lập — cùng 1 role, khác ở có/không `Membership`) | ✅ Có (Minh chứng, Phiếu đánh giá của tôi, Bản sao số của tôi, Phân tích khoảng cách) |
| `OrgManager` | Admin **của 1 công ty** (`campaign.manage_own`, `role_profile.manage_own`, `appraisal.manage_own`, `users.manage`) | ✅ Có |
| `Assessor` | Chuyên gia/đánh giá viên — **gộp cả** việc chấm điểm (`appraisal.score`) lẫn xác minh minh chứng (`evidence.verify`), không tách 2 role riêng | ✅ Có (Hàng chờ xác minh, Phiếu đánh giá) |
| `BusinessAdmin` | Admin **nền tảng THUCHOCVN** — quản lý CFM/campaign/appraisal/twin xuyên toàn bộ tổ chức (không phải admin 1 công ty) | ✅ Có (toàn bộ Module 2 CFM) |
| `SystemAdmin` | Quản trị hạ tầng lõi (IAM, cấu hình hệ thống) | ✅ Có (Tài khoản, Tổ chức, Activity Log) |
| `TrainingCenter` | Cơ sở đào tạo — `dev_activity.manage`, `intervention_result.view` | ❌ **Sidebar gần như trống** — không route/module nào hiện thực 2 quyền này |
| `Regulator` | Cơ quan quản lý/quan sát — `reports.view`, `forecast.view` | ❌ **Sidebar gần như trống** — `reports.view` trỏ tới stub 503 (xem §6.B) |
| `AiAgent` | Tài khoản dịch vụ (machine account) | N/A — không cần sidebar người dùng |

**Quyết định:** Không xây menu placeholder cho `TrainingCenter`/`Regulator` (tốn effort Frontend cho module Backend chưa đụng tới). Không sửa gì ở sidebar hiện tại — nó đã đúng kiến trúc. Chỉ ghi nhận gap tại đây, gắn với lộ trình đã chốt ở §7:
- `Regulator` (`reports.view`, `forecast.view`) → chờ module `Report` thật ở **Phase C**.
- `TrainingCenter` (`dev_activity.manage`, `intervention_result.view`) → chờ phân hệ DEV/Development Activities ở **Phase E**.

Ảnh mockup sidebar kiểu MH1-MH11 (nhãn "Kế hoạch phát triển", "Báo cáo", "Cài đặt"...) chỉ có giá trị tham khảo thẩm mỹ (màu sắc, icon, bố cục) — không phải cấu trúc thật của `sidebar.blade.php`, vốn đã tổ chức theo Module 1-5 và đã giải quyết đúng bài toán phân quyền động ở tầng Backend/Blade.

---

Tài liệu này đóng vai trò như một bản thiết kế thi công. Đội ngũ kỹ thuật cần tuân thủ nghiêm ngặt các điểm chạm dữ liệu (Data Mapping) để đảm bảo giao diện không chỉ đẹp mắt mà còn phản ánh chính xác cấu trúc dữ liệu khổng lồ và phức tạp phía sau Hệ thống Bản sao số.

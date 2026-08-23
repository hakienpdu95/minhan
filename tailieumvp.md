Trong tài liệu `mvp.md`, Phân hệ Cấu trúc năng lực (CFM) đóng vai trò là tầng dữ liệu gốc (Lớp nền tảng) và trực tiếp phục vụ logic nghiệp vụ cho **4 phân hệ hạ nguồn**:

* **Phân hệ Hồ sơ vị trí (Role Profile - Module 2):**
* *Logic phụ thuộc:* Cung cấp khóa ngoại `competencies.id` để bảng `role_profile_competencies` tham chiếu vào.


* *Nghiệp vụ:* Khi một tổ chức/doanh nghiệp định nghĩa một chức danh (Job Position), họ phải lấy các năng lực chuẩn từ CFM để gán mức độ kỳ vọng (`target_level` từ M1–M5).




* **Phân hệ Ánh xạ Minh chứng (Evidence Mapping - Module 3 EVM):**
* *Logic phụ thuộc:* Sử dụng các bảng `criteria` và `baseline_evidence_rules`.


* *Nghiệp vụ:* Khi nhân sự tải lên các minh chứng (sản phẩm, chứng chỉ, log hệ thống), EVM sẽ đối chiếu với `evidence_type` và mô tả tiêu chí của CFM để xác định minh chứng này dùng để chứng minh cho năng lực nào. Bảng `assessment_criterion_results` trong `mvp.md` trực tiếp móc nối tới `competency_id` từ phân hệ này.




* **Phân hệ Đánh giá & Khảo sát (Assessment & Campaign - Module 4):**
* *Logic phụ thuộc:* Sử dụng các chỉ báo hành vi (`criteria.description`) và thang đo (`proficiency_levels.level_value`).


* *Nghiệp vụ:* Trực tiếp dùng câu chữ mô tả hành vi ở từng mức (M0–M5) để làm đề bài đánh giá 360 độ hoặc câu hỏi tự đánh giá cho nhân sự.




* **Phân hệ Phiên bản & Quy tắc (Rule Engine / Scoring Engine):**
* *Logic phụ thuộc:* Dựa vào cấu trúc cây `framework -> domain -> competency -> level` và cờ `is_critical` của tiêu chí.


* *Nghiệp vụ:* Áp dụng công thức tính điểm trung bình miền, điểm tổng hợp khung năng lực, và phát hiện các "điểm liệt" (Critical Gaps) khi nhân sự không đạt các tiêu chí bắt buộc.

--------------------------
Hãy tái cấu trúc và sắp xếp lại thứ tự các menu item trong nhóm "MODULE 2: CFM — KHUNG NĂNG LỰC" ở thanh sidebar theo đúng luồng kiến trúc nghiệp vụ và phân tầng dữ liệu từ Nền tảng toàn cục đến Nghiệp vụ thực thi:

Thứ tự chuẩn cần cập nhật:
1. Danh mục nghề nghiệp (job-categories) — Lớp 1: Từ điển phân loại nghề Quốc gia (QĐ 34/2020)
2. Vị trí việc làm (job-positions) — Lớp 2: Danh mục ngạch công chức / chức danh chuẩn
3. Từ điển năng lực (competency-frameworks) — Lớp 3: Khung năng lực, Miền, Mức độ M1-M5, Tiêu chí chuẩn
4. Hồ sơ vị trí (role-profiles) — Lớp 4: Cấu hình nhiệm vụ và yêu cầu năng lực theo từng tổ chức
5. Phiên bản & Quy tắc (scoring-rule-families) — Lớp 5: Động cơ tính toán, công thức quy tắc tính điểm

Yêu cầu kỹ thuật:
- Cập nhật file view sidebar navigation tương ứng.
- Đảm bảo giữ nguyên các directive phân quyền @can tương ứng cho từng menu item (ví dụ: cfm.full cho các từ điển toàn cục/quy tắc, và role_profile.manage_own cho hồ sơ vị trí).
- Giữ nguyên các route name, active state logic và icon hiện tại của từng mục.

----------------------------
Sau khi khởi tạo và ban hành **Phiên bản quy tắc** (`scoring_rule_versions`), luồng dữ liệu sẽ bước vào chu trình đánh giá và vận hành thực tế qua **4 giai đoạn nghiệp vụ**:

**1. Ánh xạ Minh chứng (`Evidence Mapping` - Module 3 EVM)**

* Nhân sự tải lên minh chứng (sản phẩm, chứng chỉ, bài khảo sát) để chứng minh cho một năng lực (`competency_id`).


* Hệ thống khởi tạo bản ghi trong bảng `evidence_mappings`, đóng băng toàn bộ ngữ cảnh tại thời điểm đó gồm: `person_id`, `evidence_id`, `competency_id`, `framework_version_id`, `rule_family_id`, và trỏ trực tiếp đến `rule_version_id` đang có hiệu lực.


* Người đánh giá (Assessor) hoặc AI nhập giá trị thực tế cho các biến số (ví dụ: gán trọng số $w = 0.8$, độ tin cậy $c = 1.0$) vào bảng `evidence_mapping_params`.



**2. Tính toán Điểm số Năng lực (`RulesEngine Execution`)**

* Khi có lệnh chấm điểm, `RulesEngine` đọc `rule_template_code` gắn trên phiên bản quy tắc (ví dụ: `weighted_average`).


* Engine đọc các biến số tương ứng từ bảng `evidence_mapping_params` và thực thi hàm tính toán nội bộ để cho ra điểm số thành thạo của nhân sự trên năng lực đó.



**3. Tạo Bản sao số & Đối chiếu Hồ sơ vị trí (`Digital Twin Snapshot`)**

* Điểm số năng lực sau khi tính toán được lưu vào ảnh chụp trạng thái `twin_snapshots` của nhân sự.


* Hệ thống so sánh mức độ đạt được của nhân sự với mức mục tiêu (`target_level` từ M1–M5) được quy định trong `role_profiles` của vị trí mà nhân sự đó đang đảm nhiệm để tính toán khoảng cách năng lực (Skill Gap Analysis).



**4. Kích hoạt Tính toán lại Cục bộ (`Local Recalculation` - Khi nâng cấp quy tắc)**

* Khi Admin tạo và ban hành một phiên bản quy tắc mới (ví dụ từ `v1.0` lên `v2.0` với công thức điều chỉnh trọng số), hệ thống không quét toàn bộ cơ sở dữ liệu.
* Module Quản lý quan hệ phụ thuộc (`Dependency Graph`) chạy câu lệnh `SELECT` trên `evidence_mappings` theo `rule_version_id = 'v1.0'` để xác định chính xác những `person_id` và `competency_id` bị ảnh hưởng.


* Chỉ các nút trạng thái đó mới được đưa vào hàng đợi tính toán lại, cập nhật điểm số mới mà không làm gián đoạn toàn bộ hệ thống Bản sao số.

------------------------------------
Toàn bộ **Module 1 (IAM & Tổ chức)** và **Module 2 (CFM — Khung năng lực)** đã hoàn chỉnh nền móng thiết lập tĩnh và từ điển chuẩn.

Quy trình sử dụng và luồng nghiệp vụ nối tiếp từ đây vận hành qua **5 bước tuần tự**:

**Bước 1: Thiết lập & Định hình Khung tiêu chuẩn (Admin / Quản trị viên)**

* **Từ điển năng lực:** Quản trị viên hệ thống ban hành Khung TCF chuẩn toàn cục (`competency_frameworks` $\rightarrow$ `domains` $\rightarrow$ `competencies` $\rightarrow$ M1–M5 $\rightarrow$ `criteria`).


* **Hồ sơ vị trí:** Doanh nghiệp (`organizations`) chọn vị trí việc làm (`job_positions`) để tạo `role_profiles`, gán các năng lực từ điển với mức kỳ vọng (`target_level` từ M1–M5) và liệt kê nhiệm vụ cụ thể.


* **Phiên bản & Quy tắc:** Cấu hình các họ quy tắc tính điểm (`scoring_rule_families`) và kích hoạt phiên bản (`scoring_rule_versions`) với công thức `weighted_average` kèm biến số trọng số ($w$, $c$).

**Bước 2: Phát động Đánh giá (Chiến dịch Pilot)**

* Doanh nghiệp tạo một Chiến dịch Pilot (`pilot_campaigns`), gán các nhân sự (`persons`) tham gia đánh giá tương ứng với vị trí mục tiêu (`job_position_id`).

**Bước 3: Thu thập & Ánh xạ Minh chứng (Module 3: EVM)**

* Nhân sự tải lên minh chứng (sản phẩm công việc, chứng chỉ, bài khảo sát).
* Hệ thống khởi tạo bản ghi `evidence_mappings`, đóng băng ngữ cảnh (`person_id`, `competency_id`, `rule_version_id`, `framework_version_id`).
* Hội đồng đánh giá (Assessor) hoặc AI chấm điểm thành phần và gán giá trị tham số thực tế vào `evidence_mapping_params`.

**Bước 4: Thực thi Tính điểm & Sinh Bản sao số (Module 4 & Rules Engine)**

* `RulesEngine` nhận dữ liệu từ `evidence_mapping_params`, áp dụng công thức của `rule_version_id` để xuất ra điểm số năng lực.
* Dữ liệu được đẩy vào ảnh chụp trạng thái `twin_snapshots` (Digital Twin) của nhân sự.

**Bước 5: Phân tích Khoảng cách & Đề xuất Đào tạo (Gap Analysis)**

* Hệ thống tự động so khớp điểm số thực tế trong `twin_snapshots` với `target_level` của `role_profiles`.


* Báo cáo trực quan hóa khoảng cách kỹ năng (Skill Gap) và đề xuất lộ trình đào tạo, hoàn thiện vòng đời đánh giá nhân sự.
----------------------------------------------
```python
# Đánh giá 3 tài liệu và so sánh với danh sách module hiện có trong codebase (image_714c6b.png)
pass

```

Dựa trên 3 tài liệu đặc tả (BA-DATA-01, Danh mục bảng dùng chung, Đặc tả tài khoản - phân quyền) và đối chiếu trực tiếp với 13 Module đang có trong codebase của bạn (hình `image_714c6b.png`), dưới đây là danh sách phân tích và so sánh chi tiết:

### Tổng quan & Quan điểm Thiết kế từ 3 Tài liệu

* Tài liệu BA-DATA-01 (Mô hình Dữ liệu) & Danh mục bảng dùng chung: Nhấn mạnh thiết kế phân lớp dữ liệu (Từ điển $\rightarrow$ Khung $\rightarrow$ Vị trí $\rightarrow$ Đánh giá $\rightarrow$ Snapshot). Đặc biệt nhấn mạnh sự tách biệt giữa dữ liệu dùng chung (cấu hình, danh mục) và dữ liệu cá nhân (minh chứng, kết quả).


* Tài liệu Đặc tả tài khoản (Phân quyền): Xây dựng kiến trúc "Một tài khoản - Nhiều tư cách" (Ví dụ: vừa là sinh viên, vừa là thực tập sinh). Quyền truy cập phải kiểm tra đồng thời nhiều yếu tố (Role, Context, Purpose, Consent).



### Danh sách Phân hệ/Tính năng trong Tài liệu & Đối chiếu Codebase

Dưới đây là bảng đối chiếu những gì tài liệu yêu cầu so với những gì đang tồn tại trong 13 module của bạn:

**1. Khớp hoàn toàn (Có trong tài liệu & Đã có Module)**

* **Quản trị Tài khoản & Người dùng:** Tài liệu yêu cầu quản lý `users`, `persons`, liên kết tài khoản. $\rightarrow$ *Khớp với Module `User`, `Auth`.*


* **Quản trị Tổ chức & Phân quyền:** Tài liệu yêu cầu quản lý `organizations`, `roles`, `permissions`. $\rightarrow$ *Khớp với Module `Organization`.*


* **Từ điển & Khung năng lực:** Lớp cấu hình chuẩn (`competencies`, `frameworks`). $\rightarrow$ *Khớp với Module `CompetencyFramework`.*


* **Hồ sơ Yêu cầu Vị trí:** Lớp cấu hình mục tiêu (`role_profiles`, `position_tasks`). $\rightarrow$ *Khớp với Module `RoleProfile`.*


* **Thu thập & Xác minh Minh chứng:** Nộp, xác minh, ánh xạ minh chứng (`evidence_records`, `evidence_verifications`). $\rightarrow$ *Khớp với Module `Evidence`.*


* **Quy tắc Đánh giá (Scoring):** Các thuật toán tính điểm, độ tin cậy. $\rightarrow$ *Khớp với Module `RulesEngine`.*


* **Thực thi Đánh giá Đa nguồn:** Các phiên chấm điểm, biểu mẫu (`assessment_sessions`). $\rightarrow$ *Khớp với Module `Appraisal`.*


* **Bản sao số & Lịch sử Bất biến:** Đóng băng trạng thái T0-Tn (`competency_snapshots`). $\rightarrow$ *Khớp với Module `Twin`.*


* **Phân tích Khoảng cách:** So sánh hiện tại với mục tiêu (`gap_analyses`). $\rightarrow$ *Khớp với Module `GapAnalysis`.*


* **Nhật ký Kiểm toán (Audit):** Ghi vết mọi hành động hệ thống (`audit_logs`). $\rightarrow$ *Khớp với Module `ActivityLog`.*



**2. Giao thoa / Gộp chung (Tài liệu yêu cầu chi tiết, Codebase đang gộp)**

* **Nghiên cứu & Cohort:**
* *Tài liệu yêu cầu:* Phải có `research_projects` (Nhiệm vụ), `research_cohorts` (Nhóm thử nghiệm), `cohort_memberships`.


* *Trong Codebase:* Bạn đang dùng Module `Campaign` (`PilotCampaign`) để gánh vác toàn bộ nghiệp vụ này (như đã phân tích ở hình ảnh trước).


* **Bối cảnh Tham gia (Contexts) & Sự đồng ý (Consent):**
* *Tài liệu yêu cầu:* Phải quản lý `participation_contexts` (Ví dụ: Học tập, Thực tập, Việc làm) và `consent_records` (Lịch sử đồng ý chia sẻ dữ liệu).


* *Trong Codebase:* Đang xử lý ngầm qua các bảng quan hệ trong Module `Assessment` hoặc `User`, chưa có module độc lập xử lý vòng đời Context/Consent.



**3. Khuyết thiếu (Có trong tài liệu, NHƯNG CHƯA CÓ trong Codebase)**

* **Kế hoạch Phát triển (Development Plan):**
* *Tài liệu yêu cầu:* Sau khi phân tích khoảng cách, phải lập `development_plans` và `learning_activities` để cải thiện.


* *Trong Codebase:* Hoàn toàn **VẮNG MẶT**. Không có module nào tên là `DevelopmentPlan` hay `Learning`.


* **Báo cáo Tổng hợp (Report/Dashboard):**
* *Tài liệu yêu cầu:* Hệ thống báo cáo giảm nhận diện, dashboard quản lý (`report_definitions`).


* *Trong Codebase:* Hoàn toàn **VẮNG MẶT**. Không có module `Report`.


* **Đào tạo & Chuẩn đầu ra (Education/Learning Outcomes):**
* *Tài liệu yêu cầu:* Quản lý chương trình học, chuẩn đầu ra (`education_programs`, `learning_outcomes`).


* *Trong Codebase:* Hoàn toàn **VẮNG MẶT**.



### Kết luận cho Codebase của bạn

Với 13 Module hiện có, bạn đã sở hữu **bộ khung xương cốt lõi (Core Engine)** cực kỳ mạnh mẽ để thực thi từ việc định nghĩa chuẩn (CFM) đến chốt điểm số bất biến (Twin). Tuy nhiên, để hệ thống thực sự "sống" và phục vụ được end-user, bạn đang thiếu hẳn phần "Đuôi" (Lập kế hoạch phát triển sau khi có điểm) và phần "Đầu ra" (Báo cáo tổng hợp).
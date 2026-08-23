# Đặc tả Phân hệ Đánh giá v1 (đề xuất — chưa implement)

> Đối chiếu đoạn *"Phân hệ Đánh giá (Assessment)"* trong `mvp.md` (dòng 111, mô tả chi tiết ở dòng
> 1296–1435, phân hệ thứ 1 trong 3 phân hệ của **Module 4: TWE — Động cơ Bản sao số**) với codebase hiện
> tại. Khác với `docs/phan-he-anh-xa-v1.md` (viết lại sau khi đã build), tài liệu này viết **trước** khi
> code, theo đúng khuôn mẫu `docs/phan-he-thu-thap-v1.md`/`docs/phan-he-workflow-minh-chung-v1.md`: nêu vấn
> đề → đối chiếu hạ tầng có sẵn → thiết kế đề xuất → câu hỏi cần chốt. **Chưa có dòng code nào được viết**
> cho phân hệ này.

## 0. Phạm vi

Đúng dòng 1299 mvp.md: *"Nếu Phân hệ Thu thập mang rổ tài liệu về, Phân hệ Workflow xác nhận tài liệu là
thật, Phân hệ Ánh xạ nối tài liệu vào tiêu chí, thì Phân hệ Đánh giá là nơi các tác nhân (Bản thân, Quản lý,
Chuyên gia) chính thức "chấm điểm" mức độ thành thạo của cá nhân dựa trên các dữ liệu đó"*. Cụ thể: phân
công người chấm theo từng phương pháp (tự đánh giá/quản lý/chuyên gia), mở phiếu đánh giá theo từng tiêu
chí (`criteria` — đã xây ở CFM), bắt buộc viện dẫn minh chứng hoặc lý do, tách bạch **Mức năng lực** (M1–M5)
và **Mức tin cậy** (C1–C3).

**Không bao gồm** (2 phân hệ song song còn lại của Module 4, chưa bàn tới ở đây — xem §4):
- *Phân hệ Snapshot Bất biến* (`twin_snapshots`, `twin_snapshot_inputs`) — nơi thực sự tổng hợp nhiều
  `assessment_criterion_results` thành trạng thái T0…Tn bất biến bằng `scoring_rule_versions`.
- *Phân hệ Đồ thị phụ thuộc* (`dependency_links`, `twin_state_nodes`) — nơi lan truyền sự kiện "có điểm
  mới" để kích hoạt tính toán lại.

Phân hệ Đánh giá ở tài liệu này chỉ **thu thập điểm thành phần** (per-assessor, per-criterion) — đúng như
chính mvp.md tự xác nhận ở dòng 1314: *"Kết quả từ các phiếu đánh giá ở phân hệ này CHƯA PHẢI là trạng thái
Bản sao số cuối cùng"*.

## 1. Vấn đề cần giải quyết

### 1.1 Trùng tên "Assessment" với 1 module nghiệp vụ khác đã tồn tại — xác nhận cụ thể

`Modules/Assessment` **đã tồn tại** trong codebase, nhưng theo `CLAUDE.md` (mục Module Mapping) nó ánh xạ
với khái niệm hoàn toàn khác của blueprint: *"Khảo sát/chấm điểm trưởng thành doanh nghiệp (5 trụ cột,
TDWCF)"* — không phải "chấm điểm năng lực cá nhân đa nguồn" mà mvp.md mô tả ở Module 4. Kiểm tra trực tiếp
để xác nhận đây không phải nhầm lẫn:

- Bảng `assessments` hiện có (seed `TdwcfAssessmentSeeder`/`FivePillarAssessmentSeeder`) mang cột
  `assessment_code`, `aggregation_model` (`weighted_domain`/`sectioned`/`flat_sum`), `classification_type`,
  `source_type` — mô hình **1 tổ chức trả lời 1 bộ câu hỏi khảo sát**, không có khái niệm "người được đánh
  giá" (`subject_person_id`) hay "người chấm" (`assessor_person_id`).
- `Modules\Assessment\Engine\RuleEngine::calculate()` chấm điểm bằng cách match `field_key` của câu trả lời
  khảo sát (`boolean`/`single_choice`/`multi_choice`) với `score_rules`, cộng dồn `raw_score` theo
  `domain_code` — không có khái niệm Mức năng lực M1–M5, Mức tin cậy C1–C3, hay viện dẫn minh chứng.
- Permission domain `assessment.*` (`ASSESSMENT_VIEW`/`ASSESSMENT_CONFIG`/`ASSESSMENT_RESULTS`/
  `ASSESSMENT_REPROCESS`/`ASSESSMENT_MANAGE`/`ASSESSMENT_EXECUTE`) đã được gán đủ cho `OrgManager`,
  `Assessor`, `BusinessAdmin`, `SystemAdmin` trong `config/permissions.php` — **đã bị chiếm chỗ** bởi engine
  khảo sát trưởng thành DN.

Kết luận: **không thể** đặt tên module mới là `Assessment`, không thể đặt tên bảng `assessments` (mvp.md
Bảng 3) — trùng bảng thật đang có dữ liệu, không thể tái dùng permission `assessment.*` cho khái niệm mới.
Cần tên khác cho cả module lẫn bảng — xem §3, câu hỏi ở §5.1.

### 1.2 Khả năng dùng chung engine với `Modules/Assessment` — đã cân nhắc trước đó, giờ xác nhận: KHÔNG khả thi

`docs/phan-he-ho-so-vi-tri-v2.md` §3.6 (khi loại bảng `role_profile_assessments` ra khỏi phân hệ Role
Profile) từng để ngỏ: *"có thể cần dùng chung hạ tầng với `Modules/Assessment` hiện có (rule engine,
aggregation strategy đã có sẵn)"*. Sau khi đọc kỹ `RuleEngine`/`AggregationFactory`/`ClassificationFactory`
(§1.1): các class này thao tác trên **1 bộ câu trả lời của 1 người trả lời duy nhất** cho **1 bộ câu hỏi
khảo sát cố định** (`survey_fields`), sinh ra **1 kết quả duy nhất** (`assessment_results`). Khái niệm mới
cần: **nhiều người chấm** (self/manager/expert) cùng chấm **1 chủ thể**, mỗi người chấm **nhiều tiêu chí**
độc lập (`criteria` từ CFM, không phải `survey_fields`), mỗi điểm phải **viện dẫn minh chứng** — khác hoàn
toàn về hình dạng dữ liệu và luồng nghiệp vụ. Không có phần nào của `Modules/Assessment/app/Engine` dùng lại
được nguyên trạng. Kết luận: xây hạ tầng dữ liệu riêng (bảng riêng, không đụng tới `assessments`/
`score_rules`/`survey_*`).

### 1.3 Tổng hợp đa nguồn → điểm T_n cuối cùng — không thuộc phạm vi phân hệ này (đã nêu ở §0), và hiện **chưa có cơ chế thực thi** để làm việc đó

mvp.md dòng 1427–1434 mô tả: khi phiếu `completed`, Twin Engine gom các `assessment_criterion_results`, nạp
vào `scoring_rule_versions` để tính điểm cuối. Kiểm tra `Modules/RulesEngine` (xây ở đợt trước,
`docs/phan-he-phien-ban-quy-tac-v1.md` §1.3): `rule_template_code` hiện chỉ là 1 chuỗi định danh
(`weighted_average`/`simple_average`) lưu trong `scoring_rule_versions` — **chưa có class nào thực thi**
công thức đó để ra 1 con số (không có `Executor`/`Calculator` trong `Modules/RulesEngine/app/`). Vì vậy dù
phân hệ Đánh giá có thu thập xong điểm thành phần, hệ thống **chưa có khả năng** tự tính ra T_n — đúng như
đã xác nhận ở phạm vi (§0): việc thực thi công thức tổng hợp thuộc phân hệ Snapshot Bất biến, đợt sau.

### 1.4 Nguồn danh sách phân công (`{prefix}_assignments`) — `memberships` hay `campaign_participants`?

mvp.md dòng 1421 mô tả: đọc `memberships` (IAM) để lấy danh sách nhân viên, đối chiếu `role_profiles` (CFM).
Nhưng codebase đã có sẵn `campaign_participants` (Module 1, xây ở `docs/phan-he-chien-dich-pilot-v2.md`) với
đúng `person_id` + `target_position_id` + `status` (`active` = đã hoàn thiện T0) — vai trò gần như trùng với
việc mvp.md mô tả memberships làm. Hai nguồn không loại trừ nhau: 1 đợt đánh giá có thể thuộc 1 chiến dịch
Pilot (`cycle.campaign_id` set → sinh assignment từ `campaign_participants` của campaign đó) hoặc là đợt
đánh giá định kỳ nội bộ không qua Pilot (`campaign_id` null → quét `memberships` theo `organization_id`).
Đề xuất cụ thể ở §3.2 — cần xác nhận ở §5.2.

### 1.5 `role_profile_assessments` (mvp.md Bảng 7, dòng 659–667) — đã bị loại khỏi Role Profile, có đưa vào đây không?

Bảng này cấu hình sẵn `assessment_method`/`assessor_role_id` **theo từng Role Profile** (VD: vị trí "Nhân
viên Kho" luôn cần chấm bởi `manager_review` + `expert_review`). `docs/phan-he-ho-so-vi-tri-v2.md` §3.6 đã
loại bảng này ra khỏi Role Profile với lý do nó thuộc phân hệ khác — chính là phân hệ này. Đề xuất Phase 0:
**không xây** — khi tạo `{prefix}_assignments`, người tạo đợt (`BusinessAdmin`/`OrgManager`) chọn thủ công
`assessment_method` cho từng dòng, không có gợi ý mặc định theo Role Profile. Lý do: đây là bảng cấu hình
"phụ trợ tự động hoá", không chặn được luồng chấm điểm thủ công tối thiểu — giữ đúng tinh thần Phase 0 tối
giản đã áp dụng nhất quán ở các phân hệ trước (Intake bỏ malware scan thật, Mapping bỏ AI suggestion). Xác
nhận ở §5.3.

### 1.6 Viện dẫn minh chứng (AS-02) — hạ tầng đích đã có sẵn, không cần đợi

mvp.md Bảng 5 (`assessment_result_evidences.mapping_id`) trỏ về "bản ghi Ánh xạ" — đúng bảng
`evidence_criterion_mappings` đã xây xong ở `docs/phan-he-anh-xa-v1.md` (không phải `evidence_mappings` của
RulesEngine — 2 bảng khác mục đích, đã phân biệt rõ ở tài liệu đó §1.1). Vì `evidence_criterion_mappings`
đã có cột `status` (`draft/confirmed/rejected`), đề xuất phiếu đánh giá chỉ được chọn mapping có
`status = confirmed` làm căn cứ — tiêu chí "đã được xác nhận liên quan" mới đủ làm bằng chứng chấm điểm.

### 1.7 `competency_id` denormalize ở `{prefix}_criterion_results` — có cần không?

`criteria.proficiency_level_id → proficiency_levels.competency_id` đã đủ suy ra `competency_id` qua JOIN 2
cấp. mvp.md Bảng 4 (dòng 1382) vẫn lưu thẳng `competency_id` kèm `criterion_id`. Đề xuất **giữ denormalize**
— cùng lý do project đã áp dụng nhất quán ở `evidence_mappings.organization_id` (denormalize để tối ưu báo
cáo/thống kê AVG-MAX-MIN theo Competency mà không cần JOIN 2 cấp) — khớp đúng mục đích mvp.md tự nêu ở dòng
1378: *"giúp dễ dàng tính toán thống kê (AVG, MAX, MIN)"*.

### 1.8 Quyền — vai trò nào được làm gì, permission nào còn thiếu

Đối chiếu 8 vai trò đã seed (`config/permissions.php`) với 3 tác nhân mvp.md nêu (Bản thân/Quản lý/Chuyên
gia):

| Tác nhân mvp.md | Vai trò hệ thống | Permission liên quan đã có | Còn thiếu cho phân hệ này |
|---|---|---|---|
| Tự đánh giá | `Individual` | `PROFILE_MANAGE`, `TWIN_VIEW` | Không có quyền nộp phiếu tự chấm |
| Quản lý duyệt | `OrgManager` | `ASSESSMENT_*` (thuộc engine cũ, §1.1) | Không có quyền chấm/duyệt phiếu năng lực nhân viên |
| Chuyên gia | `Assessor` | `ASSESSMENT_EXECUTE` (engine cũ), `EVIDENCE_VERIFY` | Không có quyền chấm phiếu năng lực (khác `EVIDENCE_VERIFY` — đó là duyệt file, không phải chấm điểm) |
| Điều phối đợt | `BusinessAdmin` | `CFM_FULL`, `RULES_MANAGE`, `CAMPAIGN_MANAGE` | Không có quyền tạo đợt đánh giá/phân công |

Không permission nào ở trên dùng được nguyên trạng cho khái niệm mới — cần domain permission mới, độc lập
khỏi `assessment.*` (đã bị chiếm — §1.1). Đề xuất tên cụ thể ở §3.4, chốt ở §5.4.

## 2. Đối chiếu bảng mvp.md ↔ hạ tầng đã có

| Bảng mvp.md | Trạng thái | Việc cần làm |
|---|---|---|
| `assessment_cycles` | Chưa có | Tạo mới, thêm `campaign_id` nullable → `pilot_campaigns` (mvp.md không có cột này ở Bảng 1 nhưng dòng 1331 mô tả — bổ sung đúng theo mô tả) |
| `assessment_assignments` | Chưa có | Tạo mới, `subject_person_id`/`assessor_person_id` → `persons` (đã có), `role_profile_id` → `role_profiles` (đã có) |
| `assessments` (header phiếu) | **Tên đã bị chiếm** (§1.1) | Đổi tên bảng — xem §3.1 |
| `assessment_criterion_results` | Chưa có | Tạo mới, `criterion_id` → `criteria` (đã có, CFM), thêm `competency_id` denormalize (§1.7) |
| `assessment_result_evidences` | Chưa có | Tạo mới, `mapping_id` → `evidence_criterion_mappings` (đã có, EVM) |
| `role_profile_assessments` (Bảng 7, cấu hình mặc định) | Chưa có, **loại khỏi đợt này** | Xem §1.5 |

## 3. Thiết kế đề xuất

### 3.1 Tên module và tiền tố bảng — cần bạn chốt (§5.1), đề xuất `Modules/Appraisal` / `appraisal_*`

Vì `assessment`/`assessments` đã bị chiếm hoàn toàn (module, bảng, permission — §1.1), đề xuất đổi từ vựng
cho toàn bộ phân hệ này, không chỉ đổi tên bảng đơn lẻ (tránh vừa có `assessments` vừa có
`assessment_cycles` gây hiểu lầm chúng cùng 1 hệ thống). Phương án:

- **`Appraisal`** (Recommended) — "chấm điểm/thẩm định năng lực", không đụng từ vựng với khảo sát trưởng
  thành DN. Bảng: `appraisal_cycles`, `appraisal_assignments`, `appraisal_forms` (thay `assessments`),
  `appraisal_criterion_results`, `appraisal_result_evidences`.
- **`PersonAssessment`** — giữ sát nghĩa "assessment" gốc nhưng thêm tiền tố phân biệt. Bảng:
  `person_assessment_cycles`, v.v. Dài hơn, nhưng rõ nghĩa "đánh giá cá nhân" hơn "đánh giá" chung chung.

Module đặt riêng (không gộp vào `RulesEngine`/`Evidence`/`RoleProfile`) — đúng cấp độ 1 phân hệ có luồng
nghiệp vụ + UI riêng (phân công, mở phiếu, chấm từng tiêu chí), khác các module trước vốn mở rộng module đã
có (Mapping mở rộng `Evidence`) vì không có domain nào trong 5 module hiện tại đủ gần để gộp.

### 3.2 5 bảng — chỉnh theo các quyết định ở §1

```
{prefix}_cycles
  id                (uuid, pk)
  organization_id   (uuid, FK organizations, cascadeOnDelete)
  campaign_id        (uuid, FK pilot_campaigns, nullable, nullOnDelete — §1.4)
  name              (string)
  start_date         (datetime)
  end_date          (datetime)
  status              (string 20, default 'planning': planning|active|completed|cancelled)
  timestamps, softDeletes
  index(organization_id, status)

{prefix}_assignments
  id                  (uuid, pk)
  cycle_id            (uuid, FK {prefix}_cycles, cascadeOnDelete)
  subject_person_id   (uuid, FK persons, cascadeOnDelete)     — người được đánh giá
  assessor_person_id  (uuid, FK persons, cascadeOnDelete)     — người chấm (self-assessment: = subject_person_id)
  role_profile_id     (uuid, FK role_profiles, restrictOnDelete)
  assessment_method    (string 20: self|manager|expert — bỏ 'peer' Phase 0, xem §1.9/§5.5)
  due_date            (datetime, nullable)
  status               (string 20, default 'pending': pending|in_progress|submitted|overdue)
  timestamps, softDeletes
  unique(cycle_id, subject_person_id, assessor_person_id, assessment_method)
  index(subject_person_id), index(assessor_person_id), index(cycle_id, status)

{prefix}_forms                                                 -- thay 'assessments' (§1.1/§3.1)
  id                   (uuid, pk)
  assignment_id        (uuid, FK {prefix}_assignments, cascadeOnDelete, unique — 1 phiếu / phân công)
  framework_version_id (uuid, FK competency_frameworks, restrictOnDelete)
  overall_comments      (text, nullable)
  status                (string 20, default 'draft': draft|submitted|completed|voided — rút gọn từ 6 còn 4, bỏ 'under_review'/'adjusted' Phase 0 vì chưa có luồng duyệt phiếu, xem §5.6)
  submitted_at          (datetime, nullable)
  timestamps, softDeletes

{prefix}_criterion_results
  id               (uuid, pk)
  form_id           (uuid, FK {prefix}_forms, cascadeOnDelete)
  criterion_id       (uuid, FK criteria, cascadeOnDelete)
  competency_id      (uuid, FK competencies, cascadeOnDelete — denormalize, §1.7)
  proficiency_level_id (uuid, FK proficiency_levels, nullable, nullOnDelete — null khi is_insufficient_data)
  numeric_score        (unsignedTinyInteger, nullable, 0–5)
  confidence_level     (unsignedTinyInteger: 1|2|3 — C1–C3)
  assessor_notes        (text, nullable)
  is_insufficient_data  (boolean, default false)
  timestamps
  unique(form_id, criterion_id)
  index(criterion_id), index(competency_id)

{prefix}_result_evidences
  id                   (uuid, pk)
  criterion_result_id  (uuid, FK {prefix}_criterion_results, cascadeOnDelete)
  mapping_id             (uuid, FK evidence_criterion_mappings, nullable, nullOnDelete — §1.6, chỉ nhận mapping đã 'confirmed' ở tầng Action)
  justification_reason    (text, nullable)
  timestamps
  index(criterion_result_id)
```

Không dùng JSON — khớp nguyên tắc xuyên suốt dự án. Ràng buộc "phải có `mapping_id` HOẶC
`justification_reason`" (AS-02) xử lý ở tầng Action (giống cách `EvidenceCriterionMapping`/
`ClarificationRequest` đã xử lý ràng buộc nghiệp vụ ở Action thay vì CHECK constraint DB, nhất quán với các
phân hệ trước).

### 3.3 Luồng nghiệp vụ chính (Phase 0)

1. `BusinessAdmin`/`OrgManager` tạo `{prefix}_cycles`. Nếu gắn `campaign_id`, hệ thống liệt kê
   `campaign_participants` (`status = active`) của campaign đó làm danh sách chủ thể khả dụng; nếu không,
   liệt kê `memberships` (`status = active`) theo `organization_id` của cycle (§1.4).
2. Với mỗi chủ thể, người tạo đợt chọn thủ công 1..n dòng `{prefix}_assignments` (method + người chấm) —
   không có gợi ý tự động theo Role Profile (§1.5).
3. Người chấm (chủ sở hữu `assessor_person_id`, hoặc `Assessor`/`OrgManager` có quyền tương ứng) mở
   `{prefix}_forms` của mình → hệ thống load `criteria` theo `role_profile_competencies` của
   `assignment.role_profile_id` → với mỗi `criterion`, hiển thị `evidence_criterion_mappings` đã
   `confirmed` liên quan tới `subject_person_id` (JOIN qua `evidence.person_id`) làm gợi ý.
4. Người chấm chọn mức M1–M5 (hoặc đánh dấu `is_insufficient_data`), chọn C1–C3, chọn 1+ mapping đã có hoặc
   nhập `justification_reason`. Ghi vào `{prefix}_criterion_results` + `{prefix}_result_evidences`.
5. Khi đủ tất cả `criteria` bắt buộc, `{prefix}_forms.status = submitted`; `BusinessAdmin` xác nhận
   `completed`. **Dừng ở đây** — không tự tính điểm tổng hợp (§1.3, §0).

### 3.4 Quyền — permission mới, độc lập khỏi `assessment.*`

Đề xuất domain mới (tên cụ thể cần chốt — §5.4):

- `appraisal.manage` (`BusinessAdmin`) — toàn quyền tạo cycle/assignment mọi tổ chức.
- `appraisal.manage_own` (`OrgManager`) — tạo cycle/assignment trong tổ chức mình, đúng khuôn mẫu
  `campaign.manage_own`/`role_profile.manage_own` đã dùng.
- `appraisal.score` (`Assessor`, `OrgManager` khi đóng vai `manager_review`) — quyền mở phiếu và chấm điểm
  cho các `assignment` được giao.
- Tự đánh giá (`Individual`) — dùng thẳng việc sở hữu `assignment.assessor_person_id = actor.person_id` làm
  điều kiện Policy, không cần permission riêng (giống cách `EvidencePolicy` đã cho phép chủ sở hữu thao tác
  qua `person_id` khớp, không qua permission — §1.4 của `phan-he-anh-xa-v1.md`).

## 4. Ngoài phạm vi đợt này

- **Phân hệ Snapshot Bất biến** (`twin_snapshots`, `twin_snapshot_inputs`) và **Đồ thị phụ thuộc** — 2 phân
  hệ song song còn lại của Module 4, xử lý việc tổng hợp `{prefix}_criterion_results` thành T0…Tn (§0, §1.3).
- **Cơ chế thực thi `scoring_rule_versions`** (tính điểm ra 1 con số từ `rule_template_code`) — RulesEngine
  hiện chỉ có data model, chưa có executor (§1.3) — thuộc phân hệ Snapshot khi tới lượt.
- **`role_profile_assessments`** (cấu hình mặc định method/assessor theo Role Profile) — chọn thủ công
  Phase 0 (§1.5).
- **AI gợi ý mức điểm** (mvp.md dòng 1424: *"AI gợi ý mức M3"*) — chưa có AI producer thật, đúng tiền lệ đã
  áp dụng nhất quán ở Intake/Mapping.
- **`peer_review` (360 độ đầy đủ)** — giữ 3 method Phase 0 (self/manager/expert), để `peer` đợt sau nếu cần
  (§5.5).
- **Luồng duyệt phiếu** (`under_review`/`adjusted` trong mvp.md Bảng 3) — rút gọn `status` còn 4 giá trị
  Phase 0 (§3.2), không xây quy trình duyệt/điều chỉnh phiếu đã nộp.

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **Tên module + tiền tố bảng (§1.1, §3.1)** — chọn `Appraisal`/`appraisal_*` (Recommended) hay
   `PersonAssessment`/`person_assessment_*`, hay tên khác?
2. **Nguồn danh sách phân công (§1.4, §3.3 bước 1)** — xác nhận logic "có `campaign_id` → dùng
   `campaign_participants`; không có → dùng `memberships`"?
3. **`role_profile_assessments` loại khỏi đợt này (§1.5)** — xác nhận chọn method thủ công khi tạo
   assignment, không cấu hình mặc định theo Role Profile?
4. **Tên permission mới (§3.4)** — xác nhận `appraisal.manage`/`appraisal.manage_own`/`appraisal.score`,
   hay tên khác? Gán `appraisal.score` cho `OrgManager` (đóng vai "quản lý duyệt") ngoài `Assessor` — đúng
   không?
5. **`assessment_method` chỉ 3 giá trị Phase 0 (self/manager/expert), bỏ `peer` (§3.2, §4)** — xác nhận?
6. **`{prefix}_forms.status` rút gọn còn 4 giá trị (draft/submitted/completed/voided), bỏ
   `under_review`/`adjusted` (§3.2, §4)** — xác nhận, hay cần giữ `adjusted` để chuyên gia sửa điểm sau khi
   nộp?

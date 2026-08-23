# Đặc tả Phân hệ Snapshot Bất biến v1 (đề xuất — chưa implement)

> Đối chiếu đoạn *"Phân hệ Snapshot Bất biến"* trong `mvp.md` (dòng 112, mô tả chi tiết ở dòng 1437–1574,
> phân hệ thứ 2 trong 3 phân hệ của **Module 4: TWE — Động cơ Bản sao số**) với codebase hiện tại. Cùng khuôn
> mẫu `docs/phan-he-danh-gia-v1.md`: nêu vấn đề → đối chiếu hạ tầng có sẵn → thiết kế đề xuất → câu hỏi cần
> chốt. **Chưa có dòng code nào được viết** cho phân hệ này.

## 0. Phạm vi

Đúng dòng 1437 mvp.md: đây là "trái tim" của Bản sao số — sau khi *Phân hệ Đánh giá* (đã xây, xem
`docs/phan-he-danh-gia-v1.md`) thu thập xong điểm thành phần từ các nguồn (self/manager/expert), phân hệ này
**tổng hợp** các điểm đó thành 1 trạng thái năng lực duy nhất tại thời điểm T_n, đóng băng bất biến (không
ghi đè), kèm dấu vân tay (hash) để chống ghi log rác.

**Không bao gồm** (phân hệ song song còn lại của Module 4, chưa bàn ở đây — xem §1.6, §4):
- *Phân hệ Đồ thị phụ thuộc* đầy đủ (`dependency_links`, `recalculation_queue`, lan truyền đa hình
  qua nhiều loại nguồn, xử lý chu trình lặp) — mvp.md dòng 1576 trở đi, phân hệ độc lập.

## 1. Vấn đề cần giải quyết

### 1.1 Nguồn dữ liệu đầu vào thật: `appraisal_criterion_results`, KHÔNG PHẢI `evidence_mappings` của RulesEngine

`Modules/RulesEngine` có sẵn bảng `evidence_mappings`/`evidence_mapping_params` (xây trước khi có
`Appraisal`, xem `docs/phan-he-phien-ban-quy-tac-v1.md`) — nhưng bảng này mô hình hóa "1 minh chứng chấm
thẳng vào 1 competency qua 1 rule", **không có khái niệm nhiều người chấm** (self/manager/expert), không có
mức M1–M5 hay C1–C3. Kiểm tra: không có Controller/route nào thao tác trên `evidence_mappings` —
`RulesEngineController`/`ScoringRuleFamilyController`/`ScoringRuleVersionController`/
`RuleVersionDefinitionController` chỉ CRUD `scoring_rule_families`/`scoring_rule_versions`/
`rule_version_definitions`, không đụng tới `evidence_mappings`. Bảng này là hạ tầng xây trước, chưa từng có
producer nào ghi dữ liệu thật vào — **orphaned**.

Luồng đa nguồn *thật* đã build và đã verify ghi dữ liệu thành công (xem log thực thi ở
`docs/phan-he-danh-gia-v1.md`) là `appraisal_criterion_results` — 1 dòng / (form, criterion), mỗi form gắn
với 1 `assessment_method` cụ thể. Kết luận: **input của Snapshot = tổng hợp nhiều `appraisal_criterion_results`
thuộc các `assignment` khác nhau (self/manager/expert) trong cùng 1 `appraisal_cycle`, cho cùng 1 cặp
(subject_person_id, competency_id)**. `evidence_mappings`/`evidence_mapping_params` giữ nguyên, không đụng
tới, không dùng ở đợt này — ghi nhận rõ để tránh nhầm lẫn như đã từng xảy ra ở các phân hệ trước (Assessment
cũ vs Appraisal mới, evidence_mappings vs evidence_criterion_mappings).

### 1.2 Chưa có nơi nào chọn `scoring_rule_version_id` cho 1 Competency — gap thật, cần lấp trước khi tính được gì

mvp.md Bảng 3 (`twin_snapshots.scoring_rule_version_id`) giả định hệ thống đã biết "competency này dùng rule
nào". Kiểm tra `Competency`, `RoleProfileCompetency`, `AppraisalForm`: **không cột nào trỏ tới
`scoring_rule_version_id`**. Đề xuất Phase 0: dùng **1 rule_version mặc định toàn hệ thống** (chọn thủ công
qua seeder/config, không cấu hình theo từng competency), dùng template `simple_average` — template này
`requiredVariables()` rỗng (theo `Modules\RulesEngine\Enums\RuleTemplateCode`), không cần khai báo trọng số
riêng cho self/manager/expert, khớp đúng tinh thần Phase 0 tối giản đã áp dụng nhất quán. Cấu hình rule khác
nhau theo từng competency/vị trí để đợt sau (xem §4).

### 1.3 Chưa có Executor thực thi `rule_template_code` — đây chính là phân hệ phải xây nó

`docs/phan-he-phien-ban-quy-tac-v1.md` §1.3/§6.2 đã xác nhận: `rule_template_code` hiện chỉ là 1 chuỗi định
danh (`weighted_average`/`simple_average`) lưu trong `scoring_rule_versions`, **chưa có class nào thực thi**
công thức đó. `docs/phan-he-danh-gia-v1.md` §1.3 cũng đã xác nhận lại điều này và chỉ rõ: việc thực thi thuộc
phân hệ Snapshot — tức **chính là phân hệ này**. Cần xây 1 class thực thi (`RuleExecutor`) nhận vào mảng điểm
thành phần + trọng số, áp `rule_template_code`, trả về 1 con số — xem thiết kế cụ thể ở §3.4.

### 1.4 Chưa có cơ chế sự kiện (Event) tự động cho `evidence_verified`/`evidence_expired`/`rule_changed` — chỉ khả thi trigger thủ công qua 1 điểm duy nhất

mvp.md Bảng 2 (`twin_update_events.event_type`) liệt kê 4 loại sự kiện kích hoạt tính lại:
`evidence_verified`, `evidence_expired`, `assessment_completed`, `rule_changed`. Kiểm tra: `Modules/Evidence`
không fire Laravel Event nào khi xác minh/hết hạn minh chứng (chỉ có Job quét batch —
`ExpireEvidenceVerificationsJob`, `ScanEvidenceFileJob`, không phát Event); `Modules/RulesEngine` không fire
Event khi 1 `scoring_rule_version` chuyển `active`. Xây đủ 4 loại sự kiện đòi hỏi thêm Event/Listener xuyên 3
module — vượt phạm vi hợp lý của đợt này. Đề xuất Phase 0: **chỉ 1 loại sự kiện** —
`appraisal_form_completed`, bắn ra ngay tại điểm đã có thật: `CompleteAppraisalFormAction` (đã build, đã
verify). 3 loại còn lại để đợt sau khi có nhu cầu thật (xem §4).

### 1.5 Quy tắc M0 "Chưa đủ dữ liệu" (TW-01) — áp dụng cụ thể vào dữ liệu hiện có thế nào

mvp.md TW-01: nếu input không thỏa quy tắc, Snapshot vẫn được tạo nhưng ở mức M0, **không được tự động quy
đổi xuống mức năng lực thấp**. Ánh xạ cụ thể vào dữ liệu đã có: khi tổng hợp các
`appraisal_criterion_results` của 1 (subject, competency) trong cycle, nếu **tất cả** các dòng liên quan có
`is_insufficient_data = true` (hoặc hoàn toàn chưa có dòng nào — form vừa completed nhưng competency đó chưa
được chấm), Snapshot vẫn được tạo với `proficiency_level_id = null`, `numeric_score = null` — biểu diễn M0,
KHÔNG suy luận thành M1. Xem công thức tổng hợp cụ thể ở §3.3.

### 1.6 `twin_state_nodes`/`twin_update_events` — chỉ làm con trỏ + log đơn giản, KHÔNG xây phần lan truyền đa hình

mvp.md gộp Bảng 1 (`twin_state_nodes`) và Bảng 2 (`twin_update_events`) vào "Nhóm 2.1 Core Engine" của chính
phân hệ Snapshot — nên 2 bảng này **thuộc phạm vi đợt này**. Nhưng cơ chế polymorphic đầy đủ
(`dependency_links` trỏ tới `twin_state_nodes` từ nhiều loại nguồn khác nhau, hàng đợi tính toán lặp cho chu
trình) là nội dung của *Đồ thị phụ thuộc* — phân hệ độc lập, mvp.md dòng 1576 trở đi, **không xây ở đây**
(xem §4). `twin_state_nodes` ở đợt này chỉ đóng vai trò con trỏ "trạng thái hiện hành" cho 1 cặp
(person, competency); `twin_update_events` chỉ ghi 1 loại sự kiện duy nhất (§1.4), không phục vụ lan truyền
đồ thị.

### 1.7 Tên module — đặt module mới `Twin`, khớp permission `twin.*` đã có sẵn từ trước

`config/permissions.php`/`PermissionEnum` đã có sẵn `TWIN_VIEW = 'twin.view'`, gán cho `Individual` (chưa
dùng ở đâu — chờ đúng phân hệ này). Không trùng tên bảng/module nào hiện có (`twin_state_nodes`,
`twin_snapshots`, `twin_snapshot_inputs`, `twin_update_events` — hoàn toàn mới). Đề xuất module riêng
`Modules/Twin`, giữ nguyên tên bảng mvp.md — không cần đổi vựng như đã phải làm với `Assessment`/`Appraisal`.

### 1.8 Quyền — `twin.view` chỉ đang gán cho Individual, còn thiếu quyền quản trị

`Individual` xem Bản sao số của chính mình qua `twin.view` (Policy theo `person_id` sở hữu, cùng khuôn mẫu
`EvidencePolicy`/`AppraisalFormPolicy` đã dùng). Nhưng `BusinessAdmin`/`OrgManager` hiện chưa có quyền xem
snapshot của người khác hay kích hoạt tính lại thủ công (hữu ích để test/vận hành khi chưa có Event tự động —
§1.4). Đề xuất `twin.manage` (BusinessAdmin — xem mọi snapshot + trigger tính lại thủ công),
`twin.manage_own` (OrgManager — xem snapshot nhân sự trong tổ chức mình), theo đúng khuôn mẫu
`appraisal.manage`/`appraisal.manage_own` vừa dùng.

## 2. Đối chiếu bảng mvp.md ↔ hạ tầng đã có

| Bảng mvp.md | Trạng thái | Việc cần làm |
|---|---|---|
| `twin_state_nodes` | Chưa có | Tạo mới, bớt phần dùng cho lan truyền đa hình (§1.6) |
| `twin_update_events` | Chưa có | Tạo mới, chỉ 1 `event_type` Phase 0 (§1.4) |
| `twin_snapshots` | Chưa có | Tạo mới, rút gọn `status` còn 2 giá trị (§3.2) |
| `twin_snapshot_inputs` | Chưa có | Tạo mới, `reference_id` → `appraisal_criterion_results.id` (đã tồn tại thật — FK thẳng, không cần "treo" như các đợt trước khi bảng đích chưa có) |
| `evidence_mappings`/`evidence_mapping_params` (RulesEngine) | Đã có, **orphaned** (§1.1) | Không dùng, giữ nguyên không đụng |
| `scoring_rule_versions`/`rule_template_code` | Đã có, chưa có executor (§1.3) | Xây `RuleExecutor` |

## 3. Thiết kế đề xuất

### 3.1 Module `Twin` mới

Tách module riêng — đúng cấp độ 1 engine có luồng nghiệp vụ khác biệt (tính toán + bất biến hóa), không phải
mở rộng của `Appraisal` (Appraisal chỉ thu thập, không tính) hay `RulesEngine` (RulesEngine chỉ định nghĩa
công thức, không có dữ liệu người/năng lực để áp dụng).

### 3.2 4 bảng

```
twin_state_nodes
  id                  (uuid, pk)
  person_id           (uuid, FK persons, cascadeOnDelete)
  competency_id       (uuid, FK competencies, cascadeOnDelete)
  current_snapshot_id (uuid, nullable — thêm FK → twin_snapshots bằng 1 migration nhỏ SAU khi bảng
                        twin_snapshots đã tồn tại, vì 2 bảng phụ thuộc vòng lẫn nhau: twin_snapshots cần
                        state_node_id, twin_state_nodes cần current_snapshot_id)
  status               (string 20, default 'active': active|locked)
  timestamps, softDeletes
  unique(person_id, competency_id)

twin_update_events
  id                 (uuid, pk)
  event_type          (string 30, default 'appraisal_form_completed' — Phase 0 chỉ 1 giá trị, §1.4)
  source_object_type  (string 30, default 'appraisal_form')
  source_object_id    (uuid — form_id, không FK, polymorphic nhẹ cùng khuôn mẫu evidence_mappings.evidence_id)
  processed_at         (datetime, nullable)
  timestamps
  index(source_object_type, source_object_id)

twin_snapshots                                                 -- KHÔNG BAO GIỜ update giá trị, chỉ insert
  id                       (uuid, pk)
  state_node_id            (uuid, FK twin_state_nodes, cascadeOnDelete)
  predecessor_snapshot_id  (uuid, FK twin_snapshots, nullable, nullOnDelete — tự tham chiếu, T0 = null)
  version_number            (unsignedInteger)
  trigger_event_id          (uuid, FK twin_update_events, restrictOnDelete)
  framework_version_id      (uuid, FK competency_frameworks, restrictOnDelete)
  scoring_rule_version_id   (uuid, FK scoring_rule_versions, restrictOnDelete)
  proficiency_level_id      (uuid, FK proficiency_levels, nullable, nullOnDelete — null khi M0, §1.5)
  numeric_score              (decimal 5,2, nullable — null khi M0)
  confidence_level            (unsignedTinyInteger, nullable — null khi M0, 1|2|3 khi có; xem §3.3 cách tổng hợp)
  snapshot_hash                (string 64 — SHA-256 hex)
  status                        (string 20, default 'active': active|superseded — rút gọn từ 4 giá trị mvp.md,
                                  bỏ 'draft' vì "trạng thái ứng viên" chỉ tồn tại tạm trong logic tính toán,
                                  không lưu DB; bỏ 'restricted' vì thuộc Phân hệ Quyền riêng tư, chưa xây)
  timestamps, softDeletes
  unique(state_node_id, version_number)
  index(snapshot_hash)

twin_snapshot_inputs
  id                 (uuid, pk)
  snapshot_id          (uuid, FK twin_snapshots, cascadeOnDelete)
  input_type            (string 30, default 'appraisal_criterion_result' — Phase 0 chỉ 1 giá trị vì input
                          source duy nhất là Appraisal, §1.1)
  reference_id           (uuid, FK appraisal_criterion_results, restrictOnDelete — FK thật, không "treo",
                          vì bảng đích đã tồn tại sẵn)
  contribution_weight     (decimal 10,4)
  timestamps
  index(snapshot_id), index(reference_id)
```

Không dùng JSON — khớp nguyên tắc xuyên suốt dự án.

### 3.3 Thuật toán "Trạng thái ứng viên" → Hash → Ghi hoặc bỏ qua

Đúng mô tả mvp.md §3 điểm 3 (dòng 1573), cụ thể hóa vào dữ liệu đã có:

1. Khi 1 `AppraisalForm` chuyển `completed` (trigger duy nhất, §1.4), với mỗi `competency_id` xuất hiện
   trong `criterionResults` của form đó:
   - Lấy `subject_person_id` từ `assignment`.
   - Gom **tất cả** `appraisal_criterion_results` của (subject_person_id, competency_id) thuộc các
     `assignment` khác nhau trong cùng `appraisal_cycle`, **chỉ tính các dòng thuộc form đã `completed`**
     (form `draft`/`submitted` chưa tính — chỉ "chốt" bởi `BusinessAdmin`/`OrgManager` mới đủ tin cậy đưa
     vào Snapshot).
2. Nếu tất cả các dòng gom được có `is_insufficient_data = true` (hoặc không gom được dòng nào) →
   **Trạng thái ứng viên = M0** (`proficiency_level_id = null`, `numeric_score = null`,
   `confidence_level = null`).
3. Ngược lại, chạy `RuleExecutor` (§3.4) trên các `numeric_score` (bỏ qua dòng `is_insufficient_data`) →
   ra 1 `numeric_score` tổng hợp (decimal) → làm tròn về `level_value` gần nhất đang tồn tại thật trong
   `proficiency_levels` của competency đó (làm tròn xuống nếu không có mức khớp chẵn) →
   `proficiency_level_id`. `confidence_level` tổng hợp = **giá trị nhỏ nhất** trong các `confidence_level`
   thành phần (nguyên tắc thận trọng: độ tin cậy chung không thể cao hơn mắt xích yếu nhất).
4. Tính "Dấu vân tay" — nạp `state_node_id` + toàn bộ `id` của các `appraisal_criterion_results` đã gom
   (sort tăng dần) + `scoring_rule_version_id` → nối chuỗi bằng dấu phân cách cố định → SHA-256.
5. So với `snapshot_hash` của snapshot `status = active` hiện tại của `state_node` đó (nếu có):
   - **Trùng** → dừng, không ghi gì (chống rác, đúng TW yêu cầu).
   - **Khác hoặc chưa có snapshot nào** → `DB::transaction`: insert `twin_snapshots` mới
     (`predecessor_snapshot_id` = snapshot active cũ, `version_number` = cũ + 1), insert
     `twin_snapshot_inputs` cho từng dòng đã gom (`contribution_weight` lấy từ output của `RuleExecutor`),
     set `status = superseded` cho snapshot cũ (nếu có), cập nhật `twin_state_nodes.current_snapshot_id`
     trỏ về bản mới.

### 3.4 `RuleExecutor` — thực thi `rule_template_code` (giải quyết §1.3)

```
Modules\RulesEngine\Engine\RuleExecutor
  execute(ScoringRuleVersion $version, array $inputs): array{score: float, weights: array<id, float>}
```

- `simple_average` (Phase 0 mặc định, §1.2): `score = avg(numeric_score)`, `weight` mỗi input = `1 / count`.
- `weighted_average`: cần `rule_version_definitions` khai báo biến `w` — Phase 0 **không dùng** template
  này cho Snapshot (chưa có nơi cấu hình `w` theo từng `assessment_method`, §1.2) — vẫn giữ code sẵn sàng
  trong `RuleTemplateCode`, chỉ chưa có đường dẫn dữ liệu để cấp `w` theo ngữ cảnh Appraisal.

### 3.5 Trigger — hook trực tiếp vào `CompleteAppraisalFormAction`, không qua Event bus

Đặt lệnh gọi `RecalculateSnapshotAction` ngay trong `CompleteAppraisalFormAction::handle()` (transaction
cùng lúc set `status = completed`), thay vì phát Event rồi Listener xử lý riêng — đơn giản, dễ debug, đúng
tinh thần Phase 0 (không cần hàng đợi/Event bus khi trigger duy nhất và đồng bộ được). Chuyển sang Event bus
thật khi có ≥ 2 nguồn trigger (Evidence/RulesEngine, §4).

### 3.6 Quyền

`twin.view` (đã có, Individual — sở hữu qua `person_id`), `twin.manage` (BusinessAdmin — mới),
`twin.manage_own` (OrgManager — mới, giới hạn theo tổ chức qua `person->activeMembership()->organization_id`).

## 4. Ngoài phạm vi đợt này

- **Đồ thị phụ thuộc đầy đủ** (`dependency_links`, `recalculation_queue`/`recalculation_batches`, nguồn đa
  hình, xử lý chu trình lặp) — phân hệ độc lập, mvp.md dòng 1576+ (§1.6).
- **Cấu hình `scoring_rule_version` theo từng competency/vị trí** — Phase 0 dùng 1 rule mặc định toàn hệ
  thống (§1.2).
- **`weighted_average` có trọng số riêng theo `assessment_method`** — chưa có nơi cấu hình `w`, để đợt sau
  khi có dữ liệu thật để hiệu chỉnh trọng số hợp lý (§3.4).
- **3 loại sự kiện còn lại** (`evidence_verified`, `evidence_expired`, `rule_changed`) — cần thêm Event
  xuyên `Evidence`/`RulesEngine`, chưa có hạ tầng (§1.4).
- **`status = restricted`** trên `twin_snapshots` — thuộc Phân hệ Quyền riêng tư (PRV), chưa xây.
- **UI "giải trình" chi tiết** (mvp.md §3 điểm 2 — hiển thị đầy đủ nguồn gốc từng input dẫn tới điểm) — Phase
  0 chỉ xây trang xem cơ bản (danh sách snapshot + inputs), chưa làm giao diện tường thuật tự nhiên.
- **`Modules\RulesEngine\Engine\RuleExecutor`** đặt trong `RulesEngine` (đúng domain sở hữu công thức) nhưng
  gọi từ module `Twin` — xác nhận hướng dependency này ở §5, không đảo ngược (Twin phụ thuộc RulesEngine, RulesEngine không biết gì về Twin).

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **Rule mặc định toàn hệ thống (§1.2)** — xác nhận Phase 0 tạo sẵn 1 `scoring_rule_version` template
   `simple_average` dùng chung cho mọi competency, thay vì để trống/chặn Snapshot tới khi cấu hình xong?
2. **Trigger duy nhất qua `CompleteAppraisalFormAction`, không qua Event bus (§1.4, §3.5)** — xác nhận, hay
   muốn dựng sẵn khung Event/Listener ngay từ đầu dù chỉ có 1 listener thật?
3. **Quy tắc tổng hợp `confidence_level` = giá trị nhỏ nhất trong các thành phần (§3.3 bước 3)** — xác nhận,
   hay muốn dùng trung bình (làm tròn), tính theo enum khác cho công bằng hơn?
4. **Làm tròn `numeric_score` về `level_value` gần nhất đang tồn tại thật (§3.3 bước 3)** — xác nhận làm
   tròn xuống khi không khớp chẵn (thận trọng, không "cấp" mức cao hơn thực tế), hay làm tròn gần nhất theo
   toán học thông thường?
5. **Tên module + quyền mới (§1.7, §1.8, §3.6)** — xác nhận `Modules/Twin`, `twin.manage`/`twin.manage_own`?
6. **`twin_snapshots.status` chỉ 2 giá trị `active`/`superseded` (§3.2)** — xác nhận bỏ `draft`/`restricted`
   như đã lý giải, hay cần giữ `restricted` sẵn dù chưa có luồng ẩn dữ liệu thật (cột có nhưng không dùng)?

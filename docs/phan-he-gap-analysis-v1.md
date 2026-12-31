# Đặc tả Phân hệ Phân tích khoảng cách v1 (đề xuất — chưa implement)

> **Đã gỡ trang xem từng người** (`/dashboard/gap-analyses`) ngày 31/12/2026 vì trùng với Bản sao số. Phần tính toán và bảng dữ liệu còn nguyên, dùng cho bản tổng hợp. Quyền `gap_dev.view_own` cũng đã gỡ.

> Đối chiếu đoạn *"Phân hệ Gap Analysis"* trong `mvp.md` (dòng 119, mô tả chi tiết ở dòng 1701–1806, phân hệ
> thứ 1/2 của **Module 5: DEV — Phân tích khoảng cách & Phát triển**) với codebase hiện tại. Cùng khuôn mẫu
> `docs/phan-he-danh-gia-v1.md`/`docs/phan-he-snapshot-v1.md`/`docs/phan-he-do-thi-phu-thuoc-v1.md`: nêu vấn
> đề → đối chiếu hạ tầng đã có → thiết kế đề xuất → câu hỏi cần chốt. **Chưa có dòng code nào được viết** cho
> phân hệ này.

## 0. Phạm vi

mvp.md: so sánh **Trạng thái hiện tại (T0, từ `twin_snapshots`)** với **Mức yêu cầu mục tiêu (từ
`role_profile_competencies`)**, phân loại kết quả vào các nhóm nghiệp vụ (không chỉ 1 con số trừ), và chỉ rõ
nguyên nhân (thiếu minh chứng nào, chưa đạt tiêu chí nào). Đây là phân hệ **đọc dữ liệu** thuần túy — không
tạo minh chứng, không tính điểm mới, chỉ đối chiếu 2 nguồn đã có sẵn.

**Không bao gồm** (phân hệ liền kề, dòng 1807 trở đi, mvp.md gọi là DEV-01..04 "Kế hoạch phát triển") —
`development_plans`/`development_activities`/`development_activity_outcomes`: đó là bước "làm gì để lấp
khoảng trống" sau khi ĐÃ có báo cáo Gap. Tài liệu này dừng ở việc **tạo ra báo cáo**, không xây kế hoạch hành
động (xem §4).

## 1. Vấn đề cần giải quyết

### 1.1 Cả 2 nguồn dữ liệu đầu vào đã có sẵn — không có gì "treo" như các phân hệ trước

Khác hẳn tình huống thường gặp ở các đợt trước (bảng đích chưa tồn tại phải dùng cột "treo"): `twin_snapshots`
(đã xây, `docs/phan-he-snapshot-v1.md`) và `role_profile_competencies` (đã xây, có sẵn đúng 3 cột mvp.md cần —
`min_level`, `target_level`, `is_mandatory`) đều là dữ liệu thật, đã có hàng thật trong DB (2
`role_profile_competencies`, 2 `twin_state_nodes` tại thời điểm viết tài liệu này). Phân hệ này **không bị
chặn bởi phụ thuộc thiếu** — có thể implement ngay.

### 1.2 mvp.md tự mâu thuẫn: nói "6 nhóm" nhưng bảng `gap_category` chỉ liệt kê 5 giá trị

Dòng 1715: *"phải được phân vào 6 nhóm trạng thái: (1) Đã đáp ứng, (2) Cần củng cố, (3) Chưa đáp ứng, (4)
Chưa đủ dữ liệu, (5) Cần xác minh lại/Hết hiệu lực, (6) Không thuộc phạm vi ưu tiên"* — nhưng Bảng 2
(`gap_analysis_items.gap_category`, dòng 1764) chỉ định nghĩa 5 giá trị enum: `met`, `needs_reinforcement`,
`unmet`, `insufficient_data`, `expired` — thiếu giá trị cho nhóm (6). Đề xuất: nhóm (6) "Không thuộc phạm vi
ưu tiên" không phải 1 trạng thái so sánh (không so sánh gì cả — năng lực đó `is_mandatory = false` nên bị
loại khỏi phân tích ngay từ vòng lọc), nên **không cần thêm giá trị enum thứ 6** — xử lý bằng điều kiện lọc
ở Query (`WHERE is_mandatory = true`), không sinh dòng `gap_analysis_items` cho các năng lực tùy chọn trừ khi
người dùng chủ động bật xem (xem §3.2).

### 1.3 `insufficient_data` map thẳng vào TW-01 đã xây — không cần suy luận riêng

mvp.md dòng 1802 tự xác nhận: *"Nếu `current_snapshot_id` trỏ về Snapshot mức M0, `gap_category` gán
`insufficient_data`"*. Kiểm tra: `TwinSnapshot.proficiency_level_id = null` **chính là** biểu diễn M0 đã xây
đúng theo TW-01 (`docs/phan-he-snapshot-v1.md` §1.5/§3.3, đã verify bằng dữ liệu thật). Không cần thêm logic
gì — chỉ cần đọc thẳng cột này.

### 1.4 "Cần xác minh lại/Hết hiệu lực" (`expired`) — trùng khớp gần như nguyên xi với `has_invalidated_inputs` vừa xây ở đợt Đồ thị phụ thuộc

Đây là phát hiện quan trọng nhất: mvp.md thiết kế Gap Analysis **trước khi** biết chi tiết Snapshot sẽ có cột
nào — nhưng khi Snapshot thực sự được xây (đợt trước), nhu cầu "đánh dấu 1 snapshot có input đã mất hiệu lực"
đã được giải quyết bằng `twin_snapshots.has_invalidated_inputs` (`docs/phan-he-do-thi-phu-thuoc-v1.md`, đã
implement + verify bằng dữ liệu thật ở đợt trước — revoke minh chứng/reject mapping → tự động flag). Đề xuất:
`gap_category = expired` khi `current_snapshot.has_invalidated_inputs = true` — **tái dùng thẳng**, không
cần logic "kiểm tra minh chứng hết hạn" riêng ở phân hệ này.

### 1.5 Bảng 3 (`gap_missing_requirements`) — cột `role_profile_evidence_id` trỏ về bảng **không tồn tại**

mvp.md Bảng 3 (dòng 1785) có cột `role_profile_evidence_id → role_profile_evidences.id`. Kiểm tra:
`role_profile_evidences` (mvp.md Bảng 6, phân hệ Hồ sơ vị trí) **đã bị loại khỏi phạm vi từ đợt RoleProfile**
(`docs/phan-he-ho-so-vi-tri-v2.md` §3.6 — "thuộc trách nhiệm Phân hệ Ánh xạ minh chứng, chưa xây") — bảng này
không tồn tại trong DB. Ứng viên thay thế gần nhất: `baseline_evidence_rules` (CompetencyFramework, đã có
cột `criterion_id`+`evidence_type`+`description` — đúng tinh thần "quy định loại minh chứng cần có cho 1
tiêu chí") — bảng này **có tồn tại** nhưng **0 dòng dữ liệu thật** ở toàn bộ hệ thống hiện tại (kiểm tra trực
tiếp: `BaselineEvidenceRule::count() = 0`, kể cả ở 2 bộ dữ liệu demo TECH-01/AGRI-01 đã seed). Kết luận: loại
`missing_type = missing_evidence`/`expired_evidence` (2/3 giá trị enum của Bảng 3) **không thể sinh ra dữ
liệu có ý nghĩa** ở Phase 0 vì nguồn tham chiếu trống rỗng — đề xuất chỉ implement `failed_criterion` (trỏ
`criteria.id`, có dữ liệu thật) ở đợt này (xem §3.3, §4).

### 1.6 Ngưỡng phân biệt `needs_reinforcement` vs `unmet` — mvp.md không định nghĩa số, nhưng dữ liệu đã có sẵn 2 mốc

mvp.md không nói rõ ranh giới giữa "cần củng cố" và "chưa đáp ứng" — chỉ áp dụng khi biết 1 khoảng [thấp,
cao]. Kiểm tra `role_profile_competencies`: đã có sẵn **cả `min_level` lẫn `target_level`** (2 mốc riêng
biệt, không phải 1 mốc `target_level` duy nhất như đoạn mở đầu mvp.md ngụ ý). Đề xuất dùng thẳng 2 mốc này
làm ranh giới — xem công thức cụ thể ở §3.1.

### 1.7 Trigger tạo báo cáo — theo yêu cầu (on-demand) hay tự động theo mỗi Snapshot mới?

mvp.md Bảng 1 có `status: draft/finalized/superseded` ngụ ý báo cáo được **lưu vết theo phiên bản**, không
phải tính xong rồi vứt. Nhưng không có mô tả rõ điểm trigger. Đối chiếu tinh thần đã áp dụng nhất quán ở
Snapshot/Đồ thị phụ thuộc (chỉ tạo hạ tầng cho trigger đã có nhu cầu thật): người tiêu thụ báo cáo Gap là
**con người** (Quản lý xem để quyết định đào tạo ai) chứ không phải 1 tiến trình máy tự động nối tiếp — khác
hẳn Snapshot (người tiêu thụ là hệ thống, cần tính ngay khi có input mới). Đề xuất: **chạy theo yêu cầu**
(nút "Chạy phân tích"), không tự động hook vào sự kiện Snapshot thay đổi — xem §3.4, câu hỏi §5.

## 2. Đối chiếu bảng mvp.md ↔ hạ tầng đã có

| Bảng/khái niệm mvp.md | Trạng thái | Việc cần làm |
|---|---|---|
| `gap_analyses` | Chưa có | Tạo mới, đúng schema mvp.md |
| `gap_analysis_items` | Chưa có | Tạo mới, thuật toán phân loại dùng `min_level`/`target_level`/`has_invalidated_inputs` có sẵn (§1.4, §1.6) |
| `gap_missing_requirements` | Chưa có | Tạo mới, **chỉ** `missing_type = failed_criterion` ở Phase 0 (§1.5) |
| `role_profile_evidences` (FK phụ của Bảng 3) | Không tồn tại | Không dùng — không phải "treo" mà là loại bỏ hẳn (§1.5) |
| `twin_snapshots` (input T0) | Đã có, đã verify | Dùng thẳng |
| `role_profile_competencies` (input mục tiêu) | Đã có, đã verify | Dùng thẳng |
| Nhóm (6) "Không thuộc phạm vi ưu tiên" | Không phải trạng thái dữ liệu | Xử lý bằng filter `is_mandatory` (§1.2) |

## 3. Thiết kế đề xuất

### 3.1 Thuật toán phân loại `gap_category` — hoàn toàn suy ra được từ dữ liệu đã có, không cần nhập tay

Với mỗi `role_profile_competency` (`is_mandatory = true`, `competency_id` khác null) của 1 `role_profile`, đối
chiếu với `current_snapshot` (qua `twin_state_nodes` của `person_id` + `competency_id`):

```
current = current_snapshot?->proficiency_level?->level_value   (null nếu chưa có snapshot hoặc M0)

gap_category =
  match true {
    current_snapshot?->has_invalidated_inputs === true → 'expired',
    current === null                                   → 'insufficient_data',
    current >= target_level                             → 'met',
    current >= min_level                                 → 'needs_reinforcement',
    default                                              → 'unmet',
  }

numeric_gap = current !== null ? (target_level - current) : null   // null khi insufficient_data — không "ép" thành 1 con số (§ giữ đúng tinh thần TW-01, không quy đổi M0 thành mức thấp)

confidence_status = (gap_category in ['met', 'needs_reinforcement'] && current_snapshot->confidence_level < 3)
                     ? 'low_confidence' : null
```

### 3.2 4 bảng — bớt 1 cột không dùng được, rút gọn Bảng 3

```
gap_analyses
  id                 (uuid, pk)
  person_id            (uuid, FK persons, cascadeOnDelete)
  role_profile_id       (uuid, FK role_profiles, restrictOnDelete)
  campaign_id             (uuid, nullable, FK pilot_campaigns, nullOnDelete)
  analyzed_at              (datetime)
  status                    (string 20, default 'draft': draft|finalized|superseded)
  timestamps, softDeletes

gap_analysis_items
  id                             (uuid, pk)
  gap_analysis_id                 (uuid, FK gap_analyses, cascadeOnDelete)
  role_profile_competency_id       (uuid, FK role_profile_competencies, restrictOnDelete)
  current_snapshot_id               (uuid, nullable, FK twin_snapshots, nullOnDelete)
  gap_category                       (string 20: met|needs_reinforcement|unmet|insufficient_data|expired)
  numeric_gap                          (decimal 5,2, nullable)
  confidence_status                     (string 20, nullable: low_confidence)
  timestamps
  index(gap_analysis_id), index(gap_category)

gap_missing_requirements                -- Phase 0: chỉ missing_type = 'failed_criterion' (§1.5, §3.3)
  id                       (uuid, pk)
  gap_analysis_item_id       (uuid, FK gap_analysis_items, cascadeOnDelete)
  missing_type                 (string 20, default 'failed_criterion')
  criterion_id                    (uuid, FK criteria, restrictOnDelete)
  description                       (string 255)
  timestamps
```

Không dùng JSON, không có "treo" — mọi FK đều trỏ tới bảng có thật.

### 3.3 Sinh `gap_missing_requirements` — chỉ liệt kê tiêu chí chưa đạt (đúng dữ liệu đang có)

Với mỗi `gap_analysis_item` có `gap_category` thuộc {`needs_reinforcement`, `unmet`}: liệt kê các `criteria`
của competency đó ở các mức từ `(current_level + 1)` đến `target_level` (dùng thẳng cấu trúc "criterion gắn
1 level" đã chốt ở CFM, `docs/phan-he-cau-truc-nang-luc-v1.md`) — mỗi criterion tạo 1 dòng
`missing_type = failed_criterion`, `description` sinh tự động (VD: *"Chưa đạt tiêu chí M3: Có khả năng thiết
lập quy trình ghi chép nhật ký đồng ruộng điện tử..."*).

### 3.4 Module mới `GapAnalysis` — trigger thủ công, tái dùng permission đã seed sẵn từ trước

`App\Enums\PermissionEnum::GAP_DEV_MANAGE` (`gap_dev.manage`) **đã tồn tại và đã gán cho `OrgManager`** từ
trước (chưa từng dùng — đúng kiểu "quyền chờ sẵn đúng phân hệ" như `twin.view` đã gặp ở đợt Snapshot). Dùng
thẳng, không cần permission mới cho vai trò quản lý. Còn thiếu quyền cho `Individual` tự xem gap của chính
mình (câu hỏi §5) và `BusinessAdmin` xem toàn hệ thống.

Action `RunGapAnalysisAction(Person $person, RoleProfile $roleProfile): GapAnalysis` — với mỗi lần chạy: tạo
1 `gap_analyses` mới (`status = draft`), set `status = superseded` cho báo cáo `draft` liền trước của cùng
(person, role_profile) nếu có, sinh toàn bộ `gap_analysis_items` + `gap_missing_requirements` theo thuật toán
§3.1/§3.3. Không có bước "finalized" tự động — để trống cho người dùng chủ động chốt khi cần dùng làm căn cứ
lập kế hoạch phát triển (khi phân hệ DEV liền kề được xây, xem §4).

## 4. Ngoài phạm vi đợt này

- **Phân hệ Kế hoạch phát triển** (`development_plans`/`development_activities`/
  `development_activity_outcomes`, mvp.md dòng 1807+) — phân hệ liền kề, tiêu thụ output của Gap Analysis,
  chưa xây.
- **`missing_type = missing_evidence`/`expired_evidence`** — nguồn tham chiếu (`baseline_evidence_rules`) có
  bảng nhưng 0 dữ liệu thật, không sinh được nội dung có ý nghĩa (§1.5). Xây lại khi CFM có dữ liệu
  `baseline_evidence_rules` thật.
- **Trạng thái `finalized` tự động / quy trình duyệt báo cáo** — Phase 0 chỉ có `draft`/`superseded`, việc
  "chốt" (nếu cần) để thao tác thủ công đơn giản, không xây quy trình duyệt riêng.
- **Dashboard tổng hợp toàn tổ chức** (mvp.md §3 điểm 1 — đếm "bao nhiêu nhân viên thiếu kỹ năng AIW-02 ở
  mức M3") — Phase 0 chỉ xây báo cáo theo từng cá nhân, trang tổng hợp nhiều người để đợt sau.

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **Nhóm (6) "Không thuộc phạm vi ưu tiên" xử lý bằng filter `is_mandatory`, không thêm giá trị enum
   (§1.2)** — xác nhận, hay muốn hiển thị rõ các năng lực tùy chọn này trong báo cáo (với 1 `gap_category`
   riêng) thay vì ẩn hẳn?
2. **Chỉ implement `missing_type = failed_criterion`, bỏ 2 loại còn lại vì nguồn dữ liệu trống (§1.5, §3.2,
   §4)** — xác nhận?
3. **Trigger thủ công qua nút "Chạy phân tích", không tự động hook vào sự kiện Snapshot thay đổi (§1.7,
   §3.4)** — xác nhận, hay muốn tự động chạy lại khi `twin_snapshots` của người đó có bản ghi mới (giống
   pattern Twin đã dùng)?
4. **Quyền xem** — `OrgManager` đã có sẵn `gap_dev.manage`. Cần thêm quyền nào cho `Individual` (tự xem gap
   của mình) và `BusinessAdmin` (xem toàn hệ thống)? Đề xuất `gap_dev.view_own` (Individual) và tái dùng
   `gap_dev.manage` cho BusinessAdmin (gán thêm role) — xác nhận?
5. **Tên module** — `Modules/GapAnalysis` (bám sát tên phân hệ), hay đặt trong 1 module khác đã có (không có
   module nào thực sự gần — module này đọc dữ liệu từ cả RoleProfile lẫn Twin, không thuộc hẳn về bên nào)?

# Đặc tả Phân hệ Ánh xạ v1 (evidence_criterion_mappings)

> Đối chiếu đoạn "Phân hệ Ánh xạ (Mapping)" trong `mvp.md` (dòng 1186–1295, phân hệ thứ 3 của **Module 3:
> EVM**, mô tả tóm tắt ở dòng 107: *"Liên kết 1 minh chứng với nhiều tiêu chí năng lực, đánh giá mức độ liên
> quan độc lập với trạng thái xác minh của file"*) với codebase hiện tại. Khác với 2 phân hệ trước
> (`docs/phan-he-thu-thap-v1.md`, `docs/phan-he-workflow-minh-chung-v1.md`), phân hệ này **đã được implement**
> ở một đợt trao đổi nhanh trước đó (không qua bước viết doc trước) — tài liệu này tổng hợp lại đầy đủ phần
> đối chiếu + quyết định đã chốt + log thực thi, theo đúng khuôn mẫu các phân hệ khác để hồ sơ được nhất quán.

## 0. Phạm vi

Đúng nghĩa dòng 1188 mvp.md: trả lời câu hỏi *"Minh chứng vật lý này chứng minh cho tiêu chí năng lực nào, ở
mức độ liên quan bao nhiêu, ai/hệ thống nào đưa ra nhận định đó?"*. Đây là cầu nối giữa dữ liệu thô (Intake +
Workflow, đã xây) và khung chuẩn (CFM, đã xây) — thành phần cuối cùng để một minh chứng thực sự "có ý nghĩa"
trong hệ thống thay vì chỉ là 1 file nằm im.

**Không bao gồm** (đã chốt loại khỏi phạm vi — xem §1.2, §1.3): gợi ý ánh xạ tự động bằng AI
(`ai_mapping_suggestions`), quy trình duyệt riêng cho gợi ý AI (`mapping_human_reviews`), ánh xạ chi tiết cấp
độ chỉ báo (`mapping_indicator_details`).

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng cho khái niệm "ánh xạ tiêu chí" — xác nhận cụ thể

Grep `render_migration_file.json` (88 bảng tại thời điểm bắt đầu đợt này) và toàn bộ `Modules/Evidence`:
không có bảng nào biểu diễn quan hệ N-N giữa `evidences` và `criteria`. `Modules\RulesEngine\Models\
EvidenceMapping` (bảng `evidence_mappings`, xây ở đợt Phiên bản & Quy tắc) **không phải bảng này** — nó nối
Evidence với `competency_id` (cấp Năng lực) phục vụ tính điểm qua Rules Engine, khác cấp độ và mục đích với
`evidence_criterion_mappings` mvp.md mô tả ở đây (nối với `criterion_id` — cấp Tiêu chí, phục vụ việc "minh
chứng này có đủ căn cứ áp vào tiêu chí nào" trước khi tới bước tính điểm). Hai bảng độc lập, không thay thế
nhau, tránh nhầm lẫn như đã từng lưu ý ở `docs/phan-he-phien-ban-quy-tac-v1.md` §1.5 (ranh giới với
`Modules\Assessment\score_rules`).

### 1.2 `ai_mapping_suggestions`/`mapping_human_reviews` — không xây ở đợt này vì chưa có AI producer thật

mvp.md dòng 1200 mô tả luồng: *"AI (LLM) đọc file minh chứng, dò CSDL Tiêu chí, đưa ra gợi ý... nằm ở bảng
trung gian, chờ Chuyên gia duyệt"*. Kiểm tra codebase: module `AiCopilot` hiện là khung rỗng (theo
`CLAUDE.md`, mục "Blueprint concepts with no module yet" xác nhận multi-assistant AI split ch.18 chưa có
namespace riêng), không có bất kỳ tích hợp LLM nào đọc file minh chứng. Xây 2 bảng lưu output AI +
quy trình duyệt gợi ý AI khi chưa có AI nào sinh ra dữ liệu là hạ tầng chờ sẵn cho tính năng không tồn tại —
cùng logic đã áp dụng nhất quán ở Intake (`evidence_security_scans` — Phase 0 không giả vờ có ClamAV) và
Workflow (không xây `ai_assisted` thật, chỉ giữ chỗ trong enum).

### 1.3 `mapping_indicator_details` — không tương thích với quyết định đã chốt ở CFM

mvp.md dòng 1276 đề xuất bảng ánh xạ ở cấp độ Chỉ báo (Indicator), trỏ `indicators.id`. Khi build
`docs/phan-he-cau-truc-nang-luc-v1.md`, quyết định đã chốt là **gộp Criterion + Indicator thành 1 bảng
`criteria`** (comment migration: *"Tiêu chí + chỉ báo hành vi (gộp Bảng 5+6 mvp.md)"*) — không còn entity
`Indicator` độc lập để `mapping_indicator_details` tham chiếu. Xây bảng này theo đúng mvp.md sẽ phá vỡ quyết
định đã chốt trước đó; giữ nguyên schema CFM hiện tại, không xây bảng con cấp chỉ báo.

### 1.4 Ranh giới thẩm quyền — ai được tạo/duyệt ánh xạ, dùng permission nào

mvp.md không tự quyết định lớp thẩm quyền cho riêng phân hệ Mapping. Đối chiếu 2 permission đã có sẵn từ đợt
Workflow: `evidence.crud` (chủ sở hữu minh chứng) và `evidence.verify` (Assessor) — đủ để phân biệt 2 vai:
chủ sở hữu tự đề xuất (chưa đủ thẩm quyền xác nhận) và Assessor xác nhận (đủ thẩm quyền). Không cần permission
mới — quyết định đã chốt ở §5.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm mvp.md | Hạ tầng đã có | Việc cần làm |
|---|---|---|
| `evidence_criterion_mappings.evidence_id` → `evidences.id` | Bảng `evidences` đã tồn tại | Dùng thẳng |
| `evidence_criterion_mappings.criterion_id` → `criteria.id` | Bảng `criteria` đã tồn tại (CFM) | Dùng thẳng |
| `person_id` (ABAC) | mvp.md đề xuất denormalize `person_id` — **đã bỏ theo quyết định người dùng** (xem §5), suy ra được qua `evidence.person_id` khi cần lọc | Không thêm cột, join qua `evidence` khi cần |
| `relevance_score`/`confidence_score` (Integer, thang 1-5 theo mvp.md) | — | Đổi thành `decimal(5,2)` theo quyết định người dùng — linh hoạt hơn cho AI chấm điểm dạng phần trăm sau này |
| `status` (4 giá trị theo mvp.md: `pending_review/active/rejected/superseded`) | — | Rút gọn còn 3 giá trị (`draft/confirmed/rejected`) theo quyết định người dùng — bỏ `superseded` vì Phase 0 chưa có luồng thay thế ánh xạ cũ |
| `mapping_source` (3 giá trị: `manual_user/manual_expert/ai_suggested`) | — | Rút gọn còn 2 giá trị (`manual/system`) — chưa có AI nên không cần tách `manual_user` khỏi `manual_expert` (đã phân biệt qua `status` khởi tạo khác nhau — xem §3.3) |
| Quyền tạo/duyệt | `evidence.crud`, `evidence.verify` đã có sẵn từ đợt Workflow | Dùng thẳng, không thêm permission |
| Dropdown chọn tiêu chí | Chưa có Query nào liệt kê Criteria theo Competency | Xây `ListMappableCriteriaHandler` mới |

## 3. Thiết kế đã triển khai

### 3.1 Vị trí: `Modules/Evidence` (không tách module mới)

Tiếp tục đúng tiền lệ đã chốt ở Intake §3.1 và Workflow — Intake/Workflow/Mapping đều thao tác trên cùng
domain `Evidence`.

### 3.2 1 bảng lõi — theo đúng schema đã chốt cùng người dùng

```
evidence_criterion_mappings
  id (uuid, pk)
  evidence_id        (uuid, FK evidences, cascadeOnDelete)
  criterion_id        (uuid, FK criteria, cascadeOnDelete)
  mapping_source        (string 20, default 'manual': manual|system)
  relevance_score        (decimal 5,2, nullable)
  confidence_score        (decimal 5,2, nullable — để dành cho AI sau này)
  status                   (string 20, default 'draft': draft|confirmed|rejected)
  timestamps (không softDeletes — xóa cứng khi hủy ánh xạ nháp, không cần lưu lịch sử xóa)
  index(evidence_id), index(criterion_id), index(status)
```

Không dùng JSON — khớp nguyên tắc xuyên suốt dự án.

### 3.3 Luồng nghiệp vụ — quy tắc "ai tạo, status gì" (đã implement trong `StoreEvidenceCriterionMappingAction`)

- Chủ sở hữu minh chứng (`evidence.crud` + `person_id` khớp) tự đề xuất ánh xạ → `status = draft`,
  `mapping_source = manual`.
- Assessor (`evidence.verify`) tự map → `status = confirmed` thẳng (đủ thẩm quyền, không cần bước duyệt lại).
- Assessor xác nhận/bác bỏ 1 ánh xạ đang `draft` do chủ sở hữu đề xuất → nút Xác nhận/Bác bỏ riêng
  (`UpdateEvidenceCriterionMappingStatusAction`), độc lập với `verification_status` của Workflow (đúng dòng
  107 mvp.md: *"đánh giá mức độ liên quan độc lập với trạng thái xác minh của file"*).

### 3.4 Quyền — dùng thẳng permission đã có, không thêm mới

`EvidencePolicy::mapToCriteria()` (chủ sở hữu HOẶC `evidence.verify`), `EvidenceCriterionMappingPolicy::
updateStatus()`/`delete()` — không đăng ký permission mới trong `PermissionEnum`, đúng quyết định §1.4.

### 3.5 UI — tích hợp vào 2 nơi đã có, không tạo trang riêng

- Trang "Hàng chờ xác minh" (Assessor): khối "🎯 Ngữ cảnh đánh giá" hiển thị mapping hiện có + form đề xuất
  thêm (dropdown Criteria nhóm theo Competency qua `optgroup`).
- Trang chi tiết minh chứng (`evidences/show.blade.php`, chủ sở hữu): hiển thị read-only danh sách ánh xạ đã
  có, không có form đề xuất mới ở đây (đề xuất luôn thực hiện từ trang hàng chờ, nơi cả 2 vai đều truy cập
  được nếu đủ quyền).

## 4. Ngoài phạm vi

- **Gợi ý AI + duyệt gợi ý AI** (`ai_mapping_suggestions`, `mapping_human_reviews`) — chờ có AI producer thật
  (xem §1.2).
- **Ánh xạ cấp độ Chỉ báo** (`mapping_indicator_details`) — không tương thích schema CFM đã gộp (xem §1.3).
- **Trạng thái `superseded`** — chưa có luồng "thay thế ánh xạ cũ bằng ánh xạ mới" ở Phase 0; khi 1 tiêu chí
  cần ánh xạ lại, tạo dòng `EvidenceCriterionMapping` mới, dòng cũ giữ nguyên `confirmed`/`rejected` (không
  tự động chuyển trạng thái) — nếu cần thu hồi 1 ánh xạ đã `confirmed`, đây là gap thật để dành đợt sau.
- **Sự kiện lan truyền tới Đồ thị phụ thuộc** khi `status` chuyển `confirmed` (mvp.md §3 điểm 2, dòng 1292) —
  vẫn đúng như đã ghi nhận nhiều lần: Đồ thị phụ thuộc là phân hệ riêng, chưa xây.

## 5. Quyết định đã chốt (qua trao đổi trực tiếp, không qua bước hỏi-đáp doc trước)

- **5.1 Phạm vi**: chỉ bảng lõi `evidence_criterion_mappings`, bỏ 3 bảng còn lại (AI suggestion, human
  review, indicator detail) — người dùng xác nhận qua lựa chọn "Chỉ bảng lõi (Recommended)".
- **5.2 Schema chốt**: bỏ cột `person_id` (denormalize) mvp.md đề xuất; đổi `relevance_score`/
  `confidence_score` từ Integer sang `decimal(5,2)`; rút gọn `mapping_source` còn 2 giá trị, `status` còn 3
  giá trị — người dùng tự viết schema này trực tiếp trong câu trả lời, đã triển khai đúng nguyên văn.

## 6. Log thực thi

### 6.1 Migration & module

Thêm 1 bảng vào `render_migration_file.json` (tổng 89 bảng), generate cô lập đúng quy trình đã dùng cho các
đợt trước (chỉ giữ file mới, khôi phục 104 file bị rename ngoài ý muốn), migrate trực tiếp không dùng
`--fresh` (DB đang có dữ liệu thật từ các đợt trước). 2 enum mới (`EvidenceCriterionMappingSource`,
`EvidenceCriterionMappingStatus`), model `EvidenceCriterionMapping`, quan hệ 2 chiều thêm vào `Evidence`
(`criterionMappings()`) và `Criterion` của `CompetencyFramework` (`evidenceMappings()`, cross-module).

### 6.2 CRUD & Query

`StoreEvidenceCriterionMappingData`/`Action`, `UpdateEvidenceCriterionMappingStatusAction`,
`EvidenceCriterionMappingPolicy`, `EvidenceCriterionMappingController` (`store`/`confirm`/`reject`/
`destroy`), `ListMappableCriteriaQuery`/`Handler` (nhóm Criteria theo Competency cho dropdown).

### 6.3 Verify

Test qua HTTP thật (không phải suy đoán): chủ sở hữu tự đề xuất ánh xạ → `status=draft`,
`mapping_source=manual` đúng; Assessor thấy trong khối "Ngữ cảnh đánh giá" ở trang hàng chờ → bấm Xác nhận
→ `status=confirmed`; Assessor tự map trực tiếp → thẳng `confirmed` không qua `draft`. Đã dọn sạch dữ liệu
test (kể cả 1 `Criterion` tạo tạm vì DB chưa có criteria thật tại thời điểm test).

## Cập nhật 31/12/2026

Trang chi tiết minh chứng là nơi duy nhất để xem, xác minh, đồng ý tiêu chí và hỏi thêm người nộp. Đã gỡ `ListMappableCriteriaQuery`/`Handler`
(liệt kê mọi tiêu chí của mọi khung): danh sách tiêu chí nay lấy theo hồ sơ vị trí, dùng chung `SubmissionGuide` với lúc nộp. Đã gỡ ô nhập
`relevance_score`, `confidence_score` và `verification_method` vì không nơi nào dùng; cột trong CSDL giữ nguyên. Minh chứng hết hạn nộp lại được.

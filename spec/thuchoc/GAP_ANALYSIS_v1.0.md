# THUCHOCVN — Đặc tả kỹ thuật: Phân tích khoảng cách (Gap Analysis) & Kế hoạch triển khai

| Thuộc tính | Thông tin |
|---|---|
| Mã tài liệu | THV-GAP-001 |
| Phiên bản | 1.2 |
| Ngày lập | 04/08/2026 |
| Loại | Nội bộ — phân tích kỹ thuật, phái sinh từ tài liệu nền |
| Tài liệu nguồn | `THUCHOCVN_Technical_System_Description_v1.1.docx`, `THUCHOCVN_BA_Process_UseCase_Diagrams_v1.0.pptx`, `THUCHOCVN_SRS-01_Identity_Organization_v1.0.docx`, `THUCHOCVN_SRS-02_TCD_TICF_Foundation_v1.0.docx` (cùng thư mục `spec/thuchoc/`) |
| Đối tượng đọc | Product Owner, Tech Lead, Dev, QA |
| Phạm vi | Đối chiếu yêu cầu trong 4 tài liệu trên với trạng thái thực tế của codebase Laravel, xác định việc cần làm, sizing sơ bộ và rủi ro |
| Trạng thái | **FOUNDATION DRAFT** — xem Phụ lục B (Sign-off checklist) để biết điều kiện chuyển sang ACCEPTED |

### Lịch sử phiên bản

| Version | Ngày | Thay đổi | Trạng thái |
|---|---|---|---|
| 1.0 | 04/08/2026 | Bản đầu: đối chiếu code vs. 4 tài liệu nguồn, 44 việc cần làm theo nhóm | Draft — đã qua đánh giá chuyên sâu (`content.md`) |
| 1.1 | 04/08/2026 | Hardening theo đánh giá: Open Decision Register đầy đủ (34 mục), chuẩn hóa nhãn trạng thái về đúng 3 giá trị, methodology % coverage theo nhóm FR (thay số ước lượng rhetorical), effort+dependency cho 46 việc cần làm, traceability mịn hơn (BR/AC/UC + reverse index), phase exit criteria, mở rộng rủi ro, verification appendix, sign-off checklist, glossary/assumptions | Draft — đã qua đánh giá residual lần 2 |
| 1.2 | 04/08/2026 | Khắc phục residual sau đánh giá lần 2: thêm TCD-09/TCD-10 (đóng 2 FR bị bỏ sót — SRS02-FR-TCD-009/-012, xóa dangling reference); sửa lại đúng tổng số việc cần làm (50, không phải 46) ở §6.3; thêm DoD cho GOV-08/OPS-TCD-03; sửa 3 chỗ dangling "§10" → "§8"; chuẩn hóa nhãn "Đăng ký/mời user" về CÓ MỘT PHẦN; ghi chú "chốt 1 lần, cập nhật cả 2 hàng" cho cặp OPEN trùng (04/IAM-06, 05/IAM-08); thêm cột Priority band vào Open Decision Register; thêm disclaimer coverage, rủi ro R9 (self-registration còn mở), làm rõ phase cutover ID-06/GOV-08 | Draft — chờ Tech Lead/PO ký nhận theo Phụ lục B |

> **Quy ước nhãn trạng thái (chỉ dùng đúng 3 giá trị này, không biến thể):**
> - **ĐÃ CÓ** — cơ chế trong code đáp ứng đúng ý yêu cầu.
> - **CÓ MỘT PHẦN** — có cơ chế liên quan nhưng thiếu field/rule/enforcement so với yêu cầu; luôn kèm mô tả thiếu gì trong cùng ô.
> - **CHƯA CÓ** — không tìm thấy cơ chế tương ứng trong code tại thời điểm khảo sát.

---

## 0. Giả định & Thuật ngữ

### 0.1 Giả định (Assumptions)

| # | Giả định | Ảnh hưởng nếu sai |
|---|---|---|
| A1 | Codebase tại thời điểm khảo sát (xem Phụ lục A) là baseline ổn định, không có nhánh song song đang refactor Identity/Assessment | Nếu có nhánh khác đang sửa cùng module, gap analysis này cần chạy lại |
| A2 | 4 tài liệu `spec/thuchoc/` là **nguồn yêu cầu chính thức mới nhất**, có ưu tiên cao hơn `spec/nghiencuu/hesinhthai.docx` khi có xung đột | Nếu PO coi 2 tài liệu ngang hàng, cần workshop hoà giải riêng (không nằm trong phạm vi tài liệu này) |
| A3 | Toàn bộ 44+ việc cần làm trong tài liệu này được thực hiện **trong cùng codebase hiện tại** (không rewrite từ đầu) | Nếu có quyết định viết lại nền tảng, effort/dependency ở đây không còn giá trị |
| A4 | "SRS-03 TCMS", "SRS-04 WDT", "SRS-05 WIP" (nêu ở Phụ lục B của Technical System Description) chưa tồn tại trong `spec/thuchoc/` tại thời điểm viết — nằm ngoài phạm vi | Khi 3 tài liệu này xuất hiện, cần chạy lại gap analysis cho TCMS/WDT/WIP (xem §8) |
| A5 | % coverage ở §3.2/§4.2 dùng phương pháp đếm theo Requirement ID cấp nhóm (xem methodology), **không phải** audit từng dòng code so với từng FR — một số dòng đánh giá dựa trên suy luận hợp lý từ khảo sát cấp khái niệm, được đánh dấu rõ khi không có xác nhận trực tiếp | Nếu cần độ chính xác cao hơn cho ước lượng effort thương mại, cần audit FR-by-FR có test case đi kèm |

### 0.2 Thuật ngữ (Glossary — rút gọn, xem Phụ lục A của SRS-01/SRS-02 để có bản đầy đủ)

| Thuật ngữ | Định nghĩa ngắn |
|---|---|
| TCD | Từ điển năng lực chuẩn (Competency Dictionary) — SRS-02 |
| TICF | Khung ngành & vai trò (Industry & Role Framework) — SRS-02 |
| TCMS | Assessment & Development (thu thập minh chứng, đánh giá, IDP) — SRS-03, chưa có tài liệu |
| WDT | Workforce Digital Twin — SRS-04, chưa có tài liệu |
| WIP | Workforce Intelligence & Decision Card — SRS-05, chưa có tài liệu |
| Consulting OS | Hệ điều hành nội bộ triển khai dự án 8-workspace — tương ứng `Modules/BusinessProject` |
| Tenant / Organization | Ranh giới dữ liệu của một tổ chức khách hàng — `app/Shared/Tenancy` |
| Person / Assignment | Person = hồ sơ cá nhân độc lập; Assignment = quan hệ person↔position/org_unit có thời hạn — khái niệm SRS-01 chưa có model tương ứng trong code (xem §3.1) |
| Competency Group | 6 nhóm CORE/BEH/DIG/INN/LEAD/FUN theo TCD Core — khác với `domain_code` tự do hiện tại của `Modules/Assessment` |
| Career Band | Cấp độ nghề nghiệp (VD B1–B5), độc lập với Proficiency Level (1–5) |

---

## 1. Tóm tắt điều hành

### 1.1 Kết quả tổng quan

| Domain | Module code tương ứng | Coverage (methodology §3.2/§4.2) | Ghi chú |
|---|---|---|---|
| SRS-01 Identity & Organization | `app/Shared/Tenancy/*`, `Modules/Organization`, `Modules/Employee`, `Modules/Department`, `Modules/Branch`, `Modules/RoleScope`, `Modules/ActivityLog`, `config/permissions.php` | **~26%** (14.5/56 điểm FR, xem §3.2) | Hạ tầng multi-tenant + RBAC nền đúng hướng; phần yếu nhất là Person/Account/Assignment (~8%) |
| SRS-02 TCD/TICF Foundation | `Modules/Assessment`, `Modules/JobTitle`, `Modules/Survey` | **~15%** (7/48 điểm FR, xem §4.2) | Mô hình hiện tại (digital-literacy domain scoring) **khác gốc** so với "từ điển năng lực chuẩn" mà spec yêu cầu — cần domain model mới |

> Số liệu này là **ước lượng có phương pháp cấp nhóm FR** (xem §3.2/§4.2 để thấy cách tính từng dòng), không phải audit dòng-lệnh 1:1 từng requirement. Số liệu ban đầu ở bản 1.0 ("~30–35%" / "~10–15%") nằm trong cùng khoảng, được xác nhận lại qua tính toán chi tiết hơn ở bản 1.1.

### 1.2 Phạm vi & ngoài phạm vi

**Trong phạm vi tài liệu này:** SRS-01 (Identity & Organization), SRS-02 (TCD/TICF Foundation), phần kiến trúc tổng thể liên quan trực tiếp (§2).

**Ngoài phạm vi (chưa đánh giá vì chưa có tài liệu nguồn):**
- TCMS (SRS-03), WDT (SRS-04), WIP (SRS-05) — chưa có tài liệu trong `spec/thuchoc/`.
- DATA-01 (ERD vật lý đầy đủ), API-01 (OpenAPI/event schema chốt), SEC-01 (threat model chi tiết), QA-01 (test plan/UAT pack) — theo Phụ lục B của Technical System Description, các tài liệu này "sẽ được phát triển sau".
- Chiến lược test tự động chi tiết (unit/integration/UAT) cho các việc cần làm — tài liệu này chỉ nêu Definition of Done ở mức nhóm (§3.6/§4.9), không viết test plan.
- Effort/estimate theo ngày-người thực tế — chỉ có effort class (S/M/L/XL, xem §3.3) mang tính tương đối, không phải estimate thương mại.

### 1.3 Vì sao gap này quan trọng (so what)

- **Nếu không đóng gap Identity trước:** mọi module phụ thuộc (TCD/TICF/TCMS/WDT/WIP) sẽ phải tự implement lại các khái niệm Person/Assignment/Delegation theo cách riêng, dẫn tới N mô hình RBAC khác nhau trong cùng hệ thống — đúng loại lỗi mà tài liệu nguồn liệt là rủi ro "Critical" (Tenant data leakage, Privilege escalation, xem §21 Technical System Description).
- **Nếu tiếp tục mở rộng `Modules/Assessment` thay vì xây TCD/TICF mới:** rủi ro cao nhất là phá vỡ luồng chấm điểm D1–D6/certification đang chạy trong production (xem rủi ro R1, §7), vì việc "vá" đòi hỏi thay đổi ý nghĩa của các cột đã có dữ liệu thật.
- **Nếu không chốt Open Decision Register (§2) trước Sprint 0:** không thể ước lượng effort chính xác cho bất kỳ việc nào ở §3.3/§4.3, vì nhiều quyết định (DB engine, account-per-tenant, scale 5-mức có cố định hay không) làm thay đổi cấu trúc bảng cốt lõi.

---

## 2. Kiến trúc tổng thể & Open Decision Register

### 2.1 Đối chiếu 7 lớp kiến trúc (Phần 5.1 Technical System Description) vs. hiện trạng

| Lớp | Yêu cầu tài liệu nguồn | Hiện trạng codebase | Trạng thái |
|---|---|---|---|
| Experience | Web portal, dashboard, customer-safe demo | Laravel Blade + Vite 8 + Tailwind 4 + DaisyUI 5 + Alpine.js | **CÓ MỘT PHẦN** — đã có, nhưng OPEN-01 (Blade/Livewire vs SPA) chưa chốt nên không thể coi là "final decision", chỉ là "hiện trạng đang chạy" |
| Application/API | Laravel modules, REST API, validation, RBAC, hợp đồng OpenAPI `/api/v1/*` | NWIDART Modules (37 module) + Spatie Permission | **CÓ MỘT PHẦN** — có khung module/RBAC, chưa có OpenAPI hợp đồng chuẩn hóa |
| Workflow | Job/queue, scheduler, approval, webhook, n8n adapter | Laravel queue + `ringlesoft/laravel-process-approval` (dùng ở `BusinessProject`) | **CÓ MỘT PHẦN** — chưa có n8n adapter, chưa có webhook layer chuẩn hóa |
| Domain | TCD, TICF, TCMS, WDT, WIP, Consulting OS | TCD/TICF/WDT/WIP **chưa tồn tại**; Consulting OS ≈ `Modules/BusinessProject` (đã xây, xem memory `bcos-vertical-slice-1-implementation`) | **CHƯA CÓ** (trừ Consulting OS) |
| AI Gateway | Prompt registry, provider adapter, guardrail, AI Run Store | `Modules/AiCopilot` — một copilot chung | **CHƯA CÓ** — chưa tách Prompt Registry/Guardrail/AI Run Store |
| Data | PostgreSQL/MySQL, Redis, object storage, audit store | SQLite (dev, theo `CLAUDE.md`) | **CÓ MỘT PHẦN** — OPEN-02 (Postgres/MySQL production) chưa chốt |
| Integration | HRIS/LMS/CRM/Sheets/Zalo/Email/API | Chưa có adapter layer chuẩn hóa | **CHƯA CÓ** |

**Đánh giá mức áp dụng nguyên tắc "Version everything" (mục 2.3 tài liệu nguồn):** `Modules/Assessment` có pattern versioning tốt nhất hiện có — `AssessmentConfigSnapshot` + `CreateConfigSnapshotAction`/`RestoreConfigFromSnapshotAction` cho phép tạo/khôi phục version, **nhưng KHÔNG có checksum field** để phát hiện thay đổi ngoài workflow (đã verify: bảng `assessment_config_snapshots` không có cột `checksum`). `BusinessProject` (Phase 3, theo memory) có template versioning nhưng độ append-only/restorable chưa được verify lại trong tài liệu này (ngoài phạm vi). → Kết luận: nguyên tắc "version everything" **CÓ MỘT PHẦN** ở toàn hệ thống, thiếu checksum nhất quán.

### 2.2 Open Decision Register (đầy đủ — hợp nhất 3 nguồn)

> Đây là **nguồn duy nhất** cần tham chiếu cho mọi OPEN-* được nhắc trong tài liệu này. Cột "Việc bị chặn" trỏ tới ID việc cần làm ở §3.3/§4.3.
>
> **Priority band** (bổ sung 1.2, để giảm tải nhận thức khi đọc 34 dòng): **Sprint-0** = phải chốt ngay trong Sprint 0/COMP-0/Sprint IAM-0, không có gì code được trước khi chốt · **Phase-1** = chặn Identity core (§6, Phase 1) · **Phase-2** = chặn TCD/TICF core (§6, Phase 2) · **Before-pilot** = chặn UAT/production/hợp đồng, có thể chốt muộn hơn Phase 1-2 · **Sau-core** = ảnh hưởng module ngoài phạm vi trực tiếp tài liệu này (AI Gateway, WDT/WIP), có thể chốt sau khi core ổn định.
>
> **Ghi chú cặp OPEN trùng nội dung:** OPEN-04 ↔ OPEN-IAM-06 (permission catalog) và OPEN-05 ↔ OPEN-IAM-08 (retention) mô tả **cùng một quyết định nghiệp vụ**, chỉ khác vì xuất phát từ 2 tài liệu nguồn khác nhau (Technical System Description vs. SRS-01) — giữ cả 2 ID để traceability với nguồn, nhưng **chỉ cần chốt 1 lần**. Khi chốt, phải cập nhật đồng thời cả hai hàng (đừng sửa 1 hàng rồi để hàng kia stale).

#### 2.2.1 Open decisions cấp hệ thống (Technical System Description §21)

| ID | Quyết định | Phương án | Owner | Hạn chốt | Priority band | Việc bị chặn |
|---|---|---|---|---|---|---|
| OPEN-01 | Frontend: Laravel Blade/Livewire hay SPA? | (a) Blade/Livewire (giữ nguyên) · (b) SPA (Vue/React) tách API | Tech Lead | Sprint 0 | Sprint-0 | Toàn bộ UI mới của TCD/TICF/Identity |
| OPEN-02 | Database production: PostgreSQL hay MySQL? | (a) PostgreSQL (JSON/array tốt hơn cho competency versioning) · (b) MySQL (đồng bộ với CHECK constraint đang dùng ở Employee/Branch) | Tech Lead/Data | Sprint 0 | Sprint-0 | ORG-01, TCD-02 (thiết kế bảng version) |
| OPEN-03 | Consulting OS và nền tảng khách hàng dùng chung codebase/DB đến giai đoạn nào? | (a) Chung đến hết MVP · (b) Tách ngay từ Sprint 0 | PO/Architect | Sprint 0 | Sprint-0 | Ranh giới tenant isolation cho mọi module mới |
| OPEN-04 *(↔ OPEN-IAM-06, chốt 1 lần)* | Permission catalog & dữ liệu nhạy cảm theo persona | (a) Catalog tĩnh trong `config/permissions.php` (mở rộng) · (b) Catalog động có bảng riêng | PO/BA/Security | Trước dev IAM | Phase-1 | RBAC-01, RBAC-02 |
| OPEN-05 *(↔ OPEN-IAM-08, chốt 1 lần)* | Evidence retention, consent và quyền phản hồi | (a) Retention cố định theo loại dữ liệu · (b) Retention theo hợp đồng từng tenant | PO/Legal/Customer | Trước pilot | Before-pilot | ID-07 (retention/soft-delete Person/Assignment), TCD-07 (evidence rule) |
| OPEN-06 | Scoring policy & calibration threshold cho use case đầu tiên | (a) Method Council tự quyết · (b) Pilot với khách hàng rồi hiệu chuẩn | Method Council | Trước WDT | Sau-core | Ngoài phạm vi trực tiếp (ảnh hưởng TCMS/WDT), nhưng chặn TCD-04 (scale 5 mức) gián tiếp |
| OPEN-07 | AI provider/data-processing terms & budget | (a) OpenAI qua AI Gateway · (b) Multi-provider ngay từ đầu | PO/Tech/Finance | Trước AI gateway | Sau-core | Ngoài phạm vi trực tiếp tài liệu này |
| OPEN-08 | SLA/RPO/RTO thương mại | (a) Giữ RPO 24h/RTO 8h như PROPOSED trong Technical System Description §16.2 · (b) Nâng cấp theo yêu cầu khách hàng | PO/Operations | Trước hợp đồng | Before-pilot | Ngoài phạm vi trực tiếp tài liệu này |

#### 2.2.2 Open decisions IAM (SRS-01 §20)

| ID | Quyết định | Phương án | Owner | Hạn chốt | Priority band | Việc bị chặn |
|---|---|---|---|---|---|---|
| OPEN-IAM-01 | Một account dùng nhiều tenant hay account riêng từng tenant? | (a) 1 account — nhiều tenant (cần bảng liên kết) · (b) Account riêng từng tenant (đơn giản hơn, đang gần giống hiện trạng) | PO/Tech/Security | Trước data model | Phase-1 | ID-01, ID-06 (migration Person/Assignment) |
| OPEN-IAM-02 | Email/password có đủ cho pilot hay bắt buộc SSO? | (a) Email/password đủ (Fortify hiện tại) · (b) Bắt buộc SSO OIDC/SAML | PO/Customer/Tech | Trước auth build | Phase-1 | AUTH-01, AUTH-02 |
| OPEN-IAM-03 | MFA áp dụng cho role/action nào ngoài admin? | (a) Chỉ System Admin · (b) Mọi role có quyền export/quản trị nhạy cảm | Security/PO | Trước UAT | Before-pilot | AUTH-03 |
| OPEN-IAM-04 | Person unique key và rule chống trùng? | (a) Match theo email+phone · (b) Match theo national_id/tax_code | Data/HR/PO | Trước import | Phase-1 | ID-02, OPS-01 |
| OPEN-IAM-05 | Cho phép nhiều primary assignment hay không? | (a) Không, luôn 1 primary · (b) Cho phép nếu có policy override | Method/HR | Trước assignment | Phase-1 | ID-03, ID-04 |
| OPEN-IAM-06 *(↔ OPEN-04, chốt 1 lần)* | Permission catalog và sensitive-field matrix cuối cùng | (a) Catalog theo module hiện tại (`PermissionEnum`) mở rộng · (b) Catalog theo resource/action/constraint mới hoàn toàn | BA/Security/PO | Sprint IAM-0 | Sprint-0 | RBAC-01, RBAC-02 |
| OPEN-IAM-07 | Two-person approval cho role/export/policy nào? | (a) Chỉ role System Admin/Org Admin · (b) Mọi role có `sensitivity=high` | PO/Security | Sprint IAM-0 | Sprint-0 | RBAC-03 |
| OPEN-IAM-08 *(↔ OPEN-05, chốt 1 lần)* | Retention từng entity và legal hold process? | (a) Retention class cố định per-entity · (b) Retention theo hợp đồng | PO/Legal/Customer | Trước pilot | Before-pilot | ID-07 |
| OPEN-IAM-09 | Access review cadence và inactive-account threshold? | (a) 90 ngày · (b) Theo policy tenant | Security/Ops | Trước production | Before-pilot | RBAC-04 |
| OPEN-IAM-10 | System Admin visibility và break-glass procedure? | (a) System Admin không mặc định đọc dữ liệu nhạy cảm, có break-glass có audit riêng · (b) System Admin có full visibility nhưng mọi truy cập bị audit chi tiết | Security/Tech | Trước production | Before-pilot | AUTH-03, OPS-03 |
| OPEN-IAM-11 | Import partial-commit có được phép? Threshold bao nhiêu? | (a) All-or-nothing · (b) Partial commit nếu lỗi < X% | Data/Customer | Trước migration | Phase-1 | OPS-01 |
| OPEN-IAM-12 | SLA xử lý correction/data subject request? | (a) 30 ngày · (b) Theo luật hiện hành (PDPA-tương-đương) | PO/Ops/Legal | Trước hợp đồng | Before-pilot | ID-05 |

#### 2.2.3 Open decisions Competency/Framework (SRS-02 §20)

| ID | Quyết định | Phương án | Owner | Hạn chốt | Priority band | Việc bị chặn |
|---|---|---|---|---|---|---|
| OPEN-COMP-01 | Namespace và cơ quan cấp mã cho core/industry/tenant? | (a) Namespace 3 tầng cố định (`CORE.*`, `IND.*`, `ORG.*`) · (b) Namespace tự do có validate uniqueness | Method/Data/Tech | COMP-0 | Sprint-0 | TCD-01, TCD-02 |
| OPEN-COMP-02 | Canonical language là tiếng Việt; chính sách bản dịch/approval? | (a) Chỉ tiếng Việt ở MVP, đa ngữ là FUTURE · (b) Song ngữ ngay từ đầu | PO/Method | COMP-0 | Sprint-0 | TCD-09 |
| OPEN-COMP-03 | TCD Core chỉ dùng 1 scale 5 mức hay cho phép scale riêng theo competency? | (a) 1 scale 5 mức cố định cho toàn TCD Core · (b) Scale riêng cho package được phê duyệt | Method/PO | Trước data model | Phase-2 | TCD-03, TCD-04 |
| OPEN-COMP-04 | Tolerance tổng weight và cách xử lý mapping optional? | (a) Tolerance ±2% · (b) Tolerance theo policy từng role profile | Method/BA | Trước role profile | Phase-2 | TICF-03 |
| OPEN-COMP-05 | Mức completeness tối thiểu để Draft→Review/Pilot/Approved? | (a) 100% field bắt buộc + ≥1 indicator/level · (b) Threshold theo config | Method/QA | Trước workflow | Phase-2 | GOV-03 |
| OPEN-COMP-06 | Approval: một người, hai người hay hội đồng theo loại object? | (a) 1 người cho Draft→Review, 2 người cho →Approved · (b) Hội đồng (Method Council) cho mọi object Core | PO/Method | COMP-0 | Sprint-0 | GOV-03, GOV-04 |
| OPEN-COMP-07 | Field tenant được override và field nào bị khóa? | (a) Cho override mức độ yêu cầu (min/target/weight), khóa định nghĩa/indicator · (b) Cho override rộng hơn theo whitelist config | Method/Security | Trước inheritance | Phase-2 | GOV-01 |
| OPEN-COMP-08 | Policy license/visibility cho core, customer-derived và external mapping? | (a) Core = public trong tenant đã mua · (b) Theo license matrix riêng từng package | PO/Legal | Trước pilot | Before-pilot | GOV-06 |
| OPEN-COMP-09 | Breaking-change classification và transition window? | (a) Breaking = đổi min_level/target_level/removed field, window 30 ngày · (b) Theo semver-like policy | Tech/Data/Method | Trước publish | Phase-2 | GOV-02 |
| OPEN-COMP-10 | NFR scale thực tế theo số ngành/tenant/role profile? | (a) Benchmark theo giả định Technical System Description §15.1 (≤10 tenant pilot) · (b) Benchmark riêng cho TCD/TICF (số lớn hơn dự kiến do nhiều version) | PO/Tech | Trước benchmark | Sau-core | Ngoài phạm vi trực tiếp — ảnh hưởng NFR §4.8 |
| OPEN-COMP-11 | Source monitoring thủ công hay bán tự động ở MVP? | (a) Thủ công (Method Owner theo dõi source cập nhật) · (b) Job tự động cảnh báo `source.version_stale` | Method/Ops | Trước vận hành | Sau-core | GOV-02 |
| OPEN-COMP-12 | AI suggestion được bật ở giai đoạn nào và model governance reference? | (a) Sau khi core TCD/TICF ổn định (Phase 2.5+) · (b) Ngay từ Phase 2 với guardrail chặt | PO/AI/Security | Sau core build | Sau-core | Ngoài phạm vi trực tiếp tài liệu này |
| OPEN-COMP-13 | Format customer-safe export và watermark/license note? | (a) PDF/JSON có watermark cố định · (b) Theo template riêng từng khách hàng | PO/Sales/Legal | Trước demo | Before-pilot | OPS-TCD-03 |
| OPEN-COMP-14 | Ai sở hữu/tái sử dụng competency tùy biến do khách hàng đóng góp? | (a) THUCHOCVN sở hữu, có thể đưa vào Core sau ẩn danh · (b) Khách hàng giữ quyền sở hữu riêng, không tái sử dụng | PO/Legal/Customer | Trước hợp đồng pilot | Before-pilot | GOV-01, GOV-06 |
| **OPEN-COMP-15** *(mới, bổ sung ở bản 1.1)* | Số phận dài hạn của `job_titles` (catalog HR hiện tại) khi có `job_roles`/taxonomy TICF: giữ song song hay hợp nhất? | (a) **[đề xuất]** Giữ `job_titles` cho mục đích payroll/HR nội bộ, thêm bảng ánh xạ `job_title_id ↔ job_role_id` (nullable, optional) khi tenant áp dụng TICF · (b) Hợp nhất hoàn toàn, migrate `job_titles` thành `job_roles` cấp thấp nhất | PO/Method/Tech | Trước Phase 2 (TICF taxonomy) | Phase-2 | TICF-01, TICF-02 |

**Tổng số open decision cần chốt: 34** (8 hệ thống + 12 IAM + 14 COMP mới, cộng OPEN-COMP-15 bổ sung ở 1.1). Không còn OPEN nào được viện dẫn trong tài liệu này mà không có định nghĩa ở bảng trên. Trong đó **8 OPEN thuộc Sprint-0** (OPEN-01/02/03, OPEN-IAM-06/07, OPEN-COMP-01/02/06) là nhóm phải chốt trước tiên.

---

## 3. SRS-01 — Identity & Organization

### 3.1 Bản đồ hiện trạng (đã xác minh trực tiếp — xem Phụ lục A)

| Khái niệm SRS-01 | File/model hiện tại | Trạng thái |
|---|---|---|
| Tenant context runtime | `app/Shared/Tenancy/TenantContext.php`, `app/Shared/Tenancy/OrganizationScope.php`, `app/Shared/Tenancy/Traits/BelongsToOrganization.php` | **ĐÃ CÓ** — static singleton hydrate bởi middleware, global scope `organization_id`, fail-safe khi context rỗng, bypass cho `super-admin` |
| Organization (vật lý) | Một bảng `organizations` duy nhất (uuid, name, slug, status, settings json), mở rộng qua `database/migrations/extensions/2026_07_17_010412_000275_add_is_system_and_owner_id_and_tax_code_to_organizations_table.php` (thêm `is_system`, `owner_id`, `tax_code`) | **CÓ MỘT PHẦN** |
| Organization (model) | `App\Shared\Tenancy\Models\Organization` (base, dùng bởi `TenantContext`/`OrganizationScope`) và `Modules\Organization\Models\Organization extends BaseOrganization` (thêm fillable: tax_code, phone, email, website, industry, description, logo_path, address, city, country, postal_code, province_code, ward_code, full_address) | **Quyết định kỹ thuật (không phải OPEN):** mọi field nghiệp vụ mới (§3.3 mục ORG-01) phải thêm vào **cùng bảng `organizations`** qua migration dạng `extensions/*` và expose qua `Modules\Organization\Models\Organization` (fillable). Class base `App\Shared\Tenancy\Models\Organization` giữ nguyên tối giản vì `TenantContext`/`OrganizationScope` phụ thuộc trực tiếp vào nó — không thêm business field ở đây. |
| Organization status | `app/Shared/Tenancy/Enums/OrganizationStatus.php` — 3 case: `Active`, `Suspended`, `Inactive` | **CÓ MỘT PHẦN** — thiếu `Draft`, `PendingApproval`, `Archived` so với lifecycle 5 trạng thái SRS01-FR-ORG-003 yêu cầu |
| Org unit / cây tổ chức | `Modules/Department/app/Models/Department.php` (bảng `departments`: `parent_id`, `branch_id`, `merged_into_id`, `effective_from`/`effective_to` DATE — **đã verify có 2 cột này**), `Modules/Branch/app/Models/Branch.php` (bảng `branches`: `parent_id`, `path`, `depth` giới hạn 0–2, `opened_at`/`closed_at` DATE — **đã verify KHÔNG có `effective_from`/`effective_to`**, chỉ có cặp field khác ý nghĩa là ngày mở/đóng chi nhánh) | **CÓ MỘT PHẦN** — Department có effective-period đúng field name yêu cầu; Branch dùng field khác ý nghĩa (open/close date của chi nhánh vật lý, không phải effective-period cho thay đổi cấu trúc) |
| Position | `Modules/JobTitle/app/Models/JobTitle.php` (bảng `job_titles`: `code`, `name`, `category` enum executive/manager/supervisor/staff/intern/consultant, `level` 1–20, `is_system`/`is_locked`/`is_active`) | **CHƯA CÓ** — đây là catalog chức danh dùng chung toàn tổ chức, không phải Position instance có `headcount`/`manager_position_id`/`effective_period` riêng theo org_unit |
| Person/Account/Assignment | `Modules/Employee/app/Models/Employee.php` (bảng `employees`: `user_id` nullable, `branch_id`, `department_id`, `job_title_id`, `manager_id` self-ref FK `ON DELETE SET NULL`, `status` (active/on_leave/resigned/terminated, CHECK constraint DB), `employment_type`) | **CÓ MỘT PHẦN** — `user_id` nullable cho phép Employee tồn tại trước khi có account (khớp một phần ý "Person trước Account"), nhưng gộp luôn info cá nhân + tổ chức + assignment vào 1 bảng phẳng, không tách Person/Assignment |
| Chống cycle Department/Branch | Comment trong migration: `chk_dept_no_self_ref`/`chk_branch_no_self_ref` **"enforced at app layer"** (MySQL 8 không cho CHECK constraint tham chiếu chính PK tăng dần) | **CÓ MỘT PHẦN** — chỉ chặn ở controller (loại trừ self+descendants khi chọn parent), không có service method có test riêng, không có CTE-check trước khi lưu |
| RBAC nền | `config/permissions.php` + `config/permission.php` (`'teams' => true`, `team_foreign_key = organization_id`) dùng Spatie Permission | **ĐÃ CÓ** nền multi-tenant qua Spatie Teams |
| RBAC scope theo đơn vị + thời hạn | `Modules/RoleScope/app/Models/UserRoleScope.php` (bảng `user_role_scopes`: `role_id`, `scope_branch_id`, `scope_dept_id`, `granted_by`, `granted_at`, `expires_at`, `note`) | **CÓ MỘT PHẦN** — có scope branch/dept + expiry, nhưng tách rời khỏi permission Spatie (permission là string tĩnh trong `PermissionEnum`, không biết về scope này), không có scope `subtree`/`self`/`owned`/`project` tổng quát |
| Deny-by-default | `app/Providers/AppServiceProvider.php:46` — `Gate::before()` chỉ bypass `super-admin` | **ĐÃ CÓ** |
| Audit log | `Modules/ActivityLog/app/Models/ActivityLog.php` mở rộng Spatie Activitylog qua `database/migrations/extensions/2026_07_17_010412_000277_add_level_and_organization_id_and_module_to_activity_log_table.php` (`level`, `organization_id`, `module`, `action`, `actor_name`, `actor_ip`, `request_id`, `session_id`, `subject_label`) | **CÓ MỘT PHẦN** — có correlation qua `request_id`, có before/after một phần qua `properties` mặc định của Spatie, nhưng append-only chỉ là convention (không có DB constraint/privilege chặn UPDATE/DELETE trên bảng `activity_log`), không có bảng riêng tên `audit_events` |
| MFA | `config/fortify.php` — `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])` | **CÓ MỘT PHẦN** — 2FA tồn tại nhưng optional theo user, không có middleware ép buộc theo role |
| Đăng ký/mời user | `config/fortify.php` — `Features::registration()` bật (self-service registration qua `/register`) | **CÓ MỘT PHẦN** — có cơ chế đăng ký nhưng sai mô hình: `Features::registration()` là self-service (user tự đăng ký), xung đột với luồng "Org Admin mời user" bắt buộc ở SRS01-UC-05 (user chỉ được activate qua token, không tự đăng ký); cần giới hạn lại phạm vi dùng sau khi ID-03 (Invitation) hoàn thành — xem §3.5 và rủi ro R9 (§7) |
| Invitation | *(không tìm thấy bảng/model)* | **CHƯA CÓ** |
| Delegation | *(không tìm thấy bảng/model)* | **CHƯA CÓ** |

### 3.2 Coverage breakdown theo nhóm FR — methodology

**Phương pháp:** với mỗi Requirement ID trong nhóm, gán điểm ĐÃ CÓ = 1.0, CÓ MỘT PHẦN = 0.5, CHƯA CÓ = 0, rồi lấy trung bình theo số FR trong nhóm (lấy từ SRS-01 §7). Các dòng đánh dấu *(suy luận)* nghĩa là chưa có xác nhận trực tiếp bằng code/test, chỉ suy luận hợp lý từ khảo sát cấp khái niệm ở §3.1 — coi là giả định cần xác nhận lại khi lập backlog chi tiết.

| Nhóm FR | Số FR | Full (1.0) | Partial (0.5) | None (0) | Coverage |
|---|---|---|---|---|---|
| SRS01-FR-ORG (Tenant & Org) | 8 | 1 | 3 | 4 | **31%** |
| SRS01-FR-STR (Org unit & Position) | 10 | 0 | 6 | 4 | **30%** |
| SRS01-FR-ID (Person/Account/Assignment) | 12 | 0 | 2 | 10 | **8%** |
| SRS01-FR-AUTH (Authentication & session) | 8 | 1 | 3 | 4 | **31%** |
| SRS01-FR-RBAC (Authorization/Delegation) | 10 | 2 | 3 | 5 | **30%** |
| SRS01-FR-OPS (Import/Export/Audit/Notify) | 8 | 0 | 6 *(2 suy luận)* | 2 | **31%** |
| **Tổng SRS-01** | **56** | **4** | **23** | **29** | **≈26% (14.5/56)** |

**Nhận xét:** phần yếu nhất tuyệt đối là **Person/Account/Assignment (8%)** — đây cũng là phần có nhiều việc cần làm nền tảng nhất (tách Person, xây Assignment, Invitation), nên nên ưu tiên cao trong Phase 1 (§6).

> **Disclaimer (bổ sung 1.2):** thang điểm 0/0.5/1.0 là rời rạc theo thiết kế (không dùng thang liên tục 0–1) để giữ tính lặp lại — mọi dòng CÓ MỘT PHẦN đều được gán đúng 0.5 bất kể mức độ "một phần" thực tế nhiều hay ít (ví dụ FR-ORG-002 CÓ MỘT PHẦN vì thiếu vài field, và FR-ID-006 sẽ được gán 0 vì hoàn toàn chưa có — không có mức trung gian khác). Đây là lựa chọn có chủ đích để tránh ngụy biện độ chính xác giả (false precision), không phải sai sót. Các dòng đánh dấu *(suy luận)* dựa trên khảo sát cấp khái niệm ở §3.1, chưa có xác nhận trực tiếp bằng test/runtime — coi % coverage là **ước lượng định hướng cho việc lên kế hoạch**, không phải số liệu audit chính xác tuyệt đối.

### 3.3 Việc cần làm

> Chú giải cột **Effort**: S = &lt;3 ngày · M = 3–10 ngày · L = 1–3 sprint · XL = nhiều sprint/ảnh hưởng migration dữ liệu thật.

#### (A) Tenant & Organization — nhóm ORG

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| ORG-01 | Bổ sung `OrganizationStatus`: thêm case `Draft`, `PendingApproval`, `Archived`; thêm cột `code` (unique, khác `slug`), `locale`, `timezone`, `purpose`, `retention_policy_id` vào bảng `organizations` qua migration `extensions/*` mới, expose qua `Modules\Organization\Models\Organization` | SRS01-FR-ORG-001, -003, -006 | SRS01-BR-002, SRS01-AC-002 | M | — | OPEN-02 |
| ORG-02 | Thiết kế bảng mới `organization_versions` (version, config_json, status, effective_at, approved_by) | SRS01-FR-ORG-005 | SRS01-UC-02 | L | ORG-01 | OPEN-02 |
| ORG-03 | "Deployment snapshot" khi activate/publish config tổ chức — tái dùng ý tưởng `Modules/Assessment/app/Actions/CreateConfigSnapshotAction.php` | SRS01-FR-ORG-008 | SRS01-UC-01 (bước 6) | M | ORG-02 | — |
| ORG-04 | Policy template theo loại tổ chức/pilot (SHOULD) | SRS01-FR-ORG-007 | — | S | ORG-01 | — |

#### (B) Organization unit & Position — nhóm STR

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| STR-01 | Chuyển kiểm tra chống cycle của `Department`/`Branch` từ convention controller sang service method có test (CTE recursive check trước khi lưu `parent_id`) | SRS01-FR-STR-001, -006 | SRS01-BR-005, SRS01-AC-003 | M | — | — |
| STR-02 | Thêm `effective_from`/`effective_to` cho `Branch` (Department đã có) — quyết định: dùng đúng tên cột như Department để nhất quán | SRS01-FR-STR-004 | — | S | — | — |
| STR-03 | Tách **Position** khỏi `JobTitle` (catalog): bảng mới `positions` (org_unit_id, job_title_id tham chiếu, manager_position_id self-ref, headcount, status, effective_from/to) | SRS01-FR-STR-005, -006 | SRS01-UC-04 | L | STR-01, STR-02 | OPEN-IAM-05 |
| STR-04 | "Impact preview" trước khi move/archive Department/Branch/Position (liệt kê Employee/Position bị ảnh hưởng) | SRS01-FR-STR-003, -007 | SRS01-AC-003, SRS01-AC-004 | M | STR-03 | — |

#### (C) Person, Account, Assignment — nhóm ID

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| ID-01 | Thiết kế bảng mới **Person** (identity cá nhân, độc lập trước khi có account) — chưa migrate dữ liệu, chỉ thiết kế + song song với `Employee` | SRS01-FR-ID-001 | SRS01-UC-06 | L | — | OPEN-IAM-01 |
| ID-02 | Thống nhất account lifecycle `Invited → Pending → Active → Suspended → Archived`, tách khỏi employment status (`employees.status` giữ nguyên cho mục đích HR) | SRS01-FR-ID-003 | SRS01-BR-007, SRS01-AC-008 | M | ID-01 | — |
| ID-03 | Bảng mới `invitations` (organization_id, person_id/email, token_hash, expires_at, used_at, status) — token one-time, revoke khi resend. **AC bắt buộc kèm theo (không tách việc riêng, để tránh bị quên — xem R9 §7):** route `/register` (Fortify `Features::registration()`) phải bị giới hạn lại cho user tenant thường ngay khi ID-03 merge | SRS01-FR-ID-004, SRS01-FR-OPS-005 | SRS01-BR-016, SRS01-AC-005 | M | ID-01, ID-02 | OPEN-IAM-02 |
| ID-04 | Bảng mới `assignments` (person_id, position_id, org_unit_id, type, fte, is_primary, start/end, status) tách khỏi `employees`; chống overlap 2 primary assignment | SRS01-FR-ID-006, -007 | SRS01-BR-006, SRS01-AC-006 | XL | ID-01, STR-03 | OPEN-IAM-05 |
| ID-05 | Duplicate-person detection & merge-review queue (không tự merge) | SRS01-FR-ID-002 | SRS01-BR-008 | M | ID-01 | OPEN-IAM-04 |
| **ID-06** *(mới, bổ sung 1.1)* | **Migration milestone:** chuyển dữ liệu `employees` hiện tại sang mô hình Person + Assignment mới — xem kế hoạch chi tiết ở §3.4 | SRS01-FR-ID-001, -006 | — | XL | ID-01, ID-04 | OPEN-IAM-01, OPEN-IAM-05 |
| **ID-07** *(mới, bổ sung 1.1)* | Enforce retention/soft-delete cho Person/Assignment theo `retention_policy_id` (archive/anonymize khi hết mục đích, giữ nguyên nếu có legal hold) | SRS01-FR-ORG-004, §13.2 Privacy controls | SRS01-BR-020 | M | ORG-01, ID-01 | OPEN-05, OPEN-IAM-08 |

#### (D) RBAC & Delegation — nhóm RBAC

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| RBAC-01 | Thiết kế permission catalog mới theo `resource + action + constraint/scope` (tenant/org_unit/subtree/self/owned/project) — bảng `permissions` riêng thay cho string tĩnh | SRS01-FR-RBAC-002 | SRS01-UC-07 | L | OPEN-04/OPEN-IAM-06 phải chốt trước | OPEN-04, OPEN-IAM-06 |
| RBAC-02 | Hợp nhất `Modules/RoleScope` vào permission catalog mới (RBAC-01) — 1 nguồn sự thật cho scope, không tách rời Spatie nữa | SRS01-FR-RBAC-003 | SRS01-AC-007 | L | RBAC-01 | OPEN-04, OPEN-IAM-06 |
| RBAC-03 | Model **Delegation** mới (delegator, delegatee, permission/task scope, start/end, reason, approver); mọi audit event của delegatee ghi `on_behalf_of` | SRS01-FR-RBAC-007, -008 | SRS01-UC-08, SRS01-AC-009 | L | RBAC-01 | OPEN-IAM-07 |
| RBAC-04 | Two-person approval / Separation-of-Duties khi gán role nhạy cảm — tái dùng `ringlesoft/laravel-process-approval` **ở mức record-level** (gate cho hành động "gán role"), không phải field-level (xem §4.7 để biết giới hạn package) | SRS01-FR-RBAC-005 | SRS01-BR-012 | M | RBAC-01 | OPEN-IAM-07, OPEN-IAM-09 |

#### (E) Import/Export/Audit — nhóm OPS

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| OPS-01 | Import cơ cấu & người dùng: staging → validate → preview → commit, idempotency-key, reconciliation report — tổng quát hóa service Import hiện có (FastExcel, dùng cho Assessment/Survey theo memory Phase 3) sang Organization/Employee | SRS01-FR-OPS-001 | SRS01-UC-11, SRS01-AC-011 | L | STR-03, ID-04 | OPEN-IAM-04, OPEN-IAM-11 |
| OPS-02 | Export dữ liệu nhạy cảm: approval + watermark + expiry + signed URL — mở rộng `app/Foundation/Export/ExportColumnResolver.php`/`SurveyExportBuilder.php` | SRS01-FR-OPS-002 | SRS01-UC-12, SRS01-AC-012 | M | RBAC-01 | — |
| OPS-03 | Bảng `audit_events` append-only đúng nghĩa: cân nhắc revoke UPDATE/DELETE privilege ở DB user cho bảng audit, hoặc trigger chặn; giữ tương thích với `Modules/ActivityLog` hiện có (không viết lại từ đầu) | SRS01-FR-OPS-003 | SRS01-AC-013 | M | — | OPEN-IAM-10 |

#### (F) Auth — nhóm AUTH

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| AUTH-01 | MFA bắt buộc theo role nhạy cảm — middleware mới kiểm tra role trước khi cho qua route nhạy cảm, dựa trên `Features::twoFactorAuthentication()` đã có sẵn | SRS01-FR-AUTH-003 | SRS01-NFR-SEC-002 | M | RBAC-01 | OPEN-IAM-03 |
| AUTH-02 | Step-up authentication cho action nhạy cảm (export, đổi role, đổi security policy) — middleware riêng, không dùng `confirmPassword` chung của Fortify | SRS01-FR-AUTH-006 | — | M | AUTH-01 | — |
| AUTH-03 | Session/device tracking chủ động (bảng `sessions`/device mới, issued_at/last_seen/revoke) | SRS01-FR-AUTH-005 | SRS01-AC-008 | M | — | OPEN-IAM-10 |

### 3.4 Migration milestone: Employee → Person + Assignment (ID-06)

Đây là migration dữ liệu thật, không chỉ thiết kế bảng — cần kế hoạch riêng vì `employees` đang có dữ liệu sản xuất (branch_id/department_id/job_title_id/manager_id gắn trực tiếp).

**Phase gắn với từng bước (bổ sung 1.2 — làm rõ khi nào cutover xảy ra, không chỉ "policy không xóa bảng cũ"):**

| Bước | Nội dung | Phase |
|---|---|---|
| 1. Chuẩn bị | Tạo bảng `persons`/`assignments` mới (song song ID-01/ID-04), KHÔNG xóa `employees` | Phase 1 |
| 2. Backfill | Mỗi `employees` row → 1 `persons` row (copy field cá nhân) + 1 `assignments` row (copy branch_id/department_id/job_title_id/manager_id → position_id sau khi STR-03 map xong, `is_primary = true`) | Phase 1 |
| 3. Dual-write | `Employee` model giữ nguyên API công khai hiện tại, bên trong proxy qua `Person`+`Assignment` mới; mọi module khác dùng `Employee` không bị ảnh hưởng | Phase 1 → Phase 1.5 |
| 4. Reconciliation | So sánh số lượng + checksum field giữa `employees` cũ và `persons`+`assignments` mới | Cuối Phase 1.5, **là điều kiện exit criteria của Phase 1.5** (§6.2) |
| 5. **Cutover (điểm quyết định)** | Chỉ sau khi bước 4 pass 100% trên dữ liệu thật: chuyển các module đọc/viết trực tiếp `Employee` sang đọc qua `Person`+`Assignment`; `employees` chuyển vai trò thành bảng read-model/lịch sử | **Đầu Phase 2** (không cutover trong MVP nếu Phase 1.5 chưa pass — xem rollback) |
| 6. Rollback plan | Nếu bước 4 fail hoặc phát sinh lỗi sau cutover: giữ `employees` là nguồn đọc chính, tạm hoãn cutover sang phase sau, không xóa bảng cũ | Bất kỳ lúc nào trước khi bước 5 hoàn tất |

**Rủi ro liên quan:** xem R2 (§7).

### 3.5 Tương tác với Fortify (bổ sung 1.1)

- `config/fortify.php` hiện bật `Features::registration()` — đây là **self-service registration** (user tự đăng ký qua `/register`), xung đột với SRS01-UC-05 ("Mời và kích hoạt người dùng": Org Admin mời, user chỉ activate qua token, không tự đăng ký). **Khuyến nghị:** giữ `Features::registration()` chỉ cho luồng tạo System Admin/tenant đầu tiên (SRS01-UC-01), tắt hoặc chặn route `/register` cho user thông thường sau khi ID-03 (Invitation) hoàn thành — mọi user tenant phải qua luồng invitation.
- `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])` đã có sẵn hạ tầng 2FA; AUTH-01 (MFA bắt buộc theo role) **không cần viết lại 2FA**, chỉ cần middleware ép buộc setup trước khi truy cập route nhạy cảm nếu role yêu cầu.
- `Features::updatePasswords()`/`resetPasswords()` tái dùng được cho activation flow (user set password lần đầu qua token invitation, dùng cùng cơ chế reset-password của Fortify).

### 3.6 Definition of Done theo nhóm (§3.3)

| Nhóm | DoD |
|---|---|
| ORG | Migration có rollback; `OrganizationStatus` mới có test transition; deployment snapshot tạo được và đọc lại đúng version |
| STR | Test tự động chống cycle (tạo cycle phải fail); impact preview trả đúng danh sách bị ảnh hưởng trước khi archive |
| ID | Person/Assignment CRUD có test tenant-isolation; chống overlap 2 primary có test; migration ID-06 có script reconciliation chạy được trên dữ liệu seed |
| RBAC | Permission catalog mới có test "deny by default"; Delegation có test on_behalf_of xuất hiện đúng trong audit |
| OPS | Import có test idempotency (chạy 2 lần cùng file không tạo trùng); export có test signed-URL hết hạn |
| AUTH | Middleware MFA/step-up có test route nhạy cảm bị chặn khi chưa xác thực đủ |

---

## 4. SRS-02 — TCD/TICF Foundation

> **Nhận định giữ nguyên từ bản 1.0 (đã được đánh giá xác nhận là insight quan trọng nhất của tài liệu):** `Modules/Assessment` hiện tại là mô hình **"digital literacy domain scoring"** (6 domain D1–D6 tự do, 4 certification level cố định theo tên) — khác gốc với "từ điển năng lực chuẩn có version/state-machine/inheritance" mà SRS-02 yêu cầu. Khuyến nghị: xây domain mới (`Modules/Competency`, `Modules/RoleFramework`), không vá `Modules/Assessment`/`Modules/JobTitle`.

### 4.1 Bản đồ hiện trạng (đã xác minh trực tiếp field-level)

| Khái niệm SRS-02 | Bảng/model hiện tại (field đã verify) | Trạng thái |
|---|---|---|
| Competency (logical + version) | *(không có)* | **CHƯA CÓ** |
| Competency Group 6 nhóm CORE/BEH/DIG/INN/LEAD/FUN | `assessment_domains`: `assessment_code`, `domain_code` (tự do, VD workflow/sales), `label`, `weight` decimal(5,4), `min_score`/`max_score` int, `sort_order`, `is_active` | **CHƯA CÓ** — cấu trúc bảng tương tự (code/label/sort_order) nhưng semantics khác hoàn toàn (domain chấm điểm khảo sát ≠ taxonomy nhóm năng lực cố định) |
| Proficiency scale 5 mức + descriptor 4 trục | `certification_definitions`: `level_code` (FOUNDATION/PRACTITIONER/PROFESSIONAL/LEADER — 4 mức, không phải 5), `level_order` 1–4, không có cột complexity/autonomy/scope/influence | **CHƯA CÓ** |
| Behavior indicator | *(không có)* | **CHƯA CÓ** |
| Evidence rule | `certification_definitions.requires_impact_score`, `.requires_portfolio_approval` (boolean) | **CÓ MỘT PHẦN** — chỉ 2 cờ boolean, không có loại minh chứng/nguồn/độ mới/verifier/min-count |
| Framework package | *(không có)* | **CHƯA CÓ** |
| Taxonomy Industry→Sector→ValueStream→JobFamily→JobRole | `job_titles`: `code`, `name`, `category` enum (executive/manager/supervisor/staff/intern/consultant), `level` tinyint 1–20 | **CHƯA CÓ** — 1 cấp phẳng, không có 5 cấp taxonomy |
| Job Role purpose/outputs/responsibilities/tasks/career_band | `job_titles.description` (text tự do duy nhất) | **CHƯA CÓ** |
| Role–Competency mapping | `job_title_domain_requirements`: `job_title_id`, `domain_code`, `required_score` decimal(5,2) đơn, `is_critical` tinyint | **CÓ MỘT PHẦN** — thiếu min/target riêng biệt, weight, mandatory flag, effective_date, rationale |
| Publication snapshot | `assessment_config_snapshots`: `assessment_code`, `version`, `aggregation_model`, `classification_type`, `passing_score`, `label_pass`/`label_fail`, `change_note` — quản lý qua `CreateConfigSnapshotAction.php`/`RestoreConfigFromSnapshotAction.php` — **đã verify KHÔNG có cột `checksum`** | **CÓ MỘT PHẦN** |
| State machine Draft→Review→Pilot→Approved→Superseded/Retired | `SurveyStatus` (Draft/Active/Closed), `CampaignStatus` (Draft/Open/Closed/Archived) — enum đơn giản, không có Review/Pilot/Superseded | **CHƯA CÓ** |
| Approved immutable | `Modules/Survey/app/Support/GuardsSurveyIntegrity.php` — chặn xóa field survey khi đã có response | **CÓ MỘT PHẦN** — chỉ scope hẹp cho Survey field, không áp dụng cho competency (vì chưa tồn tại) |
| Tenant override cho global template | Pattern `organization_id` nullable trên `certification_definitions`/`job_title_domain_requirements` ("null = global template", override = tạo row riêng cùng code) | **CÓ MỘT PHẦN** — có ý tưởng 2 tầng (global/tenant) nhưng không lưu diff/rationale/approver/effective_period, không giữ liên kết lineage tới object nguồn |
| Audit | Spatie Activitylog (`ScoreBand` dùng `LogsActivity`, log name "scoring") | **CÓ MỘT PHẦN** — hạ tầng sẵn có, chưa áp dụng cho publish/override/retire |

### 4.2 Coverage breakdown theo nhóm FR — methodology

Cùng phương pháp §3.2 (ĐÃ CÓ=1.0 / CÓ MỘT PHẦN=0.5 / CHƯA CÓ=0, trung bình theo số FR mỗi nhóm, lấy từ SRS-02 §7).

| Nhóm FR | Số FR | Full (1.0) | Partial (0.5) | None (0) | Coverage |
|---|---|---|---|---|---|
| SRS02-FR-TCD (Từ điển năng lực) | 12 | 0 | 3 | 9 | **13%** |
| SRS02-FR-TICF (Industry & Role) | 12 | 0 | 2 | 10 | **8%** |
| SRS02-FR-VER (Version/lifecycle) | 9 | 0 | 4 *(2 suy luận)* | 5 | **17%** |
| SRS02-FR-INH (Inheritance) | 7 | 0 | 3 *(1 suy luận)* | 4 | **21%** |
| SRS02-FR-OPS (Search/Import/Export/Audit) | 8 | 1 | 1 *(suy luận)* | 6 | **19%** |
| **Tổng SRS-02** | **48** | **1** | **13** | **34** | **≈15% (7/48)** |

**Nhận xét:** nhóm **TICF (8%)** yếu nhất — đúng như dự đoán, vì taxonomy 5 cấp và role-competency mapping đủ field hoàn toàn chưa tồn tại. Nhóm INH (21%) "cao" nhất chỉ vì pattern `organization_id` nullable vô tình tạo ra một vài điểm tương đồng cấu trúc — không nên hiểu là "gần xong", vì thiếu đúng cơ chế lineage/diff/rationale là lõi của yêu cầu.

> **Disclaimer:** xem disclaimer chung ở §3.2 (thang điểm rời rạc 0/0.5/1.0, không phải audit chính xác tuyệt đối) — áp dụng nguyên vẹn cho bảng này.

### 4.3 Việc cần làm

#### (A) TCD — Từ điển năng lực chuẩn — nhóm TCD

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| TCD-01 | Bảng `competency_groups` cố định 6 giá trị CORE/BEH/DIG/INN/LEAD/FUN | SRS02-FR-TCD-001 | SRS02-BR-001 | S | — | OPEN-COMP-01 |
| TCD-02 | Bảng `competencies` (logical identity: canonical_code, group_id, origin) + `competency_versions` (version, name, definition, scope, owner, source, change_reason, status, effective_dates, checksum) | SRS02-FR-TCD-002, -003 | SRS02-UC-01, SRS02-AC-001 | L | TCD-01 | OPEN-02, OPEN-COMP-01 |
| TCD-03 | Bảng `proficiency_scales` + `proficiency_levels` (level_no, label, complexity/autonomy/scope/influence descriptor); TCD Core = 5 mức cố định, cho phép `scale_version` khác cho package riêng | SRS02-FR-TCD-004 | SRS02-BR-006, SRS02-AC-003 | M | TCD-02 | OPEN-COMP-03 |
| TCD-04 | Bảng `behavior_indicators` (indicator_id/version, competency_version, level, statement, observable_outcome, tags) | SRS02-FR-TCD-005, -006 | SRS02-BR-004/005 | M | TCD-02, TCD-03 | — |
| TCD-05 | Bảng `evidence_types` + `evidence_rules` (type, min_count, verifier, freshness, conditions) — nâng cấp từ 2 cờ boolean hiện tại | SRS02-FR-TCD-007 | SRS02-BR-004 | M | TCD-02 | OPEN-05 |
| TCD-06 | Phát hiện trùng/tương đồng tên-định nghĩa competency (cảnh báo review, không tự merge) | SRS02-FR-TCD-008 | — | S | TCD-02 | — |
| TCD-07 | Bảng quan hệ competency (`broader/narrower/related/prerequisite/replaces`) | SRS02-FR-TCD-010 | — | M | TCD-02 | — |
| TCD-08 | State machine `Draft → Review → Pilot → Approved → Superseded/Retired` cho `competency_versions`; Approved immutable (sửa phải qua version Draft mới) | SRS02-FR-TCD-011, SRS02-BR-003 | SRS02-UC-03/04, SRS02-AC-002 | L | TCD-02 | OPEN-COMP-05, OPEN-COMP-06 |
| **TCD-09** *(mới, bổ sung 1.2 — khắc phục residual: FR bị bỏ sót ở bản 1.1)* | Hỗ trợ synonym/keyword/bản dịch (multilingual) cho `competency_versions`, nhưng giữ đúng 1 canonical language cho nội dung gốc (SHOULD) | SRS02-FR-TCD-009 | — | S | TCD-02 | OPEN-COMP-02 |
| **TCD-10** *(mới, bổ sung 1.2 — cùng nguyên nhân với TCD-09)* | Quality checklist tự động cho từ mơ hồ trong definition/indicator, cảnh báo indicator không quan sát được trước khi submit review (SHOULD) | SRS02-FR-TCD-012 | — | S | TCD-04 | — |

#### (B) TICF — Industry & Role Framework — nhóm TICF

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| TICF-01 | Bảng `framework_packages` + `framework_versions` (TCD baseline reference, scope, owner, status, effective_dates, checksum) | SRS02-FR-TICF-001, -002 | SRS02-UC-05, SRS02-AC-005 | L | TCD-08 | OPEN-COMP-15 |
| TICF-02 | Taxonomy 5 cấp: `industries_sectors`, `value_streams`, `job_families`, `job_roles` (framework-scoped) + `job_role_versions` (purpose/outputs/responsibilities/tasks/decisions/risks/career_band) — **quan hệ với `job_titles` hiện tại theo OPEN-COMP-15 phương án (a)**: giữ `job_titles` cho payroll/HR, thêm ánh xạ tùy chọn | SRS02-FR-TICF-003, -004 | SRS02-UC-06 | XL | TICF-01 | OPEN-COMP-15 |
| TICF-03 | `role_profiles` + `role_profile_versions` + `role_competency_mappings` (competency_version, min_level, target_level, weight, mandatory, criticality, effective_dates, rationale) — nâng cấp từ `job_title_domain_requirements` | SRS02-FR-TICF-005, -006 | SRS02-UC-07, SRS02-AC-006 | L | TICF-02, TCD-03 | OPEN-COMP-04 |
| TICF-04 | Validation: `min_level ≤ target_level` (cùng scale); tổng `weight` theo tolerance cấu hình | SRS02-FR-TICF-008, -009 | SRS02-BR-013/014, SRS02-AC-007 | S | TICF-03 | OPEN-COMP-04 |
| TICF-05 | Khái niệm `career_band` tách biệt hoàn toàn khỏi `proficiency_level` | SRS02-FR-TICF-010 | SRS02-BR-009, SRS02-AC-008 | S | TICF-02 | — |
| TICF-06 | Coverage check: đo task/output chưa map competency trọng yếu (SHOULD) | SRS02-FR-TICF-011 | — | S | TICF-03 | — |

#### (C) Inheritance & Governance — nhóm GOV

| ID | Việc cần làm | Yêu cầu nguồn | BR/AC/UC liên quan | Effort | Dependency | OPEN liên quan |
|---|---|---|---|---|---|---|
| GOV-01 | Mô hình kế thừa tenant đúng nghĩa: `inheritance_links` (child object/version ↔ source object/version, mode) + `overrides` (target version, field_path, old/new, rationale, approver, effective period) — thay pattern "tạo row riêng theo organization_id" hiện tại | SRS02-FR-INH-001..004 | SRS02-UC-08, SRS02-AC-009 | XL | TCD-08, TICF-03 | OPEN-COMP-07, OPEN-COMP-14 |
| GOV-02 | Impact analysis khi source cập nhật: liệt kê role_profile/assessment/twin bị ảnh hưởng, phân loại breaking/non-breaking — bảng `dependency_links` | SRS02-FR-VER-005, -006, -007 | SRS02-UC-09, SRS02-AC-011 | L | GOV-01 | OPEN-COMP-09, OPEN-COMP-11 |
| GOV-03 | Review/Approval workflow (submit → reviewer comment theo field/level/mapping → approve/reject) cho competency & role profile — xem đánh giá độ khớp package ở §4.7 | SRS02-FR-VER-002, -009 | SRS02-UC-03 | L | TCD-08 | OPEN-COMP-05, OPEN-COMP-06 |
| GOV-04 | Nâng cấp `assessment_config_snapshots`/`CreateConfigSnapshotAction` (đã có, tái dùng được): thêm cột `checksum`, áp dụng cho `competency_versions`/`framework_versions`/`role_profile_versions` | SRS02-FR-VER-003 | SRS02-AC-004 | M | TCD-02, TICF-01 | — |
| GOV-05 | Import framework: staging/validate/preview/commit theo idempotency-key — luồng riêng, khác import Assessment/Survey hiện tại (đối tượng khác: taxonomy/competency/mapping, cần kiểm tra cycle/orphan) | SRS02-FR-OPS-002 | SRS02-UC-10, SRS02-AC-013 | L | TCD-02, TICF-02 | OPEN-IAM-11 (thống nhất threshold) |
| GOV-06 | Retire & dependency management: chặn retire khi còn dependency active chưa migration | SRS02-FR-VER-006, SRS02-UC-12 | SRS02-AC-012 | M | GOV-02 | OPEN-COMP-08, OPEN-COMP-14 |
| GOV-07 | Audit cho publish/override/retire — áp dụng `LogsActivity` trait (đã có sẵn, ví dụ `ScoreBand`) cho các action mới ở trên | SRS02-FR-OPS-006 | SRS02-AC-016 | S | GOV-01..06 | — |
| **OPS-TCD-03** *(mới, mở rộng OPS nhóm SRS-02)* | Search/export theo code/group/industry/role/status/version/as-of-date; export customer-safe có watermark theo OPEN-COMP-13 | SRS02-FR-OPS-001, -003 | SRS02-UC-11, SRS02-AC-017 | M | TCD-08, TICF-03 | OPEN-COMP-13 |

**Migration milestone bổ sung — GOV-08 (D1–D6 → Competency Group DIG):**

| ID | Việc cần làm | Effort | Dependency |
|---|---|---|---|
| GOV-08 | Migrate 6 domain D1–D6 hiện có trong `assessment_domains` thành **behavior indicator/competency cụ thể trong nhóm DIG** của TCD mới — không xóa `assessment_domains`/`certification_definitions` gốc (giữ cho luồng scoring D1–D6 đang chạy), chỉ tạo ánh xạ 1 chiều `assessment_domains.domain_code → competency_versions.id` để TCMS tương lai (SRS-03, ngoài phạm vi) có thể đọc dữ liệu cũ qua model mới | L | TCD-01..04 |

### 4.4 Dependency order nội bộ Phase 2 (thứ tự bắt buộc do phụ thuộc kỹ thuật)

```
2a. TCD core (TCD-01 → TCD-02 → TCD-03)
      │
2b. Indicator & evidence (TCD-04, TCD-05) ── có thể chạy song song với 2c
      │
2c. TICF taxonomy (TICF-01 → TICF-02)
      │
2d. Role profile & mapping (TICF-03 → TICF-04 → TICF-05 → TICF-06)
      │
2e. Governance (GOV-01 → GOV-02/03/04 song song → GOV-05/06/07)
```

Không thể bắt đầu 2d trước khi 2a+2c xong (role-competency mapping cần cả competency_version và job_role_version tồn tại). GOV-01 (inheritance) nên bắt đầu sau khi có ít nhất 1 object hoàn chỉnh ở 2a-2d để có gì đó "kế thừa".

### 4.5 Số phận `job_titles` — quyết định & OPEN-COMP-15

Xem OPEN-COMP-15 (§2.2.3): khuyến nghị **giữ `job_titles` cho mục đích HR/payroll nội bộ** (đang có FK từ `employees`, không nên phá vỡ), và **TICF taxonomy (`job_roles`) là khái niệm mới, độc lập**, có bảng ánh xạ optional `job_title_id ↔ job_role_id` khi tenant áp dụng TICF. Không hợp nhất 2 khái niệm ở MVP vì mục đích sử dụng khác nhau (payroll/band lương vs. purpose/outputs/competency mapping).

### 4.6 Đánh giá độ khớp `ringlesoft/laravel-process-approval` cho TCD/TICF governance

Đã kiểm tra package (`vendor/ringlesoft/laravel-process-approval`, trait `Approvable`): cơ chế hoạt động ở **mức record/model** — một Eloquent model (như `ChangeRequest` trong `BusinessProject`) implement `ApprovableModel`, đi qua các step duyệt được định nghĩa trước (`ProcessApprovalFlowStep`), morph relation `approvalStatus()`.

**Kết luận:** package này **phù hợp** cho GOV-03 ở mức "gate chuyển trạng thái record" (VD: `competency_version` chuyển Review→Approved cần N người duyệt), nhưng **KHÔNG phù hợp** để làm UI review field-level (SRS02-UC-03: "Reviewer comment theo field/level/mapping") — package không có khái niệm diff/comment theo field. **Khuyến nghị:** dùng `Approvable` trait chỉ cho gate ngoài (trạng thái record), xây thêm bảng nhẹ `review_comments` (object_version_id, field_path, comment, resolved_at) riêng cho phần diff/comment field-level, độc lập với package.

### 4.7 NFR ảnh hưởng schema (bổ sung 1.1)

| NFR nguồn | Ảnh hưởng thiết kế |
|---|---|
| SRS02-NFR-PERF-001 (search/read P95 &lt;2s) | `competency_versions`/`role_profile_versions` cần index theo (`status`, `effective_at`) và full-text trên `name`/`definition` nếu dùng PostgreSQL (liên quan OPEN-02) |
| SRS02-NFR-SCL-001 (≥10.000 competency, 100 package ở MVP) | Bảng `role_competency_mappings` sẽ tăng nhanh (N competency × M role); cần benchmark join trước khi publish GOV-04 |
| SRS02-NFR-REL-001 (publish transaction/outbox nhất quán) | GOV-04 (checksum) + publish phải nằm trong 1 transaction DB; nếu dùng queue cho domain event (GOV-07) cần outbox pattern, chưa có sẵn trong code — cần đánh giá riêng khi làm GOV-07 |
| SRS02-NFR-EXP-001 (AI suggestion luôn có source/rationale/confidence) | Ngoài phạm vi Phase 2 (chờ OPEN-COMP-12), nhưng schema `competency_versions`/`role_competency_mappings` nên có sẵn cột `suggested_by`/`suggestion_confidence` nullable từ đầu để tránh migration thêm cột breaking sau này |

### 4.8 Definition of Done theo nhóm (§4.3)

| Nhóm | DoD |
|---|---|
| TCD | Competency version có test state-machine đầy đủ (mọi transition invalid phải fail); Approved version có test immutability; TCD-09 có test canonical-language không bị mất khi thêm bản dịch; TCD-10 checklist chạy được trên tập seed có indicator mơ hồ chủ đích để xác nhận cảnh báo đúng |
| TICF | Role profile mapping có test validate min≤target và tolerance weight; career_band có test độc lập với proficiency_level |
| GOV | Impact analysis có test trả đúng danh sách dependency trên dữ liệu seed; retire có test bị chặn khi còn dependency active |
| GOV-08 (migration D1-D6→DIG) | Script ánh xạ chạy idempotent (chạy lại không tạo trùng); reconciliation report so khớp 100% domain_code hiện có với competency_version tạo ra; `assessment_domains`/`certification_definitions` gốc không bị sửa/xóa sau khi chạy |
| OPS-TCD-03 | Search trả kết quả đúng theo mọi filter (code/group/industry/role/status/version/as-of-date) trên dữ liệu seed; export customer-safe có watermark đúng format theo OPEN-COMP-13 và không lộ field bị đánh dấu restricted |

---

## 5. Ma trận truy vết (v2)

> So với bản 1.0 (chỉ map range FR → nhóm việc), bản 1.1 bổ sung: **cover status** (Full/Partial/None — lấy từ §3.2/§4.2), **key BR/AC/UC**, **liên kết OPEN/Risk**, và **reverse index** (việc cần làm → requirement, đã tích hợp trực tiếp vào cột "Yêu cầu nguồn" ở mọi bảng §3.3/§4.3 — không lặp lại ở đây để tránh trùng dữ liệu).

| Capability | Use case | Requirement | Cover status | Việc cần làm | Risk liên quan |
|---|---|---|---|---|---|
| Tenant isolation | SRS01-UC-01/02 | SRS01-FR-ORG-001..005 | Partial (31%) | ORG-01..04 | R3 |
| Cơ cấu tổ chức | SRS01-UC-03/04 | SRS01-FR-STR-001..010 | Partial (30%) | STR-01..04 | R4 |
| Danh tính & assignment | SRS01-UC-05/06/09/10 | SRS01-FR-ID-001..012 | **None-lean (8%)** | ID-01..07 | R2 |
| RBAC & delegation | SRS01-UC-07/08 | SRS01-FR-RBAC-001..010 | Partial (30%) | RBAC-01..04 | R3 |
| Import/export/audit | SRS01-UC-11/12 | SRS01-FR-OPS-001..008 | Partial (31%) | OPS-01..03 | R6 |
| Auth | — | SRS01-FR-AUTH-001..008 | Partial (31%) | AUTH-01..03 | — |
| TCD authoring/version | SRS02-UC-01..04 | SRS02-FR-TCD-001..012 | **None-lean (13%)** | TCD-01..08 | R1, R8 |
| TICF taxonomy/role | SRS02-UC-05..07 | SRS02-FR-TICF-001..012 | **None-lean (8%)** | TICF-01..06 | R1, R8 |
| Inheritance/override | SRS02-UC-08 | SRS02-FR-INH-001..007 | Partial (21%) | GOV-01 | R5 |
| Impact/retire | SRS02-UC-09/12 | SRS02-FR-VER-005..007 | Partial | GOV-02, GOV-06 | R5 |
| Import/search/export TCD | SRS02-UC-10/11 | SRS02-FR-OPS-001..008 | Partial (19%) | GOV-05, OPS-TCD-03 | — |
| Governance workflow | SRS02-UC-03 (áp cho TCD) | SRS02-FR-VER-002/009 | None | GOV-03, GOV-07 | R7 |

---

## 6. Trình tự triển khai & Phase exit criteria

### 6.1 Chiến lược coexistence (bổ sung 1.1)

`Modules/Assessment` (D1–D6 scoring) **tiếp tục chạy production không đổi** suốt Phase 2/2.5 — TCD/TICF là module mới độc lập (`Modules/Competency`, `Modules/RoleFramework`, tên đề xuất).

**Phase cutover của GOV-08 (bổ sung 1.2 — làm rõ, cùng cách trình bày với ID-06 ở §3.4):** GOV-08 chỉ **tạo ánh xạ 1 chiều** `assessment_domains.domain_code → competency_versions.id` trong **Phase 2** (sau khi TCD-01..04 xong); đây **không phải cutover** — `assessment_domains`/`certification_definitions` gốc tiếp tục là nguồn ghi/đọc chính cho luồng scoring D1–D6 đang chạy, không có bước "chuyển quyền đọc/viết" nào tương tự bước 5 của ID-06. Việc đánh giá tắt dần `Modules/Assessment` cho phần domain-scoring (nếu có) là quyết định **ngoài phạm vi Phase 2/2.5**, chỉ nên đặt ra sớm nhất ở Phase 3+ (§6.2) sau khi TCMS (SRS-03) xác định rõ TCMS sẽ đọc dữ liệu D1-D6 qua model nào.

Tương tự, `employees` không bị xóa khi ID-06 hoàn thành — xem bảng phase chi tiết ở §3.4 (cutover thật của ID-06 nằm ở đầu Phase 2, có điều kiện, khác GOV-08 không có cutover).

### 6.2 Phase & Exit Criteria

| Phase | Nội dung | Exit criteria |
|---|---|---|
| **Sprint 0** | Chốt Open Decision Register — tối thiểu: OPEN-01, 02, 03, 04, OPEN-IAM-01/02/06, OPEN-COMP-01/03/06/15 (các OPEN có deadline "Sprint 0"/"COMP-0" ở §2.2) | Toàn bộ OPEN có deadline Sprint 0 đã có quyết định ghi trong Decision Log; không còn OPEN nào ở trạng thái "chưa có phương án nào được chọn" cho các OPEN chặn Phase 1 |
| **Phase 1 — Identity core** | ORG-01..04, STR-01..04, ID-01..05 | Test tenant-isolation + chống-cycle + Person/Assignment CRUD pass; ID-06 bước 1–3 (§3.4: chuẩn bị, backfill, dual-write) hoạt động trên dữ liệu seed — **chưa yêu cầu reconciliation trên dữ liệu thật** (đó là exit criteria của Phase 1.5) |
| **Phase 1.5 — RBAC/Audit hardening** (hard dependency, không còn "song song hoặc sau" như bản 1.0) | RBAC-01..04, OPS-01..03, AUTH-01..03 | Permission catalog mới thay hoàn toàn permission string cũ trong ≥1 module pilot; Delegation có audit on_behalf_of; MFA bắt buộc theo role có test; **ID-06 bước 4 (reconciliation trên dữ liệu thật) pass 100%** — đây là điều kiện bắt buộc để mở cutover (bước 5) ở đầu Phase 2, xem §3.4 |
| **Phase 2 — TCD/TICF core** | TCD-01..08 → TICF-01..06 theo thứ tự §4.4 | Competency version state-machine pass test; role-competency mapping validate min≤target+weight tolerance pass test; ID-06 bước 5 (cutover Employee→Person+Assignment) hoàn thành nếu Phase 1.5 đã pass; GOV-08 (ánh xạ 1 chiều D1-D6→DIG) hoàn thành, có reconciliation report đối chiếu đủ `domain_code` — không có bước cutover riêng (xem §6.1) |
| **Phase 2.5 — Governance** | GOV-01..07, OPS-TCD-03 | Impact analysis chạy đúng trên dữ liệu seed; retire bị chặn đúng khi còn dependency; audit publish/override/retire đầy đủ |
| **Phase 3+ — TCMS/WDT/WIP** | Ngoài phạm vi — cần SRS-03/04/05 | N/A — xem §8 (cơ chế cập nhật tài liệu khi SRS-03/04/05 xuất hiện) |

### 6.3 Tín hiệu effort/capacity (định hướng, không phải estimate thương mại)

Tổng effort theo class trên **50 việc cần làm** (đếm trực tiếp theo ID xuất hiện ở §3.3/§4.3: SRS-01 = 25 [23 gốc bản 1.0 + ID-06, ID-07 bổ sung 1.1]; SRS-02 = 25 [21 gốc bản 1.0 + OPS-TCD-03, GOV-08 bổ sung 1.1 + TCD-09, TCD-10 bổ sung 1.2]):

| Effort class | Số lượng việc | Danh sách ID | Ước lượng cụm (định hướng) |
|---|---|---|---|
| S (&lt;3 ngày) | 10 | ORG-04, STR-02, TCD-01, TCD-06, TCD-09, TCD-10, TICF-04, TICF-05, TICF-06, GOV-07 | ~2–3 tuần cộng dồn (làm song song được) |
| M (3–10 ngày) | 21 | ORG-01, ORG-03, STR-01, STR-04, ID-02, ID-03, ID-05, ID-07, RBAC-04, OPS-02, OPS-03, AUTH-01, AUTH-02, AUTH-03, TCD-03, TCD-04, TCD-05, TCD-07, GOV-04, GOV-06, OPS-TCD-03 | ~3–5 sprint cộng dồn nếu 1 team làm nối tiếp; ít hơn nếu chia 2 track (Identity/TCD) |
| L (1–3 sprint) | 15 | ORG-02, STR-03, ID-01, RBAC-01, RBAC-02, RBAC-03, OPS-01, TCD-02, TCD-08, TICF-01, TICF-03, GOV-02, GOV-03, GOV-05, GOV-08 | Chiếm phần lớn effort thực — đa số là thiết kế bảng mới + business rule |
| XL (nhiều sprint/migration) | 4 | ID-04, ID-06, TICF-02, GOV-01 | Cần tách riêng thành epic có breakdown sâu hơn trước khi đưa vào 1 sprint cụ thể |

*(10+21+15+4 = 50, khớp tổng số ID thực tế — xem quy trình đếm ở Phụ lục A nếu cần tái xác minh sau khi thêm/xóa việc cần làm.)*

---

## 7. Rủi ro kỹ thuật

> Mở rộng từ bản 1.0 theo góp ý: thêm probability, residual risk (sau kiểm soát), owner, liên kết phase/OPEN.

| ID | Rủi ro | Mô tả | Mức | Probability | Kiểm soát đề xuất | Residual sau kiểm soát | Owner | Phase/OPEN liên quan |
|---|---|---|---|---|---|---|---|---|
| R1 | Xung đột mô hình Assessment | Nếu TCD/TICF xây đè lên `Modules/Assessment`, luồng scoring D1–D6 đang chạy (campaign, portfolio, certification) có thể vỡ | Cao | Trung bình (nếu đi đúng khuyến nghị "xây module mới" thì thấp) | Xây module mới; GOV-08 chỉ tạo ánh xạ 1 chiều, không sửa bảng cũ | Thấp | Tech Lead | Phase 2, §6.1 |
| R2 | Breaking data migration Employee → Person+Assignment | Dual-write sai đồng bộ hoặc reconciliation bỏ sót field có thể làm sai lệch quyền/organization chart khi cutover | Cao | Trung bình | Kế hoạch §3.4 (song song, reconciliation, rollback); không xóa `employees` trong MVP | Trung bình (còn phụ thuộc chất lượng script reconciliation) | Data/Tech | Phase 1, ID-06 |
| R3 | Tenant isolation regression khi làm RBAC/Inheritance mới | RBAC-01/02 (permission catalog mới) và GOV-01 (inheritance/override) đều động vào tầng truy cập dữ liệu — dễ tạo lỗ hổng nếu không test kỹ | Critical | Trung bình | Test isolation tự động bắt buộc trước khi merge (không chỉ manual QA); code review 2 người cho mọi PR đụng `OrganizationScope`/permission catalog | Trung bình | Security/Tech | Phase 1.5, Phase 2.5, OPEN-04 |
| R4 | Open decisions bị trễ/chưa định nghĩa | Nếu OPEN-01/02/03/IAM-01/COMP-03 không chốt đúng hạn Sprint 0, mọi estimate ở §3.3/§4.3 có thể sai vì đổi cấu trúc bảng cốt lõi | Cao | Cao (lịch sử dự án có nhiều OPEN tồn đọng — xem `hesinhthai-blueprint-module-mapping` memory) | Sign-off checklist Phụ lục B bắt buộc trước khi mở Sprint 1; escalation nếu OPEN quá hạn 1 sprint | Trung bình | PO | Sprint 0, §2.2 |
| R5 | `laravel-process-approval` không khớp field-level governance | Nếu cố ép package làm review field-level, UI/logic sẽ phải viết thêm rất nhiều code "quanh" package thay vì dùng đúng mục đích | Trung bình | Trung bình (nếu team không đọc §4.7 trước khi code GOV-03) | Áp dụng khuyến nghị §4.7 (package chỉ gate record-level, field-level dùng bảng riêng) | Thấp | Tech Lead | GOV-03 |
| R6 | SQLite-dev vs Postgres/MySQL production (OPEN-02) | Nhiều CHECK constraint hiện tại viết riêng cho MySQL (`DB::statement("ALTER TABLE ... ADD CONSTRAINT ...")`); nếu chọn PostgreSQL sẽ cần viết lại toàn bộ các constraint này | Trung bình | Trung bình | Chốt OPEN-02 ở Sprint 0 trước khi viết bất kỳ migration mới nào ở §3.3/§4.3 có CHECK constraint | Thấp (nếu chốt sớm) | Tech Lead/Data | Sprint 0, OPEN-02 |
| R7 | Complexity schema tăng nhanh + impact-analysis performance | Phase 2.5 (GOV-02) join qua nhiều version/mapping có thể chậm khi dữ liệu tăng (SRS02-NFR-SCL-001: 10.000 competency, 100 package) | Trung bình | Trung bình | Benchmark GOV-02 trên dữ liệu giả lập quy mô SCL-001 trước khi publish; index theo §4.7 | Trung bình | Tech/Data | Phase 2.5, OPEN-COMP-10 |
| R8 | Domain-modeling gap (competency versioning + 5-level taxonomy) chưa có ai trong team có kinh nghiệm trực tiếp | Nếu chưa từng xây hệ thống competency-framework tương tự, rủi ro thiết kế sai state-machine/inheritance ngay từ TCD-02/TCD-08 | Trung bình | Trung bình | Review thiết kế TCD-02/TCD-08/GOV-01 với Method Council trước khi code (không chỉ code review kỹ thuật) | Trung bình | Method/Tech | Phase 2, 2.5 |
| **R9** *(mới, bổ sung 1.2)* | Self-registration (Fortify `Features::registration()`) vẫn mở sau khi Invitation (ID-03) ship | Nếu route `/register` không được giới hạn lại đúng lúc, user có thể tự tạo account bỏ qua toàn bộ luồng invitation/RBAC/approval mà ID-02/ID-03/RBAC-01 xây — làm rỗng giá trị của cả nhóm ID/RBAC | Cao | Trung bình (dễ bị bỏ quên vì không phải lỗi runtime, chỉ là route còn mở) | Đưa việc giới hạn `Features::registration()` thành 1 acceptance criterion bắt buộc của ID-03 (không phải việc riêng, để không bị quên); test tự động xác nhận route `/register` trả lỗi/redirect cho user tenant thường sau khi ID-03 merge | Thấp (nếu gắn vào AC của ID-03) | Tech Lead | ID-03, §3.5 |

---

## Phụ lục A — Verification appendix

**Phạm vi & phương pháp xác minh (bản 1.0 và 1.1):**
- **Ngày khảo sát:** 04/08/2026, đối chiếu với cây làm việc (working tree) tại thời điểm đó trên nhánh `main` của `/var/www/html/minhan` (không gắn với commit hash cụ thể — dự án dùng commit message "cap nhat" không mô tả, xem `git log`).
- **Phương pháp:** (1) đọc trực tiếp 4 tài liệu nguồn qua convert `soffice --headless --convert-to pdf` rồi `Read` theo trang; (2) 2 agent khảo sát song song (`general-purpose`, không có context trước) cho SRS-01 và SRS-02, mỗi agent đọc trực tiếp model/migration bằng `find`/`grep`/`Read`; (3) bản 1.1 bổ sung xác minh thủ công bằng `cat` trực tiếp các migration/model được agent trích dẫn (không tin tưởng báo cáo agent mà không kiểm chứng lại field-level) — cụ thể đã `cat` toàn bộ: `employees`, `job_titles`, `user_role_scopes`, `assessment_domains`, `certification_definitions`, `job_title_domain_requirements`, `assessment_config_snapshots`, `branches`, `departments`, `organizations` (+ extension migrations), `activity_log` (+ extension migration), `config/fortify.php`, `config/permission.php`, `app/Providers/AppServiceProvider.php`, và source code trait `Approvable` của `ringlesoft/laravel-process-approval`.
- **Giới hạn:** không chạy test suite, không kiểm tra runtime behavior (chỉ đọc schema/code tĩnh); một số đánh giá ở §3.2/§4.2 dùng suy luận hợp lý (đánh dấu rõ) khi không có bằng chứng trực tiếp — xem §0.1 Giả định A5.
- **Không còn residual "cần xác nhận lại":** so với bản 1.0 (đã bị đánh giá là mâu thuẫn với claim "verify trực tiếp"), bản 1.1 đã xác minh dứt điểm `Branch.effective_from/to` — **kết luận: KHÔNG tồn tại**, Branch chỉ có `opened_at`/`closed_at` (ý nghĩa khác — ngày mở/đóng chi nhánh vật lý, không phải effective-period cho thay đổi cấu trúc). Đã cập nhật vào §3.1 và STR-02.

---

## Phụ lục B — Sign-off checklist (FOUNDATION DRAFT → ACCEPTED)

☐ PO xác nhận phạm vi §1.2 (trong phạm vi / ngoài phạm vi) đúng ý định dự án.
☐ Tech Lead xác nhận quyết định kỹ thuật ở §3.1 (nơi chứa field Organization mới) và §4.6 (giới hạn `laravel-process-approval`).
☐ Toàn bộ OPEN có deadline "Sprint 0"/"COMP-0" ở §2.2 đã có phương án được chọn, ghi vào Decision Log riêng (ngoài tài liệu này).
☐ Security xác nhận R3 (tenant isolation regression) có kế hoạch test cụ thể trước khi Phase 1.5 bắt đầu.
☐ Data/Tech xác nhận kế hoạch migration §3.4 (Employee→Person+Assignment) và §4.3 GOV-08 (D1-D6→DIG) khả thi với dữ liệu thật hiện có.
☐ Method Council xác nhận §4.4 (dependency order Phase 2) và R8 (domain-modeling gap) đã có người/review phù hợp.
☐ QA xác nhận Definition of Done §3.6/§4.8 đủ làm cơ sở viết test plan chi tiết (nằm ngoài phạm vi tài liệu này).
☐ Toàn bộ nhãn trạng thái trong tài liệu đã đúng 1 trong 3 giá trị quy ước (không còn biến thể) — tự kiểm tra bằng: không còn cụm "CHƯA ĐỦ" hoặc "CHƯA CÓ đúng nghĩa" trong văn bản.

Khi đủ 8 mục trên, đổi "Trạng thái" ở đầu tài liệu từ `FOUNDATION DRAFT` → `ACCEPTED` và cập nhật Lịch sử phiên bản.

---

## 8. Cơ chế cập nhật tài liệu

Tài liệu này **phải cập nhật** (không tạo file mới) khi một trong các sự kiện sau xảy ra, theo quy trình: (1) đọc tài liệu mới, (2) chạy lại khảo sát code cho phần liên quan (không giả định lại từ bản cũ), (3) cập nhật đúng section bị ảnh hưởng + bump Lịch sử phiên bản + ghi rõ phần nào được re-verify:

| Sự kiện | Section bị ảnh hưởng |
|---|---|
| SRS-03 (TCMS) xuất hiện | Thêm §4.9 mới "SRS-03 TCMS", cập nhật §1.2 (bỏ khỏi "ngoài phạm vi"), §6 (Phase 3) |
| SRS-04 (WDT) xuất hiện | Tương tự, thêm §4.10 | 
| SRS-05 (WIP) xuất hiện | Tương tự, thêm §4.11 |
| DATA-01 (ERD vật lý) chốt | Đối chiếu lại toàn bộ tên bảng/cột đề xuất ở §3.3/§4.3 (có thể đổi tên để khớp chuẩn ERD chính thức) |
| API-01 (OpenAPI) chốt | Thêm cột "Endpoint" vào các bảng việc cần làm nếu cần |
| SEC-01 (threat model) xuất hiện | Đối chiếu lại §7 (rủi ro kỹ thuật), có thể merge rủi ro trùng |
| Bất kỳ OPEN-* ở §2.2 được chốt | Cập nhật cột "Phương án" thành phương án đã chọn (in đậm), không xóa hàng — giữ lịch sử quyết định |
| Việc cần làm ở §3.3/§4.3 hoàn thành | Đánh dấu ✅ ở đầu dòng ID, không xóa hàng, để giữ traceability lịch sử |

*Hết tài liệu.*

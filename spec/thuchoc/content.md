1. Đánh giá tổng thể
Tiêu chí,Mức,Nhận xét ngắn
Độ tin cậy hiện trạng code,Cao,"Path, model, field, enum, trait được nêu cụ thể; claim “đã xác minh trực tiếp” là điểm mạnh hiếm"
Nhận diện model mismatch,Rất cao,Kết luận “khác gốc” của Assessment vs TCD/TICF được chứng minh đa chiều và đúng
Actionability cho planning,Trung bình,"44 work item cụ thể nhưng thiếu sizing, dependency, DoD, exit criteria"
Traceability,Trung bình–thấp,"Chỉ map theo nhóm FR, không chứng minh cover 1-1; BR/AC/UC gần như không được truy vết"
Tính nhất quán nội bộ,Trung bình,"Vi phạm quy ước nhãn trạng thái, OPEN numbering đứt đoạn, % coverage không có methodology"
Đủ để chốt Sprint 0,Chưa,Nhiều OPEN-* được viện dẫn nhưng chưa định nghĩa trong tài liệu

Kết luận định hướng: Tài liệu đã làm đúng việc quan trọng nhất — chỉ ra Identity còn nền tốt (~30–35%) cần hoàn thiện trước, còn TCD/TICF phải xây domain mới thay vì vá Assessment. Đây là giá trị cốt lõi cần giữ.

2. Đánh giá chi tiết theo từng phần
§1 — Tóm tắt điều hành
Điểm mạnh

Định vị rõ: tài liệu phái sinh, không thay thế 4 nguồn.
Bảng 2 domain + khuyến nghị trình tự (Sprint-0 → Identity → redesign TCD) logic và phụ thuộc đúng.
Cảnh báo “khác gốc” ngay từ đầu giúp tránh đầu tư sai hướng.

Vấn đề

Tỷ lệ ~30–35% và ~10–15% không có methodology (đếm FR? trọng số? complexity?). Số liệu mang tính rhetorical, PO/Tech Lead khó bảo vệ hoặc phản biện.
Không có breakdown theo nhóm FR (ORG/STR/ID/AUTH/RBAC/OPS và TCD/TICF/VER/INH).
Thiếu danh sách out-of-scope tường minh (TCMS/WDT/WIP, NFR, test strategy, data migration effort…).
“FOUNDATION DRAFT” chưa kèm checklist xác nhận cụ thể cho Tech Lead/PO.
Thiếu câu “so what” về rủi ro nghiệp vụ nếu gap không được đóng.

§2 — Kiến trúc tổng thể & Open Decisions
Điểm mạnh

Mapping 7 lớp rõ ràng, trung thực với hiện trạng (Blade/Vite/Tailwind, NWIDART, Spatie, queue, BusinessProject ≈ Consulting OS).
Nguyên tắc Business/Workflow/Evidence-first được kiểm đúng mức độ áp dụng thực tế.
OPEN-01→04, 06, 07 có owner và impact.

Vấn đề quan trọng

OPEN-05 bị thiếu trong bảng (nhảy từ 04 sang 06) mà không giải thích → đứt traceability với Phụ lục 21 nguồn.
§6 viện dẫn OPEN-IAM-01/02/06 và OPEN-COMP-01/03 nhưng không tồn tại trong §2.3 hay bất kỳ đâu trong tài liệu. Sprint 0 không thể thực thi từ tài liệu này.
Thiếu: phương án lựa chọn, deadline, dependency giữa các OPEN, mức severity/effort của từng lớp kiến trúc.
Experience layer được ghi “đã có” trong khi OPEN-01 (Blade vs SPA) còn mở — có căng thẳng nhẹ.
Chưa đánh giá mức độ đạt nguyên tắc của các phần đã có (versioning của BusinessProject có append-only + checksum + restorable không?).

§3 — SRS-01 Identity & Organization
Điểm mạnh (một trong những phần tốt nhất)

Bản đồ hiện trạng rất chi tiết: TenantContext, OrganizationScope, 2 class Organization, JobTitle vs Position, Employee gộp Person+Assignment, RoleScope tách khỏi Spatie, audit chưa append-only thật…
23 work item cụ thể, có path/file, có hướng tái sử dụng pattern sẵn có (CreateConfigSnapshotAction, laravel-process-approval, Activitylog).
Nhận diện đúng các mismatch nền tảng và business rule quan trọng (không tự merge person, chống overlap primary assignment, deny-by-default).

Vấn đề

Vi phạm quy ước nhãn tự định nghĩa: Header chỉ cho phép ĐÃ CÓ / CÓ MỘT PHẦN / CHƯA CÓ, nhưng dùng “CHƯA ĐỦ” và “CHƯA CÓ đúng nghĩa Position”.
Residual “cần xác nhận lại field Branch.effective_from/to” mâu thuẫn claim “mọi đường dẫn đã verify”.
23 item thiếu effort class (S/M/L/XL), dependency tường minh, Definition of Done.
Item 14 (chuẩn hóa permission resource+action+constraint/scope) là epic, chưa phân rã.
Chưa chỉ định rõ field nghiệp vụ mới của Organization nằm ở Shared base hay Modules/Organization (extends) — trong khi §7 đã cảnh báo rủi ro.
Traceability group-level: ~56 FR được claim cover bởi 23 item → chưa chứng minh cover 1-1.
Thiếu note tương tác với Fortify hiện tại khi làm Invitation + Account state machine + MFA bắt buộc.
Retention/soft-delete của Person/Assignment khi có retention_policy_id chưa có action tương ứng.

§4 — SRS-02 TCD/TICF Foundation
Điểm mạnh (phần phân tích sâu nhất)

Kết luận “khác gốc” được chứng minh đa chiều (taxonomy, proficiency scale, evidence rule, state machine, inheritance, role mapping…). Đây là insight kiến trúc quan trọng nhất của toàn tài liệu.
Khuyến nghị xây module mới (Competency, RoleFramework) thay vì mở rộng Assessment/JobTitle là đúng và bảo vệ luồng D1–D6 đang chạy.
21 work item mô tả schema/rule cụ thể; tái sử dụng pattern snapshot, tenant-override, Activitylog, approval được chỉ rõ.

Vấn đề

Dependency nội bộ Phase 2 chưa được khai báo (competency/version/scale phải có trước indicator/evidence/mapping; framework_package trước taxonomy/role profile…).
Work item dừng ở “thiết kế bảng”, thiếu API/UI/actor/lifecycle owner, DoD, giả định volume dữ liệu.
Migration D1–D6 → nhóm DIG chỉ được nhắc ở lead paragraph và risk, không có work item riêng.
Số phận dài hạn của job_titles (giữ song song hay chuyển tiếp) còn mơ hồ.
Gợi ý tái dùng laravel-process-approval cho competency approval chưa đánh giá độ khớp (field-level review vs project-centric).
OPEN-COMP-01/03 được §6 nhắc nhưng không định nghĩa trong §4.
NFR (index, checksum, impact-analysis performance, concurrent publish) gần như vắng.

§5 — Ma trận truy vết
Điểm mạnh: Gọn, có anchor section, cover các nhóm FR chính.
Vấn đề: Quá thô. Chỉ map range FR → nhóm work item. Không có:

Cover status (Full/Partial/None)
Truy vết BR, AC, UC (tài liệu có trích SRS01-BR-008, SRS01-AC-003, SRS02-BR-003/009, SRS02-UC-12…)
Reverse index (work item → requirement)
Liên kết OPEN/Risk

§6 — Trình tự triển khai
Điểm mạnh: Thứ tự phụ thuộc đúng (quyết định → Identity → RBAC/Audit → TCD/TICF → Governance → TCMS/WDT/WIP). Ưu tiên Identity vì đã có nền. Khuyến nghị module mới cho TCD hợp lý.
Vấn đề nghiêm trọng

OPEN-IAM-* và OPEN-COMP-* không được định nghĩa → Sprint 0 không executable từ tài liệu này.
Không có phase exit criteria.
Không có tín hiệu effort/capacity.
Phase 1.5 “song song hoặc ngay sau” quá mềm — RBAC thực tế là hard dependency.
Không có chiến lược coexistence (Assessment vẫn chạy trong lúc xây TCD) và milestone migration dữ liệu.

§7 — Rủi ro kỹ thuật
Điểm mạnh: 5 rủi ro bám code thật, có mức và kiểm soát actionable.
Vấn đề: Thiếu một số rủi ro mà chính nội dung tài liệu đã surface:
Rủi ro còn thiếu,Mức đề xuất
Open decisions bị trễ / chưa định nghĩa,Cao
Breaking data migration (Employee → Person+Assignment),Cao
Tenant isolation regression khi làm inheritance/override,Cao
laravel-process-approval không khớp IAM & TCD governance,Trung bình
SQLite-dev vs Postgres/MySQL production (OPEN-02),Trung bình
Complexity schema tăng nhanh + impact-analysis performance,Trung bình
Domain-modeling gap (competency versioning + 5-level taxonomy),Trung bình

Thiếu probability, residual risk, owner, liên kết với phase/OPEN.

3. Các vấn đề nhất quán nội bộ (cross-cutting)

Quy ước trạng thái bị phá: “CHƯA ĐỦ”, “CHƯA CÓ đúng nghĩa”.
OPEN numbering đứt đoạn + OPEN- không định nghĩa*.
% coverage không có căn cứ tính toán.
Claim verify vs residual “cần xác nhận lại”.
Cardinality FR → work item: ~56 FR SRS-01 + tương đương SRS-02 được cover bởi 44 item ở mức nhóm → độ “đúng đủ” từng requirement chưa được chứng minh.
2 class Organization được cảnh báo ở risk nhưng action item vẫn để ngỏ nơi mở rộng.

. Nội dung còn thiếu so với một Gap Analysis hoàn chỉnh
Trong phạm vi tài liệu đã viết, các thành phần kỳ vọng của một gap analysis chín còn thiếu:

Assumptions section
Glossary (TCD, TICF, TCMS, WDT, WIP, Consulting OS…)
Verification appendix (ngày, commit/hash hoặc “verified against tree as of 04/08/2026”)
Full Open Decision Register (options + deadline + dependency)
Effort class + dependency graph cho work items
Phase exit criteria + relative sizing
Migration milestones tường minh
DoD / acceptance criteria gắn với nhóm work item
Traceability mịn hơn (ít nhất cover status + key BR/AC/UC)
Sign-off checklist để chuyển FOUNDATION DRAFT → ACCEPTED
Cơ chế cập nhật tài liệu khi SRS-03/04/05 xuất hiện (hiện chỉ có 1 câu cuối)

5. Đề xuất cập nhật để hoàn thiện bản đặc tả
P0 — Bắt buộc trước khi dùng cho Sprint 0 / backlog

Xây Open Decision Register đầy đủ: gộp OPEN hệ thống + OPEN-IAM-* + OPEN-COMP-*; giải thích hoặc bổ sung OPEN-05; mỗi OPEN có options, owner, target date, work bị block.
Chuẩn hóa 100% nhãn trạng thái về đúng 3 giá trị quy ước; loại bỏ “CHƯA ĐỦ” / “CHƯA CÓ đúng nghĩa”.
Xác minh dứt điểm các residual (“Branch.effective_from/to”) và xóa cụm từ “cần xác nhận lại”, hoặc chuyển sang mục Open verification.
Thêm phase exit criteria cho Sprint 0, Phase 1, 1.5, 2; harden Phase 1.5 thành hard dependency.
Mở rộng bảng rủi ro ít nhất với: open-decision delay, data-migration break, tenant isolation, package-fit, SQLite↔prod DB.

P1 — Cần có để planning chất lượng

Ghi rõ methodology tính % coverage (ví dụ: ĐÃ CÓ = 1, CÓ MỘT PHẦN = 0.4, CHƯA CÓ = 0; có/không trọng số theo complexity). Có thể bổ sung bảng breakdown theo nhóm FR.
Gắn effort class (S/M/L/XL) + dependency (“requires item X”) cho 44 work item; phân rã item 14 (RBAC) thành 3–4 sub-item.
Chỉ định rõ nơi chứa field nghiệp vụ mới của Organization (Shared base hay Modules/Organization).
Thêm work item / milestone tường minh cho:
Migration Employee → Person + Assignment
Migration D1–D6 → competency group DIG

Nâng ma trận §5: thêm cover status, key BR/AC/UC, liên kết OPEN/Risk.
Làm rõ số phận dài hạn của job_titles vs taxonomy TICF (OPEN hoặc quyết định cứng).
Thêm dependency order bên trong Phase 2 (2a TCD core → 2b indicator/evidence → 2c TICF taxonomy → 2d role profile → 2e governance).

P2 — Hoàn thiện tính chuyên nghiệp & bền vững

Assumptions + Glossary ngắn.
Verification appendix (ngày + phạm vi verify).
DoD ngắn theo nhóm (A–F §3 và A–C §4).
Sign-off checklist cho trạng thái FOUNDATION DRAFT.
Đoạn NFR ảnh hưởng schema (index, checksum algorithm, impact-analysis performance, concurrent publish).
Note rõ cách tài liệu này sẽ được cập nhật khi có SRS-03/04/05, DATA-01, API-01, SEC-01.
Note tương tác với Fortify khi làm Invitation / Account lifecycle / mandatory MFA.
Cân nhắc thêm action enforce retention/soft-delete ở Person/Assignment.

6. Kết luận
Tài liệu đã đạt mục tiêu của một FOUNDATION DRAFT:

Chỉ ra đúng mức độ đáp ứng hiện tại.
Nhận diện chính xác các model mismatch nền tảng.
Đề xuất thứ tự triển khai hợp lý về dependency.
Đưa ra danh sách việc cần làm đủ cụ thể để làm seed cho design backlog.

Nó chưa đủ để:

Chốt Sprint 0 (thiếu định nghĩa đầy đủ OPEN-*).
Đưa work item thẳng vào Sprint mà không qua breakdown thêm (thiếu sizing, dependency, DoD).
Đảm bảo traceability formal và quản trị rủi ro đầy đủ.

Ưu tiên cập nhật theo P0 trước. Sau khi harden các điểm trên, tài liệu sẽ chuyển thành công cụ planning và backlog thực sự, đồng thời giữ được giá trị phân tích kỹ thuật sâu mà phiên bản 1.0 đã có.
Nếu cần, có thể đi tiếp vào việc soạn khung Open Decision Register hoặc bảng effort + dependency cho 44 work item dựa trên nội dung hiện có.

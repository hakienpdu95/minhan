# Đặc tả Phân hệ Phiên bản & Quy tắc v1 (scoring_rule_families/versions/evidence_mappings/...)

> **Cập nhật 31/12/2026:** đã bỏ màn hình `/dashboard/scoring-rule-families`, các thao tác thêm/sửa/xóa và quyền `rules.manage`. Bảng quy tắc,
> `RuleExecutor` và việc gắn quy tắc với khung vẫn dùng. Đổi trọng số bằng cách thêm phiên bản mới trong `RulesEngineDatabaseSeeder`.

> Đối chiếu đoạn mở đầu và thiết kế CSDL của **"Phân hệ Phiên bản & Quy tắc (Versioning & Rules)"** trong
> `mvp.md` (dòng 832–946) với codebase hiện tại. Đây là phân hệ song song còn lại của **Module 2 (CFM)** —
> permission `rules.manage` đã được provision sẵn cho `BusinessAdmin` từ trước (`config/permissions.php`),
> chờ đúng phân hệ này. Nối tiếp `docs/phan-he-cau-truc-nang-luc-v1.md` (đã build xong 6 bảng
> `competency_frameworks/domains/competencies/proficiency_levels/criteria/baseline_evidence_rules`) — 2 trong
> 3 phụ thuộc treo của phân hệ này (`competency_id`, `framework_version_id`) **vừa được giải quyết** nhờ đợt
> build đó. Đã implement đầy đủ theo cả 4 quyết định ở §5 — xem §6 "Log thực thi".

## 0. Phạm vi

Đúng nghĩa đoạn mở đầu mvp.md dòng 832–834: quản lý *"Họ quy tắc"* và *"Phiên bản quy tắc"* tính điểm bất
biến (BR-06), cùng **"Bản ghi ánh xạ" (Mapping Record)** — thực thể trung tâm nối Minh chứng ↔ Năng lực ↔
Phiên bản quy tắc ↔ Phiên bản từ điển tại đúng thời điểm đánh giá, phục vụ cơ chế *"tính toán lại cục bộ"*
(Local Recalculation) của Đồ thị phụ thuộc.

**Không bao gồm**: bản thân Đồ thị phụ thuộc (`dependency_graph_edges`, hàng đợi tính toán lặp — mvp.md mô tả
đây là *phân hệ riêng*, dòng 940 chỉ nói phân hệ đó "thực hiện SELECT đơn giản trên Bảng 4", không định nghĩa
schema ở đây); bản thân "Minh chứng"/"Evidence" (`evidence_id` — thuộc *Phân hệ Thu thập/Ánh xạ* — Module 3
EVM, mvp.md dòng 949 xác nhận đây là phân hệ tiếp theo ngay sau, cũng chưa xây); và `twin_snapshots` (Bản sao
số — nơi *tiêu thụ* dữ liệu từ `evidence_mappings`, không phải nơi *sinh ra* nó).

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng — xác nhận cụ thể

Grep `render_migration_file.json` (75 bảng, đã tính cả 6 bảng CFM vừa build) và toàn bộ
`Modules/*/database/migrations/`: **0/5 bảng** mvp.md đề xuất tồn tại (`scoring_rule_families`,
`scoring_rule_versions`, `rule_version_definitions`, `evidence_mappings`, `evidence_mapping_params`). Không
có bảng `twin_snapshots`/`dependency_graph_edges` nào ở bất kỳ đâu — xác nhận đúng như mvp.md tự mô tả (2
phân hệ liền kề, sinh/tiêu thụ dữ liệu từ Bảng 4, cũng đều chưa xây).

### 1.2 Khóa chính UUID — đã tự động đúng, không cần quyết định lại

mvp.md dòng 854 tự yêu cầu *"Sử dụng khóa chính dạng ULID/UUID v7"* cho toàn bộ 5 bảng. Giống hệt tình huống
đã xử lý ở `docs/phan-he-cau-truc-nang-luc-v1.md` §1.2: hệ thống đã chuyển đổi **toàn bộ** khóa chính sang
UUIDv7 (`HasUuids`) — generator (`app/Console/Commands/GenerateMigration.php`) mặc định sinh
`uuid('id')->primary()` cho mọi bảng mới. Không cần bàn lại, chỉ áp dụng.

### 1.3 `rule_expression` dạng chuỗi công thức tự do — rủi ro bảo mật thật, không khớp tiền lệ Rule Engine hiện có

Đây là điểm khác biệt kiến trúc quan trọng nhất cần chốt trước khi code:

- mvp.md dòng 874 đề xuất `scoring_rule_versions.rule_expression` (Text) lưu **chuỗi công thức toán học tự
  do** (VD: `(e * w * q) / (W * c * q)`), được "Rules Engine thực thi" tổng quát tại runtime.
- **`composer.json` hiện tại không có bất kỳ thư viện expression-parser/math-evaluator nào** (không
  `symfony/expression-language`, không `mossadal/math-parser`, không gì tương tự) — nghĩa là chưa có cơ chế
  nào để "thực thi" một chuỗi công thức tùy ý một cách an toàn. Diễn giải chuỗi số học tự do do người dùng
  (`BusinessAdmin`) nhập vào bằng `eval()`/tương đương là **lỗ hổng thực thi mã tùy ý (RCE)** — không thể
  chấp nhận.
- Tiền lệ Rule Engine **duy nhất** đã có trong codebase — `Modules/Assessment/app/Engine/RuleEngine.php` —
  đi theo hướng hoàn toàn khác: `match($rule->condition_type)` cố định (`boolean`, `single_choice`,
  `multi_choice`...) dispatch tới các hàm PHP viết sẵn (`applyBoolean()`, `applyChoice()`...), **không** có
  khái niệm "chuỗi công thức thực thi động". Đây là điểm cần dung hòa, tương tự cách đã dung hòa `criteria`/
  `indicators` ở phân hệ CFM trước — xem đề xuất ở §3.2.

### 1.4 Phụ thuộc treo: `evidence_id` còn treo, nhưng `competency_id`/`framework_version_id` đã có chỗ gắn thật

`evidence_mappings` (Bảng 4, mvp.md dòng 901–922) cần đúng 4 FK ra ngoài phân hệ này:

| Cột | Trạng thái hạ tầng đích |
|---|---|
| `person_id` | **Đã có** — `App\Models\Person` (uuid, `persons` table, xây từ đợt IAM). |
| `competency_id` | **Đã có — mới xong** — `Modules\CompetencyFramework\Models\Competency` (uuid, `competencies` table). |
| `framework_version_id` | **Đã có — mới xong** — `Modules\CompetencyFramework\Models\CompetencyFramework` (uuid) — tự thân mỗi dòng framework đã là 1 phiên bản, đúng như thiết kế CFM §3.4. |
| `evidence_id` | **Chưa có** — thuộc *Phân hệ Thu thập/Ánh xạ minh chứng* (Module 3 EVM), mvp.md dòng 949 xác nhận đây là phân hệ kế tiếp, chưa xây. |

Đúng khuôn mẫu đã dùng nhất quán qua mọi đợt trước (`position_id`, `competency_id` cũ) — `evidence_id` sẽ
khai báo cột treo, không FK, chờ Module 3 EVM xây xong rồi nối bằng 1 migration nhỏ.

### 1.5 Ranh giới với `Modules\Assessment\score_rules` — khác bản chất, tránh nhầm lẫn như đã từng xảy ra

`Modules/Assessment` đã có sẵn khái niệm "quy tắc tính điểm" riêng (`score_rules`, `RuleEngine`,
`ScoringEngineService`) — nhưng đây là **chấm điểm mức độ trưởng thành TỔ CHỨC** (TDWCF/5-Pillar, theo
`condition_type` cố định trên câu trả lời khảo sát), **không phải** chấm điểm minh chứng NĂNG LỰC CÁ NHÂN
theo công thức có trọng số như sáng chế mô tả ở đây. Hai khái niệm cùng tên "rule"/"quy tắc" nhưng khác hẳn
đối tượng và cơ chế — đúng kiểu nhầm lẫn đã ghi nhận nhiều lần ở các phân hệ trước (`Assessment` vs
`WorkforceProfile`, "Pilot Campaign" vs bảng `assessments`, "Cấp độ QĐ34" vs "M1–M5"). **Không tái dùng bảng
`score_rules` cho phân hệ này** — xây bảng mới độc lập.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm mvp.md | Hạ tầng đã có | Ghi chú |
|---|---|---|
| Khóa chính 5 bảng mới | `Illuminate\Database\Eloquent\Concerns\HasUuids` | Bắt buộc, đúng generator hiện tại — xem §1.2. |
| Sinh migration | `app/Console/Commands/GenerateMigration.php` + `render_migration_file.json` | Khai báo 5 bảng mới trong JSON này, không viết migration tay — đúng quy ước đã dùng cho CFM. |
| `evidence_mappings.person_id` | `App\Models\Person` (uuid) | FK thật ngay từ đầu. |
| `evidence_mappings.competency_id` | `Modules\CompetencyFramework\Models\Competency` (uuid) | FK thật ngay từ đầu — **khác với** `role_profile_competencies.competency_id` (đó là "doanh nghiệp yêu cầu năng lực gì", đây là "minh chứng đã được ánh xạ/tính điểm ra sao") — 2 bảng phục vụ 2 mục đích khác nhau, không gộp. |
| `evidence_mappings.framework_version_id` | `Modules\CompetencyFramework\Models\CompetencyFramework` (uuid) | FK thật ngay từ đầu. |
| `evidence_mappings.evidence_id` | Chưa có bảng đích (Module 3 EVM) | Cột treo, không FK — xem §1.4, §3.3. |
| Cơ chế thực thi công thức tính điểm | **Chưa có** — không có expression-parser nào trong `composer.json`; tiền lệ duy nhất (`Modules/Assessment/app/Engine/RuleEngine.php`) dùng `match()` cố định, không dùng chuỗi động | Cần quyết định hướng đi — xem §3.2, câu hỏi §5.1. |
| Quyền quản lý | `PermissionEnum::RULES_MANAGE` (`rules.manage`, đã gán sẵn cho `RoleEnum::BusinessAdmin` — `config/permissions.php`) | Dùng thẳng, không cần permission mới — đã provision sẵn từ đợt trước, đúng dự đoán ở `docs/phan-he-cau-truc-nang-luc-v1.md` §1.1. |
| Mẫu tenancy | Toàn bộ 6 bảng CFM + 5 bảng RoleProfile đều Eloquent thuần, không `TenantAwareModel` | `scoring_rule_families`/`scoring_rule_versions` là dữ liệu toàn cục (giống `competency_frameworks`) — không cần `organization_id`. `evidence_mappings` gắn với `person_id` cụ thể — cũng không cần `organization_id` trực tiếp (suy ra được qua `person_id` → `memberships` nếu cần lọc theo tổ chức sau này). |
| Kỹ thuật versioning bất biến | `Modules/Assessment/app/Actions/CreateConfigSnapshotAction.php` (đã dùng làm mẫu cho CFM) | Áp dụng tương tự cho `CreateNewRuleVersionAction`: tạo `scoring_rule_versions` mới, copy `rule_version_definitions`, giữ bản cũ nguyên vẹn. |

## 3. Thiết kế đề xuất

### 3.1 Vị trí module: `Modules/RulesEngine` mới, tách khỏi `CompetencyFramework`

Đúng tiền lệ "1 phân hệ ↔ 1 module" (`RoleProfile`, `CompetencyFramework` đã tách riêng dù cùng Module 2
CFM). Đề xuất `Modules/RulesEngine` — lý do tách: `CompetencyFramework` là "từ điển" tĩnh (ai cũng nhìn thấy
cùng 1 bản), còn phân hệ này là "công cụ tính toán" vận hành trên dữ liệu người dùng thực tế
(`evidence_mappings` gắn `person_id`) — hai trách nhiệm khác hẳn, cùng gộp sẽ làm module CompetencyFramework
phình to sai ranh giới.

### 3.2 5 bảng theo mvp.md, chỉnh `rule_expression` thành `rule_template_code` (giải quyết vấn đề §1.3)

**`scoring_rule_families`** — giữ nguyên như mvp.md: `id` (uuid) · `code` (string, unique) · `name` (string) ·
`description` (string, nullable) · `timestamps()` + `softDeletes()`.

**`scoring_rule_versions`** — đổi 1 cột so với mvp.md:

- `id` (uuid) · `rule_family_id` (`foreignUuid` → `scoring_rule_families`) · `version_number` (string) ·
  ~~`rule_expression` (text, chuỗi tự do)~~ → **`rule_template_code`** (string, VD: `weighted_average`,
  `simple_average`, `max_score`, `expert_override`) — mã định danh 1 công thức đã được lập trình sẵn và kiểm
  thử trong `RulesEngine` (PHP class thật, không phải chuỗi thực thi động) · `status` (string: `draft`/
  `review`/`active`/`retired`) · `effective_from` (datetime) · `effective_to` (datetime, nullable) ·
  `timestamps()` + `softDeletes()`.
  
  *Vẫn giữ đúng tinh thần "không dùng JSON, chuẩn hóa, versioned, bất biến" của mvp.md* — chỉ khác ở chỗ
  **danh sách công thức hợp lệ là hữu hạn, do lập trình viên định nghĩa trước** (giống `condition_type` của
  `RuleEngine` hiện có), thay vì diễn giải một chuỗi toán học bất kỳ lúc runtime. Khi cần thêm công thức mới
  (VD: đánh giá 360°), lập trình viên thêm 1 case xử lý mới — không phải lỗ hổng bảo mật, không cần thư viện
  parser ngoài.

**`rule_version_definitions`** — giữ nguyên như mvp.md: `id` (uuid) · `rule_version_id` (`foreignUuid` →
`scoring_rule_versions`) · `variable_code` (string, VD: `w`, `c`, `q_i`) · `variable_name` (string) ·
`data_type` (string: `integer`/`decimal`/`boolean`) · `is_required` (boolean) · `timestamps()`.

*Vai trò của bảng này không đổi*: khai báo **những biến số nào** một `rule_template_code` cụ thể cần nhận —
`RulesEngine` đọc bảng này để biết phải tìm `param_value` nào trong `evidence_mapping_params` (Bảng 5) khi
thực thi, và để validate đủ tham số trước khi tính — đây chính là cơ chế "mở, cấu hình được, không cần sửa
code Rules Engine" mà mvp.md §3.3 (dòng 946) mong muốn, chỉ khác ở chỗ "mở" nằm ở **tham số**, không nằm ở
**công thức**.

**`evidence_mappings`** — giữ nguyên như mvp.md, chỉ đổi kiểu cột theo bảng ánh xạ ở §2:

`id` (uuid) · `person_id` (`foreignUuid` → `persons`, cascade) · `evidence_id` (uuid, **không FK** — xem
§3.3) · `competency_id` (`foreignUuid` → `competencies`, cascade) · `rule_family_id` (`foreignUuid` →
`scoring_rule_families`) · `rule_version_id` (`foreignUuid` → `scoring_rule_versions`) ·
`framework_version_id` (`foreignUuid` → `competency_frameworks`) · `status` (string: `active`/`superseded`/
`retired`) · `timestamps()` + `softDeletes()`.

**`evidence_mapping_params`** — giữ nguyên như mvp.md: `id` (uuid) · `mapping_id` (`foreignUuid` →
`evidence_mappings`, cascade) · `rule_variable_code` (string) · `param_value` (decimal 10,4) ·
`timestamps()`.

### 3.3 `evidence_id` — cột treo, không FK, đúng khuôn mẫu đã dùng cho `position_id`/`competency_id` cũ

`evidence_mappings.evidence_id` khai báo `uuid`, **không** `->constrained()` — chờ Module 3 EVM dựng bảng
minh chứng thật rồi nối FK bằng 1 migration nhỏ, không đổi cấu trúc cột (đã có tiền lệ chạy đúng 2 lần trước
— `docs/phan-he-ho-so-vi-tri-v2.md` §3.3, và chính `role_profile_competencies.competency_id` vừa được nối FK
xong ở đợt CFM).

### 3.4 Quyền — dùng thẳng `rules.manage`, không cần permission mới

`PermissionEnum::RULES_MANAGE` đã gán sẵn cho `BusinessAdmin` từ trước — dùng thẳng cho toàn bộ CRUD của
phân hệ này (`RulesEnginePolicy` chỉ 1 nhánh, không có khái niệm "manage_own" vì đây cũng là dữ liệu vận hành
toàn cục, không thuộc riêng doanh nghiệp nào — tương tự CFM).

### 3.5 Không xây Đồ thị phụ thuộc ở đợt này — chỉ đảm bảo `evidence_mappings` query được

Đúng ranh giới đã nêu ở §0: mvp.md §3.1 (dòng 940) mô tả rõ module Đồ thị phụ thuộc chỉ cần "`SELECT` đơn
giản trên Bảng 4" để tìm `person_id`/`competency_id` nào đang dùng `rule_version_id` cũ — nghĩa là
**không cần bảng đồ thị phụ thuộc riêng để phân hệ này hoạt động độc lập**, chỉ cần index đúng
(`rule_version_id`, `competency_id`, `person_id` trên `evidence_mappings`) để câu SELECT đó chạy nhanh. Việc
xây `dependency_graph_edges`/hàng đợi tính toán lặp — nếu cần — để dành phân hệ riêng sau, không làm chung ở
đợt này (tránh lặp lỗi "lấn phạm vi" đã bị chỉ ra ở `docs/phan-he-ho-so-vi-tri-v2.md` §3.6).

## 4. Ngoài phạm vi đợt này

- `evidence_id` FK thật + bảng minh chứng — chờ Module 3 EVM (Phân hệ Thu thập/Ánh xạ).
- Đồ thị phụ thuộc (`dependency_graph_edges`, hàng đợi tính toán lặp) và `twin_snapshots` (Bản sao số) — 2
  phân hệ tiêu thụ dữ liệu từ `evidence_mappings`, thiết kế riêng sau khi phân hệ này có dữ liệu thật để tiêu
  thụ.
- Cài đặt thuật toán tính điểm thật (`RulesEngine::calculate()` cho từng `rule_template_code`) — đợt này chỉ
  dựng schema lưu trữ cấu hình quy tắc, chưa viết logic tính toán chạy trên `evidence_mapping_params`.
- UI quản trị "Họ quy tắc"/"Phiên bản quy tắc" cho `BusinessAdmin` — thiết kế UI để bước implement sau, có
  thể tái dùng pattern Alpine "load/save cả cây JSON" đã dùng cho CFM nếu cấu trúc đủ tương đồng
  (`rule_family` → `rule_version` → `rule_version_definitions`, 3 tầng, nông hơn CFM).

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **`rule_template_code` thay cho `rule_expression` tự do (§1.3, §3.2)** — xác nhận hướng này (danh sách
   công thức hữu hạn, lập trình sẵn trong PHP, an toàn, đúng tiền lệ `RuleEngine` hiện có), hay bạn muốn thật
   sự có 1 "Rules Engine" diễn giải công thức toán học tự do như mvp.md mô tả (khi đó bắt buộc phải chọn và
   tích hợp 1 thư viện expression-parser an toàn — VD `symfony/expression-language` với whitelist hàm/biến
   nghiêm ngặt — trước khi code, và đây sẽ là hạng mục việc lớn hơn hẳn)?
2. **Vị trí module (§3.1)** — xác nhận `Modules/RulesEngine` mới, tách khỏi `CompetencyFramework`?
3. **Đặt tên `rule_template_code` ban đầu** — cần tối thiểu bao nhiêu công thức dựng sẵn ở đợt đầu?
   (`weighted_average` theo đúng ví dụ sáng chế mvp.md dòng 846 là bắt buộc; các công thức khác như
   `simple_average`/`max_score`/`expert_override` có cần ngay hay để `Ngoài phạm vi`?)
4. **`evidence_mappings` có cần cột `organization_id` không (§2)** — hiện đề xuất suy ra qua `person_id` →
   `memberships`, không lưu trực tiếp; xác nhận đủ hay cần lưu thẳng để tối ưu truy vấn báo cáo theo tổ chức
   sau này?

## 6. Log thực thi

Đã implement đầy đủ theo cả 4 quyết định ở §5, kiến trúc AVSA + CQRS-lite + Laravel Modules + Laravel Actions
đúng tiền lệ các phân hệ trước.

### 6.1 Migration & module

`Modules/RulesEngine` tạo bằng `php artisan module:make RulesEngine`. 5 bảng khai báo trong
`render_migration_file.json` (PK `uuid`, đúng §1.2) + 5 migration bản sao trong
`Modules/RulesEngine/database/migrations/`. `evidence_mappings.organization_id` **có** — đúng quyết định §5.4
(`foreignUuid` nullable, không suy ra qua `memberships` — tránh JOIN nhiều tầng khi bảng phình to). `evidence_id`
giữ nguyên uuid không FK, đúng §5.4/§3.3 (chờ Module 3 EVM).

### 6.2 `rule_template_code` — 2 công thức Phase 0 (đúng §5.3)

`Modules\RulesEngine\Enums\RuleTemplateCode`: `weighted_average` (bắt buộc, đúng ví dụ sáng chế) và
`simple_average` (fallback). Mỗi case tự khai báo `formulaDisplay()`, `description()`,
`requiredVariables()` (map biến số → tên gợi ý + kiểu dữ liệu mặc định) — dữ liệu này vừa dùng để validate
server-side (chặn `variable_code` ngoài danh sách hoặc trùng lặp, trả lỗi 422 tiếng Việt rõ ràng), vừa dùng
để render dropdown + banner giải thích công thức ở UI (không còn ô nhập biến số tự do).

**Diễn giải chính thức cho hồ sơ nghiệm thu** (thay cho việc bê nguyên văn mvp.md dòng 946, vốn mô tả
`rule_expression` tự do — đã đổi hướng ở §1.3/§3.2):

> Hệ thống giải quyết bài toán đa dạng hóa phương pháp tính điểm (trung bình có trọng số, trung bình cộng...)
> thông qua kiến trúc **Khuôn mẫu quy tắc (Rule Template Code)** thay vì diễn giải chuỗi công thức tự do.
> Kiến trúc này mang lại hai lợi ích cốt lõi: **Vận hành linh hoạt** — `BusinessAdmin` tự do tạo hàng nghìn
> Phiên bản quy tắc mới, cấu hình lại biến số (trọng số `w`, hệ số `c`...) dựa trên khuôn mẫu công thức có
> sẵn cho từng kỳ đánh giá, không cần lập trình viên can thiệp. **Bảo mật tuyệt đối (Zero RCE Risk)** — loại
> bỏ hoàn toàn rủi ro thực thi mã độc từ việc parse chuỗi toán học tự do; bổ sung thuật toán hoàn toàn mới
> được team phát triển đóng gói thành Template Code chuẩn chỉnh, đảm bảo Rules Engine luôn an toàn và hiệu
> năng cao.

### 6.3 CRUD & versioning

`ScoringRuleFamilyController` (index/create/store/edit/destroy, `authorizeResource`), `ScoringRuleVersionController`
(tạo phiên bản, nhân bản qua `CreateNewRuleVersionAction` — clone `rule_version_definitions`, bản gốc bất
biến, đúng mẫu `CreateNewFrameworkVersionAction`/`CreateNewRoleProfileVersionAction`), `RuleVersionDefinitionController`
(sub-resource thêm/xóa biến số, chặn cứng `variable_code` theo `rule_template_code`). `ListScoringRuleFamiliesQuery`
+ `Handler` (CQRS-lite, `QueryInterface`/`QueryHandlerInterface`). Quyền dùng thẳng `rules.manage` (đã
provision sẵn cho `BusinessAdmin`) — đúng §3.4, không thêm permission mới.

### 6.4 UI — đảo luồng thao tác theo góp ý UX

Bản đầu để khối "Thêm phiên bản" ở cuối trang, khối "Thêm biến số" nổi bật ở trên — ngược luồng tư duy. Đã
sửa lại: (1) khối "Tạo phiên bản quy tắc" lên đầu trang, có banner reactive (Alpine) hiện công thức toán học
+ mô tả + danh sách biến số bắt buộc ngay khi chọn dropdown; (2) danh sách phiên bản đã tạo xuống dưới, mỗi
version card có banner công thức thường trực + bảng biến số; (3) ô "Mã biến" đổi từ text tự do sang dropdown
chỉ hiện biến số công thức cho phép và chưa khai báo, tự điền sẵn tên/kiểu dữ liệu khi chọn.

### 6.5 Verify

Test qua HTTP thật (curl + session cookie + XSRF token, không phải chỉ đọc code): tạo family → tạo version
v1.0 (`weighted_average`) → thử thêm biến `a` (không thuộc công thức) → bị chặn 422 đúng thông báo → thêm
`w` → thành công → thử thêm lại `w` → bị chặn trùng lặp → thêm `c` → thành công → nhân bản sang v1.1 qua
`CreateNewRuleVersionAction` → xác nhận v1.1 có đủ 2 biến số copy từ v1.0, v1.0 giữ nguyên không đổi. Index
`evidence_mappings_rule_version_id_index` xác nhận tồn tại thật trên DB (`SHOW INDEX`) — đúng yêu cầu "SELECT
đơn giản" cho Local Recalculation ở §938 mvp.md, dù module Dependency Graph tiêu thụ index này chưa xây
(đúng §4, ngoài phạm vi đợt này).

# Đặc tả Phân hệ Cấu trúc năng lực v1 (competency_frameworks/domains/competencies/...)

> Đối chiếu phần **"Phân hệ Cấu trúc năng lực (Competency Framework Management — CFM)"** trong `mvp.md`
> (dòng 96, và đặc tả CSDL chi tiết dòng 685–831) với codebase hiện tại. Đây là phân hệ song song còn lại
> của **Module 2 (CFM)** — nối tiếp `docs/phan-he-ho-so-vi-tri-v2.md` (+ 2 bản bổ sung `-1-bo-sung.md`,
> `-2-bo-sung-vt-viec-lam.md`), phân hệ đã build xong `job_categories`/`job_positions`/`role_profiles` và để
> lại đúng 1 phụ thuộc treo cho tài liệu này xử lý: `role_profile_competencies.competency_id`. Tài liệu này
> **chưa có mục "Log thực thi"** — đây là bản đề xuất chờ bạn chốt phương án trước khi code (§5).

## 0. Phạm vi

Đúng nghĩa mvp.md dòng 96 và đoạn mở đầu dòng 686: quản lý "Từ điển gốc" (Dictionary) của toàn hệ thống —
cấu trúc phân cấp từ khung năng lực đến chỉ báo hành vi, có versioning bất biến. Phạm vi tài liệu này: 7 bảng
mvp.md đề xuất (`competency_frameworks`, `competency_domains`, `competencies`, `proficiency_levels`,
`criteria`, `indicators`, `baseline_evidence_rules`) và cách chúng gắn FK thật vào
`role_profile_competencies.competency_id` đang treo.

**Không bao gồm**: cấu hình quy tắc tính điểm/trọng số (*Phân hệ Phiên bản & Quy tắc* — permission
`rules.manage` đã tồn tại sẵn trong `PermissionEnum` nhưng chưa gán cho role nào, chưa có bảng nào), quy định
minh chứng bắt buộc theo từng năng lực và cơ chế ánh xạ minh chứng↔chỉ báo (*Phân hệ Ánh xạ* — Module 3 EVM,
`mvp.md` dòng 1186–1287, chưa xây). Cả hai đều được `docs/phan-he-ho-so-vi-tri-v2.md` §3.6 loại khỏi phạm vi
Role Profile với đúng lý do tương tự — tài liệu này giữ nguyên ranh giới đó.

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng — xác nhận cụ thể

Grep toàn bộ nguồn dữ liệu schema (`render_migration_file.json` — 69 bảng, cộng toàn bộ
`Modules/*/database/migrations/`) và toàn bộ `app/Models` + `Modules/*/app/Models`: **0/7 bảng, 0 model** của
danh sách trên tồn tại. Riêng `role_profile_competencies` (đã build) có sẵn 2 cột chờ:

```
competency_id///unsignedBigInteger///__///_NULL///NULL///__///__      -- không FK, chờ bảng competencies
competency_label///string///__///NOT_NULL///__///__///__              -- nhãn tự do, thay thế tạm
```

(`render_migration_file.json` dòng 815–816.) Quan trọng hơn: **luồng ghi dữ liệu hiện tại thậm chí không
đụng tới `competency_id`** — `Modules/RoleProfile/app/Data/StoreRoleProfileCompetencyData.php` chỉ nhận
`competency_label` (string tự do), `min_level`, `target_level`, `is_mandatory`; `StoreRoleProfileCompetencyAction.php`
insert thẳng không có `competency_id`. Cột này tồn tại trong DB nhưng chưa từng được ghi giá trị bởi bất kỳ
code nào — xác nhận thêm bằng `role_profile_competencies` hiện có **0 dòng** trên DB dev. Nghĩa là: build
phân hệ này bây giờ **không phải backfill dữ liệu cũ**, chỉ cần thêm bảng + nối FK + sửa lại luồng nhập liệu.

Ở chiều ngược lại, hạ tầng *quyền* đã đi trước hạ tầng *dữ liệu* khá xa: `PermissionEnum` (`app/Enums/PermissionEnum.php`
dòng 31–33, 71–73, 97) đã có sẵn cả 3 permission nhóm "Khung năng lực (CFM)" — `cfm.full` (gán
`BusinessAdmin`), `role_profile.manage_own` (gán `OrgManager`, đã dùng cho Role Profile), và **`rules.manage`**
("Cấu hình quy tắc tính điểm & trọng số") — permission thứ 3 này đã tồn tại nhưng **chưa gán cho role nào**
trong `config/permissions.php` và chưa có phân hệ nào dùng tới — tín hiệu cho thấy *Phân hệ Phiên bản & Quy
tắc* (loại khỏi phạm vi ở §0) đã được người thiết kế trước tính trước phần quyền, xác nhận đúng thứ tự ưu
tiên: CFM (tài liệu này) trước, Rules sau.

### 1.2 mvp.md tự mâu thuẫn về khóa chính — mâu thuẫn này vừa được giải quyết ở tầng hệ thống, không do tài liệu này chủ động chọn

mvp.md dòng 706 chỉ định rõ: *"Tất cả các bảng đều sử dụng khóa chính dạng ULID/UUID v7 (thay UUID v4 truyền
thống...)"*. Nhưng khi phân hệ Role Profile được build (đợt trước), `docs/phan-he-ho-so-vi-tri-v2.md` §2
(dòng 124) lại **chốt ngược lại**: *"bigint cho bảng cấu hình/danh mục nội bộ, ULID chỉ dành cho dữ liệu có
tính phân tán cao (gắn `person_id`, minh chứng)"* — và `job_categories`/`job_positions`/`role_profiles`/
`role_profile_tasks`/`role_profile_competencies` đều được build với khóa chính `bigint` theo tiền lệ đó.

**Tiền lệ này nay đã lỗi thời.** Phiên làm việc gần nhất (2026-08-22, cùng ngày) đã chuyển đổi khóa chính của
**toàn bộ hệ thống** sang UUIDv7 (`Illuminate\Database\Eloquent\Concerns\HasUuids`, mặc định sinh UUIDv7) —
bao gồm chính 5 bảng RoleProfile nói trên. Xác nhận trực tiếp trong codebase hiện tại:

- `app/Console/Commands/GenerateMigration.php` (hàm `buildTableBody()`): PK mặc định của **mọi bảng mới** do
  generator sinh ra giờ là `$table->uuid('id')->primary()` — không còn nhánh `bigIncrements`.
  `render_migration_file.json` dòng 813–824 xác nhận `role_profile_competencies.role_profile_id` đã là
  `foreignUuid`.
- `Modules/RoleProfile/app/Models/{JobCategory,JobPosition,RoleProfile,RoleProfileTask,RoleProfileCompetency}.php`
  đều `use HasUuids;`.

Vậy mvp.md dòng 706 hoá ra lại **đúng với thực trạng hiện tại** (dù người viết mvp.md không biết trước quyết
định hệ thống sẽ đi theo hướng này, và người viết `phan-he-ho-so-vi-tri-v2.md` cũng không biết trước hệ thống
sẽ đổi hướng ngay sau đó). Kết luận không cần tranh luận thêm: **7 bảng mới của phân hệ CFM bắt buộc dùng
`uuid('id')->primary()` + `HasUuids`** — đây là mặc định của generator hiện tại, làm khác đi mới là bất
thường.

### 1.3 Có 2 bản thiết kế "Từ điển năng lực" xung đột nhau ngay trong tài liệu nội bộ — đây là quyết định trọng tâm cần chốt

**Bản 1 — mvp.md (dòng 686–831):** 7 bảng, phân cấp 6 tầng thật bằng FK
(`competency_frameworks → competency_domains → competencies → proficiency_levels → criteria → indicators`,
cộng `baseline_evidence_rules` treo vào `criteria`). Versioning ở cấp framework: sửa bất kỳ đâu trong cây →
clone toàn bộ cây sang `framework_id`/`version` mới, bản cũ giữ nguyên bất biến (đúng BR-06).

**Bản 2 — `docs/phan-he-ho-so-vi-tri-v2-1-bo-sung.md` §2.2 (dòng 41–45):** chỉ 2 bảng phẳng —
`competencies` (`id`, `name`, `type`: Core/Leadership/Functional) và `competency_levels` (`id`,
`competency_id`, `level` 1–5, `behavior_indicator`). Không có bảng `framework`/`domain` riêng, không tách
`criteria` khỏi `indicators`, không có cơ chế versioning tường minh.

Đây là hai mức độ chi tiết rất khác nhau cho cùng một khái niệm, viết bởi 2 lượt phân tích khác nhau trong
cùng dự án, **chưa từng được đối chiếu với nhau trước tài liệu này**. Bản 2 ra đời sau, viết riêng để đặc tả
đúng phạm vi tối thiểu cho Role Profile lúc đó (chỉ cần đủ để `role_profile_competencies` có chỗ tham chiếu),
không phải một quyết định thay thế có chủ ý cho Bản 1. Phương án đề xuất hoà giải ở §3.

### 1.4 Ranh giới ngữ nghĩa đã xác lập ở lớp liền kề — CFM phải tiếp nối đúng, không lặp lại lỗi đã sửa

`docs/phan-he-ho-so-vi-tri-v2-1-bo-sung.md` đã sửa một lỗi nghiêm trọng: mvp.md bản gốc từng đánh đồng "Cấp
độ kỹ năng hành chính 1–5" của Quyết định 34/2020 (`job_categories.administrative_skill_level`) với "Thang đo
mức độ thành thạo M1–M5" (`role_profile_competencies.min_level`/`target_level`). Hai khái niệm đã được tách
bạch rõ ràng và đã lên code thật (`Modules/RoleProfile/app/Enums/AdministrativeSkillLevel.php`,
`JobCategory::administrativeSkillLevelSummary()`). **Bất kỳ bảng `proficiency_levels`/`competency_levels`
nào trong phân hệ CFM đều phải giữ đúng ranh giới này** — label UI phải ghi rõ "Mức độ thành thạo M1–M5",
tuyệt đối không dùng lại chữ "Cấp độ" chung chung (đã có cảnh báo tương tự ở `-1-bo-sung.md` §4.3).

Một chi tiết ngữ nghĩa khác cần giữ nguyên khi build Rules Engine sau này: mvp.md dòng 774–785 quy định
`proficiency_levels.level_value = 0` mang nghĩa **"Chưa đủ dữ liệu" (NULL về mặt toán học)**, không phải giá
trị 0 thật — nếu đưa vào công thức `AVG()` sẽ kéo tụt điểm sai lệch. Chỉ tính trên các dòng có `level_value >
0`. Đây là lưu ý nghiệp vụ quan trọng, không phải vấn đề kiến trúc, nhưng cần ghi lại ngay từ khi tạo bảng để
không bị quên khi Rules Engine (Phân hệ Phiên bản & Quy tắc) được build sau.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm cần dùng | Hạ tầng đã có | Ghi chú |
|---|---|---|
| Khóa chính 7 bảng mới | `Illuminate\Database\Eloquent\Concerns\HasUuids` (namespace chuẩn hiện tại của toàn hệ thống, sinh UUIDv7) | Bắt buộc, không viết trait riêng — xem §1.2. |
| Sinh migration | `app/Console/Commands/GenerateMigration.php` đọc `render_migration_file.json` (cú pháp `///`-delimited, đã có ví dụ 5 bảng RoleProfile ở cùng file) | Khai báo 7 bảng mới **trong file JSON này**, không viết migration tay — đúng quy ước generator hiện tại; PK/FK tự sinh đúng khi khai báo `foreignUuid`. |
| Kỹ thuật versioning bất biến (clone cả cây con khi có thay đổi) | `Modules/Assessment/app/Actions/CreateConfigSnapshotAction.php` — đã có code chạy thật: tạo `assessment_config_snapshots` (header) rồi bulk-insert hàng loạt bảng con `snapshot_domains/bands/rules/rule_options/rule_ranges/personas/persona_conditions/pain_points/recommendations/roadmap_phases/roadmap_milestones`, giữ bản gốc (`assessment_domains`, `score_rules`...) không đổi. | Đây đúng là kỹ thuật mvp.md mô tả cho `competency_frameworks` versioning ("clone toàn bộ cây xuống framework mới") — **tái dùng pattern, không tái dùng bảng**. Lưu ý bắt buộc: mọi hàng insert bulk (`DB::table(...)->insert()`) trong pattern này phải tự sinh `'id' => (string) Str::uuid7()` thủ công — `HasUuids` chỉ chạy qua Eloquent event (`create()`), không chạy với insert thô/bulk (bài học vừa sửa 9 chỗ lỗi này trong chính `CreateConfigSnapshotAction.php` ở phiên làm việc trước). |
| `role_profile_competencies.competency_id` | Đã tồn tại, `unsignedBigInteger`, nullable, không FK (`render_migration_file.json` dòng 815) | **Sai kiểu** so với PK UUID của `competencies` mới — cần 1 migration nhỏ đổi `competency_id` sang `foreignUuid` trước khi gắn FK, đúng khuôn mẫu đã áp dụng cho `position_id` ở đợt Role Profile trước (`docs/phan-he-ho-so-vi-tri-v2.md` §3.3). Vì bảng đang có 0 dòng dữ liệu thật (§1.1), đổi kiểu cột an toàn tuyệt đối, không cần chiến lược backfill. |
| `competency_label` (cột nhãn tạm) | Đã tồn tại, `string NOT NULL` | Theo đúng dự tính ghi ở `docs/phan-he-ho-so-vi-tri-v2.md` §6.2: khi CFM ra đời, gắn FK thật cho `competency_id`, có thể giữ `competency_label` làm snapshot hiển thị (tên năng lực tại thời điểm gán — hữu ích để không vỡ UI nếu sau này năng lực bị đổi tên) hoặc bỏ hẳn — quyết định ở §3.4. |
| Quyền xem/sửa từ điển năng lực (global, do THUCHOCVN quản trị) | `PermissionEnum::CFM_FULL` (`cfm.full`, gán `RoleEnum::BusinessAdmin`, `config/permissions.php` dòng 43) | Dùng thẳng — từ điển năng lực là dữ liệu "Lớp nền tảng" (mvp.md dòng 8), không thuộc riêng doanh nghiệp nào, không cần permission mới, không có khái niệm "manage_own" ở phân hệ này (khác Role Profile — nơi mỗi doanh nghiệp tự cấu hình hồ sơ vị trí riêng). |
| Vị trí trong sidebar | Nhóm "Module 2: CFM — Khung năng lực" đã tồn tại (chứa "Vị trí việc làm", "Hồ sơ vị trí") | Thêm mục mới "Từ điển năng lực" vào đúng nhóm này, gate bằng `@can('viewAny', ...)` như 2 mục kia. |
| Mẫu tenancy cho model mới | Cả 5 model RoleProfile hiện tại đều Eloquent thuần (không `TenantAwareModel`) | Từ điển năng lực là dữ liệu **toàn cục** (không có `organization_id`) — càng không cần `TenantAwareModel`, nhất quán với `job_categories` (cũng toàn cục). |
| Nguồn dữ liệu seed thật | **Chưa xác nhận có** — mvp.md dòng 523 trích "Khung năng lực mẫu TCF v1.0 Mục 8" nhưng `docs/phan-he-ho-so-vi-tri-v2.md` §1.2 đã xác minh file đính kèm thực tế (`attachfile001.doc`) là Quyết định 34/2020/QĐ-TTg (danh mục nghề), **không phải TCF v1.0** | Câu hỏi treo lại từ đợt trước, chưa ai trả lời — nhắc lại ở §5. Nếu không có bản gốc TCF thật, phân hệ này build xong vẫn là **khung rỗng không dữ liệu mẫu**, cần nguồn khác (tự soạn nội bộ, hoặc mua/tham chiếu khung công khai như SFIA, ESCO). |

## 3. Thiết kế đề xuất

### 3.1 Chọn hướng hoà giải: giữ đủ 4 tầng phân cấp thật của mvp.md, gộp `criteria` + `indicators` thành 1 bảng

Không chọn nguyên xi Bản 1 (7 bảng) lẫn Bản 2 (2 bảng phẳng) ở §1.3. Lý do:

- **Không thể dùng Bản 2 (phẳng)**: mất khả năng phân cấp Miền năng lực (`competency_domains`) — trong khi
  UI Role Profile hiện tại (`Modules/RoleProfile/resources/views/role-profiles/edit.blade.php`) đã cần group
  năng lực theo nhóm để hiển thị hợp lý khi số lượng competency tăng lên, và mvp.md CF-02 yêu cầu rõ tính
  phân cấp. Bản 2 cũng không có bảng `framework`/version riêng — không đáp ứng BR-06 (bất biến lịch sử) một
  cách tường minh, phải "diễn" versioning qua field phụ, dễ sai.
- **Không cần giữ nguyên xi 7 bảng của Bản 1**: `criteria` (Bảng 5) và `indicators` (Bảng 6) mvp.md tách
  riêng vì hình dung "Tiêu chí → nhiều Chỉ báo", nhưng nhìn lại đặc tả: `criteria.passing_condition` (text) và
  `indicators.description` (text) bản chất đều là "một câu mô tả hành vi quan sát được ở mức X", chỉ khác
  `criteria` là điều kiện đạt tổng quát còn `indicators` là biểu hiện vi mô + cờ `is_critical`. Gộp thành 1
  bảng `criteria` với thêm cột `is_critical` (boolean, mặc định `false`) đơn giản hoá 1 tầng FK mà không mất
  thông tin — `baseline_evidence_rules` (Bảng 7) trỏ thẳng vào `criteria.id` thay vì phải qua trung gian.
  Giảm từ 7 xuống **6 bảng**, giữ đủ phân cấp thật, giữ đúng khả năng AI query từng dòng riêng biệt (mvp.md
  §1 "Hỗ trợ AI ánh xạ") — mục tiêu cốt lõi mvp.md đặt ra không đổi.

Đây là đề xuất, không phải quyết định cuối — xác nhận ở câu hỏi §5.1.

### 3.2 Thiết kế 6 bảng (khai báo qua `render_migration_file.json`, PK `uuid`)

**`competency_frameworks`** (Bảng gốc — Root)
- `id` (uuid, PK) · `code` (string, unique, VD `TCF-01`) · `name` (string) · `version` (string, VD `v1.0`) ·
  `status` (string: `draft`/`in_review`/`active`/`retired`) · `effective_from` (datetime) · `effective_to`
  (datetime, nullable) · `description` (text, nullable) · `timestamps()` + `softDeletes()`.

**`competency_domains`** (Miền năng lực)
- `id` (uuid, PK) · `framework_id` (`foreignUuid` → `competency_frameworks`) · `code` (string) · `name`
  (string) · `focus_area` (string, nullable) · `timestamps()`.

**`competencies`** (Năng lực lõi — bảng mà `role_profile_competencies.competency_id` sẽ trỏ vào)
- `id` (uuid, PK) · `domain_id` (`foreignUuid` → `competency_domains`) · `code` (string, VD `AIW-02`) ·
  `name` (string) · `definition` (text) · `scope_and_exclusion` (text, nullable) · `timestamps()`.

**`proficiency_levels`** (Thang M1–M5, gắn nhãn rõ ràng theo §1.4)
- `id` (uuid, PK) · `competency_id` (`foreignUuid` → `competencies`) · `level_value` (unsignedTinyInteger, 0–5
  — `0` = "Chưa đủ dữ liệu", xem §1.4) · `level_code` (string, VD `M3`) · `general_behavior` (text) ·
  `autonomy_responsibility` (text) · `timestamps()`.

**`criteria`** (gộp Tiêu chí + Chỉ báo theo §3.1)
- `id` (uuid, PK) · `proficiency_level_id` (`foreignUuid` → `proficiency_levels`) · `name` (string, nullable —
  điền khi criterion tổng quát, để trống khi chỉ là 1 indicator vi mô) · `description` (text) ·
  `is_critical` (boolean, default `false`) · `sort_order` (unsignedInteger, nullable) · `timestamps()`.

**`baseline_evidence_rules`** (Quy định minh chứng cơ sở — trỏ thẳng `criteria`)
- `id` (uuid, PK) · `criterion_id` (`foreignUuid` → `criteria`) · `evidence_type` (string: `product`/
  `certificate`/`log`/`360_review`) · `description` (string, nullable) · `timestamps()`.

### 3.3 Migration nối FK cho `role_profile_competencies.competency_id`

Sau khi 6 bảng trên tồn tại, thêm 1 migration nhỏ trong `database/migrations/extensions/` (đúng khuôn mẫu 3
migration đã làm cho `position_id` — `docs/phan-he-ho-so-vi-tri-v2.md` §3.3, §6.2):

```php
Schema::table('role_profile_competencies', function (Blueprint $table) {
    $table->uuid('competency_id')->nullable()->change();
    $table->foreign('competency_id')->references('id')->on('competencies')->nullOnDelete();
});
```

(Bảng đang 0 dòng — đổi kiểu cột an toàn tuyệt đối, không cần backfill, xem §2.) Đồng thời sửa
`Modules/RoleProfile/app/Data/StoreRoleProfileCompetencyData.php` để nhận `competency_id` (chọn từ dropdown
tra `competencies`) thay vì chỉ nhận `competency_label` tự do — quyết định giữ/bỏ `competency_label` ở §5.2.

### 3.4 Versioning: áp dụng đúng pattern `CreateConfigSnapshotAction`, không tạo bảng snapshot riêng

Vì `competency_frameworks` **tự thân đã là bảng version** (mỗi dòng = 1 `code` + `version`, giống hệt cách
`role_profiles` đã làm ở đợt trước — không cần bảng lịch sử riêng, xem `docs/phan-he-ho-so-vi-tri-v2.md` §3.4),
hành động "sửa 1 chỉ báo" sẽ là: tạo `competency_frameworks` mới (`version` tăng, `status = draft`), rồi clone
toàn bộ `competency_domains → competencies → proficiency_levels → criteria → baseline_evidence_rules` xuống
bản mới trong 1 DB transaction — đúng kỹ thuật `CreateConfigSnapshotAction::handle()` đã chứng minh chạy được
với cây 6 tầng tương tự bên Assessment. Đề xuất action mới `CreateNewFrameworkVersionAction`, cùng khuôn với
`CreateNewRoleProfileVersionAction` đã có.

### 3.5 Quyền: dùng thẳng `cfm.full`, không thêm permission mới

Đúng phân tích ở §2 — từ điển năng lực là dữ liệu toàn cục, chỉ `BusinessAdmin` (`cfm.full`) được tạo/sửa.
`OrgManager` (`role_profile.manage_own`) chỉ có quyền **đọc** (dùng để chọn `competency_id` khi gán vào
`role_profile_competencies` của tổ chức mình) — không có quyền sửa từ điển gốc. `CompetencyPolicy` mới chỉ
cần 1 nhánh rẽ theo `cfm.full`, không cần nhánh "manage_own" như `RoleProfilePolicy`.

## 4. Ngoài phạm vi đợt này

- Nguồn dữ liệu seed thật cho 6 bảng (TCF v1.0 thật hay tự soạn) — câu hỏi treo từ đợt trước, chưa có câu trả
  lời, nêu lại ở §5.3. Không thiết kế cụ thể cách seed ở tài liệu này vì phụ thuộc hoàn toàn vào việc có
  nguồn hay không.
- *Phân hệ Phiên bản & Quy tắc* (permission `rules.manage` đã có sẵn nhưng chưa gán role, chưa có bảng) —
  dùng `proficiency_levels.level_value` để tính điểm, nhưng là phân hệ riêng, chờ CFM xong trước.
- *Phân hệ Ánh xạ* (Module 3 EVM) — nơi thật sự nối `baseline_evidence_rules`/`criteria` với minh chứng
  người dùng tải lên (bảng `assessment_criterion_results` mvp.md dòng 910 đã nhắc `competency_id` — chính là
  bảng `competencies` của tài liệu này).
- UI cây 4 tầng cho `competency_domains → competencies → proficiency_levels → criteria` — tương tự vấn đề
  UI cây `job_categories` đã ghi nhận nhưng chưa làm ở `docs/phan-he-ho-so-vi-tri-v2.md` §4 (dùng datalist
  phẳng tạm thời); phân hệ này 4 tầng nên cần thiết kế UI riêng, không dùng lại datalist phẳng được.
- Cập nhật `CLAUDE.md` (mục *Module Mapping*, dòng nhắc `Assessment`) sau khi phân hệ này có hướng đi thật.

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **Hướng hoà giải 6 bảng (§3.1–3.2)** — xác nhận gộp `criteria`+`indicators` thành 1 bảng như đề xuất, hay
   giữ nguyên 7 bảng tách rời của mvp.md để bám sát tài liệu gốc tuyệt đối (đánh đổi: thêm 1 tầng FK, thêm 1
   bảng, nhưng khớp 100% mvp.md)?
2. **`competency_label` sau khi có FK thật (§3.3)** — bỏ hẳn cột này (chỉ dùng `competency_id` + join lấy tên
   từ `competencies.name`), hay giữ lại làm snapshot hiển thị tại thời điểm gán (chống vỡ UI nếu tên năng lực
   gốc bị đổi sau này, đánh đổi: 2 nguồn sự thật cho cùng 1 tên)?
3. **Nguồn dữ liệu seed (§2, §4)** — có bản "TCF v1.0" thật ở đâu khác để dùng làm dữ liệu mẫu 6 bảng không,
   hay xác nhận build khung rỗng trước, nạp dữ liệu sau (tự soạn nội bộ THUCHOCVN)? Đây là câu hỏi đã treo từ
   `docs/phan-he-ho-so-vi-tri-v2.md` §5.6, chưa có câu trả lời qua 2 đợt tài liệu.
4. **Vị trí module (theo tiền lệ "1 phân hệ ↔ 1 module")** — tạo `Modules/CompetencyFramework` mới (tách khỏi
   `Modules/RoleProfile`, vì đây là 2 phân hệ song song theo đúng cách `mvp.md` §96 liệt kê), hay gộp chung
   vào `Modules/RoleProfile` vì đã có sẵn model liên quan (`RoleProfileCompetency`) và route/sidebar group
   "Module 2: CFM"? Đề xuất module riêng để giữ đúng ranh giới trách nhiệm (từ điển gốc toàn cục vs. cấu hình
   theo doanh nghiệp), nhưng cần bạn xác nhận.

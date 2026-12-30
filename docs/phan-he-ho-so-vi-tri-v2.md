# Đặc tả Phân hệ Hồ sơ vị trí v2 (job_categories/job_positions/role_profiles)

> Đối chiếu phần "Phân hệ Hồ sơ vị trí (Role Profile)" trong `mvp.md` (dòng 95, và đặc tả CSDL chi tiết dòng
> 523–684) — cùng với tài liệu đính kèm `docs/attachfile001.doc` — với codebase hiện tại. Nối tiếp
> `docs/phan-he-tai-khoan-v2.md` (IAM: `persons`/`memberships`), `docs/phan-he-to-chuc-quan-he-v2.md`
> (`organizations`) và `docs/phan-he-chien-dich-pilot-v2.md` (`Modules/Campaign`) — đây là phân hệ đầu tiên
> của **Module 2 (CFM — Quản trị Khung năng lực)** theo danh mục ở `mvp.md` dòng 93–99. Tài liệu này chưa có
> mục "Log thực thi" — đây là bản đề xuất chờ chốt phương án trước khi code (§5).

## 0. Phạm vi

Đúng nghĩa mvp.md dòng 95: *"Phân hệ Hồ sơ vị trí (Role Profile): Tạo và quản lý danh mục nghề, vị trí việc
làm, nhiệm vụ và yêu cầu năng lực theo từng bối cảnh."* Phạm vi tài liệu này: danh mục nghề phân cấp
(`job_categories`), vị trí việc làm (`job_positions`), hồ sơ vị trí có phiên bản của từng doanh nghiệp
(`role_profiles`), nhiệm vụ (`role_profile_tasks`) và yêu cầu năng lực theo 5 cấp độ (`role_profile_competencies`).

**Không bao gồm** (xem lý do tách ở §3.6): quy định minh chứng bắt buộc theo từng năng lực (thuộc *Phân hệ
Thu thập/Ánh xạ minh chứng* — Module 3 EVM, chưa xây) và cấu hình phương pháp đánh giá/người chấm (thuộc
*Phân hệ Phiên bản & Quy tắc* — cũng Module 2 CFM nhưng là phân hệ khác, chưa xây). Cũng không bao gồm định
nghĩa bản thân các năng lực và 5 mức M1–M5 (`competencies`, tiêu chí/chỉ báo từng mức) — đó là *Phân hệ Cấu
trúc năng lực*, phân hệ song song còn lại của Module 2 CFM, cũng chưa xây — xem §1.4 về cách xử lý phụ thuộc
treo vào bảng này.

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng — không phải hiệu chỉnh, mà là xây mới

Giống tình huống Pilot Campaign (`docs/phan-he-chien-dich-pilot-v2.md` §1.1), phân hệ này **chưa có bất kỳ
bảng, model, route hay module nào** trong codebase hiện tại. Xác nhận cụ thể:

- `SHOW TABLES LIKE '%job_%'` / `'%role_profile%'` / `'%competenc%'` trên DB dev thật: **0 kết quả**.
- `modules_statuses.json` chỉ bật 5 module: `Auth`, `Organization`, `User`, `ActivityLog`, `Assessment` —
  không có `JobTitle`/`Campaign`/bất kỳ module CFM nào (`Campaign` đã build nhưng chưa thêm vào file này —
  xem ghi chú ở cuối §2).
- `Modules/JobTitle/` — thư mục module mà `CLAUDE.md` (mục *Module Mapping*) ghi là ánh xạ tới "Vị trí việc
  làm" (ch.8, Tầng 1) — **rỗng hoàn toàn**: chỉ có `tests/Feature/.gitkeep` và `tests/Unit/.gitkeep`, không
  có `module.json`, không có `app/`, không đăng ký ở `modules_statuses.json`. Ghi chú trong `CLAUDE.md`
  rằng "37 modules đã implement, không phải stub" **không đúng với module này** — cần cập nhật `CLAUDE.md`
  sau khi phân hệ này có hướng đi rõ ràng.
- Không có model `Competency`, `RoleProfile`, `JobPosition`, `JobCategory`/`JobFamily`, `WorkforceProfile`,
  hay `Passport` ở bất kỳ đâu trong `app/` hay `Modules/`. Ghi chú trong `CLAUDE.md` rằng `Assessment` map
  tới "Bản sao số năng lực... via `WorkforceProfile`/Passport models" **cũng không đúng** — `Modules/Assessment`
  thật (đã đọc toàn bộ `app/Models`, `app/Engine`) là một **engine khảo sát/chấm điểm doanh nghiệp** (5 trụ
  cột, TDWCF maturity, persona, roadmap) phục vụ *chẩn đoán tổ chức*, không phải chấm năng lực cá nhân theo
  M1–M5. Hai khái niệm liền kề tên gọi nhưng khác bản chất — giống hệt kiểu nhầm lẫn đã ghi nhận ở
  `docs/phan-he-chien-dich-pilot-v2.md` §1.3 giữa "Pilot Campaign" và bảng `assessments`.

### 1.2 `docs/attachfile001.doc` là gì — không phải "TCF v1.0" mà mvp.md trích dẫn

mvp.md dòng 523 trích nguồn thiết kế Role Profile từ *"Khung năng lực mẫu TCF v1.0 (Mục 8: Mẫu hồ sơ yêu
cầu theo vị trí việc làm)"*. Đã chuyển đổi và đọc toàn văn `docs/attachfile001.doc` (114.242 từ, dùng
`catdoc`) — tài liệu này **không phải TCF v1.0**, không có nội dung "hồ sơ yêu cầu theo vị trí việc làm",
không nhắc tới M1–M5. Nội dung thật: **"PHỤ LỤC I — DANH MỤC NGHỀ NGHIỆP VIỆT NAM"**, ban hành kèm Quyết
định số 34/2020/QĐ-TTg ngày 26/11/2020, tức là **bảng danh mục nghề nghiệp chuẩn quốc gia** — cấu trúc phân
cấp **5 cấp** (Cấp 1 → Cấp 5), mỗi cấp có mã số và tên gọi, ví dụ:

```
Cấp 1 = "2"  → Nhà chuyên môn trong lĩnh vực khoa học và kỹ thuật
Cấp 2 = "21" → (nhóm con)
Cấp 3 = "213"
Cấp 4 = "2133"
Cấp 5 = "21330" → tên nghề cụ thể, ví dụ "Nhà quản trị và thiết kế cơ sở dữ liệu"
```

10 nhóm nghề cấp 1 (mã 0–9, cấu trúc giống ISCO-08 quốc tế), hàng nghìn dòng ở cấp 5. Đây **không phải** tài
liệu mô tả khung năng lực hay mẫu hồ sơ vị trí — đây là **bộ danh mục nghề nghiệp chuẩn** để làm dữ liệu gốc
cho `job_categories`. Kết luận quan trọng: **mvp.md tự trích dẫn nhầm nguồn** ở dòng 523 (nhắc "TCF v1.0
Mục 8" nhưng người kèm theo lại đính kèm danh mục nghề quốc gia) — hai tài liệu phục vụ hai mục đích khác
nhau (TCF v1.0 mô tả *cấu trúc năng lực + hồ sơ vị trí mẫu*, còn Quyết định 34/2020 chỉ là *danh mục nghề
nghiệp phẳng theo tên gọi hành chính*, không có năng lực đi kèm). TCF v1.0 thật (nếu tồn tại) chưa có trong
repo — cần bạn xác nhận có tài liệu này ở đâu khác không, hay mvp.md tự suy diễn cấu trúc mà không có bản
gốc — xem câu hỏi ở §5.

### 1.3 Vấn đề cốt lõi: `job_families` phẳng (mvp.md) không khớp với danh mục nghề quốc gia thật (5 cấp)

Thiết kế `role_profiles`/Bảng 1 trong mvp.md (dòng 553–560) đặt `job_families` là bảng **phẳng 1 cấp** (chỉ
`code` + `name`, không tự tham chiếu). Nhưng nguồn dữ liệu thật mà chính mvp.md đính kèm (Quyết định
34/2020/QĐ-TTg, §1.2) lại là **5 cấp phân cấp thật sự**. Nếu giữ nguyên `job_families` phẳng, hệ thống không
thể biểu diễn đúng cấu trúc "Nhà chuyên môn khoa học kỹ thuật → Kỹ thuật viên → Kỹ thuật viên điện tử →
..." mà chỉ nhét được đúng 1 cấp — mất thông tin phân cấp mà chính tài liệu quốc gia cung cấp.

Ngược lại, một bản phác thảo khác (do bạn gửi kèm trong hội thoại) đề xuất `job_categories` **tự tham chiếu**
(`parent_id`, `level_depth`) — đúng hình dạng cần thiết để nạp trọn vẹn 5 cấp của Quyết định 34/2020, khớp
với dữ liệu thật hơn hẳn `job_families` phẳng của mvp.md. Đây là điểm hiệu chỉnh chính của tài liệu này —
xem quyết định đề xuất ở §3.2.

### 1.4 Phụ thuộc bị treo: `position_id` (đã treo ở 2 nơi) và `competency_id` (bảng chưa tồn tại)

- **`position_id`** đã bị bỏ trống chờ ở **3 nơi khác nhau**, xác nhận qua đọc trực tiếp migration:
  - `memberships.position_id` (`database/migrations/extensions/..._000087_...php`) —
    `unsignedBigInteger`, nullable, **không có FK constraint**.
  - `campaign_target_positions.position_id` (`Modules/Campaign/database/migrations/..._150001_...php`) —
    cùng kiểu, cùng không FK.
  - `campaign_participants.target_position_id` (`Modules/Campaign/database/migrations/..._150003_...php`) —
    cùng kiểu, cùng không FK.

  Cả 3 cột đều đã ghi rõ trong migration hoặc trong `docs/phan-he-chien-dich-pilot-v2.md` §3.3 rằng chúng
  chờ bảng `job_positions` (module CFM/JobTitle) ra đời để thêm FK constraint bằng migration nhỏ, **không
  đổi cấu trúc**. Vì đã có 3 nơi cùng chờ, phân hệ Role Profile lần này bắt buộc phải chốt đúng chuẩn khóa
  chính cho `job_positions` để 3 migration bổ sung FK sau này chạy được (xem §2, §3.3).

- **`competency_id`** — `role_profile_competencies.competency_id` (mvp.md dòng 628) trỏ tới bảng
  `competencies` **chưa tồn tại và không thuộc phạm vi phân hệ này** (thuộc *Phân hệ Cấu trúc năng lực* —
  phân hệ song song, chưa xây, xem §0). Đây là phụ thuộc treo mới, similar bản chất với `position_id`
  trước đó nhưng nằm *trong chính phạm vi thiết kế lần này* (không phải phụ thuộc từ module khác gọi vào,
  mà là chính phân hệ Role Profile tạo ra tham chiếu treo cho phân hệ CFM khác) — cần quyết định hướng xử lý
  ở §3.5.

### 1.5 Quyền `cfm.full` chỉ gán cho `BusinessAdmin` — mâu thuẫn với "cấu hình riêng từng doanh nghiệp"

mvp.md dòng 8 mô tả kiến trúc TCF 3 lớp: *"Lớp nền tảng... Lớp chuyên ngành... và **Lớp hồ sơ vị trí (cấu
hình riêng cho từng doanh nghiệp)**."* Nhưng permission `CFM_FULL` (`cfm.full`, nhãn "Quản trị Khung năng
lực (CFM)") hiện **chỉ gán cho `BusinessAdmin`** (`config/permissions.php` dòng 41–43) — vai trò "Quản trị
nghiệp vụ THUCHOCVN" (`app/Enums/RoleEnum.php`), không phải vai trò doanh nghiệp. `OrgManager` ("Quản lý
đơn vị/Doanh nghiệp") — vai trò lẽ ra cần tự cấu hình Hồ sơ vị trí cho tổ chức mình theo đúng mô tả "Lớp 3"
— **hiện không có bất kỳ permission CFM nào**. Đây là khoảng trống cần xử lý ở §3.7, cùng dạng vấn đề đã xử
lý cho `campaign.manage` vs `campaign.manage_own` ở phân hệ Pilot Campaign trước đó.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm mvp.md | Hạ tầng đã có để dùng lại | Ghi chú |
|---|---|---|
| `role_profiles.organization_id` | `App\Shared\Tenancy\Models\Organization` (bigint `id`) | Dùng thẳng — như `pilot_campaigns.organization_id`. |
| Khóa chính bảng cấu hình/danh mục (`job_categories`, `job_positions`, `role_profiles` và các bảng con) | Tiền lệ đã chốt 2 đợt trước (`docs/phan-he-tai-khoan-v2.md` §5.1, nhắc lại ở `docs/phan-he-chien-dich-pilot-v2.md` §3.2): **bigint cho bảng cấu hình/khai báo nội bộ**, ULID chỉ dành cho dữ liệu có tính phân tán cao (gắn `person_id`, minh chứng). | Không có bảng nào ở phân hệ này gắn trực tiếp với `person_id` → toàn bộ nên dùng bigint. |
| `job_positions.id` phải khớp kiểu dữ liệu với 3 cột đang chờ | `memberships.position_id`, `campaign_target_positions.position_id`, `campaign_participants.target_position_id` đều khai báo `unsignedBigInteger` | **Ràng buộc cứng**: `job_positions.id` bắt buộc `bigint` (`$table->id()`), không thể dùng ULID/UUID — nếu không 3 cột trên không thể gắn FK thật mà không phải đổi kiểu cột ngược (rủi ro cao hơn nhiều so với chỉ thêm 1 migration nhỏ). |
| Vai trò quản lý CFM | `RoleEnum::BusinessAdmin` có `cfm.full`; `RoleEnum::OrgManager` **chưa có** permission CFM nào (§1.5) | Cần permission mới/mở rộng — xem §3.7. |
| Mẫu tenancy cho model mới | `App\Models\Person`, `App\Models\Membership`, `Modules\Campaign\Models\*` — **đều KHÔNG** extend `App\Foundation\Models\TenantAwareModel` (global scope theo `TenantContext`); chúng dùng Eloquent thuần + cột `organization_id` khai báo tường minh trên từng bảng | Các bảng đợt IAM/Campaign đã thống nhất **không** dùng `TenantAwareModel` (vốn dành cho nhóm module cũ 37-module) — Role Profile nên theo đúng tiền lệ mới này để nhất quán, không trộn 2 kiểu tenancy trong cùng một luồng nghiệp vụ IAM→Campaign→CFM. |
| Danh mục nghề nguồn (`job_categories`) | `docs/attachfile001.doc` (Quyết định 34/2020/QĐ-TTg, đã đọc toàn văn — §1.2) | Dữ liệu seed thật, 5 cấp, ~10 nhóm cấp 1, hàng nghìn dòng cấp 5 — cần một bước trích xuất riêng (xem §3.2). |

Ghi chú: `Modules/Campaign` đã code xong (theo `docs/phan-he-chien-dich-pilot-v2.md` §6) nhưng **chưa thấy
trong `modules_statuses.json`** hiện tại (chỉ có 5 module cũ) — có thể file này đã lệch so với lần cập nhật
gần nhất, hoặc module chưa được bật thật. Nên xác nhận lại (không thuộc phạm vi tài liệu này, chỉ ghi nhận).

## 3. Thiết kế đề xuất

### 3.1 Vị trí trong codebase: module NWIDART mới, không hồi sinh `Modules/JobTitle`

Theo đúng tiền lệ "1 phân hệ ↔ 1 module" đã áp dụng nhất quán (`Modules/Campaign` cho Pilot Campaign) — đề
xuất tạo **`Modules/RoleProfile`** mới (`php artisan module:make RoleProfile`), không hồi sinh
`Modules/JobTitle` (thư mục rỗng, không có gì để kế thừa, và tên gọi "JobTitle" chỉ phủ đúng 1/5 bảng của
phân hệ — dễ gây hiểu lầm phạm vi như đã xảy ra với `open_assessment_campaigns` ở đợt trước). Đề xuất xoá
thư mục `Modules/JobTitle` rỗng trong cùng đợt này để dọn dẹp — cần bạn xác nhận (§5).

### 3.2 `job_categories` — thay `job_families` phẳng, tự tham chiếu 5 cấp, seed từ Quyết định 34/2020

Áp dụng cấu trúc self-referencing thay vì `job_families` phẳng của mvp.md (đúng vấn đề nêu ở §1.3):

**Bảng `job_categories`**
- `id` (bigint, PK)
- `parent_id` (bigint, nullable, FK → `job_categories.id`, `nullOnDelete`)
- `level_depth` (tinyint, 1–5): tương ứng đúng Cấp 1–5 của Quyết định 34/2020.
- `code` (string, unique): mã cấp theo văn bản gốc (VD `21`, `213`, `2133`, `21330`).
- `name` (string).
- `timestamps()` + `softDeletes()`.

Model:
```php
public function parent(): BelongsTo { return $this->belongsTo(JobCategory::class, 'parent_id'); }
public function children(): HasMany { return $this->hasMany(JobCategory::class, 'parent_id'); }
```

**Seed data**: `docs/attachfile001.doc` đã convert được bằng `catdoc -w` sang text thô (12.054 dòng), nhưng
cấu trúc bảng (tab-separated, 5 cột cấp + tên gọi, nhiều dòng đa cấp trong 1 ô) cần một bước trích xuất
riêng thành CSV/JSON có cấu trúc rồi mới viết seeder — không nên làm thủ công vì có hàng nghìn dòng cấp 5.
Đây là một hạng mục việc riêng, cần thời gian xử lý dữ liệu độc lập với việc dựng bảng — nêu ở §4.

### 3.3 `job_positions` — khóa chính bigint bắt buộc, khớp 3 cột `position_id` đang chờ

**Bảng `job_positions`**
- `id` (bigint, PK) — **bắt buộc bigint**, đúng ràng buộc đã nêu ở §2.
- `organization_id` (bigint, nullable, FK → `organizations.id`): null = vị trí dùng chung toàn hệ thống
  (do THUCHOCVN định nghĩa sẵn từ `job_categories`), có giá trị = vị trí đặc thù riêng của 1 doanh nghiệp.
- `job_category_id` (bigint, **nullable**, FK → `job_categories.id`): tham chiếu tới bất kỳ cấp nào (1–5)
  trong danh mục quốc gia. Để nullable — không ép buộc mọi vị trí doanh nghiệp tự đặt phải khớp đúng 1 trong
  hàng nghìn mã nghề chuẩn; nếu doanh nghiệp không tìm được mã phù hợp, vẫn tạo được `job_positions` với tên
  tự do. Cần bạn xác nhận mức độ bắt buộc này — xem §5.
- `code` (string, nullable): mã nội bộ doanh nghiệp tự đặt (khác mã `job_categories.code` chuẩn quốc gia).
- `name` (string).
- `status` (string: `active`/`inactive`).
- `timestamps()` + `softDeletes()`.

Sau khi bảng này tồn tại: thêm 3 migration nhỏ gắn FK thật cho `memberships.position_id`,
`campaign_target_positions.position_id`, `campaign_participants.target_position_id` — đúng như đã cam kết ở
`docs/phan-he-chien-dich-pilot-v2.md` §3.3 và `docs/phan-he-to-chuc-quan-he-v2.md` §4.2 (không đổi cấu
trúc cột, chỉ thêm constraint).

### 3.4 `role_profiles` + 2 bảng con — versioning, không JSON, bigint

Giữ đúng tinh thần thiết kế Bảng 3–5 của mvp.md (dòng 575–637), chỉ đổi khóa chính từ UUID sang bigint cho
nhất quán với §2:

**`role_profiles`**: `id` (bigint) · `organization_id` (bigint, FK) · `job_position_id` (bigint, FK) ·
`version` (string, VD `v1.0.0`) · `status` (`draft`/`active`/`retired`) · `effective_from` (datetime) ·
`effective_to` (datetime, nullable) · `target_output` (string, nullable) · `responsibility_scope` (text,
nullable) · `timestamps()` + `softDeletes()`.

**`role_profile_tasks`**: `id` (bigint) · `role_profile_id` (bigint, FK, cascade) · `name` (string) ·
`frequency` (string, nullable) · `description` (text, nullable) · `timestamps()`.

**`role_profile_competencies`**: `id` (bigint) · `role_profile_id` (bigint, FK, cascade) · `competency_id`
(bigint, **không FK constraint** — xem §3.5) · `min_level` (tinyint 1–5) · `target_level` (tinyint 1–5) ·
`is_mandatory` (boolean) · `timestamps()`.

Nguyên tắc bất biến phiên bản (mvp.md dòng 677, đã đối chiếu đúng với cách `assessments`/`pilot_campaigns`
xử lý cấu hình dạng "không sửa, chỉ tạo bản mới"): khi doanh nghiệp đổi yêu cầu, tạo `role_profiles` mới
với `version` tăng, copy `role_profile_tasks`/`role_profile_competencies` sang bản ghi mới — không sửa bản
ghi cũ. Không cần bảng lịch sử riêng vì bản thân `role_profiles` (nhiều dòng, mỗi dòng 1 version) đã đóng
vai trò đó.

### 3.5 `competency_id` treo — đề xuất: cột không FK ngay từ đầu, giống chính xác tiền lệ `position_id`

Áp dụng lại đúng khuôn mẫu đã dùng cho `position_id` (§1.4, §3.3): khai báo `role_profile_competencies.
competency_id` là `unsignedBigInteger`, **nullable, không FK constraint** — chờ *Phân hệ Cấu trúc năng lực*
dựng bảng `competencies` thật rồi thêm FK bằng 1 migration nhỏ, không đổi cấu trúc. Đây là lựa chọn nhất
quán với cách toàn bộ 3 tài liệu trước đã xử lý phụ thuộc treo — không cần phương án khác.

### 3.6 Loại `role_profile_evidences` và `role_profile_assessments` ra khỏi đợt này

mvp.md dòng 641–670 (Bảng 6–7) gộp thêm quy định minh chứng và cấu hình phương pháp đánh giá vào cùng phân
hệ Role Profile. Đề xuất **không làm ở đợt này**, vì:

- Mô tả phạm vi phân hệ ở mvp.md dòng 95 chỉ nói *"danh mục nghề, vị trí việc làm, nhiệm vụ và yêu cầu năng
  lực"* — không nhắc minh chứng hay phương pháp đánh giá.
- `role_profile_evidences` (Bảng 6) thuộc đúng trách nhiệm *Phân hệ Ánh xạ minh chứng* (Module 3 EVM, mvp.md
  dòng 107) — module này chưa xây, gộp vào đây sẽ lặp lại đúng kiểu lấn phạm vi.
- `role_profile_assessments` (Bảng 7, cấu hình `assessment_method`/người chấm) thuộc *Phân hệ Phiên bản &
  Quy tắc* (mvp.md dòng 99) — phân hệ song song còn lại của Module 2 CFM, cũng chưa xây, và có thể cần dùng
  chung hạ tầng với `Modules/Assessment` hiện có (rule engine, aggregation strategy đã có sẵn) — nên thiết
  kế riêng, không vội gộp vào Role Profile.

Cần bạn xác nhận loại 2 bảng này ra — xem §5.

### 3.7 Quyền quản lý — thêm permission CFM phạm vi doanh nghiệp cho `OrgManager`

Đúng vấn đề nêu ở §1.5, đề xuất theo mẫu đã dùng cho `campaign.manage`/`campaign.manage_own`: thêm
`ROLE_PROFILE_MANAGE_OWN = 'role_profile.manage_own'` (nhãn "Quản lý Hồ sơ vị trí nội bộ tổ chức"), gán cho
`RoleEnum::OrgManager`. Giữ nguyên `CFM_FULL` (`cfm.full`) cho `BusinessAdmin` — người quản trị 2 lớp nền
tảng còn lại (Lớp 1, Lớp 2) và có quyền nhìn/sửa Hồ sơ vị trí của mọi doanh nghiệp. `RoleProfilePolicy` phân
biệt như `CampaignPolicy` đã làm: `cfm.full` thấy/sửa mọi `role_profiles`; `role_profile.manage_own` chỉ
thấy/sửa `role_profiles` có `organization_id` trùng tổ chức của actor.

## 4. Ngoài phạm vi đợt này

- Trích xuất dữ liệu Quyết định 34/2020/QĐ-TTg từ `docs/attachfile001.doc` thành CSV/JSON có cấu trúc để
  viết seeder `job_categories` (§3.2) — hạng mục xử lý dữ liệu độc lập, không thiết kế cụ thể ở tài liệu
  này.
- `role_profile_evidences`, `role_profile_assessments` (§3.6) — chờ Module 3 EVM và phân hệ "Phiên bản &
  Quy tắc" của Module 2 CFM.
- Bảng `competencies` và định nghĩa 5 mức M1–M5 (tiêu chí, chỉ báo từng mức) — thuộc *Phân hệ Cấu trúc năng
  lực*, phân hệ song song, chưa xây (xem §3.5 về cách Role Profile tạm không phụ thuộc cứng vào nó).
  Xác nhận sự tồn tại thật của tài liệu "Khung năng lực mẫu TCF v1.0" mà mvp.md trích dẫn (§1.2) — nếu có
  bản gốc, nên đính kèm để phân hệ Cấu trúc năng lực dùng đúng nguồn khi tới lượt.
- UI/CRUD cho `job_categories` (cây 5 cấp, khối lượng lớn) — cần một pattern hiển thị cây riêng (không dùng
  Tabulator phẳng thông thường), thiết kế UI để bước implement sau.
- Cập nhật `CLAUDE.md` (mục *Module Mapping*, dòng ánh xạ `JobTitle`/`Assessment`) sau khi phân hệ này có
  hướng đi thật — hiện 2 dòng đó không khớp thực tế (§1.1).

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **Vị trí module (§3.1)** — xác nhận tạo `Modules/RoleProfile` mới và xoá `Modules/JobTitle` rỗng, thay
   vì hồi sinh/đổi tên `JobTitle`?
2. **`job_categories` tự tham chiếu 5 cấp (§3.2)** — xác nhận hướng hiệu chỉnh này thay cho `job_families`
   phẳng của mvp.md? Đây là thay đổi cốt lõi nhất so với bản gốc.
3. **`job_positions.job_category_id` nullable (§3.3)** — có bắt buộc doanh nghiệp phải chọn đúng 1 mã trong
   danh mục quốc gia không, hay cho phép vị trí tự đặt không khớp mã nào?
4. **Loại `role_profile_evidences`/`role_profile_assessments` ra khỏi đợt này (§3.6)** — xác nhận đúng
   phạm vi mvp.md dòng 95, hay bạn muốn gộp làm luôn cho trọn 7 bảng như bản thiết kế chi tiết mvp.md đã
   viết?
5. **Permission `role_profile.manage_own` cho `OrgManager` (§3.7)** — xác nhận thêm permission mới này,
   theo đúng mẫu `campaign.manage_own` đã dùng?
6. **Nguồn tài liệu "TCF v1.0 Mục 8" (§1.2)** — mvp.md trích dẫn nhưng file đính kèm thực chất là danh mục
   nghề quốc gia, không phải TCF. Bạn có bản TCF v1.0 thật ở đâu khác để đối chiếu thiết kế `role_profiles`
   sau này không, hay xác nhận thiết kế ở tài liệu này (dựa trên suy luận từ mvp.md + tiền lệ codebase) là
   đủ để tiến hành?

## 6. Log thực thi

Đã implement đầy đủ theo cả 6 quyết định ở §5, kiến trúc AVSA + CQRS-lite + Laravel Modules + Laravel Actions
đúng tiền lệ 2 phân hệ trước.

### 6.1 Trích xuất dữ liệu Quyết định 34/2020/QĐ-TTg từ `docs/attachfile001.doc`

`catdoc -w` mặc định lệch bảng mã (file thật là Windows-1258, catdoc dùng charset locale hệ thống) — sửa
bằng `catdoc -s CP1258 -d UTF-8`. Bảng đích thân là bảng Word thật (không phải text đóng gói dạng đoạn văn),
nên hướng đáng tin cậy hơn là convert sang HTML bằng `soffice --headless --convert-to html` rồi parse `<tr>/
<td>` — mỗi dòng có đúng 6 cột (Cấp 1–5 + Tên gọi), cột nào có giá trị quyết định `level_depth`/`code` của
dòng đó. Phát hiện quan trọng khi parse: nhiều dòng lá điền **đồng thời 2–3 cột** (VD dòng vừa có Cấp 4 vừa
có Cấp 5, hoặc Cấp 3+4+5) khi một danh mục cha chỉ có đúng 1 con — nếu chỉ nhận dòng có đúng 1 cột non-empty
(cách làm đầu tiên) sẽ mất 429/1083 dòng và để lại 26 mã orphan (cha không tồn tại). Xử lý đúng: với mỗi
dòng, ghi nhận **tất cả** cặp (level, code) có giá trị, gán cùng 1 tên cho mọi cấp xuất hiện trong dòng đó,
giữ theo nguyên tắc "mã đến trước giữ nguyên" khi trùng — cho ra đúng 1503 bản ghi, phủ đủ 5 cấp
(10/48/152/508/785), **0 orphan** khi build cây theo quy tắc `parent_code = substr(code, 0, -1)` (đúng vì mã
mỗi cấp = mã cha nối thêm đúng 1 chữ số). 1 dòng duy nhất bị bỏ do lỗi định dạng ở chính văn bản gốc (mã Cấp
5 "1330" trùng hệt Cấp 4, thiếu chữ số cuối) — chấp nhận bỏ, không suy đoán giá trị đúng thay Nhà nước.
16 dòng khác trong cùng bảng HTML là 2 bảng phụ lục không liên quan (thang điểm kỹ năng 10 nhóm cấp 1, bảng
phân loại quy mô doanh nghiệp) — loại đúng, không lẫn vào `job_categories`.

Kết quả: `Modules/RoleProfile/database/seeders/data/job_categories.json` (1503 dòng, ~150KB) +
`JobCategorySeeder` (bulk insert theo từng cấp, resolve `parent_id` qua `pluck('id','code')` sau mỗi cấp —
5 query thay vì 1500+ query đơn lẻ).

### 6.2 Module & migration

`Modules/RoleProfile` tạo bằng `php artisan module:make RoleProfile`; xóa `Modules/JobTitle` (đúng §5.1).
5 migration mới trong `Modules/RoleProfile/database/migrations/`: `job_categories` (tự tham chiếu
`parent_id`+`level_depth`), `job_positions` (bigint id, `job_category_id` nullable, unique
`[organization_id, code]`), `role_profiles` (unique `[job_position_id, version]`), `role_profile_tasks`,
`role_profile_competencies`. 3 migration hoàn tất FK treo trong `database/migrations/extensions/` (đúng
§3.3): `memberships.position_id`, `campaign_target_positions.position_id`,
`campaign_participants.target_position_id` — cả 3 chỉ thêm `foreign()`, không đổi cấu trúc cột, verify bằng
`Schema::hasColumn` qua tinker sau khi migrate.

**Lệch có ghi nhận so với §3**: `role_profile_competencies.competency_label` (string, not-null) được thêm
**cùng lúc** với `competency_id` treo (not chỉ để `competency_id` đứng một mình như §3.5 mô tả) — vì nếu
không có nhãn hiển thị, form nhập yêu cầu năng lực không dùng được (không có bảng `competencies` thật để
chọn). Đây là áp dụng đúng tinh thần Hướng 2 đã dùng cho `campaign_consent_records` treo
(`docs/phan-he-chien-dich-pilot-v2.md` §3.4) — tối giản ngay trên bảng, không bảng con riêng — chỉ khác chỗ
áp dụng (cột dữ liệu thay vì cột thời điểm). Khi module Cấu trúc năng lực ra đời: thêm FK cho `competency_id`,
di dời `competency_label` thành FK thật, có thể bỏ cột nhãn.

### 6.3 Quyền — `role_profile.manage_own`

Thêm case `ROLE_PROFILE_MANAGE_OWN` vào `PermissionEnum`, gán cho `RoleEnum::OrgManager` trong
`config/permissions.php` (đúng §3.7). Giữ nguyên `CFM_FULL` cho `BusinessAdmin`. `JobPositionPolicy` và
`RoleProfilePolicy` cùng logic: `cfm.full` thấy/sửa mọi bản ghi; `role_profile.manage_own` chỉ thấy/sửa bản
ghi có `organization_id` trùng tổ chức actor. Verify qua `php artisan permission:show`: đúng 1 role
(`org_manager`) gắn `role_profile.manage_own`.

### 6.4 Luồng nghiệp vụ chính (Actions)

- `StoreJobPositionAction`/`StoreRoleProfileAction` — nếu actor không có `cfm.full`, ép `organization_id` về
  tổ chức actor (chặn escalation, đúng khuôn `StoreCampaignAction`). `job_category_code` (text, từ
  `<input list>` datalist) được resolve sang `job_category_id` trong Action, không đẩy logic này lên
  Controller/View.
- `CreateNewRoleProfileVersionAction` — hiện thực đúng nguyên tắc bất biến phiên bản ở §3.4: tạo
  `role_profiles` mới `status=draft`, copy toàn bộ `tasks`/`competencies` sang bản mới trong 1 DB transaction,
  không sửa bản ghi cũ.
- `RoleProfileTaskController`/`RoleProfileCompetencyController` — sub-resource đơn giản (`store`/`destroy`),
  gate qua `authorize('update', $roleProfile)` vì quyền sửa nhiệm vụ/năng lực đi theo quyền sửa hồ sơ vị trí
  cha, không tách policy riêng cho 2 bảng con.

### 6.5 UI

Views server-render thuần, đúng quy mô Phase 0 (không Tabulator/Alpine phức tạp): `job-positions/{index,
create,edit}`, `role-profiles/{index,create,edit}` — trang `edit` của `role-profiles` gộp cả 2 bảng con
(nhiệm vụ, yêu cầu năng lực) dạng bảng + form thêm nhanh, và khối "Tạo phiên bản mới". Chọn nhóm nghề quốc
gia dùng `<input list>` + `<datalist>` HTML thuần (1503 option, không cần JS/AJAX riêng) — đánh đổi có chủ
đích cho Phase 0, đủ dùng nhưng chưa phải combobox tìm-kiếm-khi-gõ thật sự (theo dõi ở §4 nếu 1503 dòng gây
nặng trang). Sidebar thêm mục "Vị trí việc làm" + "Hồ sơ vị trí" trong nhóm mới "Module 2: CFM — Khung năng
lực", gate bằng `@can('viewAny', ...)`.

### 6.6 Verify

- `php artisan migrate` — 5 bảng mới + 3 FK hoàn tất chạy sạch trên DB dev thật.
- `php artisan db:seed --class=Modules\RoleProfile\Database\Seeders\RoleProfileDatabaseSeeder` — 1503
  `job_categories`, phân bố đúng 5 cấp (10/48/152/508/785), 0 orphan.
- `php artisan route:list --path=job-positions|role-profiles` — 17 route sạch, không route `show` thừa.
- `php artisan view:cache` — compile sạch toàn bộ view mới, kể cả sidebar.
- Test qua `tinker` bọc `DB::beginTransaction()`/`rollBack()`: tạo `JobPosition` (resolve đúng
  `job_category_id` từ mã `10110`) → tạo `RoleProfile` v1.0 → thêm 1 task + 1 competency → gọi
  `CreateNewRoleProfileVersionAction` tạo v2.0 → xác nhận v2.0 có đúng 1 task + 1 competency đã copy. FK
  `memberships.position_id` xác nhận tồn tại qua `Schema::hasColumn`.

### 6.7 Ngoài phạm vi đã build (đúng §4, chưa mở rộng thêm)

Chưa trích CSV/JSON riêng ngoài file seed data đã có sẵn trong module (không cần bước riêng — đã làm luôn ở
§6.1). Chưa có UI cây cho `job_categories` (chỉ dùng datalist phẳng). Chưa cập nhật `CLAUDE.md` toàn bộ
(chỉ sửa 2 dòng sai trực tiếp liên quan — `JobTitle`, `Assessment`/WorkforceProfile — còn lại giữ nguyên
theo đúng phạm vi tài liệu này). `competencies`, `role_profile_evidences`, `role_profile_assessments` vẫn
chưa xây, đúng §4.

## 7. Tinh gọn (30/12/2026)

- Trang vị trí việc làm (`job-positions/{id}/edit`) cho biết vị trí làm gì, cần năng lực nào (đọc từ hồ sơ đang hiệu lực, chưa có thì bản nháp), còn thiếu gì; form sửa chỉ mở khi cần.
  Vị trí đang có hồ sơ hoặc từng phân công nhân sự thì không xóa được, chỉ chuyển sang "Ngừng sử dụng" (không gán cho người mới, không tạo hồ sơ mới). Trùng mã trong tổ chức thì báo ở ô mã.
- Ô "Tên vị trí" ở trang thêm vị trí là cây danh mục nghề (`PositionCatalog`, `resources/js/shared/tree-select.js`): nhóm cấp 1–3 để mở, nghề cấp 4–5 chọn được; nghề cấp 5 trùng tên nghề cấp 4 chứa nó thì ẩn.
  Vị trí dùng chung có tên riêng nằm trong nhóm nghề của nó. Ô "Vị trí việc làm" ở trang tạo hồ sơ dùng cùng cây, chọn tổ chức xong chỉ còn vị trí riêng của tổ chức đó và vị trí dùng chung: vị trí riêng xếp theo tổ chức, vị trí dùng chung xếp theo nhóm nghề.
  Vị trí riêng của tổ chức nào thì chỉ tạo hồ sơ cho tổ chức đó; đã có hồ sơ thì trang báo và dẫn tới hồ sơ đó, không tạo hồ sơ thứ hai.
- Trang hồ sơ chia tab theo thứ tự làm việc: Rà soát, Mô tả công việc, Nhiệm vụ, Năng lực, Điều kiện đầu vào, Ban hành. Mỗi tab lưu riêng phần của mình.
- Đã bỏ sáu cột chưa từng có dữ liệu và không nơi nào đọc: `role_profiles.target_output`, `review_cycle_months`, `approver_id`; `role_profile_tasks.frequency`,
  `complexity_level`, `risk_level`. Migration dừng lại nếu máy nào đang có dữ liệu ở các cột này.
- Yêu cầu năng lực chỉ chọn từ khung, không nhập tên tự do nữa. `competency_label` là bản chép tên lúc chọn.
- Hồ sơ mới luôn là bản nháp; chỉ cho hiệu lực ở tab Ban hành, nơi kiểm tra điểm rà soát.
- Hồ sơ ghi rõ khung đang theo ở `role_profiles.framework_code` (mã khung, không ghi phiên bản), bắt buộc chọn khi tạo, chỉ gồm khung của tổ chức và khung dùng chung, điền sẵn khung của tổ chức. Bộ chuẩn chỉ
  chọn trong khung đó (`SelectableCompetencies`), lấy bản đang hiệu lực, chưa có thì bản đang soạn. Đổi khung ở tab Năng lực khi còn nháp; năng lực không thuộc khung mới được liệt kê và chỉ gỡ khi người dùng xác nhận, nhật ký ghi lại từng năng lực và mức đã gỡ.
  Hồ sơ cũ được điền khung từ năng lực đã có; hồ sơ cũ chưa có năng lực thì để trống, phiên bản mới của nó phải chọn khung trước khi thêm năng lực.
- Trang tạo hồ sơ cho chép năng lực, mức từ một hồ sơ cùng tổ chức (`copy_from`, `StoreRoleProfileAction`). Không tự gắn cả khung.
  Mức còn chờ rà soát ở hồ sơ nguồn thì điểm rà soát đi theo hồ sơ mới.
- Vòng đời: bản nháp → đang hiệu lực → đã thu hồi, không quay lại. Cho hiệu lực là thu hồi luôn phiên bản đang hiệu lực của cùng (vị trí, tổ chức), trong một giao dịch
  (`UpdateRoleProfileAction`); bản cũ hết hiệu lực từ hôm trước ngày hiệu lực mới. Tổ chức khác dùng chung vị trí không bị ảnh hưởng.
- Chưa có kích hoạt theo lịch, nên ngày hiệu lực khi ban hành không được sau hôm nay và phải sau ngày hiệu lực của bản cũ.
- Phiếu đánh giá, phân tích, ứng viên cũ vẫn trỏ về bản đã thu hồi. Nghiệp vụ mới không chọn được bản đó (`RoleProfile::notRetired`).
- Mức năng lực hiển thị bằng tên và mô tả (`ProficiencyScale`), kèm mô tả riêng của Bộ chuẩn nếu có. Đổi mức ngay trên dòng năng lực, có ghi nhật ký.
- Phiên bản đánh số nguyên `version_no`, tăng riêng theo (vị trí, tổ chức), số của bản đã xóa không dùng lại; "v1", "v2" chỉ để hiển thị (`RoleProfile::version`).
  Mỗi (vị trí, tổ chức) tối đa một bản nháp và một bản hiệu lực: `RoleProfile::withVersions` khóa trong giao dịch, CSDL chặn bằng chỉ mục duy nhất trên cột tính toán lưu sẵn `live_status` (MariaDB không có partial unique index).
- Phiên bản mới luôn chép từ bản đang hiệu lực, không còn thì từ bản thu hồi gần nhất (`RoleProfile::issued`); ghi `source_profile_id`, `created_by`, `change_reason` (bắt buộc nhập). Không chép xác nhận của điều kiện đầu vào.
  Khi ban hành, bản nguồn phải đúng là bản ban hành mới nhất, nếu không thì từ chối.
- Thay đổi hồ sơ ghi nhật ký bằng `ActivityLogger::record` trong cùng giao dịch: không ghi được nhật ký thì hoàn tác thay đổi. `ActivityLogger::log` nuốt lỗi, chỉ dùng cho việc không đổi dữ liệu (đăng nhập, bị từ chối quyền, xem trước file). Quy tắc này áp dụng cho mọi phân hệ.
- Chỉ xóa được bản nháp (`RoleProfilePolicy::delete`, và `DestroyRoleProfileAction` vì quản trị cao nhất đi qua mọi policy). Bản đã ban hành chỉ thu hồi.
- Khi ban hành, `RoleProfile::takeSnapshot` lưu toàn bộ nội dung vào `published_snapshot` (cấu trúc ở `ProfileContent`), kèm `position_code_snapshot`, `position_name_snapshot`. Trigger `role_profiles_snapshot_update` không cho sửa.
  Trang của bản đã ban hành lấy tên vị trí, tổ chức, khung, năng lực, điều kiện từ bản chụp. Bản ban hành trước khi có cột này để trống và hiển thị theo danh mục hiện tại; chưa điền bù.
- Tab Ban hành so với bản nguồn `source_profile_id` (`ProfileChanges`): đọc bản chụp của bản nguồn, không có thì đọc dữ liệu hiện tại. Nhiệm vụ ghép theo số thứ tự, tên, rồi nội dung; năng lực ghép theo mã; bỏ qua id, thời điểm, người xác nhận và khoảng trắng.
- Chỉ bản nháp sửa được: mô tả, ngày hiệu lực, nhiệm vụ, năng lực, điều kiện đầu vào đều qua `RoleProfile::whileDraft` hoặc `UpdateRoleProfileAction`. Bản đã ban hành muốn đổi thì tạo phiên bản mới.
- Còn điều kiện đầu vào chưa xác nhận thì chưa cho hiệu lực được, vì ban hành rồi không xác nhận hay xóa được nữa.

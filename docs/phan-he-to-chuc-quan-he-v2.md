# Đặc tả Phân hệ Tổ chức & Quan hệ v2 (organizations/memberships)

> **Trạng thái: đã implement (§4 đã chốt đủ 4 câu hỏi, migration + code đã áp dụng lên DB dev thật, verify
> qua tinker với transaction rollback).** Xem §4 cho quyết định cuối cùng của từng câu hỏi và §6 cho log
> thực thi.

> Tài liệu này đối chiếu phần "Phân hệ Tổ chức & Quan hệ" trong `mvp.md` (dòng 251–419: Nhóm 2.1
> `organizations`, Nhóm 2.2 `memberships`, cộng phần mở đầu Nhóm 2.3/2.4 về Campaigns/Consent) với
> codebase hiện tại, để thống nhất phương án hiệu chỉnh trước khi code. Đây là tài liệu bản lề nối tiếp
> `docs/phan-he-tai-khoan-v2.md` — bảng `memberships`/`persons` đã được tạo ở đợt IAM, tài liệu này chỉ xử
> lý phần còn lại: `organizations` và các khoảng trống của `memberships` liên quan tới tổ chức.

## 0. Phạm vi

Theo danh mục module chính thức của `mvp.md` (dòng 87–91), **"Phân hệ Tổ chức & Quan hệ" chỉ gồm 2 bảng**:
`organizations` và `memberships` — đúng nghĩa "Quản lý doanh nghiệp, cơ sở đào tạo, quan hệ lao động (ngày
bắt đầu/kết thúc), tự động thu hồi quyền khi kết thúc quan hệ". Phần viết ở Nhóm 2.3 (`pilot_campaigns`,
`campaign_participants`) và Nhóm 2.4 (`consents`, `consent_scopes`, `share_grants`, `share_grant_items`)
trong cùng đoạn văn bản của `mvp.md` thực chất thuộc **2 phân hệ khác** theo đúng danh mục module (dòng 91:
*Phân hệ Chiến dịch Pilot*; dòng 132: *Phân hệ Quyền riêng tư* trong Module 7 PRV) — `mvp.md` gộp chung vào
một lượt trả lời vì đó là cách tài liệu gốc được sinh ra (hội thoại tư vấn tuần tự), không phải ranh giới
module thật. Tài liệu này **không thiết kế Campaigns/Consent/Share-grants** — xác nhận lại ở §5.

## 1. Vấn đề cần giải quyết

### 1.1 `organizations` — đã đi xa hơn mvp.md ở nhiều hướng, nhưng thiếu đúng những gì mvp.md cần

Bảng `organizations` thật (29 cột, xem `information_schema`) đã vượt xa phiên bản tối giản mà `mvp.md` mô
tả (`id/name/org_type/status/parent_id`) — có sẵn `tax_code`, `phone`, `industry`, địa chỉ/geo
(`province_code`/`ward_code`/`full_address`), marketplace fields (`source`/`approved_by`/`approved_at`/
`email_domain`), `is_system`, `owner_id`, `settings` (JSON). Đây là kết quả của luồng "đăng ký nhà tuyển
dụng marketplace" — một use case mvp.md không có. Tuy nhiên bảng lại **thiếu đúng 2 thứ mvp.md cần**:
`org_type` (phân biệt doanh nghiệp/cơ sở đào tạo/cơ quan quản lý) và `parent_id` (cây tổ chức).

### 1.2 Hai class `Organization` song song, và một bug chặn hẳn tính năng "Thêm tổ chức"

Codebase có **2 model Organization**:
- `App\Shared\Tenancy\Models\Organization` — model gốc, tenant root, `$fillable` chỉ gồm 12 trường.
- `Modules\Organization\Models\Organization extends App\Shared\Tenancy\Models\Organization` — model mở
  rộng dùng cho toàn bộ CRUD backend (`OrganizationController`), `$fillable` thêm `code`, `locale`,
  `timezone`, `purpose`, `retention_policy_id`, `activated_at`.

**Xác nhận qua `information_schema.columns`: 6 cột này (`code`, `locale`, `timezone`, `purpose`,
`retention_policy_id`, `activated_at`) không tồn tại trong bảng `organizations` thật** — không migration
nào tạo ra chúng. Hệ quả cụ thể, đã verify từng bước:

- `StoreOrganizationData` (`Modules/Organization/app/Data/Requests/StoreOrganizationData.php:27`) validate
  `code` bằng `Unique('organizations', 'code')` — rule này tự query `SELECT ... WHERE code = ?` vào một cột
  không tồn tại → **lỗi SQL ngay ở bước validate**, trước khi chạm tới Action.
- `StoreOrganizationAction::handle()` (dòng 16-39) và `UpdateOrganizationAction::handle()` (dòng 16-38) đều
  ghi `code/locale/timezone/purpose/retention_policy_id` vào `Organization::create()`/`update()`.

**Kết luận: route `backend.organizations.create` (nút "Thêm tổ chức" ở sidebar) và `edit` đang hỏng hoàn
toàn** — mọi lần submit sẽ 500. Đây là bug tồn tại từ trước, không liên quan gì tới đợt IAM, nhưng nằm
đúng trong phạm vi phân hệ đang xét nên cần xử lý cùng đợt.

### 1.3 Hard-delete vi phạm nguyên tắc IAM-02 của mvp.md

`DestroyOrganizationAction::handle()` gọi thẳng `$organization->delete()`. `Organization` (cả 2 class)
**không** dùng trait `SoftDeletes`, bảng không có cột `deleted_at`. `mvp.md` §1 (dòng 257) yêu cầu rõ:
*"không được xóa cứng (hard-delete) dữ liệu đã phát sinh"* cho IAM-02. Đây là vi phạm trực tiếp — xóa một
tổ chức đã có `memberships`/`organization_members`/`organization_versions` liên kết sẽ mất dữ liệu vĩnh
viễn (hoặc lỗi FK constraint nếu có khóa ngoại chặn, tùy schema).

### 1.4 `memberships` (bảng IAM) đã khớp gần như hoàn toàn với mvp.md — chỉ thiếu `position_id`

Bảng `memberships` (tạo ở `database/migrations/extensions/..._000079_create_memberships_table.php`, xem
`docs/phan-he-tai-khoan-v2.md` §2.4) đã có `person_id`, `organization_id`, `role_id`, `effective_from`,
`effective_to`, `status` — đúng khớp cấu trúc mvp.md đề xuất ở Nhóm 2.2 (dòng 298-313), chỉ khác tên
`role_id` thay vì `org_role_id` (không phải vấn đề, cùng ý nghĩa). Thứ duy nhất mvp.md có mà bảng hiện tại
chưa có là **`position_id`** (dòng 303: *"Trỏ đến mã Vị trí việc làm (sẽ định nghĩa ở module Khung năng
lực)"*) — cột này phụ thuộc module `JobTitle`, hiện **disable hoàn toàn** (`modules_statuses.json` không
liệt kê `JobTitle`; `Modules/JobTitle/` chỉ có 2 file `.gitkeep` trong `tests/`, không có code thật).

### 1.5 Không có khái niệm cây tổ chức (`parent_id`) ở bất kỳ đâu

`grep` xác nhận không có `parent_id`/`parent_organization`/`child_organizations` trong toàn bộ
`app/Shared/Tenancy` và `Modules/Organization`. Các module có thể từng phục vụ ý tưởng "chi nhánh/phòng
ban" (`Modules/Branch`, `Modules/Department`, `Modules/OrgChart`) đều **rỗng hoàn toàn** (0 file thật,
disable trong `modules_statuses.json`) — đã bị gỡ cùng đợt "cleanup/remove-non-competency-modules".

## 2. Đối chiếu chi tiết & quyết định

### 2.1 `organizations`

| Trường mvp.md | Hiện trạng codebase | Quyết định |
|---|---|---|
| `id` (UUID) | `id` bigint auto-increment | **Giữ nguyên bigint** — cùng lý do với `users.id` ở IAM doc §5.1: đây không phải bảng nhân danh phân tán/ẩn danh hóa, đổi PK ảnh hưởng toàn bộ FK hiện có (`organization_members`, `memberships`, `organization_settings`, `organization_versions`, ...) — chi phí lớn, lợi ích không tương xứng. |
| `name` | có | Giữ nguyên. |
| `org_type` (enum: `enterprise`/`training_center`/`authority`/`system_admin`) | **Không tồn tại** | **Thêm cột mới** `org_type` — xem §3.1. |
| `status` | `OrganizationStatus` 6 giá trị (Draft/PendingApproval/Active/Suspended/Archived/Inactive) — **giàu hơn** 2-3 giá trị mvp.md đề xuất (`active`/`locked`/`inactive`) | **Giữ nguyên enum 6 giá trị** — đúng tinh thần "giữ superset" đã áp dụng ở IAM (`AccountLifecycleStatus`). Không thu hẹp. |
| `parent_id` (cây tổ chức) | **Không tồn tại** | **Thêm cột mới**, nullable self-referencing FK — xem §3.2. |
| `tax_code` | có sẵn (`varchar(20)`) | Giữ nguyên, khớp mvp.md. |
| — (marketplace fields: `email`, `website`, `source`, `approved_by`, `approved_at`, `email_domain`, `phone`, `industry`, địa chỉ/geo) | có sẵn, không có trong mvp.md | **Giữ nguyên** — thuộc luồng marketplace, ngoài phạm vi mvp.md nhưng đang phục vụ chức năng thật, không phải rác. |
| `settings` (JSON) | có sẵn, **song song** với bảng `organization_settings` (key-value, đã chuẩn hóa) | **Xóa cột `settings` JSON** — đúng nguyên tắc "tuyệt đối không dùng JSON" mà mvp.md nêu (dòng 253), và bảng `organization_settings` đã là bản thay thế chuẩn hóa sẵn có. Xem §3.3. |
| `code`, `locale`, `timezone`, `purpose`, `retention_policy_id`, `activated_at` (đang ở `$fillable`/`Data` nhưng không có cột DB) | **Bug — cột không tồn tại** | **Bắt buộc xử lý** trước khi module hoạt động được — xem §3.4, cần bạn chọn 1 trong 2 hướng. |
| `deleted_at` (soft delete) | **Không có**, `delete()` là hard-delete | **Thêm `softDeletes()`** — xem §3.5. |

### 2.2 `memberships`

| Trường mvp.md | Hiện trạng | Quyết định |
|---|---|---|
| `person_id`, `organization_id`, `effective_from`, `effective_to`, `status` | Có đủ, đúng khớp (đợt IAM) | Giữ nguyên. |
| `org_role_id` | Có, tên là `role_id` (trỏ vào Spatie `roles`, vocabulary owner/admin/manager/member — xem IAM doc §3.3) | Giữ nguyên tên `role_id` — đổi tên không mang lại giá trị, chỉ gây diff không cần thiết. |
| `position_id` | **Không có** | **Không thêm ngay** — chưa có bảng đích để trỏ tới (`JobTitle` module rỗng). Thêm cột nullable ngay bây giờ (không ràng buộc FK) để tránh một đợt ALTER TABLE nữa sau này, hay hoãn hẳn tới khi CFM/JobTitle được dựng? Cần bạn quyết định — xem §6. |
| `deleted_at` (soft delete) | **Không có** | **Thêm `softDeletes()`** — nhất quán với `organizations`, đúng nguyên tắc "không hard-delete" áp dụng cho toàn bộ nhóm bảng theo mvp.md dòng 274. |

### 2.3 `organization_members` (bảng vận hành/HR — đã có từ trước IAM)

Không thuộc phạm vi thiết kế của mvp.md (bảng này là quyết định kiến trúc riêng của codebase, đã phân
tích kỹ ở `docs/phan-he-tai-khoan-v2.md` §2.4 — dual-write với `memberships` qua `MembershipSyncService`).
Không có thay đổi nào cần thiết ở đợt này ngoài việc đã có `softDeletes` hay chưa — **xác nhận: bảng này
cũng KHÔNG có `deleted_at`**, nhưng đã có sẵn `status` (`active/inactive/paused/suspended`) đóng vai trò
tương đương "xóa mềm nghiệp vụ" (không cần thêm `deleted_at` — record vẫn giữ, không hard-delete qua
service này).

## 3. Thiết kế đề xuất chi tiết

### 3.1 `org_type` — enum mới

```php
enum OrganizationType: string
{
    case Enterprise     = 'enterprise';
    case TrainingCenter = 'training_center';
    case Authority      = 'authority';
    case SystemAdmin    = 'system_admin';
}
```

Migration `add_org_type_to_organizations_table`: cột `org_type` string(30) nullable (không ép NOT NULL vì
dữ liệu hiện có — org marketplace/demo — chưa từng phân loại; backfill mặc định `enterprise` cho tất cả
record hiện có, vì toàn bộ dữ liệu marketplace/demo hiện tại đều là doanh nghiệp).

Quan hệ với `is_system` (đã có): `is_system = true` tương ứng `org_type = system_admin` — migration backfill
sẽ set `org_type = 'system_admin'` cho org có `is_system = true`, còn lại `= 'enterprise'`.

### 3.2 `parent_id` — cây tổ chức

Migration `add_parent_id_to_organizations_table`: `foreignId('parent_id')->nullable()->constrained('organizations')->nullOnDelete()`.
Thêm scope `Organization::scopeRoots()` (parent_id null) và relation `parent()`/`children()`. **Không xây
UI quản lý cây tổ chức ở đợt này** — chỉ chuẩn bị cột + relation, đúng tinh thần "chuẩn bị hạ tầng trước,
UI sau" đã dùng ở IAM.

### 3.3 Xóa `settings` JSON, hợp nhất về `organization_settings`

- `getSetting()`/`setSetting()` ở `App\Shared\Tenancy\Models\Organization` hiện đọc/ghi JSON column
  `settings`. `Modules\Organization\Models\Organization` đã **override 2 method này** để đọc/ghi bảng
  `organization_settings` trước, fallback về JSON `settings` nếu record chưa có (dòng 93-108) — nghĩa là
  bảng con ĐÃ ưu tiên dùng table thật, JSON chỉ còn là legacy fallback.
- **Quyết định**: migrate toàn bộ dữ liệu còn sót trong `settings` JSON (nếu có) sang
  `organization_settings`, sau đó xóa cột `settings` và method fallback JSON ở model gốc. Cần rà lại toàn
  bộ call site còn gọi `$org->settings` trực tiếp (không qua `getSetting()`) trước khi xóa cột — sẽ liệt kê
  cụ thể khi bắt tay implement.

### 3.4 Bug `code`/`locale`/`timezone`/`purpose`/`retention_policy_id`/`activated_at` — đã chốt: Hướng 2

**Quyết định (chốt ở §4.1): Hướng 2 — cắt bỏ khỏi `$fillable`/DTO/Action, không tạo cột.** Lý do: MVP chỉ
cần các trường cốt lõi phục vụ "Bản sao số" (`name`/`org_type`/`status`/`parent_id`/`tax_code`); 4/6 trường
(`locale`/`timezone`/`purpose`/`retention_policy_id`) thuộc quản trị vòng đời (Lifecycle/I18N/PRV) — chưa
cần thiết ở Phase 0. Cắt bỏ giúp gỡ block ngay (fix 500) mà không tạo cột chưa có logic xử lý phía sau.

**Phát hiện thêm khi implement** (không có trong bản audit ban đầu): `PublishOrganizationConfigAction`
(`Modules/Organization/app/Actions/PublishOrganizationConfigAction.php`) — luồng "Publish version" ở trang
`organizations/{id}/versions` — **cũng đọc cả 6 trường phantom này** (dòng 57, 70-76 bản gốc) để build
`config_json` snapshot, cộng thêm ghi `activated_at` khi chuyển trạng thái Draft→Active. Đây là lỗi thứ 2,
cùng gốc, độc lập với Store/Update — đã sửa cùng đợt: `buildConfigSnapshot()` giờ chỉ lấy
`name`/`slug`/`org_type`/`settings` (đọc từ `organization_settings` qua `orgSettings()->pluck()`), bỏ dòng
ghi `activated_at`.

### 3.5 `softDeletes()` cho `organizations` và `memberships`

Migration thêm `deleted_at` (nullable timestamp) cho cả 2 bảng; model thêm trait `SoftDeletes`.
`DestroyOrganizationAction::handle()` đổi từ `$organization->delete()` (hard) — với `SoftDeletes` trait,
lời gọi `delete()` KHÔNG cần đổi (Eloquent tự chuyển sang xóa mềm khi có trait), nhưng cần audit lại các
query hiện có (`Organization::withoutTenant()`, `scopeActive()`, ...) để đảm bảo không vô tình bao gồm
record đã xóa mềm ở những chỗ không nên (Eloquent tự động loại trừ `deleted_at IS NOT NULL` mặc định — chỉ
cần rà các raw query dùng `DB::table('organizations')` bỏ qua global scope, nếu có).

## 4. Quyết định đã chốt (PO)

1. **Bug §3.4 — Hướng 2**: cắt bỏ 6 trường phantom khỏi `$fillable`/DTO/Action, không tạo cột. Đã implement
   (xem §6).
2. **`position_id` trên `memberships` — thêm ngay, không FK.** Lý do: đằng nào cũng cần migration ALTER cho
   `deleted_at`, thêm `position_id` cùng lượt tránh phải viết thêm 1 migration lẻ khi CFM/JobTitle ra đời.
   Đã thêm cột `position_id` (bigint unsigned, nullable, không ràng buộc FK).
3. **`org_type` mặc định — backfill tự động `enterprise`** cho toàn bộ record hiện có trừ `is_system=true`
   (→ `system_admin`). Lý do: dữ liệu hiện tại chủ yếu demo/marketplace, phân loại chính xác
   `training_center`/`authority` chưa mang giá trị thực tế ở giai đoạn này; Admin sửa tay sau khi có đối
   tác thật. Đã backfill — xem §6 kết quả thực tế trên DB dev.
4. **`settings` JSON → `organization_settings` — đã audit, đã refactor, đã drop cột.** Audit tìm thấy đúng
   3 call site thật (không chỉ 0 như suy đoán ban đầu — xem §6 để biết vì sao khác với dự kiến ở bản nháp
   trước): `RegisterOrganizationAction` (ghi lúc tạo org), `PublishOrganizationConfigAction` (đọc để build
   snapshot), và `getSetting()`/`setSetting()` fallback trong `App\Shared\Tenancy\Models\Organization`. Cả
   3 đã refactor trước khi drop cột — chi tiết ở §6.

## 5. Ngoài phạm vi đợt này (xác nhận lại §0)

- **`pilot_campaigns`/`campaign_participants`** (Nhóm 2.3 trong `mvp.md`) — thuộc *Phân hệ Chiến dịch
  Pilot* (mvp.md dòng 91, và có bản thiết kế chi tiết hơn riêng ở dòng 421-513 với 5 bảng: `pilot_campaigns`,
  `campaign_target_positions`, `campaign_eligibility_rules`, `campaign_participants`,
  `campaign_consent_records`). Không có bảng nào trong nhóm này tồn tại trong codebase hiện tại — xác nhận
  qua `SHOW TABLES LIKE '%campaign%'`/`%pilot%'` (0 kết quả). Đây là module riêng, xử lý ở đợt sau.
- **`consents`/`consent_scopes`/`share_grants`/`share_grant_items`** (Nhóm 2.4) — thuộc *Phân hệ Quyền
  riêng tư* (Module 7 PRV, mvp.md dòng 132). Cũng 0 bảng nào tồn tại — xác nhận qua
  `SHOW TABLES LIKE '%consent%'`/`%share_grant%'`. Xử lý ở đợt PRV.
- **`Modules/Branch`, `Modules/Department`, `Modules/OrgChart`** — vẫn giữ nguyên trạng thái disable, không
  kích hoạt lại trong đợt này. `parent_id` ở §3.2 là cây giữa các `organizations` (tổ chức mẹ-con, vd.
  tổng công ty – chi nhánh dưới dạng từng org riêng), không phải cây phòng ban nội bộ trong một org (đó là
  phạm vi của `Department`/`OrgChart` nếu sau này được kích hoạt lại).

## 6. Log thực thi

### 6.1 Migration (đã áp dụng lên DB dev thật, verify trước trên bản sao dữ liệu)

4 migration mới trong `database/migrations/extensions/`:

- `..._000084_add_org_type_and_parent_id_to_organizations_table.php` — thêm `org_type` (string, nullable,
  index), `parent_id` (nullable, self-FK `nullOnDelete`); backfill `org_type` ngay trong migration
  (`system_admin` cho `is_system=true`, `enterprise` cho phần còn lại).
- `..._000085_migrate_organizations_settings_json_to_table.php` — đọc từng row `settings` JSON còn dữ liệu,
  ghi từng key/value sang `organization_settings` (giữ đúng `type`: string/boolean/json theo kiểu dữ liệu
  gốc), rồi mới `dropColumn('settings')`. Không mất dữ liệu — 2 record demo có `locale`/`timezone` đã được
  chuyển đúng, verify bằng `SELECT` trước/sau.
- `..._000086_add_soft_deletes_to_organizations_table.php` — `softDeletes()`.
- `..._000087_add_position_id_and_soft_deletes_to_memberships_table.php` — `position_id` (bigint unsigned,
  nullable, **không FK** — đúng quyết định §4.2), `softDeletes()`.

Kết quả trên DB dev thật (`organizations`):

```
id  name                                      is_system  org_type       deleted_at
1   #Doanh nghiệp chưa xác định / xác thực#    1          system_admin   NULL
2   Demo Organization                          0          enterprise     NULL
```

`organization_settings` sau backfill: 4 dòng (`locale`/`timezone` × 2 org) — đúng dữ liệu gốc trong JSON cũ.

### 6.2 Audit `settings` JSON (câu hỏi §4.4) — kết quả khác dự kiến ban đầu

Bản nháp trước dự đoán "có thể 0 call site". `grep` thực tế tìm thấy **3 call site thật**, đã refactor cả 3
trước khi drop cột:

1. `Modules/Auth/app/Actions/RegisterOrganizationAction.php` — ghi `'settings' => ['timezone' => ...,
   'locale' => ...]` lúc tạo org qua luồng đăng ký self-service. Đã xóa — không có nơi nào đọc lại giá trị
   này (xem điểm 3), giữ lại chỉ tốn field vô nghĩa. Thay bằng `'org_type' => 'enterprise'` (org tự đăng ký
   luôn là doanh nghiệp).
2. `Modules/Organization/app/Actions/PublishOrganizationConfigAction.php` — đọc `$organization->settings`
   (JSON thô) để nhét vào `config_json` snapshot. Đã đổi sang
   `$organization->orgSettings()->pluck('value', 'key')->all()` — đọc từ bảng chuẩn hóa.
3. `App\Shared\Tenancy\Models\Organization::getSetting()/setSetting()` — bản gốc (base class) đọc/ghi trực
   tiếp JSON. **Xác nhận qua `grep`: không có call site nào gọi 2 method này** (cả JSON lẫn bản override ở
   `Modules\Organization\Models\Organization` dùng bảng `organization_settings`) — an toàn để đơn giản hóa:
   bản base giờ trả `$default`/no-op, vì bản thật (đọc/ghi bảng) đã có sẵn ở `Modules\Organization\Models\
   Organization` — nơi mọi code thực tế dùng.

### 6.3 Files đã sửa (ngoài 4 migration)

- `app/Enums/OrganizationType.php` — enum mới.
- `app/Shared/Tenancy/Models/Organization.php` — thêm `SoftDeletes`, `org_type`/`parent_id` vào `$fillable`
  + cast, relation `parent()`/`children()`, xóa `settings` khỏi `$fillable`/cast, đơn giản hóa
  `getSetting()`/`setSetting()`.
- `Modules/Organization/app/Models/Organization.php` — xóa 6 trường phantom + `settings` khỏi `$fillable`,
  xóa cast `activated_at`, thêm cast `org_type`.
- `Modules/Organization/app/Data/Requests/StoreOrganizationData.php`,
  `UpdateOrganizationData.php` — xóa 6 trường phantom, thêm `org_type`/`parent_id`.
- `Modules/Organization/app/Actions/Backend/StoreOrganizationAction.php`,
  `UpdateOrganizationAction.php` — bỏ ghi 6 trường phantom, thêm ghi `org_type`/`parent_id`.
- `Modules/Organization/app/Actions/PublishOrganizationConfigAction.php` — sửa bug thứ 2 (§3.4).
- `Modules/Auth/app/Actions/RegisterOrganizationAction.php` — bỏ ghi `settings`, thêm `org_type`.
- `Modules/Organization/resources/views/edit.blade.php` — bỏ 5 input field chết (code/locale/timezone/
  retention_policy_id/purpose), thay bằng 1 select `org_type`.
- `app/Models/Membership.php` — thêm `SoftDeletes`, `position_id` vào `$fillable`.

### 6.4 Verify

- 4 migration test trên bản sao dữ liệu thật (`minhan_org_test`) trước, chạy sạch, rollback/re-migrate
  không lỗi — mới áp dụng lên DB dev thật.
- `StoreOrganizationAction`, `UpdateOrganizationAction`, `PublishOrganizationConfigAction`,
  soft-delete — test trực tiếp qua `tinker` bọc trong `DB::transaction` + `rollBack()` trên DB dev thật
  (không để lại dữ liệu rác): tạo org với `org_type=training_center` thành công (trước đó lỗi SQL "Unknown
  column"), publish version thành công (config snapshot đúng, không còn field phantom), xóa mềm đúng
  (`deleted_at` được set, bị loại khỏi query mặc định).
- Phát hiện phụ trong lúc verify: model `Organization` thêm `SoftDeletes` trước khi migration chạy lên DB
  thật từng khiến `IdentifyOrganization` middleware lỗi *"Unknown column organizations.deleted_at"* trên
  mọi request — đã tự phát hiện qua log và chạy migration ngay để khắc phục, không có thời gian downtime
  kéo dài trong phiên làm việc.
- `php artisan view:cache` (toàn bộ Blade) chạy sạch sau khi sửa `edit.blade.php`.

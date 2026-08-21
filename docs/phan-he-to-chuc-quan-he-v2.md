# Đặc tả Phân hệ Tổ chức & Quan hệ v2 (organizations/memberships)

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

### 3.4 Bug `code`/`locale`/`timezone`/`purpose`/`retention_policy_id`/`activated_at` — 2 hướng, cần bạn chọn

Đây không phải lỗi có thể tự suy đoán hướng sửa — 6 trường này gắn với comment
*"Lifecycle & governance (SRS01-FR-ORG-001/003/006 — GAP_ANALYSIS_v1.0.md §3.3 ORG-01)"* trong
`Modules/Organization/app/Models/Organization.php`, ám chỉ đây là tính năng **có chủ đích** (quản trị vòng
đời tổ chức, đa ngôn ngữ, chính sách lưu trữ dữ liệu) nhưng migration tạo cột chưa từng được viết — không
phải code rác cần xóa. Hai hướng xử lý:

1. **Tạo migration bổ sung 6 cột còn thiếu** vào `organizations` (khớp đúng những gì `StoreOrganizationData`
   đã kỳ vọng: `code` string unique, `locale` string, `timezone` string, `purpose` text, `retention_policy_id`
   string, `activated_at` timestamp) — khôi phục đúng ý đồ gốc, không cắt tính năng.
2. **Cắt bỏ 6 trường này khỏi `$fillable`/`StoreOrganizationData`/`UpdateOrganizationData`/2 Action** — nếu
   tính năng lifecycle/i18n/retention-policy chưa cần dùng ở giai đoạn hiện tại, thu hẹp phạm vi để form
   hoạt động được ngay.

**Đây là bug chặn hẳn tính năng "Thêm/Sửa tổ chức" — bất kể chọn hướng nào cũng cần làm ngay**, không thể
để nguyên. Xem §6 câu hỏi cần chốt.

### 3.5 `softDeletes()` cho `organizations` và `memberships`

Migration thêm `deleted_at` (nullable timestamp) cho cả 2 bảng; model thêm trait `SoftDeletes`.
`DestroyOrganizationAction::handle()` đổi từ `$organization->delete()` (hard) — với `SoftDeletes` trait,
lời gọi `delete()` KHÔNG cần đổi (Eloquent tự chuyển sang xóa mềm khi có trait), nhưng cần audit lại các
query hiện có (`Organization::withoutTenant()`, `scopeActive()`, ...) để đảm bảo không vô tình bao gồm
record đã xóa mềm ở những chỗ không nên (Eloquent tự động loại trừ `deleted_at IS NOT NULL` mặc định — chỉ
cần rà các raw query dùng `DB::table('organizations')` bỏ qua global scope, nếu có).

## 4. Câu hỏi cần bạn chốt trước khi implement

1. **Bug §3.4** — chọn hướng 1 (bổ sung 6 cột, khôi phục tính năng lifecycle/i18n/retention) hay hướng 2
   (cắt bỏ, thu hẹp phạm vi)? Đây là quyết định chặn implement, không thể tự suy đoán.
2. **`position_id` trên `memberships`** — thêm cột nullable ngay bây giờ (không FK, set sau khi có
   JobTitle) hay hoãn hẳn tới đợt CFM?
3. **`org_type` giá trị mặc định cho dữ liệu cũ** — xác nhận backfill toàn bộ record hiện có (trừ
   `is_system=true`) thành `enterprise` có đúng thực tế hay cần rà thủ công (vd. các tổ chức demo/seed nào
   đang đóng vai `training_center`/`authority`)?
4. **`settings` JSON → `organization_settings`** — có call site nào đang phụ thuộc trực tiếp cấu trúc JSON
   lồng nhau (không qua `getSetting()`) cần rà trước khi xóa cột không? (sẽ liệt kê khi bắt tay code, nêu ở
   đây để bạn biết đây là một bước cần audit, không phải xóa ngay lập tức).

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

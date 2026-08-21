# Đặc tả Phân hệ Chiến dịch Pilot v2 (pilot_campaigns/campaign_participants)

> Tài liệu này đối chiếu phần "Phân hệ Chiến dịch Pilot" trong `mvp.md` (dòng 421–520, đặc tả đầy đủ 5
> bảng, viết riêng — không lẫn với phần tóm tắt sơ bộ ở Nhóm 2.3 của tài liệu Tổ chức & Quan hệ) với
> codebase hiện tại. Nối tiếp `docs/phan-he-tai-khoan-v2.md` (IAM: `persons`/`memberships`) và
> `docs/phan-he-to-chuc-quan-he-v2.md` (`organizations`) — module này là phân hệ thứ 3 và cuối cùng của
> Module 1 (IAM & Tổ chức) theo danh mục ở `mvp.md` dòng 87–91.

## 0. Phạm vi

Đúng nghĩa mvp.md dòng 91: *"Phân hệ Chiến dịch Pilot: Quản lý lời mời, theo dõi trạng thái tham gia
(onboarding) của người dùng."* Phạm vi tài liệu này: 5 bảng ở mvp.md dòng 450–510
(`pilot_campaigns`, `campaign_target_positions`, `campaign_eligibility_rules`, `campaign_participants`,
`campaign_consent_records`). Không bao gồm: nội dung khảo sát/chấm điểm bên trong pilot (đó là *Phân hệ
Đánh giá* — Module 4 TWE, đã có `Modules/Assessment` xử lý một phần), và không bao gồm hệ thống Consent đầy
đủ (đó là *Phân hệ Quyền riêng tư* — Module 7 PRV, chưa xây, xem §1.4).

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng — không phải hiệu chỉnh, mà là xây mới

Khác với 2 tài liệu trước (đối chiếu với hạ tầng đã tồn tại), phân hệ này **chưa có bất kỳ bảng, model,
route hay module nào trong codebase hiện tại**. Xác nhận cụ thể:

- `SHOW TABLES LIKE '%campaign%'` / `'%pilot%'` / `'%invit%'` trên DB dev thật: **0 kết quả**.
- `modules_statuses.json` chỉ có 5 module bật: `Auth`, `Organization`, `User`, `ActivityLog`, `Assessment`
  — không có module nào tên `Campaign`/`Pilot`.
- `Modules\Organization\Enums\MemberRole::invitable()` (liệt kê role có thể mời — admin/manager/member,
  loại trừ owner) **được định nghĩa nhưng không có lời gọi nào trong toàn bộ codebase** — tàn dư của một
  luồng "mời thành viên" đã bị gỡ, chưa từng nối lại.
- `database/seeders/SystemDataSeeder.php` dòng 24 xác nhận bằng comment: *"Person(persons,invitations,
  imports)... đã bị gỡ cùng các module/route đó"* — từng có một module `Invitations` (thuộc "Person module"
  cũ, khác hoàn toàn với `persons`/`memberships` mới xây ở đợt IAM), đã bị xóa sạch trong đợt
  "cleanup/remove-non-competency-modules", trước khi `persons` hiện tại được tạo lại.

### 1.2 Một bảng "campaign" na ná tên nhưng là seeder chết, tham chiếu bảng không tồn tại

`Modules/Assessment/database/seeders/MarketplaceDemoSeeder.php` ghi dữ liệu vào bảng
`open_assessment_campaigns` (có `target_job_title_label`, `min_trust_level`, `max_participants`,
`participants_count`, ...) — nhìn qua tưởng là tiền thân của Pilot Campaign, nhưng:

- Bảng `open_assessment_campaigns` **không tồn tại trong DB thật** — `git log --diff-filter=D` xác nhận
  migration tạo bảng này đã bị xóa ở commit `ba7788a` ("cap nhat tinh gon he thong"), cùng đợt dọn dẹp
  ở §1.1.
- `MarketplaceDemoSeeder` **không được gọi ở bất kỳ đâu** (không có trong `SystemDataSeeder`, không lệnh
  artisan nào chạy nó) — seeder mồ côi, gọi sẽ lỗi SQL "table doesn't exist" ngay lập tức nếu ai đó chạy
  thủ công.

Kết luận: đây là code chết hoàn toàn, không phải nền tảng để kế thừa. Concept "Open Assessment Campaign"
(marketplace, ai cũng đăng ký được) và "Pilot Campaign" (mvp.md, THUCHOCVN/doanh nghiệp chủ trì, mời có chọn
lọc) là 2 ý tưởng khác nhau — không nên nhầm lẫn khi implement.

### 1.3 `Modules/Assessment` — khái niệm liền kề nhưng KHÔNG phải Pilot Campaign

Bảng `assessments` thật (đã kiểm tra `DESCRIBE`) là **định nghĩa mẫu đánh giá/thang điểm**
(`assessment_code`, `aggregation_model`, `classification_type`, `has_scoring`) — trả lời "bài đánh giá này
chấm như thế nào", không trả lời "ai được mời tham gia đợt pilot nào, đang ở bước onboarding nào". Hai khái
niệm bổ sung cho nhau (một `campaign_participant` khi `active` sẽ cần một `assessment` để chấm), nhưng
không thể dùng chung bảng. Việc `PermissionEnum::CAMPAIGN_MANAGE` (`campaign.manage`) đã được gán sẵn cho
`BusinessAdmin` từ đợt seed permission trước (xem `docs/phan-he-tai-khoan-v2.md` — thực ra permission này
được thêm ở đợt sau, theo yêu cầu review ma trận quyền) xác nhận: hệ thống **đã dự liệu** module này sẽ tồn
tại, chỉ chưa có bảng/route thật đứng sau permission đó.

### 1.4 Phụ thuộc bị treo: `position_id` (CFM/JobTitle) và `consent_id` (PRV)

mvp.md thiết kế 2 khóa ngoại trỏ vào những thứ **chưa tồn tại**:

- `campaign_target_positions.position_id` và `campaign_participants.target_position_id` → "bảng Vị trí việc
  làm (sẽ định nghĩa ở module Khung năng lực)" — `Modules/JobTitle` xác nhận rỗng hoàn toàn (chỉ có
  `.gitkeep`), đúng như đã ghi nhận ở `docs/phan-he-to-chuc-quan-he-v2.md` §1.4 khi xử lý `memberships.
  position_id` — **cùng một khoảng trống, gặp lần thứ 2**.
- `campaign_consent_records.consent_id` → `consents.id` "ở Phân hệ Quan hệ & Tổ chức đã thiết kế trước đó"
  — nhưng `docs/phan-he-to-chuc-quan-he-v2.md` §5 đã xác nhận **`consents` không được xây ở đợt đó**, dời
  sang *Phân hệ Quyền riêng tư* (PRV, Module 7), hiện cũng chưa có bảng nào. mvp.md tự mâu thuẫn ở điểm này
  — tham chiếu một bảng mà chính tài liệu gốc cũng chưa xây.

Cả 2 phụ thuộc này cần phương án xử lý tạm thời — xem §3.3, §3.4.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm mvp.md | Hạ tầng đã có để dùng lại | Ghi chú |
|---|---|---|
| `pilot_campaigns.organization_id` (nullable — null = THUCHOCVN chủ trì, có giá trị = doanh nghiệp tự chạy) | `App\Shared\Tenancy\Models\Organization` (đã có `org_type`, `status` 6 trạng thái) | Dùng thẳng, không cần bảng tổ chức riêng. |
| `campaign_participants.person_id` | `App\Models\Person` (ULID, `is_independent` flag — đợt IAM) | Dùng thẳng — đúng điểm nối mvp.md kỳ vọng ("Liên kết giữa cá nhân (`persons`) và chiến dịch"). |
| Vai trò quản lý chiến dịch | `RoleEnum::BusinessAdmin` đã có permission `campaign.manage` (`app/Enums/PermissionEnum.php`) | Đã sẵn sàng — chỉ cần route/policy thật gate vào permission này (hiện chưa có gì gate nó — xem §3.5). |
| Trạng thái onboarding `invited/accepted/active/withdrawn/completed` | Không trùng với `Modules\Organization\Enums\MemberStatus` (`active/inactive/paused/suspended` — vòng đời nhân sự nội bộ) hay `App\Enums\MembershipStatus` (`active/expired/terminated` — hiệu lực quan hệ IAM) | **Cần enum mới** — đây là vòng đời funnel tuyển chọn, khác bản chất với 2 enum trạng thái quan hệ đã có. Không tái dùng nhầm. |
| Gửi lời mời qua email | `Modules\User\Notifications\WelcomeUserNotification` (mẫu Notification có sẵn, dùng cho luồng admin tạo user) | Dùng làm khuôn mẫu cho `CampaignInvitationNotification` mới — hạ tầng mail/queue đã có sẵn, không cần dựng mới. |

## 3. Thiết kế đề xuất

### 3.1 Vị trí trong codebase: module NWIDART mới `Modules/Campaign`

Theo đúng quy ước 1 phân hệ ↔ 1 module đang áp dụng nhất quán (`Auth`, `Organization`, `User`,
`ActivityLog`, `Assessment` mỗi module ứng với đúng 1 phân hệ trong danh mục mvp.md) — đề xuất tạo
`Modules/Campaign` mới (`php artisan module:make Campaign`, thêm vào `modules_statuses.json`), không nhét
vào `Modules/Assessment` (đã là một khái niệm khác — §1.3) hay `Modules/Organization` (chỉ nên chứa
tổ chức/quan hệ, không nên phình sang funnel tuyển chọn).

### 3.2 5 bảng — khóa chính, theo đúng tiền lệ đã thống nhất ở 2 đợt trước

Áp dụng lại đúng quy tắc đã chốt ở `docs/phan-he-tai-khoan-v2.md` §5.1 (ULID chỉ cho bảng có tính phân tán/
gắn với định danh cá nhân; bigint cho bảng cấu hình/khai báo nội bộ):

| Bảng | Khóa chính | Lý do |
|---|---|---|
| `pilot_campaigns` | `bigint` | Bảng cấu hình/khai báo (giống `organizations`, `assessments`) — không có nhu cầu merge dữ liệu phân tán. |
| `campaign_target_positions` | `bigint` | Bảng con cấu hình, phụ thuộc `pilot_campaigns`. |
| `campaign_eligibility_rules` | `bigint` | Bảng con cấu hình, phụ thuộc `pilot_campaigns`. |
| `campaign_participants` | `ULID` | Bản ghi sự kiện gắn trực tiếp với `person_id` (đã ULID) — cùng bản chất với `memberships` (quan hệ cá nhân theo thời gian), là dữ liệu sẽ được đối chiếu/báo cáo xuyên nhiều nguồn khi pilot mở rộng nhiều tổ chức. |
| `campaign_consent_records` | `ULID` | Con trực tiếp của `campaign_participants` — đồng bộ kiểu khóa với bảng cha. |

Đây là **lệch có chủ đích** so với mvp.md (dòng 448: đề xuất ULID/UUID v7 cho toàn bộ 5 bảng) — cùng bản
chất lệch đã giải trình và được chốt ở 2 tài liệu trước, không lặp lại toàn văn ở đây.

Tất cả bảng dùng `timestamps()` + `softDeletes()` — đúng yêu cầu mvp.md dòng 448, nhất quán với
`organizations`/`memberships` đã có.

### 3.3 Xử lý `position_id` treo (JobTitle chưa tồn tại)

Áp dụng đúng quyết định đã chốt cho `memberships.position_id`
(`docs/phan-he-to-chuc-quan-he-v2.md` §4.2): thêm cột `position_id` (bigint unsigned, **nullable, không FK
constraint**) trên cả `campaign_target_positions` và `campaign_participants` (cột `target_position_id`)
ngay từ đầu — tránh phải ALTER TABLE thêm lần nữa khi module `JobTitle`/CFM ra đời. Khi đó chỉ cần thêm
FK constraint bằng một migration nhỏ, không cần đổi cấu trúc.

### 3.4 Xử lý `campaign_consent_records`/`consent_id` treo (PRV/`consents` chưa tồn tại)

mvp.md tự mâu thuẫn ở điểm này (§1.4) — 2 hướng xử lý:

1. **Hoãn hẳn bảng `campaign_consent_records`** tới khi PRV/`consents` được xây, chỉ làm 4 bảng còn lại ở
   đợt này. Rủi ro: pilot chạy thật trước khi có PRV sẽ **không có bằng chứng đồng ý tham gia** — vi phạm
   nguyên tắc "Sự đồng ý và tự nguyện" mà chính mvp.md đặt ra ở §1 (dòng 437) cho chính phân hệ này.
2. **Thêm tối giản ngay trên `campaign_participants`**: 2 cột `consented_at` (datetime, nullable) +
   `consent_version` (string, nullable — phiên bản điều khoản đã hiển thị lúc đồng ý), không cần bảng con
   riêng, không FK treo. Khi PRV/`consents` ra đời, viết một migration di dời 2 cột này thành record thật
   trong `consents` (đã có form/tiền lệ xử lý — giống hệt cách `docs/phan-he-to-chuc-quan-he-v2.md` §6.1 di
   dời `settings` JSON sang `organization_settings` không mất dữ liệu).

**Khuyến nghị: Hướng 2** — an toàn tuân thủ pháp lý ngay từ ngày đầu vận hành pilot, đồng thời tránh lặp lại
đúng lỗi "FK trỏ vào bảng không tồn tại" đã tìm thấy 2 lần liên tiếp ở 2 đợt trước
(`organizations.code`/... và giờ là `campaign_consent_records.consent_id`). Cần bạn xác nhận — xem §5.

### 3.5 Enum trạng thái mới — không tái dùng nhầm enum đã có

```php
enum CampaignStatus: string
{
    case Draft     = 'draft';
    case Active    = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}

enum ParticipantStatus: string
{
    case Invited   = 'invited';
    case Accepted  = 'accepted';
    case Active    = 'active';
    case Withdrawn = 'withdrawn';
    case Completed = 'completed';
}
```

`ParticipantStatus` **cố tình không đặt tên trùng** `Modules\Organization\Enums\MemberStatus` hay
`App\Enums\MembershipStatus` dù cùng có case `Active` — đây là 3 khái niệm "active" khác bản chất (đang là
nhân sự / quan hệ IAM còn hiệu lực / đang tham gia pilot), gộp chung sẽ tái tạo đúng kiểu nhầm lẫn vocabulary
mà `docs/phan-he-tai-khoan-v2.md` §3 đã mất công tách bạch cho 8-role vs owner/admin/manager/member.

### 3.6 `campaign_eligibility_rules` — validate `attribute_name` thế nào để tránh chuỗi tự do vô nghĩa

mvp.md để `attribute_name` là chuỗi tự do (`employment_status`, `age`, `department`, ...). Chuỗi tự do
không kiểm soát dễ tạo ra rule không bao giờ khớp được (typo, tên thuộc tính không tồn tại trên `Person`/
`Membership`). Đề xuất: giới hạn `attribute_name` bằng một danh sách cố định ánh xạ tới cột thật đã có
(`persons.is_independent`, `memberships.status`, `memberships.effective_from`, `organization_members.
department`, ...) qua một enum `EligibilityAttribute`, thay vì chuỗi tự do hoàn toàn — nhưng đây là quyết
định kỹ thuật có thể làm ở bước implement, không chặn thiết kế bảng. Nêu ra để không quên khi code.

### 3.7 Quyền quản lý — mở rộng cho `OrgManager` khi tự chạy pilot nội bộ

mvp.md dòng 455 xác nhận rõ: doanh nghiệp có thể tự chạy pilot nội bộ (`organization_id` khác null). Hiện
`campaign.manage` chỉ gán cho `BusinessAdmin` (permission catalog đợt trước). Nếu giữ nguyên, **OrgManager
không thể tự tạo pilot nội bộ cho doanh nghiệp mình** dù mvp.md mô tả rõ use case này tồn tại — cần bạn xác
nhận có nên thêm `campaign.manage` (hoặc một permission phạm vi hẹp hơn) vào `RoleEnum::OrgManager` không —
xem §5.

## 4. Ngoài phạm vi đợt này

- Nội dung chấm điểm/khảo sát bên trong một pilot (thuộc *Phân hệ Đánh giá* — Module 4 TWE, một phần đã có
  ở `Modules/Assessment`, phần còn lại — phân công người chấm, tổng hợp đa nguồn — chưa xây).
- Hệ thống Consent/Share-grant đầy đủ (`consents`, `consent_scopes`, `share_grants`, `share_grant_items` —
  *Phân hệ Quyền riêng tư*, Module 7 PRV) — §3.4 chỉ đề xuất giải pháp tạm tối giản, không thay thế PRV.
- Cronjob gửi hàng loạt lời mời / nhắc nhở (mvp.md §3 điểm 1 có nhắc tới) — để lại cho bước implement chi
  tiết, không thiết kế lịch trình cụ thể ở tài liệu này.
- `EligibilityAttribute` enum cụ thể (§3.6) — liệt kê đầy đủ danh sách thuộc tính hợp lệ cần thêm một vòng
  rà soát riêng với người có kiến thức nghiệp vụ tuyển chọn, không đoán ở đây.

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **`campaign_consent_records` (§3.4)** — chọn Hướng 1 (hoãn hẳn tới khi có PRV) hay Hướng 2 (thêm
   `consented_at`/`consent_version` tối giản ngay trên `campaign_participants`, di dời sau)? Khuyến nghị
   Hướng 2.
2. **Quyền quản lý pilot nội bộ doanh nghiệp (§3.7)** — có nên thêm `campaign.manage` (hoặc permission
   phạm vi hẹp hơn, ví dụ `campaign.manage_own`) cho `RoleEnum::OrgManager` để khớp đúng use case "doanh
   nghiệp tự chạy pilot" mà mvp.md mô tả không?
3. **Vị trí module (§3.1)** — xác nhận tạo `Modules/Campaign` mới (khuyến nghị) thay vì gộp vào
   `Modules/Assessment` hay `Modules/Organization`?
4. **`campaign_participants.person_id` bắt buộc NOT NULL (đúng mvp.md)** — nghĩa là chỉ mời được người đã
   có sẵn `persons` record (nhân sự nội bộ doanh nghiệp, hoặc cá nhân đã tự đăng ký trước). Nếu THUCHOCVN
   muốn mời một ứng viên hoàn toàn mới (chưa từng đăng ký) tham gia pilot mở, thiết kế hiện tại **không hỗ
   trợ** — có cần bổ sung khả năng "mời bằng email, tạo `person` khi họ đăng ký" không, hay xác nhận phạm
   vi Phase 0 chỉ mời người đã có tài khoản?

## 6. Log thực thi

Đã implement đầy đủ theo cả 4 quyết định ở §5 (Hướng 2 cho consent tối giản, thêm `campaign.manage_own`
cho `OrgManager`, module mới `Modules/Campaign`, phạm vi Phase 0 chỉ mời người đã có tài khoản), theo kiến
trúc AVSA + CQRS-lite + Laravel Modules + Laravel Actions đã dùng xuyên suốt 2 phân hệ trước.

### 6.1 Module & migration

`Modules/Campaign` tạo bằng `php artisan module:make Campaign`. 4 migration mới trong
`Modules/Campaign/database/migrations/`:

- `create_pilot_campaigns_table` — `organization_id` nullable (NULL = chiến dịch toàn hệ thống do
  THUCHOCVN chủ trì), `created_by` nullable, `status` string mặc định `draft`, `softDeletes`.
- `create_campaign_target_positions_table` — `position_id` để dạng `unsignedBigInteger` **không FK**
  (đúng §3.3, JobTitle chưa tồn tại).
- `create_campaign_eligibility_rules_table` — `attribute_name`/`operator`/`attribute_value` dạng chuỗi tự
  do, validate ở tầng Action/Enum (`EligibilityOperator`), không ràng buộc DB.
- `create_campaign_participants_table` — khóa chính ULID (đúng tiền lệ dữ liệu định danh), `person_id`
  bắt buộc FK `persons` cascade, `consented_at`/`consent_version` ngay trên bảng này thay vì bảng
  `campaign_consent_records` riêng (Hướng 2 đã chốt), unique `(campaign_id, person_id)`.

### 6.2 Enum & state machine

- `CampaignStatus`: `Draft|Active|Completed|Cancelled`.
- `ParticipantStatus`: `Invited|Accepted|Active|Withdrawn|Completed`, có `canTransitionTo()` chặn chuyển
  trạng thái sai (`Invited→[Accepted,Withdrawn]`, `Accepted→[Active,Withdrawn]`,
  `Active→[Completed,Withdrawn]`, 2 trạng thái cuối không đi tiếp được).
- `EligibilityOperator`: `=|>|<|IN|NOT IN`.

### 6.3 Quyền — `campaign.manage_own`

Thêm case mới `CAMPAIGN_MANAGE_OWN` vào `PermissionEnum`, gán cho `RoleEnum::OrgManager` trong
`config/permissions.php` (nguồn duy nhất, seeder chỉ đọc lại config — đúng nguyên tắc đã chốt ở phân hệ
IAM). `CampaignPolicy` phân biệt: `campaign.manage` (BusinessAdmin/SystemAdmin) thấy/sửa mọi chiến dịch;
`campaign.manage_own` chỉ thấy/sửa chiến dịch có `organization_id` trùng tổ chức của actor — chiến dịch
toàn hệ thống (`organization_id = null`) chỉ `campaign.manage` mới đụng tới được.

### 6.4 Luồng nghiệp vụ chính (Actions)

- `StoreCampaignAction` — nếu actor chỉ có `campaign.manage_own`, ép `organization_id` về tổ chức của
  actor bất kể input gửi gì (chặn escalation).
- `InviteParticipantAction` — tìm `User` theo email, chặn mời người khác tổ chức khi campaign có
  `organization_id` cố định, gọi `MembershipSyncService::ensurePerson()` để đảm bảo có `persons` record
  trước khi tạo `CampaignParticipant`, gửi `CampaignInvitationNotification` (queued).
- `RespondToInvitationAction` — chấp nhận ghi `consented_at`/`consent_version`, từ chối set cả hai về null.
- `UpdateParticipantStatusAction` — validate qua `canTransitionTo()` trước khi ghi.

### 6.5 UI

Views server-render thuần (không Tabulator/Alpine phức tạp — đúng quy mô Phase 0): `index` (bảng phân
trang + filter), `create`/`edit`, `participants/index` (mời bằng email + nút chuyển trạng thái),
`invitations/index` (tự phục vụ accept/decline kèm cảnh báo consent). Route
`Route::resource('campaigns', ...)->except('show')` — không có `show()`, `edit.blade.php` đóng vai trang
chi tiết. Sidebar thêm mục "Chiến dịch Pilot" trong nhóm "Tổ chức", gate bằng
`@can('viewAny', PilotCampaign::class)`.

### 6.6 Verify

- `php artisan route:list --path=campaign` — 11 route sạch, không còn route `show` trỏ tới method không
  tồn tại (lỗi đã phát hiện và sửa: thiếu `->except('show')`).
- `php artisan view:cache` compile sạch toàn bộ view mới, kể cả sidebar.
- Test qua `tinker` bọc `DB::beginTransaction()`/`rollBack()`, có gọi `setPermissionsTeamId()` thủ công
  (HTTP thật nhận qua middleware, script test không có nên phải set tay) — đã verify: BusinessAdmin tạo
  được chiến dịch toàn hệ thống, OrgManager chỉ tạo được chiến dịch thuộc tổ chức mình dù cố gửi
  `organization_id` khác, mời trùng email 2 lần bị chặn bởi unique constraint, state machine chặn đúng các
  bước nhảy trạng thái không hợp lệ.

### 6.7 Ngoài phạm vi đã build (đúng §4, chưa mở rộng thêm)

Không có API/Tabulator controller riêng cho Campaign (`routes/api.php` để trống có chủ đích), chưa có CRUD
UI cho `campaign_target_positions`/`campaign_eligibility_rules` (2 bảng đã có migration+model nhưng chưa
có Action/UI thao tác — chờ JobTitle module để `position_id` có FK thật mới làm UI chọn vị trí), chưa có
cronjob nhắc nhở lời mời.

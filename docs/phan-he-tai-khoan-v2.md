# Đặc tả Phân hệ Tài khoản v2 (users/persons/memberships + 8 loại tài khoản)

> Tài liệu này tách riêng khỏi `mvp.md`. Mục tiêu: mô tả đầy đủ thiết kế cuối cùng của Phân hệ Tài khoản
> (IAM) sau khi hiệu chỉnh theo Hướng B, làm input để duyệt trước khi bắt đầu code (Phase 0 trở đi). Xem
> `mvp.md` phần "Phân hệ Tài khoản" (dòng ~140-399) để đối chiếu ý tưởng gốc; tài liệu này là bản hiện thực
> hóa có điều chỉnh phạm vi cho codebase hiện tại — mọi chỗ lệch với chữ nghĩa gốc của mvp.md đều được nêu
> rõ lý do bên dưới, không âm thầm thu hẹp.

## 1. Vấn đề cần giải quyết

Code hiện tại dồn toàn bộ dữ liệu tài khoản vào một bảng `users` duy nhất: thông tin đăng nhập (email,
password, MFA), thông tin nhận diện (name, department, avatar), thông tin tenant (organization_id,
current_org_id), thông tin trạng thái (account_type, is_active, lifecycle_status), và thông tin uy tín
(trust_level). Điều này vi phạm 2 nguyên tắc cốt lõi mà `mvp.md` đặt ra cho Digital Twin năng lực số:

1. **Tách bạch auth khỏi nhận diện** — `mvp.md` muốn `users` chỉ chứa thông tin đăng nhập, và `persons`
   (với `person.id` đóng vai trò "internal_id") chứa thông tin nhận diện, để các báo cáo/thống kê năng lực
   có thể join qua `person_id` mà không lộ danh tính thật (`users.email`/`name`) — phục vụ pseudonymization
   khi cần ẩn danh hóa dữ liệu thống kê.
2. **8 loại tài khoản đúng nghiệp vụ THUCHOCVN** — `RoleEnum` hiện tại (CEO/Sales/Ops/Marketing/HR/
   AI_Operator/System_Admin/Viewer + 5 role tàn dư từ mô hình BCOS đã gỡ) không khớp 8 loại tài khoản mà
   mvp.md mô tả: Cá nhân, Quản lý đơn vị, Cơ sở đào tạo, Chuyên gia/Đánh giá viên, Quản trị nghiệp vụ
   THUCHOCVN, Quản trị hệ thống, Cơ quan quản lý/Quan sát, Dịch vụ AI.

Ngoài ra, `users` hiện có 3 trường trạng thái chồng chéo (`account_type`, `is_active`, `lifecycle_status`),
cột rác `branch_id`/`department_id` (tàn dư module đã xóa), MFA chưa bị ép buộc cho `system_admin` như
mvp.md yêu cầu, và `last_active_at` trùng lặp một phần với `organization_members.last_active_at`. Đợt hiệu
chỉnh này xử lý tất cả cùng lúc vì đều đụng trực tiếp bảng `users`.

## 2. Thiết kế bảng

### 2.1 `users` — chỉ auth

Giữ nguyên là bảng xác thực. Sau đợt này:

| Cột | Ghi chú |
|---|---|
| `id` | bigint auto-increment, **giữ nguyên** — không đổi UUID/ULID (xem §5, khác với `persons`/`memberships`) |
| `name` | **giữ nguyên** — không xóa, được đồng bộ một chiều từ `persons.full_name` qua Observer (xem §2.2) |
| `email`, `password` | không đổi |
| `status` | **mới** — enum `AccountLifecycleStatus` (Invited/Pending/Active/Suspended/Archived), thay thế `account_type` + `is_active` |
| `last_active_at` | giữ nguyên |
| `trust_level` | giữ nguyên (không thuộc phạm vi đợt này) |
| `email_verified_at`, MFA fields (Fortify) | giữ nguyên |
| ~~`organization_id`~~ | **xóa hẳn** — tenant resolution chuyển sang tra `memberships` |
| ~~`current_org_id`~~ | xóa (xác nhận không còn nơi nào đọc) |
| ~~`account_type`~~ | xóa, thay bằng `status` |
| ~~`is_active`~~ | xóa, thay bằng `status` |
| ~~`department`~~ | xóa — chuyển sang `organization_members.department` (thuộc tính theo membership, không phải theo user) |
| ~~`branch_id`, `department_id`, `national_id_hash`~~ | xóa — cột rác, 0 usage |

**`status = Suspended`/`Archived` không đồng nghĩa với xóa hồ sơ Bản sao số năng lực (T_n) của `persons`.**
Khi một `user` bị `Suspended`, họ không đăng nhập được, nhưng hồ sơ `persons`, `memberships` (lịch sử),
và các minh chứng/kết quả đánh giá liên quan **không bị xóa hay ẩn** — các tổ chức có quyền tương ứng vẫn
truy xuất được lịch sử năng lực của người đó ở chế độ **read-only**. `Archived` cũng vậy, chỉ ngừng vòng
đời hoạt động của tài khoản, không xóa dữ liệu nhận diện/năng lực. Việc xóa dữ liệu thật sự (nếu có, theo
yêu cầu pháp lý) là một luồng nghiệp vụ riêng, không được kích hoạt bởi việc đổi `status`.

### 2.2 `persons` — nhận diện (bảng mới)

| Cột | Ghi chú |
|---|---|
| `id` | **ULID** (hoặc UUID v7), đóng vai trò "internal_id" cho báo cáo/thống kê ẩn danh — xem §5.1 |
| `user_id` | FK → `users.id`, unique (quan hệ 1-1) |
| `full_name` | seed từ `users.name` lúc tạo `persons`, sau đó **chỉnh sửa độc lập** |
| `avatar_url` | nullable |
| `is_independent` | boolean, default `true` — false khi có `memberships` active |
| `timestamps` | |

**Quyết định:** không để `users.name` và `persons.full_name` trôi khỏi nhau tự do. Để `persons.full_name`
là nguồn sự thật cho tên hiển thị nhưng vẫn tránh refactor ~20+ call site đang đọc `users.name` (activity
log, avatar, export, form admin), dùng một **Eloquent Observer** trên model `Person`: mỗi khi
`persons.full_name` được tạo/cập nhật, observer đồng bộ một chiều ngược lại vào `users.name` trong cùng
transaction.

- Chiều đồng bộ là **một chiều, `persons` → `users`** — sửa `full_name` ở `persons` (qua luồng hoàn thiện
  hồ sơ) sẽ cập nhật `users.name`; sửa trực tiếp `users.name` (nếu còn form nào làm vậy) không đồng bộ
  ngược lại `persons.full_name`, vì `persons` là nguồn sự thật về nhận diện.
- Lý do bắt buộc, không phải tùy chọn: nếu một người đổi tên để bảo vệ danh tính (ví dụ trong luồng ẩn
  danh hóa dữ liệu báo cáo) nhưng `users.name` — vẫn được đọc trực tiếp ở nhiều nơi — tiếp tục hiển thị tên
  cũ, hệ thống vi phạm nguyên tắc Privacy by Design và có thể vi phạm quy định bảo vệ dữ liệu cá nhân khi
  báo cáo cho Sở KH&CN.
- Chi phí triển khai gần như bằng 0 cho Front-end: 20+ call site đọc `users.name` không cần đổi, vì giá
  trị chúng đọc luôn được giữ đồng bộ với `persons.full_name`.

### 2.3 `organizations`, `roles`/`permissions`

Không đổi cấu trúc bảng. Nội dung `roles` đổi theo 8 loại tài khoản mới — xem §3.

### 2.4 `memberships` — bảng mới, nguồn sự thật cho access-control

| Cột | Ghi chú |
|---|---|
| `id` | **ULID** (hoặc UUID v7) — xem §5.1 |
| `person_id` | FK → `persons.id` |
| `organization_id` | FK → `organizations.id` |
| `role_id` | FK → `roles.id` — trỏ vào **vocabulary cấp bậc nội bộ tổ chức** (`owner/admin/manager/member`, xem §3.3), KHÔNG phải 8 role hệ thống |
| `effective_from` | datetime |
| `effective_to` | datetime, nullable |
| `status` | enum `active/expired/terminated` |
| `timestamps` | |

Index: `(person_id, status)` — hot path cho tenant resolution mỗi request; `(organization_id, status)`.

**Quyết định về `organization_members` (bảng cũ, đang chứa nghiệp vụ HR/offboarding):** giữ nguyên, không
merge/đổi tên. `organization_members` có một khối cột nghiệp vụ offboarding không có tương đương trong
mvp.md (`exit_reason`, `exit_initiated_by`, `job_title_at_exit`, `department_at_exit`, `role_at_exit`,
`contract_end_date`, `auto_suspended_at`, `effective_left_at`, `offboarded_at`,
`late_offboard_gap_days`). Gộp vào `memberships` (thiết kế tối giản theo đúng mvp.md) sẽ làm phình bảng mới
hoặc buộc phải viết lại toàn bộ luồng offboarding cùng lúc với việc viết lại tenant resolution — hai rủi ro
lớn dồn vào một đợt. Vì vậy:

- `organization_members` tiếp tục là **hệ thống vận hành/HR** — nơi `OrgMembershipService`,
  `AutoSuspendExpiredMembershipsJob`, UI quản lý thành viên tổ chức đọc/ghi đầu tiên.
- `memberships` là **nguồn sự thật DUY NHẤT cho access-control** — mọi tenant resolution, Spatie
  `team_id`, và join báo cáo/ẩn danh hóa qua `person_id` chỉ đọc từ đây.
- Một service dùng chung (`MembershipSyncService`, mở rộng `OrgMembershipService`) ghi đồng thời cả hai
  bảng trong cùng transaction mỗi khi có sự kiện membership (join, đổi role, deactivate, suspend,
  auto-suspend).
- **Không phụ thuộc vào kỷ luật code review để giữ quy ước này** — một lập trình viên mới có thể vô tình
  gọi `OrganizationMember::create()`/`update()` trực tiếp và làm gãy đồng bộ, dẫn tới split-brain giữa hai
  bảng mà không ai phát hiện ngay. Khóa chặt ở cấp Model: override `save()`, `create()`, `update()`,
  `delete()` trong model `OrganizationMember` để ném `ReadOnlyModelException` nếu lời gọi không xuất phát
  từ bên trong `MembershipSyncService` (đánh dấu bằng một flag nội bộ service set trước khi gọi
  Eloquent, ví dụ static context guard). Ngoại lệ hợp lệ duy nhất là migration/seeder.
- Rủi ro lệch dữ liệu giữa hai bảng được kiểm soát bằng lệnh `memberships:verify-sync` (đối chiếu định
  kỳ, chạy thủ công trong giai đoạn dual-write, sau đó giữ làm job định kỳ vĩnh viễn).
- Đây là thiết kế hai bảng **tạm thời có chủ đích**, không phải trạng thái cuối. **Định hướng Phase 2 (đã
  chốt, chưa lên lịch):** hợp nhất hai bảng, với `memberships` là bảng cha; các cột nghiệp vụ HR/offboarding
  hiện có trong `organization_members` (`exit_reason`, `exit_initiated_by`, `job_title_at_exit`,
  `department_at_exit`, `role_at_exit`, `contract_end_date`, `auto_suspended_at`, `effective_left_at`,
  `offboarded_at`, `late_offboard_gap_days`, …) chuyển vào một bảng con `membership_hr_details` (1-1 với
  `memberships`). Việc này không nằm trong phạm vi đợt hiện tại (xem §6).

### 2.5 Bảng tổng hợp vai trò của từng bảng

| Bảng | Vai trò |
|---|---|
| `users` | Ai đăng nhập được — auth only |
| `persons` | Ai là ai — nhận diện, ẩn danh hóa qua `person_id` |
| `organizations` | Tổ chức tồn tại trong hệ thống |
| `roles` (8 giá trị RoleEnum) | Loại tài khoản trong toàn hệ thống — "user này LÀ ai" |
| `roles` (owner/admin/manager/member, seed riêng) | Cấp bậc trong MỘT tổ chức cụ thể — "user này GIỮ vai trò gì ở đây" |
| `memberships` | Ai thuộc tổ chức nào, cấp bậc gì, còn hiệu lực không — nguồn sự thật cho access-control |
| `organization_members` | Vòng đời vận hành/HR của một thành viên trong tổ chức (join → active → offboard) |

## 3. Vai trò (role) — hai vocabulary độc lập

### 3.1 8 loại tài khoản hệ thống (RoleEnum mới)

Thay thế toàn bộ `RoleEnum` hiện tại:

| Case mới | Giá trị | Tương ứng mvp.md | Nguồn |
|---|---|---|---|
| `Individual` | `individual` | Cá nhân | mới |
| `OrgManager` | `org_manager` | Quản lý đơn vị/Doanh nghiệp | đổi tên từ `HR` |
| `TrainingCenter` | `training_center` | Cơ sở đào tạo | mới |
| `Assessor` | `assessor` | Chuyên gia/Đánh giá viên | mới |
| `BusinessAdmin` | `business_admin` | Quản trị nghiệp vụ THUCHOCVN | đổi tên từ `CEO` |
| `SystemAdmin` | `system_admin` | Quản trị hệ thống | giữ nguyên giá trị |
| `Regulator` | `regulator` | Cơ quan quản lý/Quan sát | đổi tên từ `Viewer` |
| `AiAgent` | `ai_agent` | Dịch vụ AI | đổi tên từ `AI_Operator` |

Xóa: `Sales`, `Ops`, `Marketing` (xác nhận 0 permission, 0 gán) và 5 role BCOS tàn dư
(`LeadConsultant`, `Consultant`, `BusinessAnalyst`, `ProjectManager`, `CustomerSuccess` — cũng 0
permission/0 gán).

`super-admin` (Spatie role riêng, xử lý qua `Gate::before`) giữ nguyên, **nằm ngoài** 8 loại — vai trò
break-glass, không phải một "loại tài khoản" theo nghĩa nghiệp vụ.

### 3.2 Cơ chế đổi tên (không xóa-tạo-lại)

Vì Spatie gắn user với role qua `model_has_roles.role_id` (khóa ngoại theo id, không theo tên), 4 role có
gán thật hiện nay được **UPDATE tên tại chỗ** trong bảng `roles` (giữ nguyên `id`), không xóa rồi tạo lại
— xóa-tạo-lại sẽ làm mồ côi toàn bộ `model_has_roles` đang trỏ tới id cũ:

- `ceo` → `business_admin`
- `hr` → `org_manager`
- `viewer` → `regulator`
- `ai_operator` → `ai_agent`

3 role mới (`individual`, `training_center`, `assessor`) được tạo mới hoàn toàn — **permission set cho 3
role này chưa tồn tại trong code, cần Product Owner định nghĩa trước khi Phase 1 hoàn tất**, không tự suy
đoán.

### 3.3 Vocabulary cấp bậc nội bộ tổ chức (không đổi)

`Modules\Organization\Enums\MemberRole` (`owner/admin/manager/member`), đã có bảng Spatie role tương ứng
qua `OrganizationRolePermissionSeeder`. Đây là khái niệm **độc lập** với 8 loại tài khoản — trả lời "trong
tổ chức X, user này giữ cấp bậc gì", không phải "user này là loại tài khoản gì" ở tầm hệ thống.
`memberships.role_id` trỏ vào vocabulary này, không phải vào 8 role hệ thống.

### 3.4 Quy tắc mapping `StoreUserAction::deriveOrgRole()` (8 role hệ thống → cấp bậc nội bộ tổ chức)

Chốt hai quy tắc nghiệp vụ sau, làm input cho `deriveOrgRole()`:

- **`BusinessAdmin` (THUCHOCVN) không bao giờ được map mặc định là `owner`** của một tổ chức khách hàng.
  Cấp bậc `owner` chỉ dành cho Giám đốc/Người đại diện thật của chính tổ chức đó — `BusinessAdmin` là vai
  trò vận hành nghiệp vụ THUCHOCVN (đơn vị cung cấp dịch vụ), không phải chủ sở hữu doanh nghiệp khách
  hàng. Nếu `BusinessAdmin` cần thao tác trong một tổ chức khách hàng, map vào một cấp bậc thấp hơn
  (`admin` hoặc tương đương) hoặc xử lý qua cơ chế break-glass (`super-admin`), không qua `owner`.
- **`Individual` không được tạo `memberships`.** Khi một tài khoản `Individual` được thêm vào một tổ chức,
  đây là một chuyển đổi trạng thái, không phải "vừa Individual vừa có membership": cờ `persons.is_independent`
  tự động chuyển thành `false`, và `RoleEnum` hệ thống của người đó tạm thời chuyển thành `OrgManager` (hoặc
  role hệ thống tương ứng với vai trò họ nhận trong tổ chức đó). Theo đúng định nghĩa, `Individual` (Cá
  nhân độc lập) không thuộc tổ chức nào — khi trạng thái đó thay đổi, role hệ thống phải phản ánh đúng thực
  tế mới, không giữ nguyên `individual` song song với một `membership` active.

## 4. Tenant resolution (thay thế toàn bộ cơ chế hiện tại)

Hiện tại `IdentifyOrganization` middleware đọc `auth()->user()->organization_id` trực tiếp. Sau đổi:

- `IdentifyOrganization::resolveFromAuthUser()` tra `memberships` active theo `person_id` của user hiện
  tại, có **memo hóa trong phạm vi 1 request** (tránh query lặp lại ở mỗi middleware/policy check).
- `users.organization_id` được giữ **vật lý** trong suốt giai đoạn chuyển đổi (không xóa ngay) — có feature
  flag (`config('tenancy.resolve_via_memberships')`) để bật/tắt nguồn đọc, cho phép rollback tức thì nếu
  phát hiện vấn đề ở production.
- Nhánh fallback cho super-admin (hiện tại: `organization_id === null && hasRole('super-admin')`) đổi
  logic — **đây là thay đổi hành vi cần lưu ý**: khuyến nghị check `hasRole('super-admin')` **trước tiên,
  vô điều kiện**, trước khi xét membership, để một super-admin có thêm membership thật ở một tổ chức cụ
  thể không làm thay đổi hành vi break-glass hiện có.
- `User::getCurrentOrganizationIdAttribute()` và `UserPolicy` (so sánh cùng-tổ-chức) chuyển sang dùng
  cùng nguồn `memberships`.

Đây là bước rủi ro cao nhất trong toàn bộ đợt hiệu chỉnh vì middleware này chạy trên **mọi request**. Chi
tiết de-risk (dual-write trước, verify-sync, feature flag, bake-in trước khi xóa cột cũ) — xem kế hoạch
triển khai theo phase trong plan nội bộ (không lặp lại ở đây, tài liệu này tập trung vào thiết kế đích).

## 5. Khóa chính và phạm vi thu hẹp có chủ đích so với mvp.md

### 5.1 Khóa chính: ULID bắt buộc cho bảng mới, `users.id` giữ nguyên bigint

Bản nháp trước dự định giữ `bigint` cho toàn bộ khóa chính, xem UUID/ULID chỉ là vấn đề "ID không đoán
được trên API". Đây là góc nhìn hẹp: "Bản sao số năng lực" là dữ liệu có tính phân tán cao — minh chứng có
thể được import/export giữa các tổ chức, hoặc liên thông với CSDL cấp Thành phố. `bigint` auto-increment
tạo rủi ro **đụng độ khóa (ID collision)** khi merge dữ liệu từ nhiều nguồn độc lập, không chỉ là vấn đề lộ
ID.

**Quyết định:**
- `persons.id` và `memberships.id` **bắt buộc** dùng ULID (hoặc UUID v7) — hai bảng này là nơi dữ liệu có
  khả năng phân tán/liên thông cao nhất (nhận diện ẩn danh, quan hệ theo tổ chức). ULID/UUID v7 sắp xếp
  tuần tự theo thời gian nên không có nhược điểm "chậm index" của UUID v4 truyền thống.
- `users.id` **giữ nguyên `bigint`** — không đổi. `users` là bảng auth nội bộ, không tham gia trực tiếp
  vào luồng merge/liên thông dữ liệu giữa các tổ chức, nên đổi PK ở đây tốn effort (đụng toàn bộ FK,
  route-model-binding, Spatie pivot tables) mà không giải quyết rủi ro thực tế. Việc này cũng giữ nguyên
  phạm vi ảnh hưởng của đợt hiệu chỉnh, không lan sang các bảng không liên quan.

### 5.2 Phạm vi thu hẹp có chủ đích: `users.status`

1. **`users.status` dùng `AccountLifecycleStatus` (5 giá trị: Invited/Pending/Active/Suspended/Archived)**
   thay vì đúng 3 giá trị mvp.md nêu (`active/locked/suspended`). Enum 5 giá trị này đã tồn tại sẵn trong
   code (chưa có cột backing), và 2 giá trị thừa so với mvp.md (`Invited`/`Pending`) có mục đích rõ ràng
   cho luồng mời tham gia/pilot-onboarding sắp tới — giữ superset thay vì cắt bớt rồi phải mở rộng lại sau.
   Xem §2.1 về ý nghĩa của `Suspended`/`Archived` đối với dữ liệu Bản sao số năng lực.

## 6. Follow-up ngoài phạm vi đợt này

**Đã chốt câu trả lời, nhưng triển khai nằm ngoài phạm vi đợt này** (implementation là một đợt riêng):

- **Hợp nhất `organization_members` và `memberships`?** Có, là mục tiêu Phase 2 — xem định hướng cụ thể
  (`memberships` làm bảng cha, `membership_hr_details` làm bảng con) ở §2.4.
- **Đồng bộ `users.name` và `persons.full_name`?** Đã chốt — đồng bộ một chiều qua Eloquent Observer, xem
  §2.2. Không còn là câu hỏi mở.
- **Đổi khóa chính sang ULID/UUID v7?** Đã chốt — bắt buộc cho `persons`/`memberships`, giữ `bigint` cho
  `users`. Xem §5.1.
- **Mapping `StoreUserAction::deriveOrgRole()` và luồng `Individual` gia nhập tổ chức?** Đã chốt, xem §3.4.

**Còn thật sự mở, cần Product Owner quyết định trước Phase 1 hoàn tất:**

- Permission set cho 3 role mới (`Individual`, `TrainingCenter`, `Assessor`) — chưa tồn tại trong code,
  không tự suy đoán (xem §3.2).
- `Modules/User/.../UserController::permissionMatrix()` tiếp tục là bản sao thứ 3 của "ai được làm gì"
  (song song `RolePermissionSeeder` và policy) — đợt này chỉ cập nhật nội dung, không giải quyết vấn đề
  kiến trúc 3-nguồn-sự-thật.

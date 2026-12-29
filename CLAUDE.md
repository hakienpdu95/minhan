# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Tech Stack

- **Backend**: Laravel 13 (PHP 8.4), SQLite (dev) / configurable for production
- **Frontend**: Vite 8, Tailwind CSS 4, DaisyUI 5, Alpine.js 3, jQuery
- **Auth**: Laravel Fortify + Sanctum
- **RBAC**: Spatie Laravel Permissions (roles + permissions, team-scoped by `organization_id`)
- **Modules**: NWIDART Laravel Modules

## Common Commands

```bash
# Development
npm run dev                  # Vite dev server (port 5173)
php artisan serve            # Laravel dev server
php artisan queue:listen     # Queue worker

# Build
npm run build                # Frontend assets
npx vite build --config vite.config.backend.js  # Backend module bundles

# Database
php artisan migrate
php artisan db:seed
php artisan db:seed --class="Modules\Auth\Database\Seeders\AuthDatabaseSeeder"
php artisan db:seed --class=ReferenceDataSeeder   # chỉ danh mục tham chiếu (đã nằm trong db:seed), nguồn là file JSON
php artisan reference:check                       # đối chiếu danh mục trong CSDL với file nguồn, chỉ đọc
php artisan db:seed --class=DemoDataSeeder        # dữ liệu mẫu mọi luồng (khung năng lực, twin, minh chứng, lao động), dev/test
php artisan sample:pilot-positions                # 8 vị trí, nhu cầu và lao động mẫu gắn khung PT-KNL (đã nằm trong DemoDataSeeder); --remove để gỡ
php artisan sample:training-exchange              # cơ sở đào tạo, đơn đặt hàng mẫu; --remove để gỡ (gỡ trước pilot-positions)
php artisan sample:previous-period                # kỳ giả lập 2026 đã chốt, để so sánh giữa các kỳ; --remove để gỡ
php artisan sample:learning-plans                 # kế hoạch học tập mẫu; --remove để gỡ (gỡ trước hai lệnh pilot-positions, training-exchange)
```

## Sản phẩm & tài liệu nguồn

Đây **không còn** là hệ thống BCOS/CRM đa mục đích của các phiên bản trước. Dự án hiện tại xây dựng
**"Bản sao số năng lực"** (competency digital twin) — biểu diễn số có cấu trúc, có phiên bản, không ghi đè
lịch sử, về trạng thái năng lực của một cá nhân tại từng thời điểm (T0…Tn), dựa trên minh chứng truy xuất
được nguồn gốc. Bối cảnh thử nghiệm ban đầu: phối hợp với Học viện Nông nghiệp Việt Nam (VNUA), quy mô
100–200 hồ sơ, 5–10 vị trí, 18 tháng.

- **`mvp.md`** (gốc repo) là bản thiết kế chủ — chia hệ thống thành 7 module nghiệp vụ: **IAM** (tài khoản
  & tổ chức), **CFM** (khung năng lực), **EVM** (minh chứng), **TWE** (động cơ Bản sao số), **DEV** (phân
  tích khoảng cách & phát triển), **AIM** (điều phối AI — *chưa triển khai*), **PRV** (quyền riêng tư &
  báo cáo — *phần lớn chưa triển khai*, xem cảnh báo Consent bên dưới).
- **`docs/phan-he-*.md`** là log đối chiếu "thiết kế mới vs. code hiện tại" cho từng phân hệ con, viết **trước
  khi sửa** — mỗi file nêu vấn đề, đối chiếu hạ tầng có sẵn, thiết kế đề xuất, quyết định đã chốt và (nếu đã
  code) log thực thi. **Luôn đọc file `phan-he-*` liên quan trước khi kết luận một bảng/field "còn thiếu"**
  — phần lớn khoảng trống tưởng như bị bỏ sót thực ra đã được bàn và **hoãn có chủ đích** (ví dụ: `consents`
  đầy đủ hoãn tới khi làm PRV, xem `phan-he-to-chuc-quan-he-v2.md` §5 và `phan-he-chien-dich-pilot-v2.md`
  §3.4), không phải thiếu sót cần vá ngay.

## Architecture Overview

### Định danh: `users` / `persons` / `memberships` / `organization_members`

Bốn bảng này cùng trả lời các câu hỏi khác nhau về "một người là ai" — **không gộp, không dùng lẫn**:

| Bảng | Vai trò | Ghi chú |
|---|---|---|
| `users` (`App\Models\User`) | Xác thực (auth-only): email, password, MFA, `status` (`AccountLifecycleStatus`) | PK `bigint`, giữ nguyên (không đổi UUID) |
| `persons` (`App\Models\Person`) | Nhận diện/chủ thể năng lực, tách khỏi tài khoản đăng nhập để phục vụ pseudonymization | PK ULID/UUID; `user_id` **nullable**: người lao động được điều tra có thể không có tài khoản, nên luôn dùng `$person->user?->…` (chưa hỗ trợ multi-account/person) |
| `memberships` (`App\Models\Membership`) | **Nguồn sự thật duy nhất cho access-control**: person–organization–role–position có `effective_from/to` | `role_id` trỏ vào vocabulary cấp bậc nội bộ tổ chức (`owner/admin/manager/member`), KHÔNG phải 8 role hệ thống bên dưới |
| `organization_members` (`Modules\Organization\Models\OrganizationMember`) | Vòng đời vận hành/HR (join → active → offboard, auto-suspend theo `contract_end_date`) | **Read-only ngoài `MembershipSyncService`** — model tự chặn `save()/delete()` trực tiếp để tránh split-brain với `memberships`. Hợp nhất 2 bảng là kế hoạch Phase 2 đã chốt hướng nhưng **chưa lên lịch** (xem `docs/phan-he-tai-khoan-v2.md` §2.4) |

`persons.is_independent` do `MembershipSyncService` tự đồng bộ (true khi không có membership active) — đúng
tinh thần "cá nhân độc lập không cần thuộc tổ chức nào".

### Multi-Tenancy

Dữ liệu nghiệp vụ được scope theo `Organization`. `TenantContext` (`app/Shared/Tenancy/TenantContext.php`)
là static singleton, được hydrate bởi middleware `IdentifyOrganization` (không phải service container), thứ
tự resolve: subdomain → header `X-Organization-ID` → `auth()->user()` → session → fallback super-admin.

- Đường đọc "user thuộc org nào" đang **chuyển tiếp**: mặc định vẫn đọc `users.organization_id`, nhưng có
  thể chuyển sang tra `memberships` active theo `person_id` bằng feature flag
  `config('tenancy.resolve_via_memberships')` (mặc định `false`) — xem `docs/phan-he-tai-khoan-v2.md` §4.
- `app/Foundation/Models/TenantAwareModel.php` — base class cho model nghiệp vụ theo tenant (gộp sẵn
  `SoftDeletes`, `BelongsToOrganization`, `LogsActivity`).
- `app/Shared/Tenancy/OrganizationScope.php` — global scope fail-closed (`WHERE 0=1` nếu context chưa set).
- Lưu ý: có **hai class `Organization`** — `App\Shared\Tenancy\Models\Organization` (gốc, tenant root) và
  `Modules\Organization\Models\Organization extends ...` (mở rộng, dùng cho CRUD backend thật). Đây là chủ
  đích (module mở rộng field nghiệp vụ), không phải trùng lặp cần gộp.

### RBAC — hai vocabulary vai trò độc lập, đừng nhầm

1. **8 "loại tài khoản" cấp hệ thống** (`App\Enums\RoleEnum`: `Individual, OrgManager, TrainingCenter,
   Assessor, BusinessAdmin, SystemAdmin, Regulator, AiAgent`) — gán cho `User` qua Spatie `HasRoles`, **team-
   scoped theo `organization_id`** (`config/permission.php: 'teams' => true`). `config/permissions.php` map
   role → permission (`App\Enums\PermissionEnum`, ~39 permission) — đây cũng là nguồn cấu hình sidebar/module
   hiển thị theo role.
2. **Cấp bậc nội bộ một tổ chức** (`Modules\Organization\Enums\MemberRole`: `owner/admin/manager/member`) —
   trả lời "trong tổ chức X, người này giữ vai trò gì", lưu ở `memberships.role_id`. Không liên quan tới (1).

Gán role hệ thống (1) hiện **không có `effective_from/to`** như `memberships` — nếu cần một vai trò (vd.
`Assessor`) chỉ có hiệu lực trong một đợt/campaign nhất định, cơ chế thời hạn hiện chưa có ở tầng này.

### Module System (NWIDART)

`Modules/` hiện có đúng **13 module** (`modules_statuses.json`), tất cả bật. Danh sách module thương mại đa
ngành trước đây (BusinessProject, Lead, Customer, Employee, Department, Branch, OrgChart, JobTitle,
Marketplace, Recruitment, Leave, Subscription…) **đã bị gỡ bỏ hoàn toàn** trong đợt "cleanup/remove-non-
competency-modules" — nếu thấy tài liệu cũ hoặc code cũ nhắc tới các module này, coi là đã lỗi thời.

| Module | Vai trò | Ánh xạ `mvp.md` |
|---|---|---|
| `Auth` | Đăng ký/đăng nhập, Fortify actions, social login | Module 1 – IAM/Tài khoản |
| `User` | CRUD tài khoản, actions/queries cho `users` | Module 1 – IAM/Tài khoản |
| `Organization` | CRUD tổ chức, `organization_members` (HR/offboarding), settings | Module 1 – IAM/Tổ chức & Quan hệ |
| `Campaign` | `pilot_campaigns`, tiêu chí đủ điều kiện, `campaign_participants` (mời/ghi danh, consent tối giản) | Module 1 – IAM/Chiến dịch Pilot |
| `RoleProfile` | `job_categories` (ISCO-08 phân cấp), `job_positions`, `role_profiles` (có version), `role_profile_tasks/competencies` | Module 2 – CFM/Hồ sơ vị trí |
| `CompetencyFramework` | `competency_frameworks` (tự thân là bảng version), `competency_domains`, `competencies`, `proficiency_levels`, `criteria` | Module 2 – CFM/Cấu trúc năng lực |
| `RulesEngine` | `scoring_rule_families/versions`, `evidence_mappings` — trọng số & công thức chấm điểm, có versioning; mỗi khung năng lực gắn một phiên bản quy tắc (`docs/phan-he-khung-nang-luc-de-an-v1.md`) | Module 2 – CFM/Phiên bản & Quy tắc |
| `Evidence` | `evidences` + file/nguồn/xác minh/state machine/yêu cầu làm rõ/quét bảo mật | Module 3 – EVM (đầy đủ nhất trong toàn hệ thống) |
| `Appraisal` | `appraisal_cycles/assignments/forms/criterion_results` — phiếu chấm điểm đa nguồn (tự đánh giá/quản lý/chuyên gia) theo từng tiêu chí | Module 4 – TWE/Phân hệ Đánh giá (đặt tên `Appraisal` **có chủ đích** để không đụng từ vựng với `Assessment`, xem dưới) |
| `Twin` | `twin_state_nodes` (person+competency), `twin_snapshots` (**bất biến**, chuỗi version qua `predecessor_snapshot_id`), `twin_update_events` | Module 4 – TWE/Snapshot Bất biến |
| `GapAnalysis` | `gap_analyses/items`, `gap_missing_requirements` — so sánh năng lực hiện tại vs `role_profiles` mục tiêu; `development_plans/goals/activities` — kế hoạch học tập (`docs/phan-he-ke-hoach-hoc-tap-v1.md`) | Module 5 – DEV/Gap Analysis |
| `ActivityLog` | Wrapper `spatie/laravel-activitylog`, mở rộng `organization_id/module/action/actor_ip/request_id` | Module 7 – PRV/Audit (một phần) |
| `Assessment` | **Không thuộc mvp.md** — module cũ, khảo sát/chấm điểm mức trưởng thành doanh nghiệp (TDWCF, 5 trụ cột). Giữ lại vì đang chạy, không liên quan tới năng lực cá nhân | — |

**Ba khái niệm "đánh giá" khác nhau — đừng gộp khi đọc/sửa code:**
1. `Modules\Assessment` = khảo sát mức độ trưởng thành **của một tổ chức** (Survey/ScoreRule/Persona/
   MaturityLevel) — sản phẩm cũ, độc lập hoàn toàn với Bản sao số năng lực.
2. `Modules\Appraisal` = phiếu chấm điểm **năng lực cá nhân** theo tiêu chí, thu thập điểm thành phần
   (chưa phải trạng thái cuối).
3. `Evidence → RulesEngine → Twin` = pipeline biến minh chứng + điểm thành phần thành `TwinSnapshot` bất
   biến (T0…Tn) — đây là lõi sản phẩm.

### Menu và quy trình

Menu khai báo trong `config/navigation.php` (nhóm theo việc người dùng làm, không theo module), đọc bởi `App\Support\Navigation`.
Bảng nhóm và quy trình một kỳ số liệu: `docs/phan-nhom-chuc-nang.md`. Không viết mục menu trực tiếp vào Blade.

### Khoảng trống đã biết, có chủ đích (không phải TODO ngầm)

- **Consent**: đã có `consents`/`consent_scopes` cho hồ sơ lao động (`docs/phan-he-ky-bao-cao-ho-so-lao-dong-v1.md`).
  Chưa có `share_grants`; Campaign vẫn dùng `consented_at`/`consent_version` trên `campaign_participants`.
- **Dữ liệu thật của người lao động đang bị chặn** bởi `App\Support\RealDataGate` và `CHECK` trong CSDL — chủ đích.
- **Cohort đa tổ chức**: `pilot_campaigns.organization_id` chỉ nhận một tổ chức chủ trì (hoặc `null` = toàn
  hệ thống) — chưa có bảng nối kiểu `campaign_organizations` cho một đợt có nhiều đơn vị phối hợp cùng lúc.
- **AI Orchestrator (Module 6 – AIM)**: chưa có module nào triển khai (OCR minh chứng, gợi ý ánh xạ, kill-
  switch, human-in-the-loop review).
- **Portal/Dashboard riêng theo vai trò** (Module 7 – PRV) và audit đạt chuẩn "actor + acting_role + purpose
  + result" đầy đủ: `ActivityLog` mới có actor/org/module/action, chưa có `purpose`/`result` tường minh.

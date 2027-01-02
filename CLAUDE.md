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

# Test: chạy trên CSDL riêng <tên>_test, không bao giờ trên CSDL đang dùng (tests/TestCase.php chặn)
php artisan test:database     # tạo lại CSDL test từ CSDL đang dùng; chạy lại sau mỗi lần migrate
php artisan test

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
php artisan sample:candidates                      # điều kiện đầu vào và ứng viên giả lập của MAU-01; --remove để gỡ (gỡ trước pilot-positions)
php artisan sample:open-framework                 # khung mẫu MAU-KHUNG đang hiệu lực để thử trang tra cứu, không nằm trong db:seed; --remove để gỡ
php artisan import:core-framework                 # khung lõi KNL-LOI, gợi ý minh chứng, 3 vị trí từ datafiles/dot-a, dạng nháp; xem docs/dac-ta-dot-a.md
php artisan sample:core-twin                      # 17 người giả lập ở 2 đơn vị cho Bản sao số; --remove để gỡ (gỡ trước pilot-positions)
php artisan sample:upskilling                     # 12 người kho, 3 cơ sở bồi dưỡng, khóa K1–K8, đơn đào tạo nâng cao; chạy sau và gỡ trước sample:core-twin
php artisan import:job-descriptions                # vị trí, bản mô tả công việc và khung từ spec/normalized, dạng nháp; xem docs/chuan-hoa-vtvl-qd1089.md
php artisan periods:remind-deadlines               # nhắc đơn vị sắp tới hạn nộp, chạy tự động 07:30 hằng ngày
php artisan figures:warm                           # tính trước số toàn hệ thống của kỳ chưa chốt, chạy tự động mỗi 10 phút
php artisan accounts:lock-demo                    # khóa 10 tài khoản mẫu @demo.test (--all gồm mọi tài khoản mẫu, xem DemoData); --unlock để mở lại
php artisan user:create-admin <email>              # tạo super-admin hoặc đặt lại mật khẩu; seeder không có mật khẩu mặc định
php artisan sample:previous-period                # kỳ giả lập 2026 đã chốt, để so sánh giữa các kỳ; --remove để gỡ
```

## Sản phẩm & tài liệu nguồn

Đây **không còn** là hệ thống BCOS/CRM đa mục đích của các phiên bản trước. Dự án hiện tại xây dựng
**"Bản sao số năng lực"** (competency digital twin) — biểu diễn số có cấu trúc, có phiên bản, không ghi đè
lịch sử, về trạng thái năng lực của một cá nhân tại từng thời điểm (T0…Tn), dựa trên minh chứng truy xuất
được nguồn gốc. Phạm vi bám theo Đề án phát triển nguồn nhân lực tỉnh Phú Thọ: phân hệ nào ứng với nhiệm vụ nào, phần nào đã bỏ
vì ngoài Đề án, xem `docs/doi-chieu-de-an.md`. **Đọc file đó trước khi thêm phân hệ mới.**

- **`mvp.md`** (gốc repo) là bản thiết kế chủ — chia hệ thống thành 7 module nghiệp vụ: **IAM** (tài khoản
  & tổ chức), **CFM** (khung năng lực), **EVM** (minh chứng), **TWE** (động cơ Bản sao số), **DEV** (phân
  tích khoảng cách & phát triển), **AIM** (điều phối AI — *chưa triển khai*), **PRV** (quyền riêng tư &
  báo cáo — *phần lớn chưa triển khai*, xem cảnh báo Consent bên dưới).
- **`docs/phan-he-*.md`** là log đối chiếu "thiết kế mới vs. code hiện tại" cho từng phân hệ con, viết **trước
  khi sửa** — mỗi file nêu vấn đề, đối chiếu hạ tầng có sẵn, thiết kế đề xuất, quyết định đã chốt và (nếu đã
  code) log thực thi. **Luôn đọc file `phan-he-*` liên quan trước khi kết luận một bảng/field "còn thiếu"**
  — phần lớn khoảng trống tưởng như bị bỏ sót thực ra đã được bàn và **hoãn có chủ đích** (ví dụ: `consents`
  đầy đủ hoãn tới khi làm PRV, xem `phan-he-to-chuc-quan-he-v2.md` §5), không phải thiếu sót cần vá ngay.

## Architecture Overview

### Định danh: `users` / `persons` / `memberships` / `organization_members`

Bốn bảng này cùng trả lời các câu hỏi khác nhau về "một người là ai" — **không gộp, không dùng lẫn**:

| Bảng | Vai trò | Ghi chú |
|---|---|---|
| `users` (`App\Models\User`) | Xác thực (auth-only): email, password, `status` (`AccountLifecycleStatus`) | PK `bigint`, giữ nguyên (không đổi UUID) |
| `persons` (`App\Models\Person`) | Nhận diện/chủ thể năng lực, tách khỏi tài khoản đăng nhập để phục vụ pseudonymization | PK ULID/UUID; `user_id` **nullable**: người lao động được điều tra có thể không có tài khoản, nên luôn dùng `$person->user?->…` (chưa hỗ trợ multi-account/person) |
| `memberships` (`App\Models\Membership`) | **Nguồn sự thật duy nhất cho access-control**: person–organization–role–position có `effective_from/to` | `role_id` trỏ vào vocabulary cấp bậc nội bộ tổ chức (`owner/admin/manager/member`), KHÔNG phải 8 role hệ thống bên dưới |
| `organization_members` (`Modules\Organization\Models\OrganizationMember`) | Vòng đời vận hành/HR (join → active → offboard, auto-suspend theo `contract_end_date`) | **Read-only ngoài `MembershipSyncService`** — model tự chặn `save()/delete()` trực tiếp để tránh split-brain với `memberships`. Hợp nhất 2 bảng là kế hoạch Phase 2 đã chốt hướng nhưng **chưa lên lịch** (xem `docs/phan-he-tai-khoan-v2.md` §2.4) |

`persons.is_independent` do `MembershipSyncService` tự đồng bộ (true khi không có membership active) — đúng
tinh thần "cá nhân độc lập không cần thuộc tổ chức nào".

Một tài khoản kiêm được nhiều vai ở (1) trong cùng đơn vị (`RoleEnum::combinable()`); đọc, ghi vai qua `Modules\User\Support\SystemRoles`, không `syncRoles` trực tiếp.

### Phạm vi quản lý

Quyền quản lý (`cfm.full`, `twin.manage`, `appraisal.manage`, `gap_dev.manage`…) chỉ có tác dụng trong đơn vị của tài khoản: policy gọi `$user->managesOrganization($id)`,
không so `current_organization_id`. Danh sách và API xem hết đơn vị chỉ khi `AreaScope::allOrganizations($user)` (super-admin). Đừng dùng `can('cfm.full')` để suy ra "xem mọi đơn vị".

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
`Assessor`) chỉ có hiệu lực trong một đợt nhất định, cơ chế thời hạn hiện chưa có ở tầng này.

### Module System (NWIDART)

`Modules/` hiện có đúng **11 module** (`modules_statuses.json`), tất cả bật. Danh sách module thương mại đa
ngành trước đây (BusinessProject, Lead, Customer, Employee, Department, Branch, OrgChart, JobTitle,
Marketplace, Recruitment, Leave, Subscription…) **đã bị gỡ bỏ hoàn toàn** trong đợt "cleanup/remove-non-
competency-modules" — nếu thấy tài liệu cũ hoặc code cũ nhắc tới các module này, coi là đã lỗi thời.

| Module | Vai trò | Ánh xạ `mvp.md` |
|---|---|---|
| `Auth` | Đăng ký/đăng nhập, Fortify actions, social login | Module 1 – IAM/Tài khoản |
| `User` | CRUD tài khoản, actions/queries cho `users` | Module 1 – IAM/Tài khoản |
| `Organization` | CRUD tổ chức, `organization_members` (HR/offboarding), `MembershipSyncService`, settings | Module 1 – IAM/Tổ chức & Quan hệ |
| `RoleProfile` | `job_categories` (ISCO-08 phân cấp), `job_positions`, `role_profiles` (có version), `role_profile_tasks/competencies` | Module 2 – CFM/Hồ sơ vị trí |
| `CompetencyFramework` | `competency_frameworks` (tự thân là bảng version, duyệt hai người, khóa bằng trigger khi không còn là nháp), `competency_domains`, `competencies` (= Bộ chuẩn, `open_code` bất biến, `code` chỉ để hiển thị), `skills`, `skill_versions`, `proficiency_levels`, `criteria`; nhập/xuất và API tra cứu: `docs/phan-he-khung-nang-luc-mo-v1.md` | Module 2 – CFM/Cấu trúc năng lực |
| `RulesEngine` | `scoring_rule_families/versions`, `evidence_mappings` — trọng số & công thức chấm điểm, có versioning; mỗi khung năng lực gắn một phiên bản quy tắc (`docs/phan-he-khung-nang-luc-de-an-v1.md`); không có màn hình, đổi trọng số bằng `RulesEngineDatabaseSeeder` | Module 2 – CFM/Phiên bản & Quy tắc |
| `Evidence` | `evidences` + file/nguồn/xác minh/state machine/yêu cầu làm rõ/quét bảo mật | Module 3 – EVM (đầy đủ nhất trong toàn hệ thống) |
| `Appraisal` | `appraisal_cycles/assignments/forms/criterion_results` — phiếu chấm điểm đa nguồn (tự đánh giá/quản lý/chuyên gia) theo từng tiêu chí | Module 4 – TWE/Phân hệ Đánh giá |
| `Twin` | `twin_state_nodes` (person+competency), `twin_snapshots` (**bất biến**, chuỗi version qua `predecessor_snapshot_id`), `twin_update_events` | Module 4 – TWE/Snapshot Bất biến |
| `GapAnalysis` | `gap_analyses/items`, `gap_missing_requirements` — so sánh năng lực hiện tại vs `role_profiles` mục tiêu | Module 5 – DEV/Gap Analysis |
| `ActivityLog` | Wrapper `spatie/laravel-activitylog`, mở rộng `organization_id/module/action/actor_ip/request_id` | Module 7 – PRV/Audit (một phần) |

**Hai khái niệm "đánh giá" khác nhau — đừng gộp khi đọc/sửa code:**
1. `Modules\Appraisal` = phiếu chấm điểm **năng lực cá nhân** theo tiêu chí, thu thập điểm thành phần
   (chưa phải trạng thái cuối).
2. `Evidence → RulesEngine → Twin` = pipeline biến minh chứng + điểm thành phần thành `TwinSnapshot` bất
   biến (T0…Tn) — đây là lõi sản phẩm.

### Cấu trúc bảng: file JSON nguồn

`render_migration_file.json` và `render_extension_file.json` (gốc repo) là nguồn sinh `database/migrations/generated` và `extensions`. Bỏ một bảng
thì gỡ ở cả JSON, file migration đã sinh, và thêm migration xóa bảng cho máy đã cài. Cài mới: `php artisan migration:generate --fresh --seed`
(**xóa sạch CSDL**), không dùng `migrate` trên CSDL trắng. `CHECK` không ghi được trong JSON: đặt ở migration của module, thêm riêng, không lồng
trong điều kiện "cột chưa có". Trigger khóa kỳ đã chốt cũng vậy: bảng mới
có `period_id` phải thêm trigger (`docs/phan-he-ky-bao-cao-ho-so-lao-dong-v1.md`). Giờ lưu trong CSDL là giờ Việt Nam. Sau `php artisan migration:sync` xem lại diff, nhất là cột khai bằng hằng số hoặc hàm phụ.

### Hồ sơ lao động và người đã gộp

Số tổng hợp chỉ đếm hồ sơ đã xác nhận, mỗi người một lần: dùng `LaborProfile::counted()`, không tự đếm. Kỳ đã chốt đọc qua `PublishedFigures`.
Tìm dữ liệu của một người bằng `Person::groupOf($id)` hoặc `$person->owns($id)`, không so `person_id` trực tiếp: người đó có thể có dòng đã gộp. Luật: `docs/thiet-ke-buoc-2.md`.

### Đồng ý và đơn vị của dữ liệu năng lực

Minh chứng, phiếu đánh giá, Bản sao số, khoảng cách đều thuộc một người **và** một đơn vị (`evidences.organization_id`, `twin_state_nodes.organization_id`).
Ghi thì gọi `TwinConsent::assert()`, danh sách dùng `TwinConsent::limit()` hoặc scope `consented()`, trang xem kiểm ở controller (không ở policy, vì `Gate::before` bỏ qua policy).
Người đã gộp: mỗi dòng cần đồng ý của chính dòng đó. Cờ `is_synthetic` do model tự suy từ người và đơn vị, không gán từ request; tạo người hoặc đơn vị mẫu thì gọi `markSynthetic()`.

### Minh chứng và đợt đánh giá

Năng lực mà người nộp chọn (`SubmissionGuide`, theo hồ sơ vị trí đang giữ) chỉ là ánh xạ nháp, người xác minh đồng ý mới dùng để chấm.
Xác minh, đồng ý tiêu chí, hỏi thêm đều làm ở trang chi tiết minh chứng; hàng chờ chỉ là danh sách. Câu "dùng để chấm được không" chỉ viết ở `EvidenceReview::standing()`.
Nộp thay chỉ khi đơn vị bật ở "Cài đặt đơn vị" (`EvidenceSubmissionPolicy`); người nộp thay không bao giờ xác minh được. Mọi chỗ nhận tệp minh chứng dùng rule `SafeEvidenceFile`; không dùng ClamAV (đã quyết).
`evidences.description` (minh chứng cho thấy điều gì) bắt buộc khi nộp, dòng cũ có thể trống. In tiêu chí bằng `<x-criterion-text>`.
Biểu mẫu: chọn có tìm kiếm dùng `select.ts-init`, chọn ngày dùng `input.fp-init` (giới hạn bằng `data-min-date`, `data-max-date`), đặt `<x-form-widgets />` một lần trong trang; không dùng `type="date"`.
Trạng thái đợt đánh giá suy từ các phiếu bằng `AppraisalCycle::refreshStatus()`, gọi sau khi giao, xóa phân công, chốt hoặc hủy phiếu.
Trang của đợt là `appraisal-cycles/{id}/edit` (tiến độ, giao việc, kết quả; không còn trang giám sát riêng). Đi một mạch: đợt → người trong đợt (`subjects/{person}`) → phiếu; chốt hoặc hủy phiếu thì về lại người đó. Tiến độ và "việc tiếp theo" chỉ viết ở `CycleProgress` (đếm bằng SQL)
và `FormStanding`; nhóm và thứ tự từng người ở `CyclePeople`; ai giao được, ai chấm được ở `CycleCandidates`; kết quả của đợt ở `CycleResults::scoredIn()`. Giao việc trên màn hình qua `AssignAssessorsAction`.
Danh sách dài dùng Tabulator phân trang từ máy chủ: trang có sẵn bảng Blade thì thêm `data-list-table` (`list-table.js`, như trang Bản sao số), không thì viết API riêng (`appraisal-cycle-index.js`). Không nạp quan hệ của từng dòng để đếm.
Không còn cụm tải ảnh dùng chung (Media Library, Jodit); tệp duy nhất người dùng nộp là tệp minh chứng.

### Màn hình Bản sao số

Cấp độ chỉ viết bằng `ProficiencyScale::text()` ("Thành thạo (3/5)"); mã L1–L5 chỉ dùng trong file nhập xuất và API, T0…Tn chỉ dùng trong tài liệu thiết kế, không hiện trên giao diện.
Danh sách, trang chi tiết và "Bản sao số của tôi" đều lấy từ `TwinOverview` (theo người, chỉ so năng lực bắt buộc). Kết luận đạt hay thiếu chỉ tính ở
`GapCategory::classify()`, dùng chung với `RunGapAnalysisAction`; không so cấp độ trực tiếp trong Blade.

### Tổng hợp khoảng cách và đơn nâng cao

Không có trang phân tích khoảng cách từng người: xem ở Bản sao số. `RunGapAnalysisAction` chỉ chạy khi lập bản tổng hợp (và lệnh mẫu); `gap_analyses` là dữ liệu của bản tổng hợp.
Số của bản tổng hợp chỉ đưa ra qua `GapSummaryTable`, ô ẩn là `null` (trong Blade đừng viết `?? 0`). Hạn mức đặt đơn chỉ tính ở `UpskillingOrders::quotas()`.
Danh tính học viên không được tới cơ sở đào tạo, kể cả qua thông báo hay nhật ký. Luật: `docs/dac-ta-dot-b.md`.

### Chỉ số

Công thức chỉ ở `IndicatorFormulas`; số thật ở `IndicatorCalculator` và `indicator_values`, chỉ đưa ra ngoài qua `IndicatorBoard`. Lưu lúc chốt kỳ kèm độ phủ và
trạng thái `tracking`/`approved`; báo cáo tải về chỉ lấy `approved`. HPI06, 07, 09 tính trên lực lượng lao động. Luật: `docs/de-xuat-dot-c.md` mục 6, 7.

### Nhật ký

Thao tác đổi dữ liệu, xem hoặc tải dữ liệu nhạy cảm ghi bằng `ActivityLogger::record()` trong cùng `DB::transaction`: không ghi được thì hoàn tác. Gọi ngoài giao dịch bị ném lỗi,
cả khi chạy test. `ActivityLogger::log()` nuốt lỗi, chỉ dùng cho đăng nhập, bị từ chối quyền, xem trước file. Đọc nhật ký ở bất kỳ đâu phải qua `ActivityLog::readableBy($user)`.

### Khóa kỳ khi ghi, kỳ mẫu, làm tròn

Ghi số liệu của kỳ: `PeriodLock::forWriting()` (khóa chia sẻ), thao tác hàng loạt dùng `PeriodLock::forUnit()`; chỉ gửi duyệt, chốt, nộp và đặt đơn mới `lockForUpdate` dòng kỳ.
Kỳ `MOCK-*` đã chốt cũng bị trigger khóa; lệnh gỡ mẫu bọc trong `SamplePeriods::unlocked()`. Số người của kỳ chưa chốt đưa cho người ngoài đơn vị phải qua `OpenPeriodEstimate`
(làm tròn 5, có nhãn). `TestCase` tắt làm tròn; test cần thì tự bật. Không làm MFA (đã quyết). Luật: `docs/de-xuat-chang-d.md` mục 0.

### Chịu tải

Trong giao dịch không đụng tới `Cache` (bộ đệm nằm trong CSDL, khóa của nó làm người đang đăng nhập phải chờ) và không `UPDATE` theo điều kiện khi có thể không khớp dòng nào: tìm id trước rồi sửa theo khóa chính.
Số toàn hệ thống của kỳ chưa chốt trên trang xem lấy qua `SystemFigures`/`SharedFigures` (chỉ chứa số toàn hệ thống đã ẩn nhóm nhỏ, không bao giờ chứa số của một đơn vị; số cũ trả ngay, tính lại sau khi trả trang); đặt đơn, chốt kỳ thì tính từ hồ sơ.
Ghi hàng loạt thì bọc `BatchMemo::during()` để danh mục và đồng ý chỉ đọc một lần. Thử tải: `tests/load/README.md`.

### Menu và quy trình

Menu khai báo trong `config/navigation.php` (nhóm theo việc người dùng làm, không theo module), đọc bởi `App\Support\Navigation`.
Tên nơi triển khai (toàn tỉnh, Sở…) lấy qua `App\Support\Wording`, không viết thẳng. Gán vị trí cho người trong đơn vị chỉ qua `MembershipSyncService::assignPosition()`, không dùng `join()`.
Bảng nhóm, quy trình một kỳ số liệu (`PeriodFlow`) và quy trình đánh giá năng lực (`AssessmentFlow`): `docs/phan-nhom-chuc-nang.md`. Không viết mục menu trực tiếp vào Blade.

### Khoảng trống đã biết, có chủ đích (không phải TODO ngầm)

- **Consent**: đã có `consents`/`consent_scopes` cho hồ sơ lao động (`docs/phan-he-ky-bao-cao-ho-so-lao-dong-v1.md`) và, ký riêng, cho Bản sao số.
  Chưa có `share_grants`.
- **Dữ liệu thật của người lao động đang bị chặn** bởi `App\Support\RealDataGate` và `CHECK` trong CSDL — chủ đích.
- **AI Orchestrator (Module 6 – AIM)**: chưa có module nào triển khai (OCR minh chứng, gợi ý ánh xạ, kill-
  switch, human-in-the-loop review).
- **Portal/Dashboard riêng theo vai trò** (Module 7 – PRV) và audit đạt chuẩn "actor + acting_role + purpose
  + result" đầy đủ: `ActivityLog` mới có actor/org/module/action, chưa có `purpose`/`result` tường minh.

<?php

namespace Modules\DecisionLog\Database\Seeders;

use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Modules\DecisionLog\Actions\CreateOpenDecisionAction;

/**
 * Nạp toàn bộ Open Decision Register từ spec/thuchoc/GAP_ANALYSIS_v1.0.md §2.2
 * (§2.2.1 hệ thống + §2.2.2 IAM + §2.2.3 COMP = 35 mục, trong đó 8 mục thuộc
 * priority_band=sprint_0). Idempotent (CreateOpenDecisionAction dùng updateOrCreate
 * theo `code`). Chạy dưới tenant "system" (is_system=true) — đúng quy ước
 * SystemOrganizationSeeder cho dữ liệu nội bộ THUCHOCVN, không thuộc tenant khách hàng.
 */
class OpenDecisionRegisterSeeder extends Seeder
{
    public function run(): void
    {
        $systemOrg = Organization::withoutGlobalScopes()->system()->first();

        if (! $systemOrg) {
            $this->command?->warn('  Chưa có tổ chức hệ thống (is_system=true) — chạy SystemOrganizationSeeder trước.');
            return;
        }

        TenantContext::set($systemOrg);

        $action = app(CreateOpenDecisionAction::class);

        foreach ($this->items() as $item) {
            $action->handle($systemOrg->id, $item);
        }

        $this->command?->info('  ✓ Open Decision Register: ' . count($this->items()) . ' mục (8 Sprint-0).');
    }

    /** @return array<int, array<string,mixed>> */
    private function items(): array
    {
        $doc = 'spec/thuchoc/GAP_ANALYSIS_v1.0.md';

        return [
            // ── §2.2.1 — Open decisions cấp hệ thống (Technical System Description §21) ──
            [
                'code' => 'OPEN-01', 'register_source' => 'system',
                'question' => 'Frontend: Laravel Blade/Livewire hay SPA?',
                'options' => ['(a) Blade/Livewire (giữ nguyên)', '(b) SPA (Vue/React) tách API'],
                'owner_label' => 'Tech Lead', 'deadline_label' => 'Sprint 0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'Toàn bộ UI mới của TCD/TICF/Identity',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-02', 'register_source' => 'system',
                'question' => 'Database production: PostgreSQL hay MySQL?',
                'options' => ['(a) PostgreSQL (JSON/array tốt hơn cho competency versioning)', '(b) MySQL (đồng bộ với CHECK constraint đang dùng ở Employee/Branch)'],
                'owner_label' => 'Tech Lead/Data', 'deadline_label' => 'Sprint 0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'ORG-01, TCD-02 (thiết kế bảng version)',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-03', 'register_source' => 'system',
                'question' => 'Consulting OS và nền tảng khách hàng dùng chung codebase/DB đến giai đoạn nào?',
                'options' => ['(a) Chung đến hết MVP', '(b) Tách ngay từ Sprint 0'],
                'owner_label' => 'PO/Architect', 'deadline_label' => 'Sprint 0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'Ranh giới tenant isolation cho mọi module mới',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-04', 'register_source' => 'system',
                'question' => 'Permission catalog & dữ liệu nhạy cảm theo persona (↔ OPEN-IAM-06, chốt 1 lần).',
                'options' => ['(a) Catalog tĩnh trong config/permissions.php (mở rộng)', '(b) Catalog động có bảng riêng'],
                'owner_label' => 'PO/BA/Security', 'deadline_label' => 'Trước dev IAM', 'priority_band' => 'phase_1',
                'blocked_work_items' => 'RBAC-01, RBAC-02',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-05', 'register_source' => 'system',
                'question' => 'Evidence retention, consent và quyền phản hồi (↔ OPEN-IAM-08, chốt 1 lần).',
                'options' => ['(a) Retention cố định theo loại dữ liệu', '(b) Retention theo hợp đồng từng tenant'],
                'owner_label' => 'PO/Legal/Customer', 'deadline_label' => 'Trước pilot', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'ID-07 (retention/soft-delete Person/Assignment), TCD-07 (evidence rule)',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-06', 'register_source' => 'system',
                'question' => 'Scoring policy & calibration threshold cho use case đầu tiên?',
                'options' => ['(a) Method Council tự quyết', '(b) Pilot với khách hàng rồi hiệu chuẩn'],
                'owner_label' => 'Method Council', 'deadline_label' => 'Trước WDT', 'priority_band' => 'sau_core',
                'blocked_work_items' => 'Ngoài phạm vi trực tiếp (TCMS/WDT); chặn TCD-04 gián tiếp',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-07', 'register_source' => 'system',
                'question' => 'AI provider/data-processing terms & budget?',
                'options' => ['(a) OpenAI qua AI Gateway', '(b) Multi-provider ngay từ đầu'],
                'owner_label' => 'PO/Tech/Finance', 'deadline_label' => 'Trước AI gateway', 'priority_band' => 'sau_core',
                'blocked_work_items' => 'Ngoài phạm vi trực tiếp tài liệu này',
                'source_doc_ref' => "$doc §2.2.1",
            ],
            [
                'code' => 'OPEN-08', 'register_source' => 'system',
                'question' => 'SLA/RPO/RTO thương mại?',
                'options' => ['(a) Giữ RPO 24h/RTO 8h như PROPOSED (Technical System Description §16.2)', '(b) Nâng cấp theo yêu cầu khách hàng'],
                'owner_label' => 'PO/Operations', 'deadline_label' => 'Trước hợp đồng', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'Ngoài phạm vi trực tiếp tài liệu này',
                'source_doc_ref' => "$doc §2.2.1",
            ],

            // ── §2.2.2 — Open decisions IAM (SRS-01 §20) ──
            [
                'code' => 'OPEN-IAM-01', 'register_source' => 'iam',
                'question' => 'Một account dùng nhiều tenant hay account riêng từng tenant?',
                'options' => ['(a) 1 account — nhiều tenant (cần bảng liên kết)', '(b) Account riêng từng tenant'],
                'owner_label' => 'PO/Tech/Security', 'deadline_label' => 'Trước data model', 'priority_band' => 'phase_1',
                'blocked_work_items' => 'ID-01, ID-06 (migration Person/Assignment)',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-02', 'register_source' => 'iam',
                'question' => 'Email/password có đủ cho pilot hay bắt buộc SSO?',
                'options' => ['(a) Email/password đủ (Fortify hiện tại)', '(b) Bắt buộc SSO OIDC/SAML'],
                'owner_label' => 'PO/Customer/Tech', 'deadline_label' => 'Trước auth build', 'priority_band' => 'phase_1',
                'blocked_work_items' => 'AUTH-01, AUTH-02',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-03', 'register_source' => 'iam',
                'question' => 'MFA áp dụng cho role/action nào ngoài admin?',
                'options' => ['(a) Chỉ System Admin', '(b) Mọi role có quyền export/quản trị nhạy cảm'],
                'owner_label' => 'Security/PO', 'deadline_label' => 'Trước UAT', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'AUTH-03',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-04', 'register_source' => 'iam',
                'question' => 'Person unique key và rule chống trùng?',
                'options' => ['(a) Match theo email+phone', '(b) Match theo national_id/tax_code'],
                'owner_label' => 'Data/HR/PO', 'deadline_label' => 'Trước import', 'priority_band' => 'phase_1',
                'blocked_work_items' => 'ID-02, OPS-01',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-05', 'register_source' => 'iam',
                'question' => 'Cho phép nhiều primary assignment hay không?',
                'options' => ['(a) Không, luôn 1 primary', '(b) Cho phép nếu có policy override'],
                'owner_label' => 'Method/HR', 'deadline_label' => 'Trước assignment', 'priority_band' => 'phase_1',
                'blocked_work_items' => 'ID-03, ID-04',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-06', 'register_source' => 'iam',
                'question' => 'Permission catalog và sensitive-field matrix cuối cùng (↔ OPEN-04, chốt 1 lần).',
                'options' => ['(a) Catalog theo module hiện tại (PermissionEnum) mở rộng', '(b) Catalog theo resource/action/constraint mới hoàn toàn'],
                'owner_label' => 'BA/Security/PO', 'deadline_label' => 'Sprint IAM-0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'RBAC-01, RBAC-02',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-07', 'register_source' => 'iam',
                'question' => 'Two-person approval cho role/export/policy nào?',
                'options' => ['(a) Chỉ role System Admin/Org Admin', "(b) Mọi role có sensitivity=high"],
                'owner_label' => 'PO/Security', 'deadline_label' => 'Sprint IAM-0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'RBAC-03',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-08', 'register_source' => 'iam',
                'question' => 'Retention từng entity và legal hold process (↔ OPEN-05, chốt 1 lần).',
                'options' => ['(a) Retention class cố định per-entity', '(b) Retention theo hợp đồng'],
                'owner_label' => 'PO/Legal/Customer', 'deadline_label' => 'Trước pilot', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'ID-07',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-09', 'register_source' => 'iam',
                'question' => 'Access review cadence và inactive-account threshold?',
                'options' => ['(a) 90 ngày', '(b) Theo policy tenant'],
                'owner_label' => 'Security/Ops', 'deadline_label' => 'Trước production', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'RBAC-04',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-10', 'register_source' => 'iam',
                'question' => 'System Admin visibility và break-glass procedure?',
                'options' => ['(a) Không mặc định đọc dữ liệu nhạy cảm, có break-glass có audit riêng', '(b) Full visibility, mọi truy cập bị audit chi tiết'],
                'owner_label' => 'Security/Tech', 'deadline_label' => 'Trước production', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'AUTH-03, OPS-03',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-11', 'register_source' => 'iam',
                'question' => 'Import partial-commit có được phép? Threshold bao nhiêu?',
                'options' => ['(a) All-or-nothing', '(b) Partial commit nếu lỗi < X%'],
                'owner_label' => 'Data/Customer', 'deadline_label' => 'Trước migration', 'priority_band' => 'phase_1',
                'blocked_work_items' => 'OPS-01',
                'source_doc_ref' => "$doc §2.2.2",
            ],
            [
                'code' => 'OPEN-IAM-12', 'register_source' => 'iam',
                'question' => 'SLA xử lý correction/data subject request?',
                'options' => ['(a) 30 ngày', '(b) Theo luật hiện hành (PDPA-tương-đương)'],
                'owner_label' => 'PO/Ops/Legal', 'deadline_label' => 'Trước hợp đồng', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'ID-05',
                'source_doc_ref' => "$doc §2.2.2",
            ],

            // ── §2.2.3 — Open decisions Competency/Framework (SRS-02 §20) ──
            [
                'code' => 'OPEN-COMP-01', 'register_source' => 'comp',
                'question' => 'Namespace và cơ quan cấp mã cho core/industry/tenant?',
                'options' => ["(a) Namespace 3 tầng cố định (CORE.*, IND.*, ORG.*)", '(b) Namespace tự do có validate uniqueness'],
                'owner_label' => 'Method/Data/Tech', 'deadline_label' => 'COMP-0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'TCD-01, TCD-02',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-02', 'register_source' => 'comp',
                'question' => 'Canonical language là tiếng Việt; chính sách bản dịch/approval thế nào?',
                'options' => ['(a) Chỉ tiếng Việt ở MVP, đa ngữ là FUTURE', '(b) Song ngữ ngay từ đầu'],
                'owner_label' => 'PO/Method', 'deadline_label' => 'COMP-0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'TCD-09',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-03', 'register_source' => 'comp',
                'question' => 'TCD Core chỉ dùng 1 scale 5 mức hay cho phép scale riêng theo competency?',
                'options' => ['(a) 1 scale 5 mức cố định cho toàn TCD Core', '(b) Scale riêng cho package được phê duyệt'],
                'owner_label' => 'Method/PO', 'deadline_label' => 'Trước data model', 'priority_band' => 'phase_2',
                'blocked_work_items' => 'TCD-03, TCD-04',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-04', 'register_source' => 'comp',
                'question' => 'Tolerance tổng weight và cách xử lý mapping optional?',
                'options' => ['(a) Tolerance ±2%', '(b) Tolerance theo policy từng role profile'],
                'owner_label' => 'Method/BA', 'deadline_label' => 'Trước role profile', 'priority_band' => 'phase_2',
                'blocked_work_items' => 'TICF-03',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-05', 'register_source' => 'comp',
                'question' => 'Mức completeness tối thiểu để Draft→Review/Pilot/Approved?',
                'options' => ['(a) 100% field bắt buộc + ≥1 indicator/level', '(b) Threshold theo config'],
                'owner_label' => 'Method/QA', 'deadline_label' => 'Trước workflow', 'priority_band' => 'phase_2',
                'blocked_work_items' => 'GOV-03',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-06', 'register_source' => 'comp',
                'question' => 'Approval: một người, hai người hay hội đồng theo loại object?',
                'options' => ['(a) 1 người cho Draft→Review, 2 người cho →Approved', '(b) Hội đồng (Method Council) cho mọi object Core'],
                'owner_label' => 'PO/Method', 'deadline_label' => 'COMP-0', 'priority_band' => 'sprint_0',
                'blocked_work_items' => 'GOV-03, GOV-04',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-07', 'register_source' => 'comp',
                'question' => 'Field tenant được override và field nào bị khóa?',
                'options' => ['(a) Cho override mức độ yêu cầu (min/target/weight), khóa định nghĩa/indicator', '(b) Cho override rộng hơn theo whitelist config'],
                'owner_label' => 'Method/Security', 'deadline_label' => 'Trước inheritance', 'priority_band' => 'phase_2',
                'blocked_work_items' => 'GOV-01',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-08', 'register_source' => 'comp',
                'question' => 'Policy license/visibility cho core, customer-derived và external mapping?',
                'options' => ['(a) Core = public trong tenant đã mua', '(b) Theo license matrix riêng từng package'],
                'owner_label' => 'PO/Legal', 'deadline_label' => 'Trước pilot', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'GOV-06',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-09', 'register_source' => 'comp',
                'question' => 'Breaking-change classification và transition window?',
                'options' => ['(a) Breaking = đổi min_level/target_level/removed field, window 30 ngày', '(b) Theo semver-like policy'],
                'owner_label' => 'Tech/Data/Method', 'deadline_label' => 'Trước publish', 'priority_band' => 'phase_2',
                'blocked_work_items' => 'GOV-02',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-10', 'register_source' => 'comp',
                'question' => 'NFR scale thực tế theo số ngành/tenant/role profile?',
                'options' => ['(a) Benchmark theo giả định Technical System Description §15.1 (≤10 tenant pilot)', '(b) Benchmark riêng cho TCD/TICF (số lớn hơn dự kiến)'],
                'owner_label' => 'PO/Tech', 'deadline_label' => 'Trước benchmark', 'priority_band' => 'sau_core',
                'blocked_work_items' => 'Ngoài phạm vi trực tiếp — ảnh hưởng NFR §4.7',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-11', 'register_source' => 'comp',
                'question' => 'Source monitoring thủ công hay bán tự động ở MVP?',
                'options' => ['(a) Thủ công (Method Owner theo dõi source cập nhật)', "(b) Job tự động cảnh báo source.version_stale"],
                'owner_label' => 'Method/Ops', 'deadline_label' => 'Trước vận hành', 'priority_band' => 'sau_core',
                'blocked_work_items' => 'GOV-02',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-12', 'register_source' => 'comp',
                'question' => 'AI suggestion được bật ở giai đoạn nào và model governance reference?',
                'options' => ['(a) Sau khi core TCD/TICF ổn định (Phase 2.5+)', '(b) Ngay từ Phase 2 với guardrail chặt'],
                'owner_label' => 'PO/AI/Security', 'deadline_label' => 'Sau core build', 'priority_band' => 'sau_core',
                'blocked_work_items' => 'Ngoài phạm vi trực tiếp tài liệu này',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-13', 'register_source' => 'comp',
                'question' => 'Format customer-safe export và watermark/license note?',
                'options' => ['(a) PDF/JSON có watermark cố định', '(b) Theo template riêng từng khách hàng'],
                'owner_label' => 'PO/Sales/Legal', 'deadline_label' => 'Trước demo', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'OPS-TCD-03',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-14', 'register_source' => 'comp',
                'question' => 'Ai sở hữu/tái sử dụng competency tùy biến do khách hàng đóng góp?',
                'options' => ['(a) THUCHOCVN sở hữu, có thể đưa vào Core sau ẩn danh', '(b) Khách hàng giữ quyền sở hữu riêng, không tái sử dụng'],
                'owner_label' => 'PO/Legal/Customer', 'deadline_label' => 'Trước hợp đồng pilot', 'priority_band' => 'before_pilot',
                'blocked_work_items' => 'GOV-01, GOV-06',
                'source_doc_ref' => "$doc §2.2.3",
            ],
            [
                'code' => 'OPEN-COMP-15', 'register_source' => 'comp',
                'question' => "Số phận dài hạn của job_titles (catalog HR hiện tại) khi có job_roles/taxonomy TICF: giữ song song hay hợp nhất?",
                'options' => [
                    '(a) [đề xuất] Giữ job_titles cho payroll/HR nội bộ, thêm bảng ánh xạ job_title_id ↔ job_role_id (nullable, optional) khi tenant áp dụng TICF',
                    '(b) Hợp nhất hoàn toàn, migrate job_titles thành job_roles cấp thấp nhất',
                ],
                'owner_label' => 'PO/Method/Tech', 'deadline_label' => 'Trước Phase 2 (TICF taxonomy)', 'priority_band' => 'phase_2',
                'blocked_work_items' => 'TICF-01, TICF-02',
                'source_doc_ref' => "$doc §2.2.3",
            ],
        ];
    }
}

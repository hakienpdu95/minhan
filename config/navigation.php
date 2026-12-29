<?php

use App\Models\User;
use App\Support\AreaScope;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Campaign\Models\PilotCampaign;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\Evidence\Models\Evidence;
use Modules\GapAnalysis\Models\DevelopmentPlan;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\Organization\Models\Organization;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\Twin\Models\TwinStateNode;

return [
    // Khung năng lực, quy tắc chấm điểm, chiến dịch, minh chứng, đánh giá, Bản sao số, phân tích khoảng cách: thuộc Giai đoạn 2 của Đề án.
    // Chỉ ẩn khỏi menu; đường dẫn, quyền và dữ liệu vẫn giữ nguyên.
    'show_phase_two' => env('SHOW_PHASE_TWO_MENU', false),

    /*
     * Nhóm menu, xem docs/phan-nhom-chuc-nang.md. Thứ tự trong nhóm là thứ tự làm việc. App\Support\Navigation đọc file này.
     *
     * Điều kiện hiện của một mục (không ghi gì = ai cũng thấy). Đây chỉ là ẩn/hiện, quyền thật do route và policy chặn:
     *   permissions  có một trong các quyền, hoặc là super-admin
     *   policy       [hành động, model]
     *   when         [lớp, phương thức tĩnh nhận User]
     *   phase        2 = chỉ hiện khi bật show_phase_two
     * step = tên bước trong thanh quy trình ở đầu các trang của nhóm 'data'; mục không có step chỉ hiện ở menu.
     */
    'groups' => [
        'overview' => [
            'label' => 'Tổng quan',
            'items' => [
                ['label' => 'Dashboard', 'route' => 'backend.dashboard',
                    'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                ['label' => 'Trang điều hành', 'route' => 'backend.executive-dashboard.index', 'permissions' => ['labor.statistics'],
                    'icon' => 'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'],
                ['label' => 'Thông báo', 'route' => 'backend.notifications.index',
                    'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'],
            ],
        ],
        'mine' => [
            'label' => 'Của tôi',
            'items' => [
                ['label' => 'Đồng ý của tôi', 'route' => 'backend.my-consents.index',
                    'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                ['label' => 'Bản sao số của tôi', 'route' => 'backend.twin.my', 'policy' => ['viewSelf', TwinStateNode::class], 'phase' => 2,
                    'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                ['label' => 'Phiếu đánh giá của tôi', 'route' => 'backend.appraisal-forms.index', 'phase' => 2,
                    'icon' => 'M9 12h6m-6 4h3m-7 5h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0012.586 3H6a2 2 0 00-2 2v13a2 2 0 002 2z'],
                ['label' => 'Lời mời tham gia chiến dịch', 'route' => 'backend.campaign-invitations.index', 'policy' => ['viewAny', PilotCampaign::class], 'phase' => 2,
                    'icon' => 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7'],
            ],
        ],
        'data' => [
            'label' => 'Thu thập số liệu theo kỳ',
            'items' => [
                ['label' => 'Kỳ báo cáo', 'route' => 'backend.reporting-periods.index', 'permissions' => ['reporting_period.submit', 'reporting_period.approve'], 'step' => 'Lập kỳ',
                    'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                ['label' => 'Phiếu đồng ý giấy', 'route' => 'backend.paper-consents.index', 'permissions' => ['consent.record'], 'step' => 'Ghi nhận đồng ý',
                    'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6a1 1 0 01.7.3l5.4 5.4a1 1 0 01.3.7V19a2 2 0 01-2 2z'],
                ['label' => 'Hồ sơ lao động', 'route' => 'backend.labor-profiles.index', 'permissions' => ['labor.view'], 'step' => 'Nhập cung',
                    'icon' => 'M17 20h5v-2a4 4 0 00-5-3.87M9 20H2v-2a4 4 0 015-3.87m10 5.87v-2a5 5 0 00-10 0v2m10 0H7m8-13a3 3 0 11-6 0 3 3 0 016 0z'],
                ['label' => 'Nhu cầu tuyển dụng', 'route' => 'backend.recruitment-demands.index', 'permissions' => ['demand.manage', 'demand.confirm'], 'step' => 'Nhập, xác nhận cầu',
                    'icon' => 'M18 9v6m3-3h-6M13 7a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z'],
                ['label' => 'Dữ liệu đào tạo', 'route' => 'backend.training-data.index', 'permissions' => ['training_data.manage', 'training_data.view', 'training_data.confirm'], 'step' => 'Nhập, xác nhận đào tạo',
                    'icon' => 'M12 4L2 9l10 5 10-5-10-5zM6 11.5V17c0 1 2.7 2.5 6 2.5s6-1.5 6-2.5v-5.5'],
                ['label' => 'Nạp từ file CSV', 'route' => 'backend.data-imports.index', 'permissions' => ['demand.manage', 'training_data.manage', 'labor.manage'],
                    'icon' => 'M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M16 8l-4-4-4 4m4-4v12'],
                ['label' => 'Tiến độ thu thập', 'route' => 'backend.collection-progress.index', 'permissions' => ['labor.statistics', 'reporting_period.submit'],
                    'icon' => 'M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11'],
                ['label' => 'Cung – cầu lao động', 'route' => 'backend.supply-demand.index', 'when' => [AreaScope::class, 'seesSupplyDemand'], 'step' => 'Đối chiếu số liệu',
                    'icon' => 'M4 20V10m6 10V4m6 16v-7m4 7H2'],
            ],
        ],
        'training' => [
            'label' => 'Kết nối đào tạo',
            'items' => [
                ['label' => 'Đặt hàng đào tạo', 'route' => 'backend.training-orders.index', 'permissions' => ['training_order.place', 'training_order.respond', 'training_data.view'],
                    'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 012-2h2a2 2 0 012 2v0a2 2 0 01-2 2h-2a2 2 0 01-2-2zm0 9l2 2 4-4'],
            ],
        ],
        'jobs' => [
            'label' => 'Vị trí & khung năng lực',
            'items' => [
                ['label' => 'Vị trí việc làm', 'route' => 'backend.job-positions.index', 'policy' => ['viewAny', JobPosition::class], 'children' => [['label' => 'Danh sách vị trí', 'route' => 'backend.job-positions.index'], ['label' => 'Thêm vị trí', 'route' => 'backend.job-positions.create']],
                    'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m-4 6h16v6a2 2 0 01-2 2H6a2 2 0 01-2-2v-6z'],
                ['label' => 'Từ điển năng lực', 'route' => 'backend.competency-frameworks.index', 'policy' => ['viewAny', CompetencyFramework::class], 'phase' => 2,
                    'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s4.332.477 5.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
                ['label' => 'Hồ sơ vị trí', 'route' => 'backend.role-profiles.index', 'policy' => ['viewAny', RoleProfile::class], 'children' => [['label' => 'Danh sách hồ sơ vị trí', 'route' => 'backend.role-profiles.index'], ['label' => 'Tạo hồ sơ vị trí', 'route' => 'backend.role-profiles.create']],
                    'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['label' => 'Phiên bản & Quy tắc', 'route' => 'backend.scoring-rule-families.index', 'policy' => ['viewAny', ScoringRuleFamily::class], 'phase' => 2,
                    'icon' => 'M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23-.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5'],
            ],
        ],
        'assess' => [
            'label' => 'Đánh giá & phát triển',
            'items' => [
                ['label' => 'Chiến dịch Pilot', 'route' => 'backend.campaigns.index', 'policy' => ['viewAny', PilotCampaign::class], 'phase' => 2, 'children' => [['label' => 'Danh sách chiến dịch', 'route' => 'backend.campaigns.index'], ['label' => 'Tạo chiến dịch', 'route' => 'backend.campaigns.create']],
                    'icon' => 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7'],
                ['label' => 'Minh chứng', 'route' => 'backend.evidences.index', 'policy' => ['viewAny', Evidence::class], 'phase' => 2,
                    'icon' => 'M9 12h6m-6 4h3m-7 5h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0012.586 3H6a2 2 0 00-2 2v13a2 2 0 002 2z'],
                ['label' => 'Hàng chờ xác minh', 'route' => 'backend.evidence-verifications.index', 'permissions' => ['evidence.verify'], 'phase' => 2,
                    'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['label' => 'Đợt đánh giá', 'route' => 'backend.appraisal-cycles.index', 'policy' => ['viewAny', AppraisalCycle::class], 'phase' => 2, 'children' => [['label' => 'Danh sách đợt đánh giá', 'route' => 'backend.appraisal-cycles.index'], ['label' => 'Tạo đợt đánh giá', 'route' => 'backend.appraisal-cycles.create']],
                    'icon' => 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z'],
                ['label' => 'Bản sao số toàn hệ thống', 'route' => 'backend.twin.nodes.index', 'policy' => ['viewAny', TwinStateNode::class], 'phase' => 2,
                    'icon' => 'M9 3v18m6-18v18M3 9h18M3 15h18'],
                ['label' => 'Phân tích khoảng cách', 'route' => 'backend.gap-analyses.index', 'policy' => ['viewAny', GapAnalysis::class], 'phase' => 2,
                    'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                ['label' => 'Kế hoạch học tập', 'route' => 'backend.development-plans.index', 'policy' => ['viewAny', DevelopmentPlan::class], 'phase' => 2,
                    'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
            ],
        ],
        'survey' => [
            'label' => 'Khảo sát doanh nghiệp',
            'items' => [
                ['label' => 'Mức độ trưởng thành', 'route' => 'assessments.index', 'permissions' => ['assessment.view', 'assessment.config', 'assessment.results'], 'children' => [['label' => 'Danh sách khảo sát', 'route' => 'assessments.index', 'permissions' => ['assessment.view']], ['label' => 'Tạo khảo sát', 'route' => 'assessments.create', 'permissions' => ['assessment.config']]],
                    'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
            ],
        ],
        'catalogs' => [
            'label' => 'Danh mục dùng chung',
            'items' => [
                ['label' => 'Danh mục nghề nghiệp', 'route' => 'backend.job-categories.index', 'permissions' => ['cfm.full', 'role_profile.manage_own'],
                    'icon' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10'],
                ['label' => 'Kinh tế ngành', 'route' => 'backend.industry-sectors.index',
                    'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
                ['label' => 'Ngành đào tạo', 'route' => 'backend.academic-majors.index',
                    'icon' => 'M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422A12.083 12.083 0 0121 15.5c0 .34-.03.673-.086 1M12 14l-6.16-3.422A12.083 12.083 0 003 15.5c0 3.038 4.03 5.5 9 5.5s9-2.462 9-5.5'],
                ['label' => 'Trường đại học, cao đẳng', 'route' => 'backend.universities.index',
                    'icon' => 'M12 3L1 9l11 6 9-4.909V17h2V9L12 3zM5 13.18v4L12 21l7-3.82v-4L12 17l-7-3.82z'],
                ['label' => 'Chứng chỉ ngoại ngữ', 'route' => 'backend.foreign-language-certificates.index',
                    'icon' => 'M3 5h12M9 3v2m1.048 11.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129'],
            ],
        ],
        'admin' => [
            'label' => 'Quản trị hệ thống',
            'items' => [
                ['label' => 'Tổ chức & Quan hệ', 'route' => 'backend.organizations.index', 'policy' => ['viewAny', Organization::class], 'children' => [['label' => 'Danh sách tổ chức', 'route' => 'backend.organizations.index'], ['label' => 'Thêm tổ chức', 'route' => 'backend.organizations.create']],
                    'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
                ['label' => 'Tài khoản', 'route' => 'backend.users.index', 'policy' => ['viewAny', User::class], 'children' => [['label' => 'Danh sách tài khoản', 'route' => 'backend.users.index'], ['label' => 'Thêm tài khoản', 'route' => 'backend.users.create']],
                    'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
                ['label' => 'Nhật ký hoạt động', 'route' => 'activitylog.index', 'permissions' => ['activitylog.view'],
                    'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ],
        ],
    ],
];

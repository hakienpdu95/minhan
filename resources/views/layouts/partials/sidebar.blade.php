<aside class="sidebar" id="sidebar">

    <div class="brand">
        <div class="brand-logo">
            <img src="{{ asset('logo.png') }}" alt="{{ config('app.name') }}" class="brand-logo-img">
        </div>
    </div>

    <nav class="nav-wrap">
        <p class="section-title">Chính</p>
        <div class="nav-group">
            <a href="{{ route('backend.dashboard') }}"
               class="nav-link {{ request()->routeIs('backend.dashboard') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span class="nav-label">Dashboard</span>
            </a>
        </div>

        <p class="section-title" style="margin-top:16px;">MODULE 1: IAM — TÀI KHOẢN &amp; TỔ CHỨC</p>
        <div class="nav-group">

            @can('viewAny', \App\Models\User::class)
            <details {{ request()->routeIs('backend.users.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.users.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    <span class="nav-label">Tài khoản</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.users.index') }}" class="sub-link {{ request()->routeIs('backend.users.index') ? 'active' : '' }}">Danh sách tài khoản</a>
                    <a href="{{ route('backend.users.create') }}" class="sub-link {{ request()->routeIs('backend.users.create') ? 'active' : '' }}">Thêm tài khoản</a>
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\Organization\Models\Organization::class)
            <details {{ request()->routeIs('backend.organizations.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.organizations.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span class="nav-label">Tổ chức &amp; Quan hệ</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.organizations.index') }}" class="sub-link {{ request()->routeIs('backend.organizations.index') ? 'active' : '' }}">Danh sách tổ chức</a>
                    <a href="{{ route('backend.organizations.create') }}" class="sub-link {{ request()->routeIs('backend.organizations.create') ? 'active' : '' }}">Thêm tổ chức</a>
                </div>
            </details>
            @endcan

            <a href="{{ route('backend.notifications.index') }}"
               class="nav-link {{ request()->routeIs('backend.notifications.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                <span class="nav-label">Thông báo</span>
            </a>

        </div>

        @php
            $phaseTwo = config('navigation.show_phase_two');
            $canViewCampaign = $phaseTwo && auth()->user()?->can('viewAny', \Modules\Campaign\Models\PilotCampaign::class);
        @endphp
        @if($canViewCampaign)
        <p class="section-title" style="margin-top:16px;">CHIẾN DỊCH &amp; THỬ NGHIỆM</p>
        <div class="nav-group">

            @can('viewAny', \Modules\Campaign\Models\PilotCampaign::class)
            <details {{ request()->routeIs('backend.campaigns.*') || request()->routeIs('backend.campaign-invitations.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.campaigns.*') || request()->routeIs('backend.campaign-invitations.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                    <span class="nav-label">Chiến dịch Pilot</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.campaigns.index') }}" class="sub-link {{ request()->routeIs('backend.campaigns.index') ? 'active' : '' }}">Danh sách chiến dịch</a>
                    <a href="{{ route('backend.campaigns.create') }}" class="sub-link {{ request()->routeIs('backend.campaigns.create') ? 'active' : '' }}">Tạo chiến dịch</a>
                    <a href="{{ route('backend.campaign-invitations.index') }}" class="sub-link {{ request()->routeIs('backend.campaign-invitations.*') ? 'active' : '' }}">Lời mời của tôi</a>
                </div>
            </details>
            @endcan

        </div>
        @endif

        @php
            $canViewModule2 = auth()->user()?->hasAnyPermission(['cfm.full', 'role_profile.manage_own'])
                || auth()->user()?->can('viewAny', \Modules\RoleProfile\Models\JobPosition::class)
                || auth()->user()?->can('viewAny', \Modules\RoleProfile\Models\RoleProfile::class)
                || ($phaseTwo && (auth()->user()?->can('viewAny', \Modules\CompetencyFramework\Models\CompetencyFramework::class)
                    || auth()->user()?->can('viewAny', \Modules\RulesEngine\Models\ScoringRuleFamily::class)));
        @endphp
        @if($canViewModule2)
        <p class="section-title" style="margin-top:16px;">MODULE 2: TỪ ĐIỂN, KHUNG &amp; VỊ TRÍ</p>
        <div class="nav-group">

            @can('viewAny', \Modules\RoleProfile\Models\JobPosition::class)
            <details {{ request()->routeIs('backend.job-positions.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.job-positions.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m-4 6h16v6a2 2 0 01-2 2H6a2 2 0 01-2-2v-6z"/></svg>
                    <span class="nav-label">Vị trí việc làm</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.job-positions.index') }}" class="sub-link {{ request()->routeIs('backend.job-positions.index') ? 'active' : '' }}">Danh sách vị trí</a>
                    <a href="{{ route('backend.job-positions.create') }}" class="sub-link {{ request()->routeIs('backend.job-positions.create') ? 'active' : '' }}">Thêm vị trí</a>
                </div>
            </details>
            @endcan

            @if($phaseTwo && auth()->user()?->can('viewAny', \Modules\CompetencyFramework\Models\CompetencyFramework::class))
            <a href="{{ route('backend.competency-frameworks.index') }}"
               class="nav-link {{ request()->routeIs('backend.competency-frameworks.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s4.332.477 5.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                <span class="nav-label">Từ điển năng lực</span>
            </a>
            @endif

            @can('viewAny', \Modules\RoleProfile\Models\RoleProfile::class)
            <details {{ request()->routeIs('backend.role-profiles.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.role-profiles.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span class="nav-label">Hồ sơ vị trí</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.role-profiles.index') }}" class="sub-link {{ request()->routeIs('backend.role-profiles.index') ? 'active' : '' }}">Danh sách hồ sơ vị trí</a>
                    <a href="{{ route('backend.role-profiles.create') }}" class="sub-link {{ request()->routeIs('backend.role-profiles.create') ? 'active' : '' }}">Tạo hồ sơ vị trí</a>
                </div>
            </details>
            @endcan

            @if($phaseTwo && auth()->user()?->can('viewAny', \Modules\RulesEngine\Models\ScoringRuleFamily::class))
            <a href="{{ route('backend.scoring-rule-families.index') }}"
               class="nav-link {{ request()->routeIs('backend.scoring-rule-families.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23-.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5"/></svg>
                <span class="nav-label">Phiên bản & Quy tắc</span>
            </a>
            @endif

        </div>
        @endif

        @php
            $canViewModule3 = $phaseTwo && (auth()->user()?->can('viewAny', \Modules\Evidence\Models\Evidence::class)
                || auth()->user()?->can('evidence.verify'));
        @endphp
        @if($canViewModule3)
        <p class="section-title" style="margin-top:16px;">Module 3: EVM — Minh chứng</p>
        <div class="nav-group">

            @can('viewAny', \Modules\Evidence\Models\Evidence::class)
            <a href="{{ route('backend.evidences.index') }}"
               class="nav-link {{ request()->routeIs('backend.evidences.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h3m-7 5h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0012.586 3H6a2 2 0 00-2 2v13a2 2 0 002 2z"/></svg>
                <span class="nav-label">Minh chứng</span>
            </a>
            @endcan

            @can('evidence.verify')
            <a href="{{ route('backend.evidence-verifications.index') }}"
               class="nav-link {{ request()->routeIs('backend.evidence-verifications.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="nav-label">Hàng chờ xác minh</span>
            </a>
            @endcan

        </div>
        @endif

        <p class="section-title" style="margin-top:16px;">MODULE 4: APPRAISAL — ĐÁNH GIÁ ĐA NGUỒN</p>
        <div class="nav-group">

            @if($phaseTwo && auth()->user()?->can('viewAny', \Modules\Appraisal\Models\AppraisalCycle::class))
            <details {{ request()->routeIs('backend.appraisal-cycles.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.appraisal-cycles.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
                    <span class="nav-label">Đợt đánh giá</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.appraisal-cycles.index') }}" class="sub-link {{ request()->routeIs('backend.appraisal-cycles.index') ? 'active' : '' }}">Danh sách đợt đánh giá</a>
                    <a href="{{ route('backend.appraisal-cycles.create') }}" class="sub-link {{ request()->routeIs('backend.appraisal-cycles.create') ? 'active' : '' }}">Tạo đợt đánh giá</a>
                </div>
            </details>
            @endif

            <a href="{{ route('backend.appraisal-forms.index') }}"
               class="nav-link {{ request()->routeIs('backend.appraisal-forms.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h3m-7 5h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0012.586 3H6a2 2 0 00-2 2v13a2 2 0 002 2z"/></svg>
                <span class="nav-label">Phiếu đánh giá của tôi</span>
            </a>

        </div>

        @php
            $canViewModule5Twin = auth()->user()?->can('viewSelf', \Modules\Twin\Models\TwinStateNode::class)
                || auth()->user()?->can('viewAny', \Modules\Twin\Models\TwinStateNode::class);
        @endphp
        @if($canViewModule5Twin)
        <p class="section-title" style="margin-top:16px;">MODULE 5: TWE — BẢN SAO SỐ NĂNG LỰC</p>
        <div class="nav-group">

            @can('viewSelf', \Modules\Twin\Models\TwinStateNode::class)
            <a href="{{ route('backend.twin.my') }}"
               class="nav-link {{ request()->routeIs('backend.twin.my') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span class="nav-label">Bản sao số của tôi</span>
            </a>
            @endcan

            @can('viewAny', \Modules\Twin\Models\TwinStateNode::class)
            <a href="{{ route('backend.twin.nodes.index') }}"
               class="nav-link {{ request()->routeIs('backend.twin.nodes.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 3v18m6-18v18M3 9h18M3 15h18"/></svg>
                <span class="nav-label">Bản sao số toàn hệ thống</span>
            </a>
            @endcan

        </div>
        @endif

        @php
            $canViewModule6 = auth()->user()?->can('viewAny', \Modules\GapAnalysis\Models\GapAnalysis::class);
        @endphp
        @if($canViewModule6)
        <p class="section-title" style="margin-top:16px;">MODULE 6: DEV — PHÁT TRIỂN &amp; KHOẢNG CÁCH</p>
        <div class="nav-group">

            @can('viewAny', \Modules\GapAnalysis\Models\GapAnalysis::class)
            <a href="{{ route('backend.gap-analyses.index') }}"
               class="nav-link {{ request()->routeIs('backend.gap-analyses.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span class="nav-label">Phân tích khoảng cách</span>
            </a>
            @endcan

        </div>
        @endif

        @php
            $canViewHeThong = auth()->user()?->can('activitylog.view');
        @endphp
        @if($canViewHeThong)
        <p class="section-title" style="margin-top:16px;">Hệ thống</p>
        <div class="nav-group">

            @can('activitylog.view')
            <details {{ request()->routeIs('activitylog.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('activitylog.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span class="nav-label">Activity Log</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('activitylog.index') }}"
                       class="sub-link {{ request()->routeIs('activitylog.index') ? 'active' : '' }}">
                       Danh sách log
                    </a>
                </div>
            </details>
            @endcan

        </div>
        @endif

        @php
            $canViewModuleKhac = auth()->user()?->hasRole('super-admin') || auth()->user()?->hasAnyPermission(['assessment.view', 'assessment.config', 'assessment.results']);
        @endphp
        @if($canViewModuleKhac)
        <p class="section-title" style="margin-top:16px;">Module khác</p>
        <div class="nav-group">

            @if($canViewModuleKhac)
            <details {{ request()->routeIs('assessments.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('assessments.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                    <span class="nav-label">Chấm điểm</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    @can('assessment.view')
                    <a href="{{ route('assessments.index') }}"
                       class="sub-link {{ request()->routeIs('assessments.index') ? 'active' : '' }}">
                        Danh sách Assessment
                    </a>
                    @endcan
                    @can('assessment.config')
                    <a href="{{ route('assessments.create') }}"
                       class="sub-link {{ request()->routeIs('assessments.create') ? 'active' : '' }}">
                        Tạo Assessment mới
                    </a>
                    @endcan
                </div>
            </details>
            @endif

        </div>
        @endif

        <p class="section-title" style="margin-top:16px;">DỮ LIỆU & QUYỀN RIÊNG TƯ</p>
        <div class="nav-group">
            @if(auth()->user()?->can('reporting_period.submit') || auth()->user()?->can('reporting_period.approve'))
            <a href="{{ route('backend.reporting-periods.index') }}"
               class="nav-link {{ request()->routeIs('backend.reporting-periods.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span class="nav-label">Kỳ báo cáo</span>
            </a>
            @endif
            @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->hasAnyPermission(['demand.manage', 'demand.confirm']))
            <a href="{{ route('backend.recruitment-demands.index') }}"
               class="nav-link {{ request()->routeIs('backend.recruitment-demands.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M18 9v6m3-3h-6M13 7a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                <span class="nav-label">Nhu cầu tuyển dụng</span>
            </a>
            @endif
            @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->hasAnyPermission(['training_data.manage', 'training_data.view']))
            <a href="{{ route('backend.training-data.index') }}"
               class="nav-link {{ request()->routeIs('backend.training-data.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4L2 9l10 5 10-5-10-5zM6 11.5V17c0 1 2.7 2.5 6 2.5s6-1.5 6-2.5v-5.5"/></svg>
                <span class="nav-label">Dữ liệu đào tạo</span>
            </a>
            @endif
            {{-- Không dùng @can: quyền nhạy cảm bị từ chối sẽ ghi nhật ký ở mỗi lần tải trang. --}}
            @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->checkPermissionTo('labor.statistics') || (auth()->user()?->checkPermissionTo('labor.view') && ! auth()->user()->hasRole('ward_officer')))
            <a href="{{ route('backend.supply-demand.index') }}"
               class="nav-link {{ request()->routeIs('backend.supply-demand.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 20V10m6 10V4m6 16v-7m4 7H2"/></svg>
                <span class="nav-label">Cung – cầu lao động</span>
            </a>
            @endif
            @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->hasAnyPermission(['labor.view']))
            <a href="{{ route('backend.labor-profiles.index') }}"
               class="nav-link {{ request()->routeIs('backend.labor-profiles.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a4 4 0 00-5-3.87M9 20H2v-2a4 4 0 015-3.87m10 5.87v-2a5 5 0 00-10 0v2m10 0H7m8-13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span class="nav-label">Hồ sơ lao động</span>
            </a>
            @endif
            @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->hasAnyPermission(['consent.record']))
            <a href="{{ route('backend.paper-consents.index') }}"
               class="nav-link {{ request()->routeIs('backend.paper-consents.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6a1 1 0 01.7.3l5.4 5.4a1 1 0 01.3.7V19a2 2 0 01-2 2z"/></svg>
                <span class="nav-label">Phiếu đồng ý giấy</span>
            </a>
            @endif
            <a href="{{ route('backend.my-consents.index') }}"
               class="nav-link {{ request()->routeIs('backend.my-consents.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span class="nav-label">Đồng ý của tôi</span>
            </a>
        </div>

        <p class="section-title" style="margin-top:16px;">DANH MỤC DÙNG CHUNG</p>
        <div class="nav-group">

            @if(auth()->user()?->hasRole('super-admin') || auth()->user()?->hasAnyPermission(['cfm.full', 'role_profile.manage_own']))
            <a href="{{ route('backend.job-categories.index') }}"
               class="nav-link {{ request()->routeIs('backend.job-categories.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                <span class="nav-label">Danh mục nghề nghiệp</span>
            </a>
            @endif

            <a href="{{ route('backend.industry-sectors.index') }}"
               class="nav-link {{ request()->routeIs('backend.industry-sectors.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span class="nav-label">Kinh tế ngành</span>
            </a>

            <a href="{{ route('backend.academic-majors.index') }}"
               class="nav-link {{ request()->routeIs('backend.academic-majors.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422A12.083 12.083 0 0121 15.5c0 .34-.03.673-.086 1M12 14l-6.16-3.422A12.083 12.083 0 003 15.5c0 3.038 4.03 5.5 9 5.5s9-2.462 9-5.5"/></svg>
                <span class="nav-label">Ngành đào tạo</span>
            </a>

            <a href="{{ route('backend.universities.index') }}"
               class="nav-link {{ request()->routeIs('backend.universities.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3L1 9l11 6 9-4.909V17h2V9L12 3zM5 13.18v4L12 21l7-3.82v-4L12 17l-7-3.82z"/></svg>
                <span class="nav-label">Trường đại học, cao đẳng</span>
            </a>

            <a href="{{ route('backend.foreign-language-certificates.index') }}"
               class="nav-link {{ request()->routeIs('backend.foreign-language-certificates.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5h12M9 3v2m1.048 11.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129"/></svg>
                <span class="nav-label">Chứng chỉ ngoại ngữ</span>
            </a>

        </div>
    </nav>
</aside>

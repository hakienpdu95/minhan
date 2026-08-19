<aside class="sidebar" id="sidebar">

    <div class="brand">
        <div class="brand-logo">
            <img src="{{ asset('logo.png') }}" alt="{{ config('app.name') }}" class="brand-logo-img">
        </div>
        {{-- brand-name ẩn: tên đã có trong logo image --}}
    </div>

    <nav class="nav-wrap">
        <p class="section-title">Chính</p>
        <div class="nav-group">
            <a href="{{ route('backend.dashboard') }}"
               class="nav-link {{ request()->routeIs('backend.dashboard') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span class="nav-label">Dashboard</span>
            </a>

            @auth
            <a href="{{ route('backend.surveys.my') }}"
               class="nav-link {{ request()->routeIs('backend.surveys.my') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                          d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                </svg>
                <span class="nav-label">Khảo sát</span>
            </a>
            @endauth

            @can('survey.view')
            <details {{ request()->routeIs('backend.surveys.*') && !request()->routeIs('backend.surveys.my') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.surveys.*') && !request()->routeIs('backend.surveys.my') && !request()->routeIs('backend.surveys.take*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                    <span class="nav-label">Quản lý khảo sát</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.surveys.index') }}" class="sub-link {{ request()->routeIs('backend.surveys.index') ? 'active' : '' }}">Danh sách khảo sát</a>
                    @can('survey.create')
                    <a href="{{ route('backend.surveys.create') }}" class="sub-link {{ request()->routeIs('backend.surveys.create') ? 'active' : '' }}">Tạo khảo sát</a>
                    @endcan
                </div>
            </details>
            @endcan
        </div>

        {{-- Business Consulting OS (Business Project/Lead/Customer/Task/KC/SOP) đã bị
             gỡ cùng các module đó (cleanup/remove-non-competency-modules). --}}

        {{--
            ══════════════════════════════════════════════════════════════════
            TỔ CHỨC — hạ tầng tổ chức/dùng chung, KHÔNG riêng BCOS cũng KHÔNG
            thuộc nhóm "module khác" (Project/AI Copilot/RoleScope là công cụ
            nền tảng dùng nhiều nơi, không phải nghiệp vụ tư vấn cũng không
            phải khối thừa/HR/Marketplace).
            ══════════════════════════════════════════════════════════════════
        --}}
        <p class="section-title" style="margin-top:16px;">Tổ chức</p>
        <div class="nav-group">

            <details {{ request()->routeIs('backend.organizations.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.organizations.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span class="nav-label">Tổ chức</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.organizations.index') }}" class="sub-link {{ request()->routeIs('backend.organizations.index') ? 'active' : '' }}">Danh sách tổ chức</a>
                    <a href="{{ route('backend.organizations.create') }}" class="sub-link {{ request()->routeIs('backend.organizations.create') ? 'active' : '' }}">Thêm tổ chức</a>
                </div>
            </details>

            {{-- Project đã bị gỡ (cleanup/remove-non-competency-modules). --}}

            @if(auth()->user()?->hasAnyPermission(['ai_copilot.use','ai_copilot.config','prompt.full']))
            <details {{ request()->routeIs('ai.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('ai.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    <span class="nav-label">AI Copilot</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    @can('ai_copilot.view_usage')
                    <a href="{{ route('ai.usage.index') }}" class="sub-link {{ request()->routeIs('ai.usage.*') ? 'active' : '' }}">Usage Dashboard</a>
                    @endcan
                    @can('ai_logs.full')
                    <a href="{{ route('ai.logs.index') }}" class="sub-link {{ request()->routeIs('ai.logs.*') ? 'active' : '' }}">Request Logs</a>
                    @endcan
                    @can('ai_copilot.config')
                    <a href="{{ route('ai.agents.index') }}" class="sub-link {{ request()->routeIs('ai.agents.*') ? 'active' : '' }}">AI Agents</a>
                    @endcan
                    @can('prompt.full')
                    <a href="{{ route('ai.prompts.index') }}" class="sub-link {{ request()->routeIs('ai.prompts.*') ? 'active' : '' }}">Prompt Library</a>
                    @endcan
                </div>
            </details>
            @endif

            @can('viewAny', \Modules\RoleScope\Models\UserRoleScope::class)
            <details {{ request()->routeIs('backend.role-scopes.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.role-scopes.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    <span class="nav-label">Phân quyền phạm vi</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.role-scopes.index') }}" class="sub-link {{ request()->routeIs('backend.role-scopes.index') ? 'active' : '' }}">Danh sách phân quyền</a>
                    @can('create', \Modules\RoleScope\Models\UserRoleScope::class)
                    <a href="{{ route('backend.role-scopes.create') }}" class="sub-link {{ request()->routeIs('backend.role-scopes.create') ? 'active' : '' }}">Cấp quyền mới</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\RoleScope\Models\Delegation::class)
            <details {{ request()->routeIs('backend.delegations.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.delegations.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4"/></svg>
                    <span class="nav-label">Delegation</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.delegations.index') }}" class="sub-link {{ request()->routeIs('backend.delegations.index') ? 'active' : '' }}">Danh sách delegation</a>
                    <a href="{{ route('backend.delegations.create') }}" class="sub-link {{ request()->routeIs('backend.delegations.create') ? 'active' : '' }}">Tạo delegation</a>
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\RoleScope\Models\PermissionDefinition::class)
            <a href="{{ route('backend.permission-catalog.index') }}"
               class="nav-link {{ request()->routeIs('backend.permission-catalog.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                <span class="nav-label">Permission Catalog</span>
            </a>
            @endcan

        </div>

        <p class="section-title" style="margin-top:16px;">Tài khoản</p>
        <div class="nav-group">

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

            <a href="{{ route('backend.notifications.index') }}"
               class="nav-link {{ request()->routeIs('backend.notifications.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                <span class="nav-label">Thông báo</span>
            </a>

        </div>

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

            {{-- Workflow monitor đã bị gỡ cùng module WorkflowAutomation
                 (cleanup/remove-non-competency-modules). --}}

            @can('viewAny', \Modules\Export\Models\ExportRequest::class)
            <details {{ request()->routeIs('backend.export-requests.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.export-requests.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 10v6m0 0l-3-3m3 3l3-3M5 8V6a2 2 0 012-2h10a2 2 0 012 2v2M5 8h14a1 1 0 011 1v9a2 2 0 01-2 2H6a2 2 0 01-2-2V9a1 1 0 011-1z"/></svg>
                    <span class="nav-label">Export Request</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.export-requests.index') }}" class="sub-link {{ request()->routeIs('backend.export-requests.index') ? 'active' : '' }}">Danh sách export request</a>
                </div>
            </details>
            @endcan

            <details {{ request()->routeIs('backend.settings.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.settings.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="nav-label">Cài đặt</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="#" class="sub-link">Chung</a>
                    <a href="#" class="sub-link">Thanh toán</a>
                    <a href="#" class="sub-link">Vận chuyển</a>
                    <a href="#" class="sub-link">Email</a>
                </div>
            </details>

        </div>

        {{-- "Phân tích"/Report đã bị gỡ cùng module Report (cleanup/remove-non-competency-modules). --}}

        {{--
            ══════════════════════════════════════════════════════════════════
            MODULE KHÁC — mọi module KHÔNG thuộc luồng BCOS (xem spec Phần 8.2)
            VÀ hiện chưa dùng thật trong vận hành: khối HR (Chi nhánh/Phòng ban/
            Chức danh/Nhân viên/Nghỉ phép/KPI/Đánh giá hiệu suất/Sơ đồ tổ chức),
            Recruitment/JobPosting, Marketplace, OCOP, Subscription/Billing,
            "Năng lực số" (Digital Twin/AI Sandbox/Certifications/Career...),
            và toàn bộ hệ sinh thái Deployment/BusinessSolution/Blueprint
            (Solution Catalog, Vertical Templates, Business Blueprint, Hub
            triển khai). Gom về cuối sidebar để không làm loãng luồng nghiệp
            vụ BCOS chính — KHÔNG xoá, chỉ hạ độ ưu tiên hiển thị.
            ══════════════════════════════════════════════════════════════════
        --}}
        <p class="section-title" style="margin-top:16px;">Module khác</p>
        <div class="nav-group">

            @if(auth()->user()?->hasAnyPermission(['assessment.view','assessment.config','assessment.results']))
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

            @can(\App\Enums\PermissionEnum::VERTICAL_TEMPLATES_MANAGE->value)
            <details {{ request()->routeIs('backend.vertical-templates.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.vertical-templates.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span class="nav-label">Thư viện mẫu Vertical</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.vertical-templates.index') }}" class="sub-link {{ request()->routeIs('backend.vertical-templates.index') ? 'active' : '' }}">Danh sách bản mẫu</a>
                    <a href="{{ route('backend.vertical-templates.create') }}" class="sub-link {{ request()->routeIs('backend.vertical-templates.create') ? 'active' : '' }}">Thêm bản mẫu</a>
                </div>
            </details>
            @endcan

            {{-- Business Solution/Business Blueprint admin đã bị gỡ cùng các module đó
                 (cleanup/remove-non-competency-modules). --}}

            @can('viewAny', \Modules\Branch\Models\Branch::class)
            <details {{ request()->routeIs('backend.branches.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.branches.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="nav-label">Chi nhánh</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.branches.index') }}" class="sub-link {{ request()->routeIs('backend.branches.index') ? 'active' : '' }}">Danh sách chi nhánh</a>
                    @can('create', \Modules\Branch\Models\Branch::class)
                    <a href="{{ route('backend.branches.create') }}" class="sub-link {{ request()->routeIs('backend.branches.create') ? 'active' : '' }}">Thêm chi nhánh</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\Department\Models\Department::class)
            <details {{ request()->routeIs('backend.departments.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.departments.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span class="nav-label">Phòng ban</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.departments.index') }}" class="sub-link {{ request()->routeIs('backend.departments.index') ? 'active' : '' }}">Danh sách phòng ban</a>
                    @can('create', \Modules\Department\Models\Department::class)
                    <a href="{{ route('backend.departments.create') }}" class="sub-link {{ request()->routeIs('backend.departments.create') ? 'active' : '' }}">Thêm phòng ban</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\JobTitle\Models\JobTitle::class)
            <details {{ request()->routeIs('backend.job-titles.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.job-titles.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                    <span class="nav-label">Chức danh</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.job-titles.index') }}" class="sub-link {{ request()->routeIs('backend.job-titles.index') ? 'active' : '' }}">Danh sách chức danh</a>
                    @can('create', \Modules\JobTitle\Models\JobTitle::class)
                    <a href="{{ route('backend.job-titles.create') }}" class="sub-link {{ request()->routeIs('backend.job-titles.create') ? 'active' : '' }}">Thêm chức danh</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\Position\Models\Position::class)
            <details {{ request()->routeIs('backend.positions.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.positions.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m-4 6h16v6a2 2 0 01-2 2H6a2 2 0 01-2-2v-6zm16 0V8a2 2 0 00-2-2H6a2 2 0 00-2 2v4h16z"/></svg>
                    <span class="nav-label">Vị trí (Position)</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.positions.index') }}" class="sub-link {{ request()->routeIs('backend.positions.index') ? 'active' : '' }}">Position Directory</a>
                    @can('create', \Modules\Position\Models\Position::class)
                    <a href="{{ route('backend.positions.create') }}" class="sub-link {{ request()->routeIs('backend.positions.create') ? 'active' : '' }}">Thêm vị trí</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\Person\Models\Person::class)
            <details {{ request()->routeIs('backend.persons.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.persons.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span class="nav-label">Person</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.persons.index') }}" class="sub-link {{ request()->routeIs('backend.persons.index') ? 'active' : '' }}">Danh sách person</a>
                    @can('create', \Modules\Person\Models\Person::class)
                    <a href="{{ route('backend.persons.create') }}" class="sub-link {{ request()->routeIs('backend.persons.create') ? 'active' : '' }}">Thêm person</a>
                    <a href="{{ route('backend.person-imports.create') }}" class="sub-link {{ request()->routeIs('backend.person-imports.*') ? 'active' : '' }}">Import cơ cấu &amp; người dùng</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\Person\Models\Invitation::class)
            <details {{ request()->routeIs('backend.invitations.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.invitations.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    <span class="nav-label">Invitations</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.invitations.index') }}" class="sub-link {{ request()->routeIs('backend.invitations.index') ? 'active' : '' }}">Danh sách invitation</a>
                    @can('create', \Modules\Person\Models\Invitation::class)
                    <a href="{{ route('backend.invitations.create') }}" class="sub-link {{ request()->routeIs('backend.invitations.create') ? 'active' : '' }}">Mời người dùng</a>
                    @endcan
                </div>
            </details>
            @endcan

            @can('viewAny', \Modules\Employee\Models\Employee::class)
            <details {{ request()->routeIs('backend.employees.*') ? 'open' : '' }}>
                <summary class="nav-summary {{ request()->routeIs('backend.employees.*') ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="nav-label">Nhân viên</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    <a href="{{ route('backend.employees.index') }}" class="sub-link {{ request()->routeIs('backend.employees.index') ? 'active' : '' }}">Danh sách nhân viên</a>
                    @can('create', \Modules\Employee\Models\Employee::class)
                    <a href="{{ route('backend.employees.create') }}" class="sub-link {{ request()->routeIs('backend.employees.create') ? 'active' : '' }}">Thêm nhân viên</a>
                    @endcan
                </div>
            </details>
            @endcan

            {{-- Leave/KpiGoal/PerformanceReview/OrgChart đã bị gỡ cùng các module đó
                 (cleanup/remove-non-competency-modules). --}}

            {{-- JobPosting/Marketplace/Recruitment/Subscription đã bị gỡ cùng các module đó
                 (cleanup/remove-non-competency-modules). --}}

            {{-- "Năng lực số" — Digital Twin/AI Sandbox/Certifications/Career pathway/AI Impact/
                 Career Journal/Assessment Marketplace + các trang admin liên quan --}}
            @auth
            <a href="{{ route('backend.workforce.me') }}"
               class="nav-link {{ request()->routeIs('backend.workforce.me') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="nav-label">Hồ sơ Digital Twin</span>
            </a>

            <a href="{{ route('backend.sandbox.index') }}"
               class="nav-link {{ request()->routeIs('backend.sandbox.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                <span class="nav-label">AI Sandbox</span>
            </a>

            <a href="{{ route('backend.certifications.index') }}"
               class="nav-link {{ request()->routeIs('backend.certifications.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span class="nav-label">Chứng nhận AI</span>
            </a>

            <a href="{{ route('backend.career-pathway.index') }}"
               class="nav-link {{ request()->routeIs('backend.career-pathway.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 9l3 3m0 0l-3 3m3-3H8m13 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="nav-label">Lộ trình nghề nghiệp</span>
            </a>

            <a href="{{ route('backend.ai-impact.index') }}"
               class="nav-link {{ request()->routeIs('backend.ai-impact.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                <span class="nav-label">AI Impact Tracker</span>
            </a>

            <a href="{{ route('passport.index') }}"
               class="nav-link {{ request()->routeIs('passport.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                <span class="nav-label">Career Journal</span>
            </a>

            <a href="{{ route('campaigns.index') }}"
               class="nav-link {{ request()->routeIs('campaigns.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span class="nav-label">Assessment Marketplace</span>
            </a>

            @if(auth()->user()?->hasAnyPermission(['assessment.results','assessment.config']))
            <a href="{{ route('backend.workforce.index') }}"
               class="nav-link {{ request()->routeIs('backend.workforce.index') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span class="nav-label">Workforce Admin</span>
            </a>
            <a href="{{ route('backend.workforce.unit-dashboard') }}"
               class="nav-link {{ request()->routeIs('backend.workforce.unit-dashboard') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span class="nav-label">Dashboard đơn vị</span>
            </a>
            <a href="{{ route('campaigns.admin.index') }}"
               class="nav-link {{ request()->routeIs('campaigns.admin.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                <span class="nav-label">Campaign Admin</span>
            </a>
            @endif

            @can('assessment.config')
            <a href="{{ route('backend.sandbox-admin.index') }}"
               class="nav-link {{ request()->routeIs('backend.sandbox-admin.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span class="nav-label">Sandbox Admin</span>
            </a>
            <a href="{{ route('backend.career-pathway-admin.index') }}"
               class="nav-link {{ request()->routeIs('backend.career-pathway-admin.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                <span class="nav-label">Pathway Admin</span>
            </a>
            <a href="{{ route('backend.certs-admin.index') }}"
               class="nav-link {{ request()->routeIs('backend.certs-admin.*') ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span class="nav-label">Certs Admin</span>
            </a>
            @endcan
            @endauth

            {{-- "Hub triển khai" (Deployment) đã bị gỡ cùng module Deployment
                 (cleanup/remove-non-competency-modules). --}}

        </div>

    </nav>
</aside>

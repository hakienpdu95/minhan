<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Root segments to strip before parsing
    |--------------------------------------------------------------------------
    | Segments at the start of a route name that represent "admin area"
    | and should not appear as breadcrumb items.
    */
    'skip_root_segments' => ['backend'],

    /*
    |--------------------------------------------------------------------------
    | Model display attributes
    |--------------------------------------------------------------------------
    | When the current page shows a specific model (show/edit), these
    | attributes are tried in order to get the display name.
    */
    'model_name_attributes' => ['full_name', 'name', 'title', 'subject', 'label', 'code', 'version'],

    // Trang sửa cũng là trang chính của bản ghi: không thêm "Chỉnh sửa", và là nơi trang con dẫn về.
    'main_page_is_edit' => ['appraisal-cycles', 'competency-frameworks'],

    /*
    |--------------------------------------------------------------------------
    | Segment → Vietnamese label map
    |--------------------------------------------------------------------------
    | Maps each route name segment to its display label.
    | null  = skip (segment is hidden from breadcrumbs, e.g. 'index')
    */
    'segments' => [

        // ── CRUD actions ──────────────────────────────────────────────────
        'index'   => null,       // hidden: the resource itself is the crumb
        'show'    => null,       // hidden: model name is used instead
        'create'  => 'Tạo mới',
        'edit'    => 'Chỉnh sửa',
        'store'   => null,
        'update'  => null,
        'destroy' => null,

        // ── HR / Org ──────────────────────────────────────────────────────
        'organizations'       => 'Tổ chức',
        'users'               => 'Người dùng',
        'roles'               => 'Vai trò',
        'permissions'         => 'Quyền hạn',

        // ── Activity Log ──────────────────────────────────────────────────
        'activity-logs'       => 'Nhật ký hoạt động',

        // ── Auth / Profile ────────────────────────────────────────────────
        'profile'             => 'Hồ sơ cá nhân',
        'me'                  => 'Thông tin cá nhân',

        // ── Dữ liệu & quyền riêng tư ──────────────────────────────────────
        'reporting-periods'   => 'Kỳ báo cáo',
        'my-consents'         => 'Đồng ý của tôi',
        'paper-consents'      => 'Phiếu đồng ý giấy',
        'recruitment-demands' => 'Nhu cầu tuyển dụng',
        'training-data'       => 'Dữ liệu đào tạo',
        'executive-dashboard' => 'Trang điều hành',
        'indicators'          => 'Chỉ số',
        'competency-frameworks' => 'Khung năng lực',
        'training-orders'     => 'Đặt hàng đào tạo',
        'upskilling'          => 'Đơn nâng cao',
        'gap-summaries'       => 'Tổng hợp khoảng cách',
        'candidates'          => 'Ứng viên',
        'role-profiles'       => 'Hồ sơ vị trí',
        'job-positions'       => 'Vị trí việc làm',
        'collection-progress' => 'Tiến độ thu thập',
        'data-imports'        => 'Nạp từ file CSV',
        'demands'             => 'Nhu cầu tuyển dụng',
        'offerings'           => 'Ngành đang dạy',
        'equipment'           => 'Thiết bị thực hành',
        'labor'               => 'Hồ sơ lao động',
        'preview'             => 'Xem trước',
        'batches'             => null,
        'supply-demand'       => 'Cung – cầu lao động',
        'labor-profiles'      => 'Hồ sơ lao động',
        'reveal'              => null,

        // ── Common shared pages ───────────────────────────────────────────
        'analytics'           => 'Phân tích',
        'overview'            => 'Tổng quan',
        'attachments'         => 'Tài liệu đính kèm',
        'notes'               => 'Ghi chú',
        'export'              => 'Xuất dữ liệu',
        'import'              => 'Nhập dữ liệu',
        'summary'             => 'Tóm tắt',
        'preferences'         => 'Cài đặt nhận thông báo',
        'dashboard'           => 'Giám sát',
        'versions'            => 'Lịch sử cấu hình',
        'subjects'            => null,
        'twin'                => null,
        'history'             => 'Lịch sử phiên bản',

    ],

];

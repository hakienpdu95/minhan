<?php
namespace App\Enums;

use App\Support\Wording;

enum PermissionEnum: string
{
    case PROFILE_MANAGE = 'profile.manage';
    case EVIDENCE_CRUD = 'evidence.crud';
    case TWIN_VIEW = 'twin.view';
    case TWIN_MANAGE = 'twin.manage';
    case TWIN_MANAGE_OWN = 'twin.manage_own';
    case CONSENT_MANAGE = 'consent.manage';

    case USERS_VIEW = 'users.view';
    case USERS_HR = 'users.hr';
    case USERS_MANAGE = 'users.manage';

    case GAP_DEV_MANAGE = 'gap_dev.manage';
    case CEO_DASH_FULL = 'ceo_dashboard.full';

    case DEV_ACTIVITY_MANAGE = 'dev_activity.manage';
    case INTERVENTION_RESULT_VIEW = 'intervention_result.view';

    case RESTRICTED_EVIDENCE_VIEW = 'evidence.restricted_view';
    case CLARIFICATION_REQUEST = 'clarification.request';
    case EVIDENCE_VERIFY = 'evidence.verify';
    case EVIDENCE_SUBMIT_FOR = 'evidence.submit_for';

    case CFM_FULL = 'cfm.full';
    case CFM_APPROVE = 'cfm.approve';
    case ROLE_PROFILE_MANAGE_OWN = 'role_profile.manage_own';
    case CANDIDATE_MANAGE = 'candidate.manage';
    case APPRAISAL_MANAGE = 'appraisal.manage';
    case APPRAISAL_MANAGE_OWN = 'appraisal.manage_own';
    case APPRAISAL_SCORE = 'appraisal.score';
    case PROMPT_MGMT = 'prompt.mgmt';

    case IAM_FULL = 'iam.full';
    case SYS_CONFIG_MANAGE = 'system.config';

    case REPORTS_VIEW = 'reports.view';
    case FORECAST_VIEW = 'forecast.view';

    case REPORTING_PERIOD_SUBMIT = 'reporting_period.submit';
    case REPORTING_PERIOD_APPROVE = 'reporting_period.approve';
    case CONSENT_RECORD = 'consent.record';
    case CONSENT_RECORD_TWIN = 'consent.record_twin';
    case CONSENT_STATUS_VIEW = 'consent.status_view';
    case LABOR_VIEW = 'labor.view';
    case LABOR_MANAGE = 'labor.manage';
    case LABOR_CONFIRM = 'labor.confirm';
    case PERSON_LINK = 'person.link';
    case DEMAND_MANAGE = 'demand.manage';
    case DEMAND_CONFIRM = 'demand.confirm';
    case TRAINING_DATA_MANAGE = 'training_data.manage';
    case TRAINING_DATA_VIEW = 'training_data.view';
    case TRAINING_DATA_CONFIRM = 'training_data.confirm';
    case TRAINING_ORDER_PLACE = 'training_order.place';
    case TRAINING_ORDER_RESPOND = 'training_order.respond';
    case TRAINING_ORDER_APPROVE = 'training_order.approve';
    case TRAINING_ORDER_OVERSEE = 'training_order.oversee';
    case LABOR_STATISTICS = 'labor.statistics';
    case INDICATOR_APPROVE = 'indicator.approve';
    case LABOR_SENSITIVE_VIEW = 'labor.sensitive_view';

    case AI_LIMITED_READ = 'ai.limited_read';
    case AI_DRAFT_WRITE = 'ai.draft_write';

    public function label(): string
    {
        return match ($this) {
            self::PROFILE_MANAGE => 'Quản lý hồ sơ cá nhân',
            self::EVIDENCE_CRUD => 'Quản lý minh chứng của bản thân',
            self::TWIN_VIEW => 'Xem trạng thái Bản sao số năng lực',
            self::TWIN_MANAGE => 'Xem mọi Bản sao số & kích hoạt tính lại thủ công',
            self::TWIN_MANAGE_OWN => 'Xem Bản sao số nhân sự nội bộ tổ chức',
            self::CONSENT_MANAGE => 'Quản lý đồng ý chia sẻ dữ liệu',
            self::USERS_VIEW => 'Xem danh sách tài khoản',
            self::USERS_HR => 'Tạo tài khoản nội bộ (onboarding)',
            self::USERS_MANAGE => 'Quản lý toàn bộ tài khoản',
            self::GAP_DEV_MANAGE => 'Phân tích khoảng cách & lộ trình phát triển',
            self::CEO_DASH_FULL => 'Xem báo cáo tổng quan doanh nghiệp',
            self::DEV_ACTIVITY_MANAGE => 'Quản lý chương trình/khóa đào tạo',
            self::INTERVENTION_RESULT_VIEW => 'Xem kết quả trước–sau đào tạo',
            self::RESTRICTED_EVIDENCE_VIEW => 'Xem minh chứng được phân công (giới hạn)',
            self::CLARIFICATION_REQUEST => 'Gửi yêu cầu làm rõ minh chứng',
            self::EVIDENCE_VERIFY => 'Xác minh/thẩm định minh chứng',
            self::EVIDENCE_SUBMIT_FOR => 'Nộp minh chứng thay người trong đơn vị (khi đơn vị cho phép)',
            self::CFM_FULL => 'Quản trị Khung năng lực (CFM)',
            self::CFM_APPROVE => 'Duyệt ban hành khung năng lực',
            self::ROLE_PROFILE_MANAGE_OWN => 'Quản lý Hồ sơ vị trí nội bộ tổ chức',
            self::CANDIDATE_MANAGE => 'Nhập ứng viên và đối chiếu điều kiện đầu vào',
            self::APPRAISAL_MANAGE => 'Quản lý đợt đánh giá năng lực',
            self::APPRAISAL_MANAGE_OWN => 'Quản lý đợt đánh giá năng lực nội bộ tổ chức',
            self::APPRAISAL_SCORE => 'Chấm điểm phiếu đánh giá năng lực',
            self::PROMPT_MGMT => 'Quản trị Model/Prompt AI',
            self::IAM_FULL => 'Toàn quyền Tài khoản & Phân quyền',
            self::SYS_CONFIG_MANAGE => 'Cấu hình hệ thống & Audit Log',
            self::REPORTS_VIEW => 'Xem báo cáo tổng hợp toàn hệ thống',
            self::FORECAST_VIEW => 'Xem dự báo nhu cầu kỹ năng',
            self::REPORTING_PERIOD_SUBMIT => 'Lập và gửi duyệt kỳ báo cáo',
            self::REPORTING_PERIOD_APPROVE => 'Duyệt chốt kỳ báo cáo',
            self::CONSENT_RECORD => 'Ghi nhận phiếu đồng ý giấy',
            self::CONSENT_RECORD_TWIN => 'Ghi phiếu đồng ý Bản sao số trong đơn vị',
            self::CONSENT_STATUS_VIEW => 'Xem trạng thái rút đồng ý (không xem dữ liệu)',
            self::LABOR_VIEW => 'Xem hồ sơ lao động',
            self::LABOR_MANAGE => 'Nhập, sửa hồ sơ lao động',
            self::LABOR_CONFIRM => 'Xác nhận hồ sơ lao động',
            self::PERSON_LINK => 'Tra số định danh để gắn tài khoản vào người đã có',
            self::DEMAND_MANAGE => 'Nhập nhu cầu tuyển dụng',
            self::DEMAND_CONFIRM => 'Xác nhận nhu cầu tuyển dụng',
            self::TRAINING_DATA_MANAGE => 'Nhập dữ liệu đào tạo của tổ chức',
            self::TRAINING_DATA_VIEW => 'Xem dữ liệu đào tạo ' . Wording::scopeInline(),
            self::TRAINING_DATA_CONFIRM => 'Xác nhận dữ liệu đào tạo',
            self::TRAINING_ORDER_PLACE => 'Gửi đơn đặt hàng đào tạo',
            self::TRAINING_ORDER_RESPOND => 'Nhận đơn đặt hàng đào tạo',
            self::TRAINING_ORDER_APPROVE => 'Duyệt nội bộ đơn đào tạo trước khi gửi',
            self::TRAINING_ORDER_OVERSEE => 'Xem tổng hợp đơn đào tạo nâng cao của mọi đơn vị',
            self::LABOR_STATISTICS => 'Xem số liệu lao động tổng hợp ' . Wording::scopeInline(),
            self::INDICATOR_APPROVE => 'Ghi nhận phê duyệt công thức chỉ số',
            self::LABOR_SENSITIVE_VIEW => 'Xem dân tộc, khuyết tật của người lao động',
            self::AI_LIMITED_READ => 'Đọc dữ liệu hạn chế cho tác vụ AI',
            self::AI_DRAFT_WRITE => 'Ghi gợi ý nháp (AI draft)',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::PROFILE_MANAGE => 'Hồ sơ cá nhân',
            self::EVIDENCE_CRUD, self::RESTRICTED_EVIDENCE_VIEW, self::EVIDENCE_VERIFY, self::EVIDENCE_SUBMIT_FOR => 'Minh chứng (EVM)',
            self::TWIN_VIEW, self::TWIN_MANAGE, self::TWIN_MANAGE_OWN => 'Bản sao số (TWE)',
            self::CONSENT_MANAGE => 'Quyền riêng tư (PRV)',
            self::USERS_VIEW, self::USERS_HR, self::USERS_MANAGE, self::IAM_FULL => 'Tài khoản (IAM)',
            self::CFM_FULL, self::CFM_APPROVE, self::ROLE_PROFILE_MANAGE_OWN, self::CANDIDATE_MANAGE => 'Khung năng lực (CFM)',
            self::GAP_DEV_MANAGE, self::DEV_ACTIVITY_MANAGE, self::INTERVENTION_RESULT_VIEW,
            self::TRAINING_ORDER_PLACE, self::TRAINING_ORDER_RESPOND, self::TRAINING_ORDER_APPROVE, self::TRAINING_ORDER_OVERSEE => 'Phát triển (DEV)',
            self::CLARIFICATION_REQUEST => 'Xử lý minh chứng',
            self::CONSENT_RECORD, self::CONSENT_RECORD_TWIN, self::CONSENT_STATUS_VIEW, self::LABOR_VIEW, self::LABOR_MANAGE, self::LABOR_CONFIRM, self::LABOR_SENSITIVE_VIEW, self::PERSON_LINK => 'Quyền riêng tư (PRV)',
            self::REPORTING_PERIOD_SUBMIT, self::REPORTING_PERIOD_APPROVE, self::LABOR_STATISTICS, self::INDICATOR_APPROVE,
            self::DEMAND_MANAGE, self::DEMAND_CONFIRM, self::TRAINING_DATA_MANAGE, self::TRAINING_DATA_VIEW, self::TRAINING_DATA_CONFIRM,
            self::CEO_DASH_FULL, self::REPORTS_VIEW, self::FORECAST_VIEW => 'Báo cáo (PRV)',
            self::APPRAISAL_MANAGE, self::APPRAISAL_MANAGE_OWN, self::APPRAISAL_SCORE => 'Đánh giá năng lực (TWE)',
            self::PROMPT_MGMT, self::AI_LIMITED_READ, self::AI_DRAFT_WRITE => 'Điều phối AI (AIM)',
            self::SYS_CONFIG_MANAGE => 'Hệ thống',
        };
    }

    public function level(): string
    {
        return str_ends_with($this->value, 'view') || str_ends_with($this->value, 'results')
            ? 'View'
            : 'Full';
    }
}

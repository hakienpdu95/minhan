<?php
namespace App\Enums;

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

    case ASSESSMENT_VIEW = 'assessment.view';
    case ASSESSMENT_CONFIG = 'assessment.config';
    case ASSESSMENT_RESULTS = 'assessment.results';
    case ASSESSMENT_REPROCESS = 'assessment.reprocess';
    case ASSESSMENT_MANAGE = 'assessment.manage';
    case ASSESSMENT_EXECUTE = 'assessment.execute';

    case GAP_DEV_MANAGE = 'gap_dev.manage';
    case GAP_DEV_VIEW_OWN = 'gap_dev.view_own';
    case CEO_DASH_FULL = 'ceo_dashboard.full';

    case DEV_ACTIVITY_MANAGE = 'dev_activity.manage';
    case INTERVENTION_RESULT_VIEW = 'intervention_result.view';

    case RESTRICTED_EVIDENCE_VIEW = 'evidence.restricted_view';
    case CLARIFICATION_REQUEST = 'clarification.request';
    case EVIDENCE_VERIFY = 'evidence.verify';

    case CFM_FULL = 'cfm.full';
    case ROLE_PROFILE_MANAGE_OWN = 'role_profile.manage_own';
    case RULES_MANAGE = 'rules.manage';
    case CAMPAIGN_MANAGE = 'campaign.manage';
    case CAMPAIGN_MANAGE_OWN = 'campaign.manage_own';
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
    case LABOR_VIEW = 'labor.view';
    case LABOR_MANAGE = 'labor.manage';
    case DEMAND_MANAGE = 'demand.manage';
    case DEMAND_CONFIRM = 'demand.confirm';
    case TRAINING_DATA_MANAGE = 'training_data.manage';
    case TRAINING_DATA_VIEW = 'training_data.view';
    case TRAINING_DATA_CONFIRM = 'training_data.confirm';
    case TRAINING_ORDER_PLACE = 'training_order.place';
    case TRAINING_ORDER_RESPOND = 'training_order.respond';
    case EQUIPMENT_SHARE_MANAGE = 'equipment_share.manage';
    case LABOR_STATISTICS = 'labor.statistics';
    case LABOR_SENSITIVE_VIEW = 'labor.sensitive_view';

    case AI_LIMITED_READ = 'ai.limited_read';
    case AI_DRAFT_WRITE = 'ai.draft_write';

    case SUBSCRIPTION_VIEW = 'subscription.view';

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
            self::ASSESSMENT_VIEW => 'Xem danh sách đợt đánh giá',
            self::ASSESSMENT_CONFIG => 'Cấu hình đợt đánh giá',
            self::ASSESSMENT_RESULTS => 'Xem kết quả đánh giá',
            self::ASSESSMENT_REPROCESS => 'Tính lại kết quả đánh giá',
            self::ASSESSMENT_MANAGE => 'Tổ chức & xác nhận đợt đánh giá',
            self::ASSESSMENT_EXECUTE => 'Thực hiện chấm điểm/thẩm định',
            self::GAP_DEV_MANAGE => 'Phân tích khoảng cách & lộ trình phát triển',
            self::GAP_DEV_VIEW_OWN => 'Xem phân tích khoảng cách năng lực của bản thân',
            self::CEO_DASH_FULL => 'Xem báo cáo tổng quan doanh nghiệp',
            self::DEV_ACTIVITY_MANAGE => 'Quản lý chương trình/khóa đào tạo',
            self::INTERVENTION_RESULT_VIEW => 'Xem kết quả trước–sau đào tạo',
            self::RESTRICTED_EVIDENCE_VIEW => 'Xem minh chứng được phân công (giới hạn)',
            self::CLARIFICATION_REQUEST => 'Gửi yêu cầu làm rõ minh chứng',
            self::EVIDENCE_VERIFY => 'Xác minh/thẩm định minh chứng',
            self::CFM_FULL => 'Quản trị Khung năng lực (CFM)',
            self::ROLE_PROFILE_MANAGE_OWN => 'Quản lý Hồ sơ vị trí nội bộ tổ chức',
            self::RULES_MANAGE => 'Cấu hình quy tắc tính điểm & trọng số',
            self::CAMPAIGN_MANAGE => 'Quản lý chiến dịch Pilot',
            self::CAMPAIGN_MANAGE_OWN => 'Quản lý chiến dịch Pilot nội bộ tổ chức',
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
            self::LABOR_VIEW => 'Xem hồ sơ lao động',
            self::LABOR_MANAGE => 'Nhập, sửa hồ sơ lao động',
            self::DEMAND_MANAGE => 'Nhập nhu cầu tuyển dụng',
            self::DEMAND_CONFIRM => 'Xác nhận nhu cầu tuyển dụng',
            self::TRAINING_DATA_MANAGE => 'Nhập dữ liệu đào tạo của tổ chức',
            self::TRAINING_DATA_VIEW => 'Xem dữ liệu đào tạo toàn tỉnh',
            self::TRAINING_DATA_CONFIRM => 'Xác nhận dữ liệu đào tạo',
            self::TRAINING_ORDER_PLACE => 'Gửi đơn đặt hàng đào tạo',
            self::TRAINING_ORDER_RESPOND => 'Nhận đơn đặt hàng đào tạo',
            self::EQUIPMENT_SHARE_MANAGE => 'Cho mượn và mượn thiết bị thực hành',
            self::LABOR_STATISTICS => 'Xem số liệu lao động tổng hợp toàn tỉnh',
            self::LABOR_SENSITIVE_VIEW => 'Xem dân tộc, khuyết tật của người lao động',
            self::AI_LIMITED_READ => 'Đọc dữ liệu hạn chế cho tác vụ AI',
            self::AI_DRAFT_WRITE => 'Ghi gợi ý nháp (AI draft)',
            self::SUBSCRIPTION_VIEW => 'Xem gói dịch vụ',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::PROFILE_MANAGE => 'Hồ sơ cá nhân',
            self::EVIDENCE_CRUD, self::RESTRICTED_EVIDENCE_VIEW, self::EVIDENCE_VERIFY => 'Minh chứng (EVM)',
            self::TWIN_VIEW, self::TWIN_MANAGE, self::TWIN_MANAGE_OWN => 'Bản sao số (TWE)',
            self::CONSENT_MANAGE => 'Quyền riêng tư (PRV)',
            self::USERS_VIEW, self::USERS_HR, self::USERS_MANAGE, self::IAM_FULL => 'Tài khoản (IAM)',
            self::ASSESSMENT_VIEW, self::ASSESSMENT_CONFIG, self::ASSESSMENT_RESULTS,
            self::ASSESSMENT_REPROCESS, self::ASSESSMENT_MANAGE, self::ASSESSMENT_EXECUTE,
            self::CFM_FULL, self::ROLE_PROFILE_MANAGE_OWN, self::RULES_MANAGE => 'Khung năng lực (CFM)',
            self::GAP_DEV_MANAGE, self::GAP_DEV_VIEW_OWN, self::DEV_ACTIVITY_MANAGE, self::INTERVENTION_RESULT_VIEW,
            self::TRAINING_ORDER_PLACE, self::TRAINING_ORDER_RESPOND, self::EQUIPMENT_SHARE_MANAGE => 'Phát triển (DEV)',
            self::CLARIFICATION_REQUEST => 'Xử lý minh chứng',
            self::CONSENT_RECORD, self::LABOR_VIEW, self::LABOR_MANAGE, self::LABOR_SENSITIVE_VIEW => 'Quyền riêng tư (PRV)',
            self::REPORTING_PERIOD_SUBMIT, self::REPORTING_PERIOD_APPROVE, self::LABOR_STATISTICS,
            self::DEMAND_MANAGE, self::DEMAND_CONFIRM, self::TRAINING_DATA_MANAGE, self::TRAINING_DATA_VIEW, self::TRAINING_DATA_CONFIRM,
            self::CEO_DASH_FULL, self::REPORTS_VIEW, self::FORECAST_VIEW => 'Báo cáo (PRV)',
            self::CAMPAIGN_MANAGE, self::CAMPAIGN_MANAGE_OWN => 'Chiến dịch Pilot',
            self::APPRAISAL_MANAGE, self::APPRAISAL_MANAGE_OWN, self::APPRAISAL_SCORE => 'Đánh giá năng lực (TWE)',
            self::PROMPT_MGMT, self::AI_LIMITED_READ, self::AI_DRAFT_WRITE => 'Điều phối AI (AIM)',
            self::SYS_CONFIG_MANAGE => 'Hệ thống',
            self::SUBSCRIPTION_VIEW => 'Gói dịch vụ',
        };
    }

    public function level(): string
    {
        return str_ends_with($this->value, 'view') || str_ends_with($this->value, 'results')
            ? 'View'
            : 'Full';
    }
}

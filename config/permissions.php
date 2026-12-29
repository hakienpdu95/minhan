<?php
use App\Enums\RoleEnum as R;
use App\Enums\PermissionEnum as P;

return [

    R::Individual->value => [
        P::PROFILE_MANAGE->value,
        P::EVIDENCE_CRUD->value,
        P::TWIN_VIEW->value,
        P::CONSENT_MANAGE->value,
        P::GAP_DEV_VIEW_OWN->value,
    ],

    R::OrgManager->value => [
        P::USERS_VIEW->value,
        P::USERS_HR->value,
        P::USERS_MANAGE->value,
        P::ASSESSMENT_MANAGE->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_CONFIG->value,
        P::ASSESSMENT_RESULTS->value,
        P::ASSESSMENT_REPROCESS->value,
        P::GAP_DEV_MANAGE->value,
        P::CEO_DASH_FULL->value,
        P::CAMPAIGN_MANAGE_OWN->value,
        P::DEMAND_MANAGE->value,
        P::TRAINING_ORDER_PLACE->value,
        P::ROLE_PROFILE_MANAGE_OWN->value,
        P::APPRAISAL_MANAGE_OWN->value,
        P::APPRAISAL_SCORE->value,
        P::TWIN_MANAGE_OWN->value,
    ],

    R::TrainingCenter->value => [
        P::DEV_ACTIVITY_MANAGE->value,
        P::INTERVENTION_RESULT_VIEW->value,
        P::TRAINING_DATA_MANAGE->value,
        P::TRAINING_ORDER_RESPOND->value,
        P::EQUIPMENT_SHARE_MANAGE->value,
    ],

    R::Assessor->value => [
        P::ASSESSMENT_EXECUTE->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_RESULTS->value,
        P::RESTRICTED_EVIDENCE_VIEW->value,
        P::CLARIFICATION_REQUEST->value,
        P::EVIDENCE_VERIFY->value,
        P::APPRAISAL_SCORE->value,
    ],

    R::BusinessAdmin->value => [
        P::CFM_FULL->value,
        P::RULES_MANAGE->value,
        P::CAMPAIGN_MANAGE->value,
        P::APPRAISAL_MANAGE->value,
        P::TWIN_MANAGE->value,
        P::GAP_DEV_MANAGE->value,
        P::PROMPT_MGMT->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_CONFIG->value,
        P::ASSESSMENT_RESULTS->value,
        P::ASSESSMENT_REPROCESS->value,
        P::SUBSCRIPTION_VIEW->value,
        P::REPORTING_PERIOD_SUBMIT->value,
        P::CONSENT_RECORD->value,
        P::LABOR_VIEW->value,
        P::LABOR_MANAGE->value,
        P::DEMAND_MANAGE->value,
        P::TRAINING_DATA_MANAGE->value,
        P::TRAINING_ORDER_PLACE->value,
        P::TRAINING_ORDER_RESPOND->value,
        P::EQUIPMENT_SHARE_MANAGE->value,
    ],

    R::SystemAdmin->value => [
        P::IAM_FULL->value,
        P::SYS_CONFIG_MANAGE->value,
        P::USERS_VIEW->value,
        P::USERS_HR->value,
        P::USERS_MANAGE->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_CONFIG->value,
        P::ASSESSMENT_RESULTS->value,
        P::ASSESSMENT_REPROCESS->value,
        P::SUBSCRIPTION_VIEW->value,
    ],

    R::Regulator->value => [
        P::REPORTS_VIEW->value,
        P::FORECAST_VIEW->value,
        P::REPORTING_PERIOD_APPROVE->value,
        P::LABOR_STATISTICS->value,
    ],

    // Ba vai trò dưới còn bị giới hạn theo địa bàn, xem App\Support\AreaScope.
    R::WardOfficer->value => [
        P::CONSENT_RECORD->value,
        P::LABOR_VIEW->value,
        P::LABOR_MANAGE->value,
    ],

    R::ZoneManager->value => [
        P::DEMAND_CONFIRM->value,
    ],

    R::LaborDepartment->value => [
        P::DEMAND_CONFIRM->value,
        P::TRAINING_DATA_VIEW->value,
        P::TRAINING_DATA_CONFIRM->value,
        P::LABOR_STATISTICS->value,
        P::REPORTS_VIEW->value,
    ],

    R::AiAgent->value => [
        P::AI_LIMITED_READ->value,
        P::AI_DRAFT_WRITE->value,
    ],
];

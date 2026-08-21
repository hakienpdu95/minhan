<?php
use App\Enums\RoleEnum as R;
use App\Enums\PermissionEnum as P;

return [

    R::BusinessAdmin->value => [
        P::CEO_DASH_FULL->value,
        P::SUBSCRIPTION_VIEW->value,
        P::SALES_AI_VIEW->value,
        P::SALES_AI_USE->value,
        P::PROMPT_VIEW->value,
        P::AI_LOGS_VIEW->value,
        P::AI_COPILOT_USE->value,
        P::AI_COPILOT_VIEW_USAGE->value,
        P::USERS_VIEW->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_RESULTS->value,
        P::EXPORT_REQUEST_VIEW->value,
        P::EXPORT_REQUEST_APPROVE->value,
    ],

    R::OrgManager->value => [
        P::CEO_DASH_FULL->value,
        P::SALES_AI_VIEW->value,
        P::PROMPT_VIEW->value,
        P::AI_LOGS_VIEW->value,
        P::AI_COPILOT_USE->value,
        P::AI_COPILOT_VIEW_USAGE->value,
        P::USERS_VIEW->value,
        P::USERS_HR->value,
        P::USERS_MANAGE->value,
        P::AUDIT_VIEW->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_CONFIG->value,
        P::ASSESSMENT_RESULTS->value,
        P::ASSESSMENT_REPROCESS->value,
        P::EXPORT_REQUEST_VIEW->value,
        P::EXPORT_REQUEST_APPROVE->value,
    ],

    R::AiAgent->value => [
        P::CEO_DASH_VIEW->value,
        P::SALES_AI_CONFIG_PROMPT->value,
        P::PROMPT_FULL->value,
        P::AI_LOGS_FULL->value,
        P::AI_COPILOT_USE->value,
        P::AI_COPILOT_CONFIG->value,
        P::AI_COPILOT_VIEW_USAGE->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_CONFIG->value,
        P::ASSESSMENT_RESULTS->value,
        P::ASSESSMENT_REPROCESS->value,
        P::EXPORT_REQUEST_VIEW->value,
    ],

    R::SystemAdmin->value => [
        P::SUBSCRIPTION_VIEW->value,
        P::CEO_DASH_CONFIG->value,
        P::SALES_AI_CONFIG->value,
        P::PROMPT_ADMIN_CONFIG->value,
        P::AI_LOGS_FULL->value,
        P::AI_COPILOT_USE->value,
        P::AI_COPILOT_CONFIG->value,
        P::AI_COPILOT_VIEW_USAGE->value,
        P::USERS_MANAGE->value,
        P::ROLES_MANAGE->value,
        P::INTEGRATION_MANAGE->value,
        P::AUDIT_VIEW->value,
        P::SYSTEM_CONFIG->value,
        P::ASSESSMENT_VIEW->value,
        P::ASSESSMENT_CONFIG->value,
        P::ASSESSMENT_RESULTS->value,
        P::ASSESSMENT_REPROCESS->value,
        P::EXPORT_REQUEST_VIEW->value,
        P::EXPORT_REQUEST_APPROVE->value,
    ],

    R::Regulator->value => [
        P::CEO_DASH_VIEW->value,
        P::EXPORT_REQUEST_VIEW->value,
    ],

    R::Individual->value     => [],
    R::TrainingCenter->value => [],
    R::Assessor->value       => [],
];

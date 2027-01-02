<?php

namespace App\Support;

use App\Enums\PermissionEnum as P;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceClarificationRequest;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Models\EvidenceVerification;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\Twin\Models\TwinStateNode;

final class SensitiveDataAccess
{
    private const SENSITIVE_PERMISSIONS = [
        P::EVIDENCE_CRUD->value,
        P::EVIDENCE_VERIFY->value,
        P::RESTRICTED_EVIDENCE_VIEW->value,
        P::CLARIFICATION_REQUEST->value,
        P::TWIN_VIEW->value,
        P::TWIN_MANAGE->value,
        P::TWIN_MANAGE_OWN->value,
        P::PROFILE_MANAGE->value,
        P::CONSENT_RECORD->value,
        P::CONSENT_RECORD_TWIN->value,
        P::EVIDENCE_SUBMIT_FOR->value,
        P::CONSENT_STATUS_VIEW->value,
        P::LABOR_VIEW->value,
        P::LABOR_MANAGE->value,
        P::LABOR_CONFIRM->value,
        P::PERSON_LINK->value,
        P::LABOR_SENSITIVE_VIEW->value,
        P::CONSENT_MANAGE->value,
        P::GAP_DEV_MANAGE->value,
    ];

    /**
     * Quyền chỉ được gán đích danh trong config/permissions.php hoặc bởi quản trị. Các vai trò mẫu "nhận tất cả"
     * (owner/admin/manager) không được tự có, nếu không mỗi lần db:seed sẽ mở dữ liệu người lao động cho họ.
     */
    public const EXPLICIT_GRANT_ONLY = [
        P::CONSENT_RECORD->value,
        P::CONSENT_RECORD_TWIN->value,
        P::EVIDENCE_SUBMIT_FOR->value,
        P::CONSENT_STATUS_VIEW->value,
        P::LABOR_VIEW->value,
        P::LABOR_MANAGE->value,
        P::LABOR_CONFIRM->value,
        P::PERSON_LINK->value,
        P::LABOR_SENSITIVE_VIEW->value,
        P::LABOR_STATISTICS->value,
        P::DEMAND_CONFIRM->value,
        P::TRAINING_ORDER_OVERSEE->value,
        P::TRAINING_DATA_VIEW->value,
        P::TRAINING_DATA_CONFIRM->value,
        P::REPORTING_PERIOD_SUBMIT->value,
        P::REPORTING_PERIOD_APPROVE->value,
        P::INDICATOR_APPROVE->value,
    ];

    private const SENSITIVE_MODELS = [
        Person::class,
        PersonIdentifier::class,
        LaborProfile::class,
        Consent::class,
        Evidence::class,
        EvidenceFile::class,
        EvidenceVerification::class,
        EvidenceClarificationRequest::class,
        EvidenceCriterionMapping::class,
        TwinStateNode::class,
        AppraisalForm::class,
        GapAnalysis::class,
    ];

    public static function sensitivePermissionNames(): array
    {
        return self::SENSITIVE_PERMISSIONS;
    }

    public static function isSensitive(string $ability, array $arguments): bool
    {
        if (in_array($ability, self::SENSITIVE_PERMISSIONS, true)) {
            return true;
        }

        foreach ($arguments as $argument) {
            if (is_object($argument) && in_array($argument::class, self::SENSITIVE_MODELS, true)) {
                return true;
            }
        }

        return false;
    }
}

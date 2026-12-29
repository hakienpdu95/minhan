<?php

namespace App\Support;

use App\Enums\PermissionEnum as P;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceClarificationRequest;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Models\EvidenceVerification;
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
        P::LABOR_SENSITIVE_VIEW->value,
        P::CONSENT_MANAGE->value,
        P::GAP_DEV_MANAGE->value,
        P::GAP_DEV_VIEW_OWN->value,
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

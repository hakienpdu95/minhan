<?php

namespace Modules\Evidence\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class EvidenceCriterionMappingPolicy
{
    public function updateStatus(User $user, EvidenceCriterionMapping $mapping): bool
    {
        if ($user->person !== null && $user->person->id === $mapping->evidence->person_id) {
            return false;
        }

        return $user->can(P::EVIDENCE_VERIFY->value) && $mapping->evidence->isReviewableBy($user);
    }

    public function delete(User $user, EvidenceCriterionMapping $mapping): bool
    {
        if ($user->can(P::EVIDENCE_CRUD->value) && $user->person?->id === $mapping->evidence->person_id) {
            return true;
        }

        return $user->can(P::EVIDENCE_VERIFY->value) && $mapping->evidence->isReviewableBy($user);
    }
}

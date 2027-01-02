<?php

namespace Modules\Evidence\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;

class EvidencePolicy
{
    public function viewAny(User $user): bool
    {
        return EvidenceSubmissionPolicy::staffMaySubmit($user) || $user->can(P::EVIDENCE_CRUD->value) || $user->can(P::RESTRICTED_EVIDENCE_VIEW->value);
    }

    public function view(User $user, Evidence $evidence): bool
    {
        if ($user->can(P::EVIDENCE_CRUD->value) && $user->person?->owns($evidence->person_id)) {
            return true;
        }

        return $evidence->isSubmittedFor($user) || ($user->can(P::RESTRICTED_EVIDENCE_VIEW->value) && $evidence->isReviewableBy($user));
    }

    public function create(User $user): bool
    {
        return $user->can(P::EVIDENCE_CRUD->value) || EvidenceSubmissionPolicy::staffMaySubmit($user);
    }

    public function delete(User $user, Evidence $evidence): bool
    {
        return $user->can(P::EVIDENCE_CRUD->value) && (bool) $user->person?->owns($evidence->person_id);
    }

    public function withdraw(User $user, Evidence $evidence): bool
    {
        return $this->delete($user, $evidence);
    }

    public function verify(User $user, Evidence $evidence): bool
    {
        if ($user->person?->owns($evidence->person_id) || $evidence->submitted_by === $user->id) {
            return false;
        }

        return $user->can(P::EVIDENCE_VERIFY->value) && $evidence->isReviewableBy($user);
    }

    public function requestClarification(User $user, Evidence $evidence): bool
    {
        return $user->can(P::CLARIFICATION_REQUEST->value) && $evidence->isReviewableBy($user);
    }

    public function mapToCriteria(User $user, Evidence $evidence): bool
    {
        if ($user->can(P::EVIDENCE_CRUD->value) && $user->person?->owns($evidence->person_id)) {
            return true;
        }

        return $user->can(P::EVIDENCE_VERIFY->value) && $evidence->isReviewableBy($user);
    }
}

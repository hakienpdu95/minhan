<?php

namespace Modules\Evidence\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class EvidenceClarificationRequestPolicy
{
    public function view(User $user, EvidenceClarificationRequest $request): bool
    {
        return $this->isOwner($user, $request) || $request->evidence->isSubmittedFor($user) || ($user->can(P::RESTRICTED_EVIDENCE_VIEW->value) && $request->evidence->isReviewableBy($user));
    }

    public function reply(User $user, EvidenceClarificationRequest $request): bool
    {
        return $this->isOwner($user, $request) || $request->evidence->isSubmittedFor($user) || ($user->can(P::EVIDENCE_VERIFY->value) && $request->evidence->isReviewableBy($user));
    }

    public function resolve(User $user, EvidenceClarificationRequest $request): bool
    {
        return $user->can(P::EVIDENCE_VERIFY->value) && $request->evidence->isReviewableBy($user);
    }

    private function isOwner(User $user, EvidenceClarificationRequest $request): bool
    {
        return (bool) $user->person?->owns($request->evidence->person_id);
    }
}

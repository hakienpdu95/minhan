<?php

namespace Modules\Evidence\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Evidence\Models\EvidenceClarificationRequest;

class EvidenceClarificationRequestPolicy
{
    public function view(User $user, EvidenceClarificationRequest $request): bool
    {
        return $this->isOwner($user, $request) || $user->can(P::RESTRICTED_EVIDENCE_VIEW->value);
    }

    public function reply(User $user, EvidenceClarificationRequest $request): bool
    {
        return $this->isOwner($user, $request) || $user->can(P::EVIDENCE_VERIFY->value);
    }

    public function resolve(User $user, EvidenceClarificationRequest $request): bool
    {
        return $user->can(P::EVIDENCE_VERIFY->value);
    }

    private function isOwner(User $user, EvidenceClarificationRequest $request): bool
    {
        return $user->person?->id === $request->evidence->person_id;
    }
}

<?php

namespace Modules\RulesEngine\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class ScoringRuleFamilyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::RULES_MANAGE->value);
    }

    public function view(User $user, ScoringRuleFamily $family): bool
    {
        return $user->can(P::RULES_MANAGE->value);
    }

    public function create(User $user): bool
    {
        return $user->can(P::RULES_MANAGE->value);
    }

    public function update(User $user, ScoringRuleFamily $family): bool
    {
        return $user->can(P::RULES_MANAGE->value);
    }

    public function delete(User $user, ScoringRuleFamily $family): bool
    {
        return $user->can(P::RULES_MANAGE->value);
    }
}

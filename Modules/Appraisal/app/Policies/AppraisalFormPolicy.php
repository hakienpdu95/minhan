<?php

namespace Modules\Appraisal\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalForm;

class AppraisalFormPolicy
{
    public function view(User $user, AppraisalForm $form): bool
    {
        if ($user->can(P::APPRAISAL_MANAGE->value)) {
            return true;
        }

        if ($user->can(P::APPRAISAL_MANAGE_OWN->value)
            && $form->assignment->cycle->organization_id === $user->current_organization_id) {
            return true;
        }

        return $this->isOwnAssessor($user, $form);
    }

    public function score(User $user, AppraisalForm $form): bool
    {
        if (! $this->isOwnAssessor($user, $form)) {
            return false;
        }

        if ($form->assignment->assessment_method === AssessmentMethod::Self) {
            return true;
        }

        return $user->can(P::APPRAISAL_SCORE->value);
    }

    private function isOwnAssessor(User $user, AppraisalForm $form): bool
    {
        return $user->person !== null
            && $user->person->id === $form->assignment->assessor_person_id;
    }
}

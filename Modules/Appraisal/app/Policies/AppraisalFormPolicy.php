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
        return $this->manage($user, $form) || $this->isOwnAssessor($user, $form);
    }

    /** Chốt, hủy phiếu: chỉ đơn vị mở đợt. Người chấm được mời từ đơn vị khác không chốt được, dù là quản lý ở đơn vị mình. */
    public function manage(User $user, AppraisalForm $form): bool
    {
        return ($user->can(P::APPRAISAL_MANAGE->value) || $user->can(P::APPRAISAL_MANAGE_OWN->value))
            && $user->managesOrganization($form->assignment->organizationId());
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
            && $user->person->owns($form->assignment->assessor_person_id);
    }
}

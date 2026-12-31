<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class SubmitAppraisalFormAction
{
    use AsAction;

    public function handle(AppraisalForm $form): AppraisalForm
    {
        if (! $form->status->isEditable()) {
            throw new \DomainException('Phiếu không ở trạng thái nháp, không thể nộp.');
        }
        $form->assignment->assertConsent();

        $requiredCompetencyIds = $form->assignment->competencyScope() ?? RoleProfileCompetency::query()
            ->where('role_profile_id', $form->assignment->role_profile_id)
            ->where('is_mandatory', true)
            ->whereNotNull('competency_id')
            ->pluck('competency_id');

        $scoredCompetencyIds = $form->criterionResults()->pluck('competency_id');

        $missing = $requiredCompetencyIds->diff($scoredCompetencyIds);
        if ($missing->isNotEmpty()) {
            throw new \DomainException('Còn ' . $missing->count() . ' năng lực bắt buộc chưa được chấm điểm.');
        }

        DB::transaction(function () use ($form) {
            $form->update([
                'status'       => AppraisalFormStatus::Submitted->value,
                'submitted_at' => now(),
            ]);

            $form->assignment->update(['status' => AppraisalAssignmentStatus::Submitted->value]);
            ActivityLogger::record('appraisal', 'form.submitted', $form, ['assignment_id' => $form->assignment_id]);
        });

        return $form;
    }
}

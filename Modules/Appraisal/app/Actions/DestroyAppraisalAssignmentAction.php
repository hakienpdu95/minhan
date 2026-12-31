<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Models\AppraisalAssignment;

class DestroyAppraisalAssignmentAction
{
    use AsAction;

    public function handle(AppraisalAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment) {
            $assignment->form()->lockForUpdate()->first();
            if (AppraisalAssignment::whereKey($assignment->id)->scored()->exists()) {
                throw new \DomainException('Phiếu đánh giá đã chốt nên không xóa được phân công. Hãy hủy phiếu trước.');
            }
            $assignment->delete();
            $assignment->cycle->refreshStatus();
            ActivityLogger::record('appraisal', 'assignment.deleted', $assignment, $assignment->only(['cycle_id', 'subject_person_id', 'assessor_person_id', 'role_profile_id']));
        });
    }
}

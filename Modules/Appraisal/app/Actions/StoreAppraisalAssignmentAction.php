<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;

class StoreAppraisalAssignmentAction
{
    use AsAction;

    public function handle(AppraisalCycle $cycle, StoreAppraisalAssignmentData $data): AppraisalAssignment
    {
        $method = AssessmentMethod::from($data->assessment_method);
        $isSelf = $data->subject_person_id === $data->assessor_person_id;

        if ($method === AssessmentMethod::Self && ! $isSelf) {
            throw new \DomainException('Phương pháp "Tự đánh giá" bắt buộc Người chấm phải chính là Người được đánh giá.');
        }

        if ($method !== AssessmentMethod::Self && $isSelf) {
            throw new \DomainException('Phương pháp "' . $method->label() . '" bắt buộc Người chấm phải khác Người được đánh giá.');
        }

        $dueDate = Carbon::parse($data->due_date);
        if ($dueDate->lt($cycle->start_date) || ($cycle->end_date !== null && $dueDate->gt($cycle->end_date))) {
            throw new \DomainException('Hạn chót phải nằm trong khoảng thời gian của đợt đánh giá.');
        }

        $exists = $cycle->assignments()
            ->where('subject_person_id', $data->subject_person_id)
            ->where('assessor_person_id', $data->assessor_person_id)
            ->where('assessment_method', $data->assessment_method)
            ->exists();

        if ($exists) {
            throw new \DomainException('Đã tồn tại phân công với đúng người được đánh giá, người chấm và phương pháp này trong đợt.');
        }

        return DB::transaction(function () use ($cycle, $data) {
            $assignment = $cycle->assignments()->create([
                'subject_person_id'  => $data->subject_person_id,
                'assessor_person_id' => $data->assessor_person_id,
                'role_profile_id'    => $data->role_profile_id,
                'assessment_method'  => $data->assessment_method,
                'due_date'           => $data->due_date,
                'status'             => AppraisalAssignmentStatus::Pending->value,
            ]);

            $assignment->form()->create([
                'framework_version_id' => $data->framework_version_id,
                'status'               => AppraisalFormStatus::Draft->value,
            ]);

            return $assignment;
        });
    }
}

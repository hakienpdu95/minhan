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
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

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

        if (RoleProfile::whereKey($data->role_profile_id)->where('status', RoleProfileStatus::Retired)->exists()) {
            throw new \DomainException('Hồ sơ vị trí này đã thu hồi. Hãy chọn phiên bản đang hiệu lực.');
        }

        $this->ensureFrameworkCanScore($cycle, $data);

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

    /** Báo ngay khi giao việc, thay vì để người chấm làm xong mới biết phiếu không chốt được. */
    private function ensureFrameworkCanScore(AppraisalCycle $cycle, StoreAppraisalAssignmentData $data): void
    {
        $framework = CompetencyFramework::findOrFail($data->framework_version_id);
        if ($framework->status !== CompetencyFrameworkStatus::Active) {
            throw new \DomainException("Khung năng lực {$framework->code} {$framework->version} đang ở trạng thái \"{$framework->status->label()}\", chưa dùng để đánh giá được.");
        }
        if (! $framework->isUsableBy($cycle->organization_id)) {
            throw new \DomainException("Khung năng lực {$framework->code} là khung riêng của {$framework->ownerLabel()}, đợt đánh giá này không dùng được.");
        }
        app(CompetencyScorer::class)->ruleFor($framework->id);

        $covered = $framework->frameworkCompetencies()->with('competencyVersion')->get()->pluck('competencyVersion.competency_id');
        $missing = RoleProfileCompetency::where('role_profile_id', $data->role_profile_id)->where('is_mandatory', true)
            ->whereNotNull('competency_id')->whereNotIn('competency_id', $covered)->count();
        if ($missing > 0) {
            throw new \DomainException("Khung năng lực {$framework->code} {$framework->version} thiếu {$missing} năng lực bắt buộc của hồ sơ vị trí.");
        }
    }
}

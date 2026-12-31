<?php

namespace Modules\Appraisal\Actions;

use App\Enums\RoleEnum;
use App\Models\Membership;
use App\Models\Person;
use App\Models\User;
use App\Support\TwinConsent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Support\CycleCandidates;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class StoreAppraisalAssignmentAction
{
    use AsAction;

    /** @param  list<string>  $competencyIds  chỉ chấm các năng lực này; rỗng là chấm hết năng lực của vị trí */
    public function handle(AppraisalCycle $cycle, StoreAppraisalAssignmentData $data, array $competencyIds = []): AppraisalAssignment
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

        $this->ensureSameOrganization($cycle, $data, $method);

        $this->ensureFrameworkCanScore($cycle, $data);
        TwinConsent::assert($data->subject_person_id, $cycle->organization_id);

        $existing = $cycle->assignments()
            ->where('subject_person_id', $data->subject_person_id)
            ->where('assessor_person_id', $data->assessor_person_id)
            ->where('assessment_method', $data->assessment_method)
            ->with('form')->first();
        // Phiếu cũ đã hủy thì giao lại được; phiếu đó vẫn giữ trong lịch sử.
        $replaced = $existing?->form?->status === AppraisalFormStatus::Voided ? $existing : null;

        if ($existing !== null && $replaced === null) {
            throw new \DomainException('Đã tồn tại phân công với đúng người được đánh giá, người chấm và phương pháp này trong đợt.');
        }

        if ($cycle->training_order_id !== null && $competencyIds === []) {
            throw new \DomainException('Đợt đánh giá lại sau đào tạo lấy học viên từ đơn đào tạo, không thêm phân công được.');
        }
        $competencyIds = array_unique($competencyIds);
        if (RoleProfileCompetency::where('role_profile_id', $data->role_profile_id)->whereIn('competency_id', $competencyIds)->count() !== count($competencyIds)) {
            throw new \DomainException('Có năng lực cần chấm không còn trong hồ sơ vị trí đang hiệu lực.');
        }

        return DB::transaction(function () use ($cycle, $data, $competencyIds, $replaced) {
            $replaced?->delete();
            $assignment = $cycle->assignments()->create([
                'subject_person_id'  => $data->subject_person_id,
                'assessor_person_id' => $data->assessor_person_id,
                'role_profile_id'    => $data->role_profile_id,
                'assessment_method'  => $data->assessment_method,
                'due_date'           => $data->due_date,
                'status'             => AppraisalAssignmentStatus::Pending->value,
            ]);

            $assignment->scopedCompetencies()->createMany(array_map(fn (string $id) => ['competency_id' => $id], $competencyIds));

            $assignment->form()->create([
                'framework_version_id' => $data->framework_version_id,
                'status'               => AppraisalFormStatus::Draft->value,
            ]);

            $cycle->refreshStatus();
            ActivityLogger::record('appraisal', 'assignment.created', $assignment, ['cycle_id' => $cycle->id] + $data->toArray());

            return $assignment;
        });
    }

    /**
     * Người được đánh giá và hồ sơ vị trí phải thuộc đơn vị của đợt. Người chấm cũng vậy, trừ chuyên gia thẩm định:
     * được mời từ đơn vị khác, nhưng phải có vai trò Người đánh giá, vì giao việc là cho người đó xem minh chứng.
     */
    private function ensureSameOrganization(AppraisalCycle $cycle, StoreAppraisalAssignmentData $data, AssessmentMethod $method): void
    {
        $profile = RoleProfile::findOrFail($data->role_profile_id);
        if ($profile->organization_id !== $cycle->organization_id) {
            throw new \DomainException('Hồ sơ vị trí này thuộc đơn vị khác với đợt đánh giá.');
        }
        if ($profile->status !== RoleProfileStatus::Active) {
            throw new \DomainException("Hồ sơ vị trí này đang ở trạng thái \"{$profile->status->label()}\". Hãy chọn phiên bản đang hiệu lực.");
        }

        $members = Membership::query()->activeNow()->where('organization_id', $cycle->organization_id)
            ->whereIn('person_id', [$data->subject_person_id, $data->assessor_person_id])->pluck('person_id');
        if (! $members->contains($data->subject_person_id)) {
            throw new \DomainException('Người được đánh giá không thuộc đơn vị của đợt đánh giá.');
        }
        if (! $members->contains($data->assessor_person_id) && ! ($method === AssessmentMethod::Expert && $this->isAssessor($data->assessor_person_id))) {
            throw new \DomainException('Người chấm không thuộc đơn vị của đợt đánh giá. Chỉ mời được chuyên gia thẩm định có vai trò Người đánh giá từ đơn vị khác.');
        }
        if ($method === AssessmentMethod::Self) {
            if (Person::whereKey($data->subject_person_id)->whereNull('user_id')->exists()) {
                throw new \DomainException('Người này chưa có tài khoản nên không tự đánh giá được. Hãy giao quản lý hoặc chuyên gia chấm.');
            }
        } elseif ($members->contains($data->assessor_person_id) && ! CycleCandidates::canScore($data->assessor_person_id, $cycle->organization_id)) {
            throw new \DomainException('Người chấm chưa có tài khoản hoặc chưa có quyền chấm phiếu tại đơn vị này.');
        }
    }

    /** Vai trò gán theo từng tổ chức, còn chuyên gia ở tổ chức khác, nên tra thẳng bảng gán thay vì hasRole(). */
    private function isAssessor(string $personId): bool
    {
        return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', RoleEnum::Assessor->value)->where('model_type', (new User())->getMorphClass())
            ->whereIn('model_id', Person::whereKey($personId)->whereNotNull('user_id')->select('user_id'))->exists();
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

        $blank = $framework->standardsWithoutCriteria(RoleProfileCompetency::where('role_profile_id', $data->role_profile_id)->where('is_mandatory', true)->whereNotNull('competency_id')->pluck('competency_id'));
        if ($blank->isNotEmpty()) {
            throw new \DomainException("Khung năng lực {$framework->code} {$framework->version} chưa có tiêu chí để chấm: {$blank->implode(', ')}. Bổ sung tiêu chí ở bản khung mới rồi giao đánh giá.");
        }
    }
}

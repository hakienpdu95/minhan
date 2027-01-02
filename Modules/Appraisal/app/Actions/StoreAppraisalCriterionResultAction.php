<?php

namespace Modules\Appraisal\Actions;

use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\FrameworkCompetency;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class StoreAppraisalCriterionResultAction
{
    use AsAction;

    public function handle(AppraisalForm $form, StoreAppraisalCriterionResultData $data): AppraisalCriterionResult
    {
        if (! $form->status->isEditable()) {
            throw new \DomainException('Phiếu đã nộp, không thể chỉnh sửa điểm.');
        }
        $form->assignment->assertConsent();

        $criterion = Criterion::with('proficiencyLevel.competencyVersion')->findOrFail($data->criterion_id);
        $competencyId = $criterion->proficiencyLevel->competencyVersion->competency_id;

        if (! FrameworkCompetency::where('framework_version_id', $form->framework_version_id)
            ->where('competency_version_id', $criterion->proficiencyLevel->competency_version_id)->exists()) {
            throw new \DomainException('Tiêu chí này không thuộc khung năng lực của phiếu.');
        }

        if ($form->assignment->competencyScope()?->contains($competencyId) === false) {
            throw new \DomainException('Phiếu đánh giá lại chỉ chấm các năng lực đã học.');
        }

        if ($data->is_below_first_level) {
            // Ghi vào tiêu chí L1 với điểm 0 và không gắn cấp độ: đã chấm và chưa đạt, khác hẳn "chưa đủ dữ liệu".
            $criterion = Criterion::with('proficiencyLevel.competencyVersion')->whereHas('proficiencyLevel', fn ($q) => $q
                ->where('competency_version_id', $criterion->proficiencyLevel->competency_version_id)->where('level_value', 1))->orderBy('order_column')->orderBy('id')->first()
                ?? throw new \DomainException('Năng lực này chưa có tiêu chí cấp Nhận biết nên chưa ghi được "Chưa đạt cấp nào".');
        }

        $mappingIds = array_values(array_filter($data->mapping_ids));

        if (! $data->is_insufficient_data
            && $mappingIds === []
            && blank($data->justification_reason)) {
            throw new \DomainException('Phải viện dẫn minh chứng hoặc ghi lý do điều chỉnh cho năng lực này.');
        }

        $mappings = collect();
        if ($mappingIds !== []) {
            $mappings = EvidenceCriterionMapping::query()->whereIn('id', $mappingIds)
                ->with(['evidence.verification', 'criterion.proficiencyLevel.competencyVersion'])->get();

            if ($mappings->count() !== count($mappingIds)) {
                throw new \DomainException('Một hoặc nhiều minh chứng được chọn không tồn tại.');
            }

            if ($mappings->contains(fn (EvidenceCriterionMapping $m) => $m->status !== EvidenceCriterionMappingStatus::Confirmed)) {
                throw new \DomainException('Chỉ được viện dẫn ánh xạ minh chứng đã được xác nhận.');
            }

            $subject = Person::groupOf($form->assignment->subject_person_id)->pluck('id')->all();
            foreach ($mappings as $mapping) {
                if (! in_array($mapping->evidence->person_id, $subject, true)
                    || $mapping->criterion->proficiencyLevel->competencyVersion->competency_id !== $competencyId) {
                    throw new \DomainException('Chỉ được viện dẫn minh chứng của chính người được đánh giá, cho đúng năng lực đang chấm.');
                }
                if ($mapping->evidence->organization_id !== $form->assignment->organizationId()) {
                    throw new \DomainException('Minh chứng này nộp cho đơn vị khác nên không viện dẫn được. Muốn dùng, chủ minh chứng nộp lại cho đơn vị này.');
                }
                $mapping->evidence->assertConsent();
                if (! $mapping->evidence->isUsableForScoring()) {
                    throw new \DomainException("Minh chứng \"{$mapping->evidence->title}\" chưa được xác minh, hoặc đã bị từ chối, thu hồi, hết hạn.");
                }
            }
        }


        return DB::transaction(function () use ($form, $data, $criterion, $competencyId, $mappingIds) {
            // Khóa ánh xạ sẽ viện dẫn, để minh chứng không bị xóa giữa lúc ghi điểm.
            if (EvidenceCriterionMapping::whereIn('id', $mappingIds)->whereHas('evidence')->lockForUpdate()->count() !== count($mappingIds)) {
                throw new \DomainException('Một hoặc nhiều minh chứng được chọn không tồn tại.');
            }

            AppraisalCriterionResult::query()
                ->where('form_id', $form->id)
                ->where('competency_id', $competencyId)
                ->where('criterion_id', '!=', $criterion->id)
                ->delete();

            $result = AppraisalCriterionResult::updateOrCreate(
                ['form_id' => $form->id, 'criterion_id' => $criterion->id],
                [
                    'competency_id'         => $competencyId,
                    'proficiency_level_id'  => $data->is_insufficient_data || $data->is_below_first_level ? null : $criterion->proficiency_level_id,
                    'numeric_score'         => match (true) {
                        $data->is_insufficient_data => null,
                        $data->is_below_first_level => 0,
                        default                     => $criterion->proficiencyLevel->level_value,
                    },
                    'confidence_level'      => $data->confidence_level,
                    'assessor_notes'        => $data->assessor_notes,
                    'is_insufficient_data'  => $data->is_insufficient_data,
                ]
            );

            $result->resultEvidences()->delete();

            if (! $data->is_insufficient_data) {
                if ($mappingIds !== []) {
                    $result->resultEvidences()->createMany(array_map(
                        fn (string $mappingId) => ['mapping_id' => $mappingId, 'justification_reason' => null],
                        $mappingIds
                    ));
                } else {
                    $result->resultEvidences()->create([
                        'mapping_id'            => null,
                        'justification_reason'  => $data->justification_reason,
                    ]);
                }
            }

            $assignment = $form->assignment;
            if ($assignment->status === AppraisalAssignmentStatus::Pending) {
                $assignment->update(['status' => AppraisalAssignmentStatus::InProgress->value]);
            }

            ActivityLogger::record('appraisal', 'criterion.scored', $form, [
                'competency_id' => $competencyId, 'criterion_id' => $criterion->id, 'score' => $result->numeric_score, 'confidence' => $result->confidence_level, 'mapping_ids' => $mappingIds,
            ]);

            return $result;
        });
    }
}

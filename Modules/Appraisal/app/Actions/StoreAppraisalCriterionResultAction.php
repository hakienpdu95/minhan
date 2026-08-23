<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\CompetencyFramework\Models\Criterion;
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

        $mappingIds = array_values(array_filter($data->mapping_ids));

        if (! $data->is_insufficient_data
            && $mappingIds === []
            && blank($data->justification_reason)) {
            throw new \DomainException('Phải viện dẫn minh chứng hoặc ghi lý do điều chỉnh cho năng lực này.');
        }

        $mappings = collect();
        if ($mappingIds !== []) {
            $mappings = EvidenceCriterionMapping::query()->whereIn('id', $mappingIds)->get();

            if ($mappings->count() !== count($mappingIds)) {
                throw new \DomainException('Một hoặc nhiều minh chứng được chọn không tồn tại.');
            }

            if ($mappings->contains(fn (EvidenceCriterionMapping $m) => $m->status !== EvidenceCriterionMappingStatus::Confirmed)) {
                throw new \DomainException('Chỉ được viện dẫn ánh xạ minh chứng đã được xác nhận.');
            }
        }

        $criterion = Criterion::with('proficiencyLevel.competencyVersion')->findOrFail($data->criterion_id);
        $competencyId = $criterion->proficiencyLevel->competencyVersion->competency_id;

        return DB::transaction(function () use ($form, $data, $criterion, $competencyId, $mappingIds) {
            AppraisalCriterionResult::query()
                ->where('form_id', $form->id)
                ->where('competency_id', $competencyId)
                ->where('criterion_id', '!=', $criterion->id)
                ->delete();

            $result = AppraisalCriterionResult::updateOrCreate(
                ['form_id' => $form->id, 'criterion_id' => $criterion->id],
                [
                    'competency_id'         => $competencyId,
                    'proficiency_level_id'  => $data->is_insufficient_data ? null : $criterion->proficiency_level_id,
                    'numeric_score'         => $data->is_insufficient_data ? null : $criterion->proficiencyLevel->level_value,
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

            return $result;
        });
    }
}

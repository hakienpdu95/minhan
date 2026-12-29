<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

class CreateNewRoleProfileVersionAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, string $newVersion): RoleProfile
    {
        return DB::transaction(function () use ($roleProfile, $newVersion) {
            $newProfile = RoleProfile::create([
                'organization_id'      => $roleProfile->organization_id,
                'job_position_id'      => $roleProfile->job_position_id,
                'version'              => $newVersion,
                'status'               => RoleProfileStatus::Draft->value,
                'effective_from'       => null,
                'effective_to'         => null,
                'target_output'        => $roleProfile->target_output,
                'responsibility_scope' => $roleProfile->responsibility_scope,
                'review_cycle_months'  => $roleProfile->review_cycle_months,
                'job_description'      => $roleProfile->job_description,
                'source_reference'     => $roleProfile->source_reference,
                'approver_id'          => null,
            ]);

            foreach ($roleProfile->tasks as $task) {
                $newProfile->tasks()->create([
                    'name'             => $task->name,
                    'frequency'        => $task->frequency,
                    'description'      => $task->description,
                    'complexity_level' => $task->complexity_level?->value,
                    'risk_level'       => $task->risk_level?->value,
                    'expected_output'     => $task->expected_output,
                    'evaluation_criteria' => $task->evaluation_criteria,
                    'order_column'        => $task->order_column,
                ]);
            }

            foreach ($roleProfile->competencies as $competency) {
                $newProfile->competencies()->create([
                    'competency_id'    => $competency->competency_id,
                    'competency_label' => $competency->competency_label,
                    'min_level'        => $competency->min_level,
                    'target_level'     => $competency->target_level,
                    'is_mandatory'     => $competency->is_mandatory,
                ]);
            }

            // Điều kiện gốc trước, để điều kiện tương đương trỏ được về bản mới.
            $copies = [];
            foreach ($roleProfile->requirements->sortBy(fn ($item) => $item->alternative_of_id !== null) as $requirement) {
                $copy = $requirement->replicate()->fill(['alternative_of_id' => $copies[$requirement->alternative_of_id] ?? null]);
                $copies[$requirement->id] = $newProfile->requirements()->save($copy)->id;
            }

            // Điểm chưa xử lý đi theo bản mới, để không lách được việc rà soát bằng cách tạo phiên bản.
            foreach ($roleProfile->issues()->open()->get() as $issue) {
                $newProfile->issues()->save($issue->replicate());
            }

            return $newProfile;
        });
    }
}

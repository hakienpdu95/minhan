<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

/** Tạo bản nháp kế tiếp, chép từ bản đang hiệu lực; không còn bản hiệu lực thì từ bản đã thu hồi gần nhất. */
class CreateNewRoleProfileVersionAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, string $reason): RoleProfile
    {
        return RoleProfile::withVersions($roleProfile->job_position_id, $roleProfile->organization_id, function ($versions) use ($reason) {
            if ($draft = $versions->firstWhere('status', RoleProfileStatus::Draft)) {
                throw ValidationException::withMessages(['version' => "Đã có bản nháp {$draft->version}. Hãy sửa bản nháp đó, mỗi vị trí chỉ có một bản nháp trong một tổ chức."]);
            }
            $source = RoleProfile::issued($versions) ?? throw ValidationException::withMessages(['version' => 'Vị trí này chưa có bản nào được ban hành để chép.']);

            $source->load(['tasks', 'competencies', 'requirements']);
            $new = RoleProfile::create($source->only(['organization_id', 'job_position_id', 'framework_code', 'responsibility_scope', 'job_description', 'source_reference'])
                + ['status' => RoleProfileStatus::Draft, 'source_profile_id' => $source->id, 'change_reason' => $reason]);

            foreach ($source->tasks as $task) {
                $new->tasks()->create($task->only(['name', 'description', 'expected_output', 'evaluation_criteria', 'order_column']));
            }
            foreach ($source->competencies as $competency) {
                $new->competencies()->create($competency->only(['competency_id', 'competency_label', 'min_level', 'target_level', 'is_mandatory']));
            }

            // Điều kiện gốc trước, để điều kiện tương đương trỏ được về bản mới. Xác nhận thuộc về bản cũ nên không chép: bản mới phải xác nhận lại.
            $copies = [];
            foreach ($source->requirements->sortBy(fn ($item) => $item->alternative_of_id !== null) as $requirement) {
                $copy = $requirement->replicate()->fill(['alternative_of_id' => $requirement->alternative_of_id ? $copies[$requirement->alternative_of_id] : null, 'confirmed_by' => null, 'confirmed_at' => null]);
                $copies[$requirement->id] = $new->requirements()->save($copy)->id;
            }

            // Điểm chưa xử lý đi theo bản mới, để không lách được việc rà soát bằng cách tạo phiên bản.
            foreach ($source->issues()->open()->get() as $issue) {
                $new->issues()->save($issue->replicate());
            }

            ActivityLogger::record('role_profile', 'version.created', $new, ['actor_id' => auth()->id(), 'version' => $new->version, 'source_id' => $source->id, 'source_version' => $source->version, 'reason' => $reason]);

            return $new->setRelation('source', $source);
        });
    }
}

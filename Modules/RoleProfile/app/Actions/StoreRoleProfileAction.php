<?php

namespace Modules\RoleProfile\Actions;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreRoleProfileData;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Support\SelectableCompetencies;

class StoreRoleProfileAction
{
    use AsAction;

    public function handle(User $actor, StoreRoleProfileData $data): RoleProfile
    {
        $organizationId = $actor->can(P::CFM_FULL->value)
            ? $data->organization_id
            : $actor->organization_id;

        $position = JobPosition::findOr($data->job_position_id, fn () => throw ValidationException::withMessages(['job_position_id' => 'Vị trí này đã bị xóa. Hãy chọn vị trí khác.']));
        if ($position->organization_id !== null && $position->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['job_position_id' => 'Vị trí này là vị trí riêng của tổ chức khác, không dùng cho tổ chức đã chọn được.']);
        }

        return RoleProfile::withVersions($data->job_position_id, $organizationId, function ($versions) use ($data, $organizationId) {
            if ($existing = $versions->first()) {
                throw ValidationException::withMessages(['job_position_id' => "Vị trí này đã có hồ sơ {$existing->version} (" . mb_strtolower($existing->status->label()) . ') trong tổ chức. Hãy mở hồ sơ đó để sửa hoặc tạo phiên bản mới.']);
            }
            $profile = RoleProfile::create([
                'organization_id' => $organizationId,
                'job_position_id' => $data->job_position_id,
                'framework_code'  => $data->framework_code,
                'status'          => RoleProfileStatus::Draft,
            ]);
            $data->copy_from && $this->copyCompetencies($profile, $data->copy_from);

            return $profile;
        });
    }

    /** Chép năng lực và mức từ một hồ sơ cùng tổ chức. Mức còn chờ rà soát thì điểm rà soát đi theo, để không ban hành nhầm mức chưa chốt. */
    private function copyCompetencies(RoleProfile $profile, string $sourceId): void
    {
        $source = RoleProfile::notRetired()->where('organization_id', $profile->organization_id)->whereKeyNot($profile->id)->find($sourceId)
            ?? throw ValidationException::withMessages(['copy_from' => 'Vị trí nguồn phải thuộc cùng tổ chức với hồ sơ mới.']);
        $rows   = $source->competencies()->with('competency:id,code')->whereIn('competency_id', SelectableCompetencies::for($profile)->select('id'))->get();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['copy_from' => 'Vị trí này không có năng lực nào thuộc khung đã chọn. Hãy chọn vị trí khác.']);
        }

        foreach ($rows as $row) {
            $profile->competencies()->create($row->only(['competency_id', 'competency_label', 'min_level', 'target_level', 'is_mandatory']));
        }
        foreach ($source->issues()->open()->whereIn('field', $rows->map(fn ($row) => "competencies.{$row->competency->code}"))->get() as $issue) {
            $profile->issues()->save($issue->replicate());
        }
    }
}

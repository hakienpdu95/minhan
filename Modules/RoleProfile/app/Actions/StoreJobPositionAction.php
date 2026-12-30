<?php

namespace Modules\RoleProfile\Actions;

use App\Enums\PermissionEnum as P;
use App\Enums\OrganizationType;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreJobPositionData;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;

class StoreJobPositionAction
{
    use AsAction;

    public function handle(User $actor, StoreJobPositionData $data): JobPosition
    {
        $isGlobalManager = $actor->can(P::CFM_FULL->value);
        $organizationId  = $isGlobalManager ? $data->organization_id : $actor->organization_id;

        JobPosition::assertCodeFree($organizationId, $data->code);

        return JobPosition::create([
            'organization_id' => $organizationId,
            'job_category_id' => $this->resolveJobCategoryId($data->job_category_code),
            'code'             => $data->code,
            'name'             => $data->name,
            'sector_type'      => $isGlobalManager ? $data->sector_type->value : $this->resolveSectorType($actor)->value,
            'status'           => $data->status->value,
        ]);
    }

    private function resolveSectorType(User $actor): JobPositionSectorType
    {
        return match ($actor->organization?->org_type) {
            OrganizationType::Authority, OrganizationType::TrainingCenter => JobPositionSectorType::PublicSector,
            OrganizationType::Enterprise => JobPositionSectorType::PrivateSector,
            default => JobPositionSectorType::Common,
        };
    }

    private function resolveJobCategoryId(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return JobCategory::where('code', $code)->value('id');
    }
}

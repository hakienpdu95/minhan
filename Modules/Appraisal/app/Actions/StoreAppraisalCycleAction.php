<?php

namespace Modules\Appraisal\Actions;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Data\StoreAppraisalCycleData;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalCycle;

class StoreAppraisalCycleAction
{
    use AsAction;

    public function handle(User $actor, StoreAppraisalCycleData $data): AppraisalCycle
    {
        $organizationId = $actor->can(P::APPRAISAL_MANAGE->value)
            ? $data->organization_id
            : $actor->organization_id;

        if ($organizationId === null) {
            throw new \DomainException('Vui lòng chọn tổ chức cho đợt đánh giá.');
        }

        return DB::transaction(function () use ($organizationId, $data) {
            $cycle = AppraisalCycle::create([
                'organization_id' => $organizationId,
                'name'            => $data->name,
                'start_date'      => $data->start_date,
                'end_date'        => $data->end_date,
                'status'          => AppraisalCycleStatus::Planning->value,
            ]);
            ActivityLogger::record('appraisal', 'cycle.created', $cycle, ['organization_id' => $organizationId]);

            return $cycle;
        });
    }
}

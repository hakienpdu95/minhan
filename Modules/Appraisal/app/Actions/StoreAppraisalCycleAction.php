<?php

namespace Modules\Appraisal\Actions;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Data\StoreAppraisalCycleData;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Campaign\Models\PilotCampaign;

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

        if ($data->campaign_id !== null) {
            $campaign = PilotCampaign::findOrFail($data->campaign_id);

            if ($campaign->organization_id !== null && $campaign->organization_id !== $organizationId) {
                throw new \DomainException('Chiến dịch Pilot đã chọn không thuộc tổ chức này.');
            }
        }

        return AppraisalCycle::create([
            'organization_id' => $organizationId,
            'campaign_id'     => $data->campaign_id,
            'name'            => $data->name,
            'start_date'      => $data->start_date,
            'end_date'        => $data->end_date,
            'status'          => AppraisalCycleStatus::Planning->value,
        ]);
    }
}

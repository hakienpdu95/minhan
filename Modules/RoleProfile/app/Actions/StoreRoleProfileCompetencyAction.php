<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreRoleProfileCompetencyData;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\RoleProfile\Support\SelectableCompetencies;

class StoreRoleProfileCompetencyAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, StoreRoleProfileCompetencyData $data): RoleProfileCompetency
    {
        $competency = null;
        if ($data->competency_id !== null) {
            $competency = SelectableCompetencies::for($roleProfile->organization_id)->find($data->competency_id)
                ?? throw ValidationException::withMessages(['competency_id' => 'Bộ chuẩn không có trong khung đang dùng.']);
            if ($roleProfile->competencies()->where('competency_id', $competency->id)->exists()) {
                throw ValidationException::withMessages(['competency_id' => "Hồ sơ đã có {$competency->code} – {$competency->name}. Xóa dòng cũ nếu muốn đổi mức."]);
            }
        }

        return $roleProfile->competencies()->create([
            'competency_id'    => $competency?->id,
            'competency_label' => $competency ? mb_substr("{$competency->code} – {$competency->name}", 0, 255) : $data->competency_label,
            'min_level'        => $data->min_level,
            'target_level'     => $data->target_level,
            'is_mandatory'     => $data->is_mandatory,
        ]);
    }
}

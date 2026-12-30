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
        return RoleProfile::whileDraft($roleProfile->id, function () use ($roleProfile, $data) {
            $competency = SelectableCompetencies::for($roleProfile)->find($data->competency_id)
                ?? throw ValidationException::withMessages(['competency_id' => 'Bộ chuẩn không thuộc khung mà hồ sơ này áp dụng.']);
            if ($roleProfile->competencies()->where('competency_id', $competency->id)->exists()) {
                throw ValidationException::withMessages(['competency_id' => "Hồ sơ đã có {$competency->code} – {$competency->name}. Bấm \"Đổi mức\" ở dòng đó nếu muốn đổi."]);
            }

            return $roleProfile->competencies()->create([
                'competency_id'    => $competency->id,
                'competency_label' => mb_substr("{$competency->code} – {$competency->name}", 0, 255),
                'min_level'        => $data->min_level,
                'target_level'     => $data->target_level,
                'is_mandatory'     => $data->is_mandatory,
            ]);
        });
    }
}

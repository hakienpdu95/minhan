<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Tạo phiên bản mới của 1 framework — chỉ nhân bản cấu hình liên kết
 * (framework_competencies), Từ điển năng lực (competencies/versions/levels/criteria)
 * đứng yên, không bị clone.
 */
class CreateNewFrameworkVersionAction
{
    use AsAction;

    public function handle(CompetencyFramework $framework, string $newVersion): CompetencyFramework
    {
        return DB::transaction(function () use ($framework, $newVersion) {
            $newFramework = CompetencyFramework::create([
                'code'        => $framework->code,
                'name'        => $framework->name,
                'version'     => $newVersion,
                'status'      => CompetencyFrameworkStatus::Draft->value,
                'description' => $framework->description,
                'scoring_rule_version_id' => $framework->scoring_rule_version_id,
            ]);

            foreach ($framework->frameworkCompetencies as $frameworkCompetency) {
                $newFramework->frameworkCompetencies()->create([
                    'competency_version_id' => $frameworkCompetency->competency_version_id,
                    'required_level_id'     => $frameworkCompetency->required_level_id,
                    'weight'                => $frameworkCompetency->weight,
                    'is_mandatory'          => $frameworkCompetency->is_mandatory,
                    'sort_order'            => $frameworkCompetency->sort_order,
                ]);
            }

            return $newFramework;
        });
    }
}

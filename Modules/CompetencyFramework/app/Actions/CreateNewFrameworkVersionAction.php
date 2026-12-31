<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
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
                    'sort_order'            => $frameworkCompetency->sort_order,
                ]);
            }

            ActivityLogger::record('competency', 'framework.version_created', $newFramework, ['actor_id' => auth()->id(), 'code' => $framework->code, 'from' => $framework->version, 'version' => $newVersion]);

            return $newFramework;
        });
    }
}

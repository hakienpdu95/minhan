<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Nhân bản toàn bộ cây của 1 framework (mọi status) sang 1 framework mới, status=draft,
 * version tăng — bất biến lịch sử (BR-06): bản gốc không đổi, chỉ bản mới được sửa tiếp.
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
            ]);

            foreach ($framework->domains as $domain) {
                $newDomain = $newFramework->domains()->create([
                    'code'       => $domain->code,
                    'name'       => $domain->name,
                    'focus_area' => $domain->focus_area,
                ]);

                foreach ($domain->competencies as $competency) {
                    $newCompetency = $newDomain->competencies()->create([
                        'code'                => $competency->code,
                        'name'                => $competency->name,
                        'definition'          => $competency->definition,
                        'scope_and_exclusion' => $competency->scope_and_exclusion,
                    ]);

                    foreach ($competency->proficiencyLevels as $level) {
                        $newLevel = $newCompetency->proficiencyLevels()->create([
                            'level_value'             => $level->level_value,
                            'level_code'              => $level->level_code,
                            'general_behavior'        => $level->general_behavior,
                            'autonomy_responsibility' => $level->autonomy_responsibility,
                        ]);

                        foreach ($level->criteria as $criterion) {
                            $newCriterion = $newLevel->criteria()->create([
                                'name'        => $criterion->name,
                                'description' => $criterion->description,
                                'is_critical' => $criterion->is_critical,
                                'sort_order'  => $criterion->sort_order,
                            ]);

                            foreach ($criterion->baselineEvidenceRules as $rule) {
                                $newCriterion->baselineEvidenceRules()->create([
                                    'evidence_type' => $rule->evidence_type,
                                    'description'   => $rule->description,
                                ]);
                            }
                        }
                    }
                }
            }

            return $newFramework;
        });
    }
}

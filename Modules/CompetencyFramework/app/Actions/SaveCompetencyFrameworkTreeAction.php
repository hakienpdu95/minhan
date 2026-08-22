<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Ghi lại toàn bộ cây (domains -> competencies -> proficiency_levels -> criteria ->
 * baseline_evidence_rules) của 1 framework đang draft — xóa hết domains cũ (cascade xóa
 * hết con cháu) rồi bulk-insert lại từ payload đã validate. Chỉ gọi khi framework còn
 * draft — bản đã active/retired phải đi qua CreateNewFrameworkVersionAction trước.
 */
class SaveCompetencyFrameworkTreeAction
{
    use AsAction;

    public function handle(CompetencyFramework $framework, array $domains): void
    {
        DB::transaction(function () use ($framework, $domains) {
            $framework->domains()->delete();

            $domainRows      = [];
            $competencyRows  = [];
            $levelRows       = [];
            $criterionRows   = [];
            $evidenceRows    = [];
            $now             = now();

            foreach ($domains as $domain) {
                $domainId     = (string) Str::uuid7();
                $domainRows[] = [
                    'id'           => $domainId,
                    'framework_id' => $framework->id,
                    'code'         => $domain['code'],
                    'name'         => $domain['name'],
                    'focus_area'   => $domain['focus_area'] ?? null,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];

                foreach ($domain['competencies'] ?? [] as $competency) {
                    $competencyId     = (string) Str::uuid7();
                    $competencyRows[] = [
                        'id'                  => $competencyId,
                        'domain_id'           => $domainId,
                        'code'                => $competency['code'],
                        'name'                => $competency['name'],
                        'definition'          => $competency['definition'],
                        'scope_and_exclusion' => $competency['scope_and_exclusion'] ?? null,
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ];

                    foreach ($competency['levels'] ?? [] as $level) {
                        $levelId     = (string) Str::uuid7();
                        $levelRows[] = [
                            'id'                      => $levelId,
                            'competency_id'           => $competencyId,
                            'level_value'             => $level['level_value'],
                            'level_code'              => $level['level_code'],
                            'general_behavior'        => $level['general_behavior'],
                            'autonomy_responsibility' => $level['autonomy_responsibility'],
                            'created_at'              => $now,
                            'updated_at'              => $now,
                        ];

                        foreach ($level['criteria'] ?? [] as $sortOrder => $criterion) {
                            $criterionId     = (string) Str::uuid7();
                            $criterionRows[] = [
                                'id'                    => $criterionId,
                                'proficiency_level_id'  => $levelId,
                                'name'                  => $criterion['name'] ?? null,
                                'description'           => $criterion['description'],
                                'is_critical'           => (bool) ($criterion['is_critical'] ?? false),
                                'sort_order'            => $criterion['sort_order'] ?? ($sortOrder + 1),
                                'created_at'            => $now,
                                'updated_at'            => $now,
                            ];

                            foreach ($criterion['evidence_rules'] ?? [] as $rule) {
                                $evidenceRows[] = [
                                    'id'            => (string) Str::uuid7(),
                                    'criterion_id'  => $criterionId,
                                    'evidence_type' => $rule['evidence_type'],
                                    'description'   => $rule['description'] ?? null,
                                    'created_at'    => $now,
                                    'updated_at'    => $now,
                                ];
                            }
                        }
                    }
                }
            }

            foreach (array_chunk($domainRows, 200) as $chunk) {
                DB::table('competency_domains')->insert($chunk);
            }
            foreach (array_chunk($competencyRows, 200) as $chunk) {
                DB::table('competencies')->insert($chunk);
            }
            foreach (array_chunk($levelRows, 200) as $chunk) {
                DB::table('proficiency_levels')->insert($chunk);
            }
            foreach (array_chunk($criterionRows, 200) as $chunk) {
                DB::table('criteria')->insert($chunk);
            }
            foreach (array_chunk($evidenceRows, 200) as $chunk) {
                DB::table('baseline_evidence_rules')->insert($chunk);
            }
        });
    }
}

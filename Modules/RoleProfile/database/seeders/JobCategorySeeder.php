<?php

namespace Modules\RoleProfile\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\RoleProfile\Models\JobCategory;

class JobCategorySeeder extends Seeder
{
    public function run(): void
    {
        if (JobCategory::query()->exists()) {
            return;
        }

        $records = json_decode(
            file_get_contents(__DIR__ . '/data/job_categories.json'),
            true,
        );

        $idsByCode = [];

        foreach (range(1, 5) as $level) {
            $batch = array_values(array_filter($records, fn (array $r) => $r['level_depth'] === $level));

            foreach (array_chunk($batch, 500) as $chunk) {
                $now = now();
                $rows = array_map(function (array $r) use ($idsByCode, $now) {
                    $parentCode = $r['level_depth'] > 1 ? substr($r['code'], 0, -1) : null;

                    return [
                        'id'                         => (string) Str::uuid7(),
                        'parent_id'                  => $parentCode !== null ? $idsByCode[$parentCode] : null,
                        'level_depth'                => $r['level_depth'],
                        'code'                       => $r['code'],
                        'name'                       => $r['name'],
                        'administrative_skill_level' => $this->administrativeSkillLevel($r['code']),
                        'created_at'                 => $now,
                        'updated_at'                 => $now,
                    ];
                }, $chunk);

                DB::table('job_categories')->insert($rows);
            }

            $idsByCode += DB::table('job_categories')->where('level_depth', $level)->pluck('id', 'code')->all();
        }
    }

    private function administrativeSkillLevel(string $code): ?string
    {
        return match (substr($code, 0, 1)) {
            '0', '1' => '1,2,3,4,5',
            '2'      => '4,5',
            '3'      => '3',
            '4', '5', '6', '7', '8' => '2',
            '9'      => '1',
            default  => null,
        };
    }
}

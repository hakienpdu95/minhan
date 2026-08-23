<?php

namespace Modules\CompetencyFramework\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Đồng bộ danh sách năng lực (đã có phiên bản) được gắn vào 1 framework qua bảng cầu nối
 * framework_competencies. Không tạo/sửa/xóa bất kỳ gì trong Từ điển (competencies/
 * competency_versions/proficiency_levels/criteria) — chỉ thao tác trên liên kết.
 */
class SyncFrameworkCompetenciesAction
{
    use AsAction;

    public function handle(CompetencyFramework $framework, array $items): void
    {
        DB::transaction(function () use ($framework, $items) {
            $framework->frameworkCompetencies()->delete();

            $now  = now();
            $rows = [];
            foreach (array_values($items) as $i => $item) {
                $rows[] = [
                    'id'                    => (string) Str::uuid7(),
                    'framework_version_id'  => $framework->id,
                    'competency_version_id' => $item['competency_version_id'],
                    'required_level_id'     => $item['required_level_id'] ?? null,
                    'weight'                => $item['weight'] ?? null,
                    'is_mandatory'          => (bool) ($item['is_mandatory'] ?? true),
                    'sort_order'            => $i + 1,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('framework_competencies')->insert($chunk);
            }
        });
    }
}

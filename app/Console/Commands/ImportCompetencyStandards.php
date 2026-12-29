<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\CompetencyFramework\Models\CompetencyDomain;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Support\OpenCode;

/**
 * Nạp 56 bộ chuẩn năng lực của Phụ biểu 6 thành một khung ở dạng nháp, chờ Sở duyệt.
 *
 * Đề án chưa có mã bộ chuẩn, tiêu chí từng cấp độ, trọng số hay mức yêu cầu: mã PT-x.yy là mã tham chiếu tạm, phần còn lại để trống.
 */
class ImportCompetencyStandards extends Command
{
    public const FRAMEWORK = 'PT-KNL';

    private const FILE = 'datafiles/competency_standards.json';

    private const VERSION = 'v0.1';

    protected $signature = 'import:competency-standards';

    protected $description = 'Nạp 56 bộ chuẩn năng lực (Phụ biểu 6 Đề án) ở dạng nháp; không sửa khung đã qua bước nháp';

    public function handle(): int
    {
        $rows      = json_decode((string) @file_get_contents(base_path(self::FILE)), true);
        $validator = Validator::make(['rows' => $rows], [
            'rows'                    => 'required|array|min:1',
            'rows.*.code'             => 'required|string|max:50|distinct|starts_with:PT-',
            'rows.*.name'             => 'required|string|max:255|distinct',
            'rows.*.group_code'       => 'required|string|max:50|starts_with:PT-',
            'rows.*.group_name'       => 'required|string|max:255',
            'rows.*.definition'       => 'required|string',
            'rows.*.lead_agencies'    => 'required|string',
            'rows.*.target_audience'  => 'required|string',
            'rows.*.assessment_basis' => 'required|string',
        ]);

        if ($validator->fails()) {
            $this->error(self::FILE . ' không hợp lệ — không nạp gì:');
            array_map(fn ($message) => $this->line('  - ' . $message), array_slice($validator->errors()->all(), 0, 20));

            return self::FAILURE;
        }

        $framework = CompetencyFramework::withTrashed()->firstOrNew(['code' => self::FRAMEWORK, 'version' => self::VERSION]);
        if ($framework->exists && $framework->status !== CompetencyFrameworkStatus::Draft) {
            $this->info("✓ Khung {$framework->code} {$framework->version} đã \"{$framework->status->label()}\", giữ nguyên.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows, $framework) {
            $framework->fill([
                'name'        => 'Khung năng lực mở tỉnh Phú Thọ',
                'status'      => CompetencyFrameworkStatus::Draft,
                'description' => 'Bản nháp chờ Sở duyệt. Nguồn: Phụ biểu 6 của Đề án (56 bộ chuẩn, 05 cấp độ). Mã bộ chuẩn là mã tạm; chưa có tiêu chí từng cấp độ, trọng số và quy tắc chấm điểm.',
            ]);
            $framework->deleted_at = null;
            $framework->save();

            foreach ($rows as $i => $row) {
                $this->standard($framework, $row, $i + 1);
            }
        });

        $this->info('✓ Khung ' . self::FRAMEWORK . ' ' . self::VERSION . ' (nháp): ' . $framework->frameworkCompetencies()->count() . ' bộ chuẩn, ' . count(ProficiencyScale::cases()) . ' cấp độ mỗi bộ.');

        return self::SUCCESS;
    }

    private function standard(CompetencyFramework $framework, array $row, int $order): void
    {
        $domain     = CompetencyDomain::updateOrCreate(['code' => $row['group_code']], ['name' => $row['group_name']]);
        $competency = $domain->competencies()->firstOrNew(['code' => $row['code']]);
        $competency->open_code ??= OpenCode::from(OpenCode::STANDARD, "{$row['group_code']}|{$row['code']}"); // cùng mã trên mọi máy
        $competency->fill(['name' => $row['name'], 'definition' => $row['definition']])->save();
        $version    = $competency->versions()->firstOrNew(['version_number' => '0.1'], ['status' => 'draft']);
        if ($version->status === 'draft') {
            $version->fill(array_intersect_key($row, array_flip(['name', 'definition', 'lead_agencies', 'target_audience', 'assessment_basis'])))->save();
            foreach (ProficiencyScale::cases() as $level) {
                $version->proficiencyLevels()->updateOrCreate(['level_value' => $level->value], [
                    'level_code'              => $level->code(),
                    'general_behavior'        => $level->defaults()['behavior'],
                    'autonomy_responsibility' => $level->defaults()['autonomy'],
                ]);
            }
        }
        // firstOrCreate: không ghi đè trọng số và mức yêu cầu người dùng đã nhập trên bản nháp.
        $framework->frameworkCompetencies()->firstOrCreate(['competency_version_id' => $version->id], ['is_mandatory' => false, 'sort_order' => $order]);
    }
}

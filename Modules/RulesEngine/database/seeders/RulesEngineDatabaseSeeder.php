<?php

namespace Modules\RulesEngine\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class RulesEngineDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $family = ScoringRuleFamily::firstOrCreate(
            ['code' => 'RULE-DEFAULT'],
            [
                'name'        => 'Quy tắc Trung bình Cơ bản',
                'description' => 'Quy tắc mặc định toàn hệ thống dùng cho Phase 0 — trung bình cộng đơn giản, chưa phân biệt trọng số theo nguồn chấm.',
            ],
        );

        $family->versions()->firstOrCreate(
            ['version_number' => 'v1.0'],
            [
                'rule_template_code' => RuleTemplateCode::SimpleAverage->value,
                'status'             => ScoringRuleVersionStatus::Active->value,
                'effective_from'     => now(),
            ],
        );
    }
}

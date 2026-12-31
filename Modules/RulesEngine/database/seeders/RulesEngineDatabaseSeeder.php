<?php

namespace Modules\RulesEngine\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;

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

    /** Quản lý và chuyên gia ngang nhau, tự đánh giá chỉ để tham khảo: chỉ có phiếu tự đánh giá thì chưa ra cấp độ. Dùng cho khung lõi và bản mẫu của nó. */
    public static function assessorsOnlyVersionId(): string
    {
        $family  = ScoringRuleFamily::firstOrCreate(['code' => 'RULE-NGUOI-CHAM'], [
            'name' => 'Quản lý và chuyên gia ngang nhau', 'description' => 'Tự đánh giá trọng số 0, quản lý 1, chuyên gia 1. Thiếu một nguồn thì chia cho các nguồn thực có.',
        ]);
        $version = $family->versions()->firstOrCreate(['version_number' => 'v1.0'], [
            'rule_template_code' => RuleTemplateCode::WeightedAverage->value, 'status' => ScoringRuleVersionStatus::Draft->value,
        ]);
        if ($version->status !== ScoringRuleVersionStatus::Draft) {
            return $version->id; // đã kích hoạt là khóa ở CSDL; đổi trọng số thì thêm phiên bản mới
        }
        foreach (['self' => ['Tự đánh giá', 0], 'manager' => ['Quản lý', 1], 'expert' => ['Chuyên gia', 1]] as $source => [$name, $weight]) {
            $version->definitions()->firstOrCreate(['variable_code' => RuleTemplateCode::WEIGHT_PREFIX . $source], ['variable_name' => $name, 'data_type' => 'decimal', 'is_required' => true, 'value' => $weight]);
        }
        $version->update(['status' => ScoringRuleVersionStatus::Active, 'effective_from' => today()]);

        return $version->id;
    }

    /** Quy tắc cho các khung mẫu. Khung chính thức do người quản trị chọn quy tắc. */
    public static function defaultVersionId(): string
    {
        return ScoringRuleVersion::where('status', ScoringRuleVersionStatus::Active)->whereHas('family', fn ($q) => $q->where('code', 'RULE-DEFAULT'))->valueOrFail('id');
    }
}

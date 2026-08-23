<?php

namespace Modules\CompetencyFramework\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Dữ liệu mẫu để demo/test UI cây 6 tầng — KHÔNG phải "TCF v1.0" thật (chưa xác nhận có
 * bản gốc, xem docs/phan-he-cau-truc-nang-luc-v1.md §2, §5.3). Domain/competency code lấy
 * theo ví dụ minh họa trong mvp.md (WSE, AIW, AIW-02...), nội dung criteria/evidence tự
 * soạn cho mục đích demo. Chạy thủ công, không nằm trong SystemDataSeeder mặc định —
 * đúng quy ước đã áp dụng cho OrganizationDemoSeeder.
 *
 * Kiến trúc: Từ điển (domains/competencies/versions/levels/criteria) độc lập với Khung —
 * Khung chỉ liên kết tới Từ điển qua bảng cầu nối framework_competencies.
 */
class CompetencyFrameworkDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (CompetencyFramework::query()->exists()) {
            $this->command?->warn('Đã có dữ liệu competency_frameworks. Bỏ qua.');
            return;
        }

        $aiw = \Modules\CompetencyFramework\Models\CompetencyDomain::create([
            'code'       => 'AIW',
            'name'       => 'Năng lực số & AI trong công việc',
            'focus_area' => 'Ứng dụng AI vào quy trình làm việc hàng ngày',
        ]);

        $aiw02 = $aiw->competencies()->create([
            'code'                => 'AIW-02',
            'name'                => 'Tương tác và sử dụng AI',
            'definition'          => 'Xác định nhiệm vụ, cung cấp ngữ cảnh, hướng dẫn AI hiệu quả để đạt kết quả công việc mong muốn.',
            'scope_and_exclusion' => 'Không bao gồm việc huấn luyện (fine-tune) mô hình AI.',
        ]);

        $aiw02Version = $aiw02->versions()->create([
            'version_number' => '1.0',
            'name'           => $aiw02->name,
            'definition'     => $aiw02->definition,
            'status'         => 'active',
            'effective_from' => now(),
        ]);

        $m0 = $aiw02Version->proficiencyLevels()->create([
            'level_value'             => 0,
            'level_code'              => 'M0',
            'general_behavior'        => 'Chưa đủ dữ liệu để đánh giá — chưa từng sử dụng công cụ AI trong công việc.',
            'autonomy_responsibility' => 'Không áp dụng.',
        ]);

        $m1 = $aiw02Version->proficiencyLevels()->create([
            'level_value'             => 1,
            'level_code'              => 'M1',
            'general_behavior'        => 'Sử dụng AI cho các tác vụ đơn giản, lặp lại khi được hướng dẫn cụ thể.',
            'autonomy_responsibility' => 'Cần giám sát trực tiếp, không tự đánh giá kết quả AI trả về.',
        ]);
        $m1->criteria()->create([
            'description' => 'Nhập được prompt cơ bản và nhận kết quả từ công cụ AI được chỉ định.',
            'is_critical' => false,
            'sort_order'  => 1,
        ]);

        $m3 = $aiw02Version->proficiencyLevels()->create([
            'level_value'             => 3,
            'level_code'              => 'M3',
            'general_behavior'        => 'Chủ động chọn công cụ AI phù hợp, viết prompt có ngữ cảnh rõ ràng, tự kiểm tra và chỉnh sửa kết quả.',
            'autonomy_responsibility' => 'Tự chủ trong phạm vi công việc cá nhân, chịu trách nhiệm về chất lượng đầu ra đã qua AI.',
        ]);
        $m3Criterion = $m3->criteria()->create([
            'name'        => 'Kiểm chứng kết quả AI',
            'description' => 'Đối chiếu kết quả AI trả về với nguồn dữ liệu gốc trước khi sử dụng, phát hiện được lỗi/ảo giác (hallucination) phổ biến.',
            'is_critical' => true,
            'sort_order'  => 1,
        ]);
        $m3Criterion->baselineEvidenceRules()->create([
            'evidence_type' => 'product',
            'description'   => 'Bản ghi/log so sánh kết quả AI với nguồn gốc',
        ]);
        $m3Criterion->baselineEvidenceRules()->create([
            'evidence_type' => 'log',
            'description'   => 'Lịch sử chỉnh sửa prompt cho thấy quá trình tinh chỉnh',
        ]);

        $m5 = $aiw02Version->proficiencyLevels()->create([
            'level_value'             => 5,
            'level_code'              => 'M5',
            'general_behavior'        => 'Thiết kế quy trình làm việc tích hợp AI cho cả nhóm/phòng ban, huấn luyện đồng nghiệp sử dụng AI an toàn, hiệu quả.',
            'autonomy_responsibility' => 'Chịu trách nhiệm về việc áp dụng AI ở cấp đội nhóm, tự quyết định công cụ/quy trình chuẩn.',
        ]);
        $m5Criterion = $m5->criteria()->create([
            'name'        => 'Thiết kế quy trình AI cấp đội nhóm',
            'description' => 'Xây dựng và tài liệu hóa quy trình sử dụng AI chuẩn cho ít nhất 1 nghiệp vụ của phòng ban, có đo lường hiệu quả trước/sau.',
            'is_critical' => true,
            'sort_order'  => 1,
        ]);
        $m5Criterion->baselineEvidenceRules()->create([
            'evidence_type' => 'product',
            'description'   => 'Tài liệu quy trình AI đã ban hành',
        ]);
        $m5Criterion->baselineEvidenceRules()->create([
            'evidence_type' => '360_review',
            'description'   => 'Phản hồi từ đồng nghiệp đã được đào tạo',
        ]);

        $wse = \Modules\CompetencyFramework\Models\CompetencyDomain::create([
            'code'       => 'WSE',
            'name'       => 'Làm việc và tự quản trị',
            'focus_area' => 'Thực hiện công việc, giải quyết vấn đề và tự tổ chức công việc cá nhân',
        ]);

        $wse01 = $wse->competencies()->create([
            'code'       => 'WSE-01',
            'name'       => 'Giải quyết vấn đề',
            'definition' => 'Xác định, phân tích nguyên nhân và đề xuất giải pháp cho các vấn đề phát sinh trong công việc.',
        ]);

        $wse01Version = $wse01->versions()->create([
            'version_number' => '1.0',
            'name'           => $wse01->name,
            'definition'     => $wse01->definition,
            'status'         => 'active',
            'effective_from' => now(),
        ]);

        $wse01Version->proficiencyLevels()->create([
            'level_value'             => 1,
            'level_code'              => 'M1',
            'general_behavior'        => 'Nhận diện được vấn đề khi được chỉ ra, báo cáo lại cho cấp trên.',
            'autonomy_responsibility' => 'Không tự xử lý, cần hướng dẫn từng bước.',
        ]);

        $wse01M3 = $wse01Version->proficiencyLevels()->create([
            'level_value'             => 3,
            'level_code'              => 'M3',
            'general_behavior'        => 'Tự phân tích nguyên nhân gốc rễ, so sánh nhiều phương án và chọn giải pháp phù hợp.',
            'autonomy_responsibility' => 'Tự chủ trong phạm vi công việc được giao.',
        ]);
        // Criterion không có evidence_rules — minh họa nhánh này optional, không bắt buộc mọi criterion đều có.
        $wse01M3->criteria()->create([
            'description' => 'Phân tích nguyên nhân, so sánh giải pháp và kiểm tra hiệu quả.',
            'is_critical' => false,
            'sort_order'  => 1,
        ]);

        $framework = CompetencyFramework::create([
            'code'           => 'TCF-01',
            'name'           => 'THUCHOCVN Competency Framework (demo)',
            'version'        => 'v1.0',
            'status'         => CompetencyFrameworkStatus::Active->value,
            'effective_from' => now(),
            'description'    => 'Dữ liệu mẫu để demo — không phải bản TCF v1.0 chính thức.',
        ]);

        $framework->frameworkCompetencies()->create([
            'competency_version_id' => $aiw02Version->id,
            'is_mandatory'          => true,
        ]);
        $framework->frameworkCompetencies()->create([
            'competency_version_id' => $wse01Version->id,
            'is_mandatory'          => true,
        ]);

        $this->command?->info('✓ Đã seed Từ điển (2 miền, 2 năng lực, 6 mức, 4 tiêu chí, 4 minh chứng cơ sở) và Khung TCF-01 v1.0 liên kết qua framework_competencies.');
    }
}

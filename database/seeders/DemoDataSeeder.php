<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CompetencyFramework\Database\Seeders\CompetencyFrameworkDemoSeeder;
use Modules\Evidence\Database\Seeders\EVMWorkflowDemoSeeder;
use Modules\Twin\Database\Seeders\DigitalTwinAgricultureSeeder;
use RuntimeException;

/** Dữ liệu mẫu cho mọi luồng nghiệp vụ, dựng trên danh mục của SystemDataSeeder. Chỉ dev/test. */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Không nạp dữ liệu mẫu vào môi trường production.');
        }

        $this->call([
            // Phải đứng đầu: seeder này bỏ qua nếu đã có khung năng lực nào khác.
            CompetencyFrameworkDemoSeeder::class,
            DigitalTwinAgricultureSeeder::class,
            EVMWorkflowDemoSeeder::class,
            LaborMockSeeder::class,
        ]);

        // Cần khung PT-KNL và kỳ giả lập có trước.
        $this->command->call('sample:pilot-positions');
        $this->command->call('sample:training-exchange');
        $this->command->call('sample:previous-period');
        $this->command->call('sample:learning-plans');
    }
}

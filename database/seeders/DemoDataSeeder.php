<?php

namespace Database\Seeders;

use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Modules\CompetencyFramework\Database\Seeders\CompetencyFrameworkDemoSeeder;
use Modules\Evidence\Database\Seeders\EVMWorkflowDemoSeeder;
use Modules\Twin\Database\Seeders\DigitalTwinAgricultureSeeder;

/** Dữ liệu mẫu cho mọi luồng nghiệp vụ, dựng trên danh mục của SystemDataSeeder. Chỉ dev/test. */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::refuseInProduction();

        $this->call([
            // Phải đứng đầu: seeder này bỏ qua nếu đã có khung năng lực nào khác.
            CompetencyFrameworkDemoSeeder::class,
            DigitalTwinAgricultureSeeder::class,
            EVMWorkflowDemoSeeder::class,
            LaborMockSeeder::class,
        ]);

        // Cần khung PT-KNL và kỳ giả lập có trước.
        $this->command->call('sample:pilot-positions');
        $this->command->call('sample:candidates');
        $this->command->call('sample:training-exchange');
        $this->command->call('sample:previous-period');
    }
}

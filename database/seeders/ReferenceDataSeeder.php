<?php

namespace Database\Seeders;

use App\Models\DataSource;
use App\Models\OwnershipType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Modules\RoleProfile\Database\Seeders\JobCategorySeeder;
use Modules\RulesEngine\Database\Seeders\RulesEngineDatabaseSeeder;
use RuntimeException;

/**
 * Đầu mối duy nhất cho danh mục tham chiếu. An toàn cho production, chạy lại bao nhiêu lần cũng được.
 * Nguồn là các file JSON trong repo; nạp xong sẽ tự đối chiếu bằng `reference:check` và báo lỗi nếu lệch.
 *
 * Chưa có dữ liệu chính thức nên không nạp: khu công nghiệp, danh mục dân tộc, liên kết nhóm trọng điểm với
 * ngành/nghề, công thức chỉ tiêu. Bộ chuẩn năng lực nạp ở dạng nháp, chờ Sở duyệt.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        // Thứ tự theo phụ thuộc: địa bàn, ngành, nghề phải có trước phân loại vùng và nhóm trọng điểm.
        $this->import('import:provinces-wards');
        $this->import('import:industry-sectors');
        $this->import('import:academic-majors');
        $this->import('import:universities-simple');
        $this->import('import:language-certificates');
        $this->call(JobCategorySeeder::class);
        $this->import('import:regional-catalogs');
        $this->import('import:indicators');
        $this->import('import:competency-standards');
        $this->dataSources();
        $this->call(RulesEngineDatabaseSeeder::class);

        $this->import('reference:check');
    }

    private function dataSources(): void
    {
        foreach (json_decode(file_get_contents(base_path('datafiles/data_sources.json')), true, flags: JSON_THROW_ON_ERROR) as $row) {
            DataSource::updateOrCreate(['code' => $row['code']], $row);
        }
        foreach (json_decode(file_get_contents(base_path('datafiles/ownership_types.json')), true, flags: JSON_THROW_ON_ERROR) as $row) {
            OwnershipType::updateOrCreate(['code' => $row['code']], $row);
        }
    }

    private function import(string $command): void
    {
        $failed = Artisan::call($command) !== 0;
        $output = trim(Artisan::output());

        if ($failed) {
            throw new RuntimeException("{$command} thất bại:\n{$output}");
        }
        $this->command?->info("  ✓ {$command}");
    }
}

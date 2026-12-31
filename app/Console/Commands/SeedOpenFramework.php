<?php

namespace App\Console\Commands;

use App\Support\SampleFramework;
use DomainException;
use Illuminate\Console\Command;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkImporter;

/** Một khung mẫu rất nhỏ ở trạng thái hiệu lực, chỉ để xem trang và API tra cứu trên máy dev. Không nằm trong db:seed. */
class SeedOpenFramework extends Command
{
    public const CODE = FrameworkImporter::SAMPLE_PREFIX . 'KHUNG';

    private const FILE = 'docs/mau-khung-nang-luc/khung-nang-luc.json';

    protected $signature = 'sample:open-framework {--remove : Gỡ khung mẫu}';

    protected $description = 'Nạp hoặc gỡ khung năng lực mẫu MAU-KHUNG đang hiệu lực để thử trang tra cứu';

    public function handle(FrameworkImporter $importer): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        try {
            $this->option('remove') ? $this->remove() : $this->seed($importer);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function seed(FrameworkImporter $importer): void
    {
        if (CompetencyFramework::where('code', self::CODE)->exists()) {
            $this->info('✓ Khung mẫu đã có.');

            return;
        }
        // Đổi mọi mã ví dụ sang tiền tố mẫu để không lẫn với khung nhập từ chính file mẫu này.
        $document = json_decode(str_replace('"VD-', '"' . FrameworkImporter::SAMPLE_PREFIX, file_get_contents(base_path(self::FILE))), true, flags: JSON_THROW_ON_ERROR);
        $document['framework'] = ['code' => self::CODE, 'name' => 'Khung năng lực (dữ liệu mẫu)', 'legal_basis' => 'Dữ liệu mẫu, không có giá trị ban hành'] + $document['framework'];

        SampleFramework::publish($importer, $document);
        $this->info('✓ Đã nạp ' . self::CODE . '. Xem tại ' . route('open-frameworks.index'));
    }

    private function remove(): void
    {
        $this->info('✓ Đã gỡ ' . SampleFramework::remove(self::CODE) . ' khung mẫu.');
    }
}

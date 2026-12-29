<?php

namespace App\Console\Commands;

use App\Models\IndustrySector;
use App\Support\IndustrySectorTree;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportIndustrySectors extends Command
{
    protected $signature = 'import:industry-sectors {--force : Truncate dữ liệu cũ trước khi nạp}';

    protected $description = 'Import danh mục Hệ thống ngành kinh tế VN từ JSON';

    public function handle(): int
    {
        $jsonFile = base_path('datafiles/industry_sectors.json');

        if (!File::exists($jsonFile)) {
            $this->error("Không tìm thấy file: {$jsonFile}");
            return self::FAILURE;
        }

        $data = json_decode(File::get($jsonFile), true);

        if (json_last_error() !== JSON_ERROR_NONE || empty($data)) {
            $this->error('File JSON không hợp lệ hoặc rỗng.');
            return self::FAILURE;
        }

        $errors = IndustrySectorTree::errors($data);
        if ($errors !== []) {
            $this->error('Cây ngành không hợp lệ (' . count($errors) . ' lỗi) — không nạp dữ liệu:');
            foreach (array_slice($errors, 0, 20) as $error) {
                $this->line('  - ' . $error);
            }
            return self::FAILURE;
        }

        if ($this->option('force')) {
            $this->disableForeignKeys();
            IndustrySector::truncate();
            $this->enableForeignKeys();
            $this->info('Đã xóa trắng bảng industry_sectors.');
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($data as $item) {
            // Sinh UUID của Cha nếu có parent_code
            $parentId = $item['parent_code'] 
                ? $this->deterministicUuid('sector:' . $item['parent_code']) 
                : null;

            $rows[] = [
                'id'         => $this->deterministicUuid('sector:' . $item['code']),
                'code'       => $item['code'],
                'name'       => $item['name'],
                'level'      => $item['level'],
                'parent_id'  => $parentId,
                'is_active'  => $item['is_active'] ?? true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Cấp trên phải vào trước để khóa ngoại parent_id luôn được DB kiểm tra.
        usort($rows, fn (array $a, array $b) => [$a['level'], $a['code']] <=> [$b['level'], $b['code']]);

        $retired = DB::transaction(function () use ($rows, $now) {
            // Chia nhỏ để bulk insert không bị quá tải bộ nhớ
            $chunks = array_chunk($rows, 500);
            $this->withProgressBar($chunks, function (array $chunk) {
                IndustrySector::upsert(
                    $chunk,
                    ['code'],
                    ['name', 'level', 'parent_id', 'is_active', 'updated_at']
                );
            });

            // Mã đã bị bãi bỏ: ngừng dùng thay vì xóa, để dữ liệu cũ vẫn tra cứu được.
            return IndustrySector::whereNotIn('code', array_column($rows, 'code'))
                ->where('is_active', true)
                ->update(['is_active' => false, 'updated_at' => $now]);
        });

        $this->newLine(2);
        $this->info('✓ Đã import thành công ' . count($rows) . ' ngành kinh tế!');
        if ($retired > 0) {
            $this->warn("Đã ngừng sử dụng {$retired} mã không còn trong danh mục.");
        }
        return self::SUCCESS;
    }

    private function deterministicUuid(string $seed): string
    {
        $hash = md5($seed);
        return sprintf(
            '%s-%s-5%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            substr($hash, 16, 4),
            substr($hash, 20, 12)
        );
    }

    private function disableForeignKeys(): void
    {
        match (DB::connection()->getDriverName()) {
            'mysql'  => DB::statement('SET FOREIGN_KEY_CHECKS=0'),
            'sqlite' => DB::statement('PRAGMA foreign_keys = OFF'),
            default  => null,
        };
    }

    private function enableForeignKeys(): void
    {
        match (DB::connection()->getDriverName()) {
            'mysql'  => DB::statement('SET FOREIGN_KEY_CHECKS=1'),
            'sqlite' => DB::statement('PRAGMA foreign_keys = ON'),
            default  => null,
        };
    }
}
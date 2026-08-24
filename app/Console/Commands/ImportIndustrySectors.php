<?php

namespace App\Console\Commands;

use App\Models\IndustrySector;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportIndustrySectors extends Command
{
    protected $signature = 'import:industry-sectors {--force : Truncate dữ liệu cũ trước khi nạp}';

    protected $description = 'Import danh mục ngành kinh tế 5 cấp từ datafiles/industry_sectors.json';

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

        if ($this->option('force')) {
            $this->disableForeignKeys();
            IndustrySector::truncate();
            $this->enableForeignKeys();
            $this->info('Đã xóa trắng bảng industry_sectors.');
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($data as $item) {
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

        // Tắt FK Check để bulk insert một lượt không bị lỗi thứ tự cha - con
        $this->disableForeignKeys();

        DB::transaction(function () use ($rows) {
            $chunks = array_chunk($rows, 500);
            $this->withProgressBar($chunks, function (array $chunk) {
                IndustrySector::upsert(
                    $chunk,
                    ['code'], // Cột match (Unique)
                    ['name', 'level', 'parent_id', 'is_active', 'updated_at'] // Update nếu trùng
                );
            });
        });

        $this->enableForeignKeys();

        $this->newLine(2);
        $this->info('✓ Import ' . count($rows) . ' ngành kinh tế hoàn tất!');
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
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
    }

    private function enableForeignKeys(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
}
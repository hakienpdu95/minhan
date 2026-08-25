<?php

namespace App\Console\Commands;

use App\Models\University;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportUniversitiesSimple extends Command
{
    protected $signature = 'import:universities-simple {--force : Truncate dữ liệu cũ trước khi nạp}';

    protected $description = 'Import danh mục mã và tên trường Đại học từ JSON';

    public function handle(): int
    {
        $jsonFile = base_path('datafiles/universities_simple.json');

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
            University::truncate();
            $this->enableForeignKeys();
            $this->info('Đã xóa trắng bảng universities.');
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($data as $item) {
            $rows[] = [
                // Dùng mã trường làm mầm để sinh UUID đồng nhất
                'id'         => $this->deterministicUuid('university:' . $item['code']),
                'code'       => $item['code'],
                'name'       => $item['name'],
                'is_active'  => $item['is_active'] ?? true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->disableForeignKeys();

        DB::transaction(function () use ($rows) {
            $chunks = array_chunk($rows, 500);
            $this->withProgressBar($chunks, function (array $chunk) {
                University::upsert(
                    $chunk,
                    ['code'], // Cột match (khóa Unique)
                    ['name', 'is_active', 'updated_at'] // Các cột cần update nếu trùng mã
                );
            });
        });

        $this->enableForeignKeys();

        $this->newLine(2);
        $this->info('✓ Đã import thành công ' . count($rows) . ' trường học!');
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
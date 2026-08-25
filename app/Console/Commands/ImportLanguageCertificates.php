<?php

namespace App\Console\Commands;

use App\Models\ForeignLanguageCertificate;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportLanguageCertificates extends Command
{
    protected $signature = 'import:language-certificates {--force : Truncate dữ liệu cũ trước khi nạp}';

    protected $description = 'Import danh mục chứng chỉ ngoại ngữ từ JSON';

    public function handle(): int
    {
        $jsonFile = base_path('datafiles/foreign_language_certificates.json');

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
            ForeignLanguageCertificate::truncate();
            $this->enableForeignKeys();
            $this->info('Đã xóa trắng bảng foreign_language_certificates.');
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($data as $item) {
            $rows[] = [
                'id'                  => $this->deterministicUuid('lang_cert:' . $item['code']),
                'code'                => $item['code'],
                'language'            => $item['language'],
                'certificate_name'    => $item['certificate_name'],
                'minimum_requirement' => $item['minimum_requirement'],
                'issuing_authority'   => $item['issuing_authority'],
                'is_active'           => $item['is_active'] ?? true,
                'created_at'          => $now,
                'updated_at'          => $now,
            ];
        }

        $this->disableForeignKeys();

        DB::transaction(function () use ($rows) {
            $chunks = array_chunk($rows, 500);
            $this->withProgressBar($chunks, function (array $chunk) {
                ForeignLanguageCertificate::upsert(
                    $chunk,
                    ['code'], // Khóa so sánh
                    ['language', 'certificate_name', 'minimum_requirement', 'issuing_authority', 'is_active', 'updated_at']
                );
            });
        });

        $this->enableForeignKeys();

        $this->newLine(2);
        $this->info('✓ Đã import thành công ' . count($rows) . ' chứng chỉ ngoại ngữ!');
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
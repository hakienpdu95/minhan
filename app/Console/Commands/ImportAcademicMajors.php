<?php

namespace App\Console\Commands;

use App\Enums\EducationLevel;
use App\Models\AcademicMajor; // Đảm bảo bạn đã tạo Model này
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportAcademicMajors extends Command
{
    protected $signature = 'import:academic-majors
        {--chunk=500 : Số records mỗi lần bulk insert}
        {--force : Truncate bảng trước khi import để nạp lại từ đầu}';

    protected $description = 'Import danh mục mã ngành đào tạo từ datafiles/academic_majors.json (idempotent)';

    public function handle(): int
    {
        // 1. Đọc và kiểm tra file JSON
        $jsonFile = base_path('datafiles/academic_majors.json');

        if (!File::exists($jsonFile)) {
            $this->error("File không tồn tại: {$jsonFile}");
            $this->line('Vui lòng chạy script Python để tạo file trước.');
            return self::FAILURE;
        }

        $data = json_decode(File::get($jsonFile), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('JSON không hợp lệ: ' . json_last_error_msg());
            return self::FAILURE;
        }

        if (empty($data)) {
            $this->error('File JSON rỗng hoặc thiếu dữ liệu.');
            return self::FAILURE;
        }

        // Danh mục GDNN (TT 77/2026/TT-BGDĐT) nằm ở file riêng, trích bằng docs/trungcap/extract_vocational_majors.py.
        $vocational = json_decode((string) @file_get_contents(base_path('datafiles/vocational_majors.json')), true);
        if (!is_array($vocational)) {
            $this->error('Thiếu hoặc hỏng file datafiles/vocational_majors.json.');
            return self::FAILURE;
        }
        $data = array_merge($data, $vocational);

        $errors = $this->validateRows($data);
        if ($errors !== []) {
            $this->error('Danh mục không hợp lệ (' . count($errors) . ' lỗi) — không nạp dữ liệu:');
            foreach (array_slice($errors, 0, 20) as $error) {
                $this->line('  - ' . $error);
            }
            return self::FAILURE;
        }

        $chunkSize = max(1, (int) $this->option('chunk'));
        $now       = Carbon::now();

        // 2. Tùy chọn --force: Xóa trắng bảng trước khi nạp
        if ($this->option('force')) {
            if (!$this->confirm('Sẽ xóa toàn bộ dữ liệu trong bảng academic_majors. Tiếp tục?')) {
                $this->info('Đã hủy.');
                return self::SUCCESS;
            }

            $this->disableForeignKeys();
            AcademicMajor::truncate();
            $this->enableForeignKeys();
            $this->info('Đã truncate bảng academic_majors.');
        }

        $total = count($data);
        $this->info("Đang xử lý và import {$total} mã ngành đào tạo...");

        // 3. Chuẩn bị mảng dữ liệu để nạp
        $rows = [];
        foreach ($data as $item) {
            $rows[] = [
                // Dùng thuộc tính 'code' làm hạt giống sinh UUID cố định
                'id'              => $this->deterministicUuid($this->uuidSeed($item)),
                'code'            => $item['code'],
                'name'            => $item['name'],
                'education_level' => $item['education_level'],
                'major_level'     => $item['major_level'],
                'effective_info'  => $item['effective_info'] ?? null,
                'note'            => $item['note'] ?? null,
                'is_active'       => $item['is_active'] ?? true,
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        $chunks = array_chunk($rows, $chunkSize);

        // 4. Thực thi insert/update theo từng chunk trong Transaction
        DB::transaction(function () use ($chunks) {
            $this->withProgressBar($chunks, function (array $chunk) {
                AcademicMajor::upsert(
                    $chunk,
                    ['education_level', 'code'], // Cột làm khóa Unique để đối chiếu
                    [
                        'name', 
                        'major_level', 
                        'effective_info', 
                        'note', 
                        'is_active', 
                        'updated_at'
                    ] // Các cột sẽ được update nếu mã ngành đã tồn tại
                );
            });
        });

        $this->newLine(2);
        $this->info('✓ Import danh mục ngành đào tạo hoàn tất.');
        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────────────────────
    // HELPERS
    // ──────────────────────────────────────────────────────────────

    /** Mã GDNN dùng chung nhiều trình độ nên phải kèm trình độ; mã đại học giữ seed cũ để không đổi id. */
    private function uuidSeed(array $item): string
    {
        return in_array($item['education_level'], ['bachelor', 'master', 'doctorate'], true)
            ? 'major:' . $item['code']
            : 'major:' . $item['education_level'] . ':' . $item['code'];
    }

    /** @return list<string> */
    private function validateRows(array $data): array
    {
        $errors = [];
        $seen   = [];

        foreach ($data as $item) {
            $level = EducationLevel::tryFrom($item['education_level'] ?? '');
            $code  = (string) ($item['code'] ?? '');
            $key   = ($item['education_level'] ?? '') . ':' . $code;

            if ($level === null || !ctype_digit($code) || strlen($code) !== ($level->codeLengths()[$item['major_level'] ?? 0] ?? 0)) {
                $errors[] = "{$key}: trình độ, cấp hoặc độ dài mã không hợp lệ.";
            }
            if (trim((string) ($item['name'] ?? '')) === '') {
                $errors[] = "{$key}: thiếu tên.";
            }
            if (isset($seen[$key])) {
                $errors[] = "{$key}: bị trùng.";
            }
            $seen[$key] = true;
        }

        return $errors;
    }

    /** UUID hình thức hợp lệ, ổn định theo $seed — giữ import idempotent. */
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
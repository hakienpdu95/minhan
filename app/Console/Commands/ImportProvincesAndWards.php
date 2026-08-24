<?php

namespace App\Console\Commands;

use App\Models\Province;
use App\Models\Ward;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportProvincesAndWards extends Command
{
    protected $signature = 'import:provinces-wards
        {--chunk=500 : Số records mỗi lần bulk insert}
        {--force : Truncate toàn bộ 2 bảng rồi import lại từ đầu}';

    protected $description = 'Import provinces và wards từ datafiles/provinces.json và datafiles/wards.json (idempotent)';

    public function handle(): int
    {
        // 1. Đọc + parse JSON từ 2 file riêng biệt
        $provincesFile = base_path('datafiles/provinces.json');
        $wardsFile     = base_path('datafiles/wards.json');

        if (!File::exists($provincesFile) || !File::exists($wardsFile)) {
            $this->error('File không tồn tại! Vui lòng kiểm tra lại thư mục datafiles.');
            return self::FAILURE;
        }

        $provinces = json_decode(File::get($provincesFile), true);
        $wards     = json_decode(File::get($wardsFile), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('JSON không hợp lệ: ' . json_last_error_msg());
            return self::FAILURE;
        }

        if (empty($provinces) || empty($wards)) {
            $this->error('File JSON rỗng hoặc thiếu dữ liệu.');
            return self::FAILURE;
        }

        $chunkSize = max(1, (int) $this->option('chunk'));
        $now       = Carbon::now();

        // 2. --force: truncate toàn bộ rồi import lại (bỏ regions)
        if ($this->option('force')) {
            if (!$this->confirm('Sẽ xóa toàn bộ dữ liệu trong provinces và wards. Tiếp tục?')) {
                $this->info('Đã hủy.');
                return self::SUCCESS;
            }

            $this->disableForeignKeys();
            Ward::truncate();
            Province::truncate();
            $this->enableForeignKeys();
            $this->info('Đã truncate 2 bảng.');
        }

        // 3. Import theo thứ tự dependency: provinces → wards
        try {
            $this->importProvinces($provinces, $chunkSize, $now);
            $this->importWards($wards, $chunkSize, $now);
        } catch (\Throwable $e) {
            $this->error('Import thất bại: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->newLine();
        $this->info('✓ Import hoàn tất.');
        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────────────────────
    // IMPORT PROVINCES
    // ──────────────────────────────────────────────────────────────

    private function importProvinces(array $data, int $chunkSize, Carbon $now): void
    {
        $this->info('Importing ' . count($data) . ' provinces...');

        $rows = [];

        foreach ($data as $item) {
            $rows[] = [
                // Dùng province_code làm seed cho UUID
                'id'            => $this->deterministicUuid('province:' . $item['province_code']),
                'province_code' => $item['province_code'],
                'name'          => $item['name'],
                'short_name'    => $item['short_name'] ?? $item['name'],
                'place_type'    => $item['place_type'] ?? 'tinh', // Giá trị từ file python xuất ra
                'country'       => $item['country'] ?? 'VN',
                'is_active'     => $item['is_active'] ?? true,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        DB::transaction(function () use ($rows, $chunkSize) {
            foreach (array_chunk($rows, $chunkSize) as $chunk) {
                // Đã loại bỏ region_id
                Province::upsert(
                    $chunk,
                    ['province_code'],
                    ['name', 'short_name', 'place_type', 'country', 'is_active', 'updated_at']
                );
            }
        });

        $this->line("  <fg=green>✓ " . count($rows) . " provinces.</>");
    }

    // ──────────────────────────────────────────────────────────────
    // IMPORT WARDS
    // ──────────────────────────────────────────────────────────────

    private function importWards(array $data, int $chunkSize, Carbon $now): void
    {
        $total = count($data);
        $this->info("Importing {$total} wards...");

        // Cache province_codes — tránh N+1 query
        $validCodes = Province::pluck('province_code')->flip()->all(); // [code => index]

        $rows    = [];
        $skipped = 0;

        foreach ($data as $item) {
            $code = $item['province_code'];

            if (!array_key_exists($code, $validCodes)) {
                $this->warn("  ⚠ Province '{$code}' không tồn tại — bỏ qua ward '{$item['name']}'.");
                $skipped++;
                continue;
            }

            $rows[] = [
                // Dùng ward_code làm seed cho UUID
                'id'            => $this->deterministicUuid('ward:' . $item['ward_code']),
                'ward_code'     => $item['ward_code'],
                'name'          => $item['name'],
                'place_type'    => $item['place_type'] ?? 'xa', // Giá trị từ file python xuất ra
                'province_code' => $code,
                'is_active'     => $item['is_active'] ?? true,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        $chunks = array_chunk($rows, $chunkSize);

        DB::transaction(function () use ($chunks) {
            $this->withProgressBar($chunks, function (array $chunk) {
                Ward::upsert(
                    $chunk,
                    ['ward_code'],
                    ['name', 'place_type', 'province_code', 'is_active', 'updated_at']
                );
            });
        });

        $this->newLine();
        $msg = count($rows) . ' wards';
        if ($skipped) $msg .= " ($skipped skipped)";
        $this->line("  <fg=green>✓ {$msg}.</>");
    }

    // ──────────────────────────────────────────────────────────────
    // HELPERS
    // ──────────────────────────────────────────────────────────────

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
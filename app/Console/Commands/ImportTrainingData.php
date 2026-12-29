<?php

namespace App\Console\Commands;

use App\Enums\ImportBatchStatus;
use App\Models\DataSource;
use App\Models\ReportingPeriod;
use App\Services\Import\TrainingDataImporter;
use Carbon\Carbon;
use DomainException;
use Illuminate\Console\Command;

class ImportTrainingData extends Command
{
    protected $signature = 'import:training-data
        {type : offerings (ngành đang dạy, chỉ tiêu, tốt nghiệp) hoặc equipment (thiết bị)}
        {file : CSV UTF-8, theo mẫu trong docs/mau-nap-csv}
        {--source= : Mã nguồn dữ liệu (data_sources.code)}
        {--period= : Mã kỳ báo cáo (reporting_periods.code), phải đang ở trạng thái nháp}
        {--cutoff= : Ngày chốt số liệu, dạng YYYY-MM-DD}';

    protected $description = 'Nạp dữ liệu cơ sở đào tạo từ CSV, có nhật ký lô và chống nạp trùng';

    public function handle(TrainingDataImporter $importer): int
    {
        try {
            $source = DataSource::where('code', $this->option('source'))->first()
                ?? throw new DomainException('Không tìm thấy nguồn dữ liệu (--source).');
            $period = ReportingPeriod::where('code', $this->option('period'))->first()
                ?? throw new DomainException('Không tìm thấy kỳ báo cáo (--period).');
            $cutoff = (string) $this->option('cutoff');
            if (! Carbon::hasFormat($cutoff, 'Y-m-d')) {
                throw new DomainException('Ngày chốt (--cutoff) phải có dạng YYYY-MM-DD.');
            }

            $batch = $importer->import($this->argument('type'), $source, $period, $this->argument('file'), Carbon::parse($cutoff));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Lô {$batch->id}: {$batch->status->label()}");
        $this->table(['Nhận', 'Tạo mới', 'Cập nhật', 'Trùng', 'Lỗi'], [[
            $batch->rows_received, $batch->rows_created, $batch->rows_updated, $batch->rows_duplicate, $batch->rows_error,
        ]]);
        foreach (array_slice($batch->errors ?? [], 0, 20) as $error) {
            $this->line("  - Dòng {$error['line']}: {$error['message']}");
        }

        return $batch->status === ImportBatchStatus::Completed ? self::SUCCESS : self::FAILURE;
    }
}

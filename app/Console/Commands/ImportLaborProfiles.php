<?php

namespace App\Console\Commands;

use App\Enums\ImportBatchStatus;
use App\Models\DataSource;
use App\Models\ReportingPeriod;
use App\Services\Import\LaborProfileImporter;
use App\Shared\Tenancy\Models\Organization;
use Carbon\Carbon;
use DomainException;
use Illuminate\Console\Command;

class ImportLaborProfiles extends Command
{
    protected $signature = 'import:labor-profiles
        {file : CSV UTF-8 có cột national_id,birth_year,employment_status,formality,is_grassroots_official,is_disabled,job_category_code,ward_code}
        {--organization= : Mã số thuế của tổ chức đã thu thập đồng ý}
        {--source= : Mã nguồn dữ liệu (data_sources.code)}
        {--period= : Mã kỳ báo cáo (reporting_periods.code), phải đang ở trạng thái nháp}
        {--cutoff= : Ngày chốt số liệu, dạng YYYY-MM-DD}';

    protected $description = 'Nạp hồ sơ lao động từ CSV cho người đã có đồng ý, có nhật ký lô và chống nạp trùng';

    public function handle(LaborProfileImporter $importer): int
    {
        try {
            $organization = $this->option('organization')
                ? Organization::where('tax_code', $this->option('organization'))->first() : null;
            $organization ?? throw new DomainException('Không tìm thấy tổ chức (--organization).');
            $source = DataSource::where('code', $this->option('source'))->first()
                ?? throw new DomainException('Không tìm thấy nguồn dữ liệu (--source).');
            $period = ReportingPeriod::where('code', $this->option('period'))->first()
                ?? throw new DomainException('Không tìm thấy kỳ báo cáo (--period).');
            $cutoff = (string) $this->option('cutoff');
            if (! Carbon::hasFormat($cutoff, 'Y-m-d')) {
                throw new DomainException('Ngày chốt (--cutoff) phải có dạng YYYY-MM-DD.');
            }

            $batch = $importer->import($organization, $source, $period, $this->argument('file'), Carbon::parse($cutoff));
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

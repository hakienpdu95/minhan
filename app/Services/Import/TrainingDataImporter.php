<?php

namespace App\Services\Import;

use App\Enums\EducationLevel;
use App\Enums\ImportRowResult;
use App\Enums\TrainingDataStatus;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use DomainException;

/** Nạp ngành đang dạy hoặc thiết bị thực hành từ CSV. Ô trống ở cột không bắt buộc = giữ nguyên giá trị đang lưu. */
class TrainingDataImporter
{
    use ResolvesCatalogCodes;

    /** Loại file => [model, cột bắt buộc, cột có thể bỏ]. */
    public const TYPES = [
        'offerings' => [TrainingOffering::class, ['tax_code', 'education_level', 'major_code'], ['job_category_code', 'enrollment_quota', 'graduates']],
        'equipment' => [TrainingEquipment::class, ['tax_code', 'name', 'quantity'], ['usable_quantity', 'education_level', 'major_code']],
    ];

    public function __construct(private readonly ImportBatchRunner $runner) {}

    public function import(string $type, DataSource $source, ReportingPeriod $period, string $path, CarbonInterface $cutoff, ?User $user = null, ?ImportScope $scope = null): ImportBatch
    {
        [$model, $columns, $optional] = self::TYPES[$type] ?? throw new DomainException('Loại file chỉ nhận: ' . implode(', ', array_keys(self::TYPES)) . '.');
        $seen = [];

        return $this->runner->run($source, (new $model)->getTable(), $period, $path, $cutoff, $columns,
            function (array $row, ImportBatch $batch) use ($type, $model, $source, $period, $user, $scope, &$seen): ImportRowResult {
                $scope?->assertTaxCode($row['tax_code']);
                [$keys, $details] = $type === 'offerings' ? $this->offering($row) : $this->equipment($row);
                $keys = ['organization_id' => $this->organization($row['tax_code']), 'period_id' => $period->id, ...$keys];

                // Hai dòng cùng khóa nhưng khác số liệu: không đoán dòng nào đúng.
                $hash = implode('|', $keys);
                if (($seen[$hash] ?? $details) !== $details) {
                    throw new DomainException('Trùng với dòng trước trong file nhưng khác số liệu.');
                }
                $seen[$hash] = $details;

                $record = $model::withoutTenant()->where($keys)->first();
                $origin = ['import_batch_id' => $batch->id, 'entered_by' => $user?->id];

                if ($record === null) {
                    $model::create([...$keys, ...$details, ...$origin, 'data_source_id' => $source->id]);

                    return ImportRowResult::Created;
                }
                if (! $record->fill($details)->isDirty()) {
                    return ImportRowResult::Duplicate;
                }
                if ($record->status === TrainingDataStatus::Confirmed) {
                    throw new DomainException('Số liệu đã được xác nhận, không ghi đè.');
                }
                if ($record->data_source_id !== $source->id) {
                    throw new DomainException('Dòng này đã có số liệu khác từ nguồn khác trong kỳ, không ghi đè.');
                }
                $record->update($origin);

                return ImportRowResult::Updated;
            }, $user, $optional, $scope);
    }

    private function offering(array $row): array
    {
        $major = $this->major($row['major_code'], $this->enum(EducationLevel::class, $row, 'education_level'), 'education_level không được để trống')
            ?? throw new DomainException('Thiếu mã ngành (major_code).');

        return [['academic_major_id' => $major], $this->filled([
            'job_category_id'  => $this->job($row['job_category_code']),
            'enrollment_quota' => $this->count($row, 'enrollment_quota'),
            'graduates'        => $this->count($row, 'graduates'),
        ])];
    }

    private function equipment(array $row): array
    {
        return [['name' => TrainingEquipment::normalizeName($row['name'])], $this->filled([
            'quantity'          => $this->count($row, 'quantity') ?? throw new DomainException('Thiếu số lượng (quantity).'),
            'usable_quantity'   => $this->count($row, 'usable_quantity'),
            'academic_major_id' => $this->major($row['major_code'], $this->enum(EducationLevel::class, $row, 'education_level'), 'major_code cần đi cùng education_level'),
        ])];
    }

    private function organization(string $taxCode): string
    {
        return ($taxCode === '' ? null : Organization::where('tax_code', $taxCode)->value('id'))
            ?? throw new DomainException('Không tìm thấy tổ chức theo mã số thuế.');
    }

    private function count(array $row, string $column): ?int
    {
        if ($row[$column] !== '' && ! preg_match('/^\d{1,6}$/D', $row[$column])) {
            throw new DomainException("Cột {$column} phải là số nguyên từ 0 đến 999999, không có dấu phân cách.");
        }

        return $row[$column] === '' ? null : (int) $row[$column];
    }

    private function filled(array $values): array
    {
        return array_filter($values, fn ($value) => $value !== null);
    }
}

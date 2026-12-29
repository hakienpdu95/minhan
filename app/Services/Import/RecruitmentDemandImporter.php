<?php

namespace App\Services\Import;

use App\Enums\ImportRowResult;
use App\Enums\RecruitmentDemandStatus;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use DomainException;
use Modules\RoleProfile\Models\JobCategory;

/** Nạp nhu cầu tuyển dụng từ CSV: tax_code, job_category_code, ward_code, quantity. */
class RecruitmentDemandImporter
{
    public const DATASET = 'recruitment_demands';

    public const COLUMNS = ['tax_code', 'job_category_code', 'ward_code', 'quantity'];

    public function __construct(private readonly ImportBatchRunner $runner) {}

    public function import(DataSource $source, ReportingPeriod $period, string $path, CarbonInterface $cutoff, ?User $user = null): ImportBatch
    {
        $seen = [];

        return $this->runner->run($source, self::DATASET, $period, $path, $cutoff, self::COLUMNS,
            function (array $row, ImportBatch $batch) use ($source, $period, $user, &$seen): ImportRowResult {
                $keys = $this->resolveKeys($row) + ['period_id' => $period->id];

                if (! preg_match('/^[1-9]\d{0,8}$/D', $row['quantity'])) {
                    throw new DomainException('Số lượng phải là số nguyên lớn hơn 0.');
                }
                $quantity = (int) $row['quantity'];

                // Hai dòng cùng khóa nhưng khác số lượng: không đoán dòng nào đúng.
                $hash = implode('|', $keys);
                if (isset($seen[$hash]) && $seen[$hash] !== $quantity) {
                    throw new DomainException('Trùng tổ chức, nghề, xã với dòng trước trong file nhưng khác số lượng.');
                }
                $seen[$hash] = $quantity;

                $demand = RecruitmentDemand::withoutTenant()->where($keys)->first();

                if ($demand === null) {
                    RecruitmentDemand::create([
                        ...$keys, 'quantity' => $quantity, 'data_source_id' => $source->id, 'import_batch_id' => $batch->id,
                        'entered_by' => $user?->id,
                    ]);

                    return ImportRowResult::Created;
                }
                if ($demand->quantity === $quantity) {
                    return ImportRowResult::Duplicate;
                }
                if ($demand->status !== RecruitmentDemandStatus::Planned) {
                    throw new DomainException("Nhu cầu đã ở trạng thái \"{$demand->status->label()}\", không ghi đè số lượng.");
                }
                if ($demand->data_source_id !== $source->id) {
                    throw new DomainException('Nguồn khác đã báo số lượng khác cho cùng tổ chức, nghề, xã và kỳ.');
                }

                $demand->update(['quantity' => $quantity, 'import_batch_id' => $batch->id, 'entered_by' => $user?->id]);

                return ImportRowResult::Updated;
            }, $user);
    }

    private function resolveKeys(array $row): array
    {
        $organizationId = Organization::where('tax_code', $row['tax_code'])->value('id')
            ?? throw new DomainException('Không tìm thấy tổ chức theo mã số thuế.');

        $jobCategoryId = JobCategory::where('code', $row['job_category_code'])
            ->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->value('id')
            ?? throw new DomainException('Mã nghề không có trong danh mục cấp 4-5.');

        // Excel hay làm mất số 0 ở đầu mã xã: báo lỗi thay vì tự đoán.
        if (! Ward::where('ward_code', $row['ward_code'])->where('is_active', true)->exists()) {
            throw new DomainException('Mã xã không có trong danh mục (đủ 5 số, kể cả số 0 ở đầu).');
        }

        return ['organization_id' => $organizationId, 'job_category_id' => $jobCategoryId, 'ward_code' => $row['ward_code']];
    }
}

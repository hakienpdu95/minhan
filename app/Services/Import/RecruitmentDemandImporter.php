<?php

namespace App\Services\Import;

use App\Enums\ImportRowResult;
use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Services\JobRequirementHints;
use App\Shared\Tenancy\Models\Organization;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Modules\RoleProfile\Models\JobCategory;

/** Nạp nhu cầu tuyển dụng từ CSV. Ô trống ở cột không bắt buộc = giữ nguyên giá trị đang lưu. */
class RecruitmentDemandImporter
{
    public const DATASET = 'recruitment_demands';

    public const COLUMNS = ['tax_code', 'job_category_code', 'ward_code', 'quantity'];

    public const OPTIONAL = ['province_code', 'salary_min', 'salary_max', 'min_qualification_level', 'required_skills', 'needed_by', 'competency_codes'];

    public function __construct(private readonly ImportBatchRunner $runner, private readonly JobRequirementHints $hints) {}

    public function import(DataSource $source, ReportingPeriod $period, string $path, CarbonInterface $cutoff, ?User $user = null, ?ImportScope $scope = null): ImportBatch
    {
        $seen = [];

        return $this->runner->run($source, self::DATASET, $period, $path, $cutoff, self::COLUMNS,
            function (array $row, ImportBatch $batch) use ($source, $period, $user, $scope, &$seen): ImportRowResult {
                $scope?->assertTaxCode($row['tax_code']);
                $keys = $this->resolveKeys($row) + ['period_id' => $period->id];

                if (! preg_match('/^[1-9]\d{0,8}$/D', $row['quantity'])) {
                    throw new DomainException('Số lượng phải là số nguyên lớn hơn 0.');
                }
                $details      = $this->details($row);
                $competencies = $this->competencies($row['competency_codes'], $keys['organization_id']);

                // Hai dòng cùng khóa nhưng khác số liệu: không đoán dòng nào đúng.
                $hash = implode('|', $keys);
                if (isset($seen[$hash]) && $seen[$hash] !== [$details, $competencies]) {
                    throw new DomainException('Trùng tổ chức, nghề, xã với dòng trước trong file nhưng khác số liệu.');
                }
                $seen[$hash] = [$details, $competencies];

                $demand = RecruitmentDemand::withoutTenant()->where($keys)->first();

                if ($demand === null) {
                    $created = RecruitmentDemand::create([
                        ...$keys, ...$details, 'data_source_id' => $source->id, 'import_batch_id' => $batch->id,
                        'entered_by' => $user?->id,
                    ]);
                    $created->syncCompetencies($competencies ?? []);

                    return ImportRowResult::Created;
                }
                if (! $demand->fill($details)->isDirty() && ($competencies === null || ! $demand->competenciesDiffer($competencies))) {
                    return ImportRowResult::Duplicate;
                }
                if ($demand->status !== RecruitmentDemandStatus::Planned) {
                    throw new DomainException("Nhu cầu đã ở trạng thái \"{$demand->status->label()}\", không ghi đè số liệu.");
                }
                if ($demand->data_source_id !== $source->id) {
                    throw new DomainException('Nguồn khác đã báo số liệu khác cho cùng tổ chức, nghề, xã và kỳ.');
                }

                $competencies === null || $demand->syncCompetencies($competencies);
                $demand->update(['import_batch_id' => $batch->id, 'entered_by' => $user?->id]);

                return ImportRowResult::Updated;
            }, $user, self::OPTIONAL, $scope);
    }

    /** Mã năng lực cách nhau bằng dấu chấm phẩy; null = ô trống, giữ nguyên. */
    private function competencies(string $codes, string $organizationId): ?array
    {
        if ($codes === '') {
            return null;
        }
        $codes = array_values(array_unique(array_map('trim', explode(';', $codes))));
        $found = $this->hints->competencies($organizationId)->whereIn('code', $codes)->pluck('id', 'code');
        if ($missing = array_diff($codes, $found->keys()->all())) {
            throw new DomainException('Mã năng lực không có trong danh mục đang hiệu lực: ' . implode(', ', $missing) . '.');
        }

        return $found->values()->sort()->values()->all();
    }

    /** Chỉ gồm những ô có giá trị. */
    private function details(array $row): array
    {
        foreach (['salary_min', 'salary_max'] as $column) {
            if ($row[$column] !== '' && ! preg_match('/^\d{1,10}$/D', $row[$column])) {
                throw new DomainException("Cột {$column} phải là số đồng/tháng, chỉ gồm chữ số.");
            }
        }
        if ($row['min_qualification_level'] !== '' && ! QualificationLevel::tryFrom($row['min_qualification_level'])) {
            throw new DomainException('Cột min_qualification_level chỉ nhận: ' . implode(', ', array_column(QualificationLevel::cases(), 'value')) . '.');
        }
        if ($row['needed_by'] !== '' && ! Carbon::canBeCreatedFromFormat($row['needed_by'], 'Y-m-d')) {
            throw new DomainException('Cột needed_by phải có dạng năm-tháng-ngày, ví dụ 2027-06-30.');
        }

        return ['quantity' => (int) $row['quantity']] + array_filter([
            'salary_min'              => $row['salary_min'] === '' ? null : (int) $row['salary_min'],
            'salary_max'              => $row['salary_max'] === '' ? null : (int) $row['salary_max'],
            'min_qualification_level' => $row['min_qualification_level'] ?: null,
            'required_skills'         => $row['required_skills'] === '' ? null : $row['required_skills'],
            'needed_by'               => $row['needed_by'] ?: null,
        ], fn ($value) => $value !== null);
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

        if ($problem = Ward::provinceProblem($row['province_code'], $row['ward_code'])) {
            throw new DomainException($problem);
        }

        return ['organization_id' => $organizationId, 'job_category_id' => $jobCategoryId, 'ward_code' => $row['ward_code']];
    }
}

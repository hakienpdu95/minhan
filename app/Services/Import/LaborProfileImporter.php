<?php

namespace App\Services\Import;

use App\Enums\DigitalSkillLevel;
use App\Enums\EducationLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\ImportRowResult;
use App\Enums\QualificationLevel;
use App\Enums\SocialInsurance;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Services\LaborProfileWriter;
use App\Shared\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use DomainException;

/**
 * Nạp hồ sơ lao động từ CSV cho những người đã có đồng ý với tổ chức. Ô trống = không có thông tin, giữ nguyên
 * giá trị đang lưu. Chưa nhận cột dân tộc vì chưa có danh mục.
 */
class LaborProfileImporter
{
    use ResolvesCatalogCodes;

    public const COLUMNS = ['national_id', 'birth_year', 'employment_status', 'formality', 'is_grassroots_official', 'is_disabled', 'job_category_code', 'ward_code'];

    public const OPTIONAL = ['province_code', 'qualification_level', 'major_code', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_level', 'training_major_code', 'gender', 'trade_experience_years', 'is_skilled_uncertified'];

    public function __construct(private readonly ImportBatchRunner $runner, private readonly LaborProfileWriter $writer) {}

    public function import(Organization $organization, DataSource $source, ReportingPeriod $period, string $path, CarbonInterface $cutoff, ?User $user = null, ?ImportScope $scope = null): ImportBatch
    {
        $seen = [];

        // Tổ chức nằm trong tên bộ dữ liệu để hai tổ chức nạp file giống nhau không bị coi là một lô.
        return $this->runner->run($source, "labor:{$organization->id}", $period, $path, $cutoff, self::COLUMNS,
            function (array $row) use ($organization, $source, $period, $user, $scope, &$seen): ImportRowResult {
                if (! preg_match('/^\d{12}$/D', $row['national_id'])) {
                    throw new DomainException('Số định danh phải gồm đúng 12 chữ số (kể cả số 0 ở đầu).');
                }
                $person = $this->writer->findPerson($row['national_id'], $organization->id);
                if (isset($seen[$person->id])) {
                    throw new DomainException("Trùng người với dòng trước trong file.");
                }
                $seen[$person->id] = true;

                if ($problem = Ward::provinceProblem($row['province_code'], $row['ward_code'])) {
                    throw new DomainException($problem);
                }

                $attributes = array_filter([
                    'birth_year'             => $this->year($row['birth_year']),
                    'employment_status'      => $this->enum(EmploymentStatus::class, $row, 'employment_status'),
                    'formality'              => $this->enum(EmploymentFormality::class, $row, 'formality'),
                    'job_category_id'        => $this->job($row['job_category_code']),
                    'ward_code'              => $row['ward_code'] === '' ? null : $row['ward_code'],
                    'is_grassroots_official' => $this->flag($row, 'is_grassroots_official'),
                    'is_disabled'            => $this->flag($row, 'is_disabled'),
                    'qualification_level'    => $level = $this->enum(QualificationLevel::class, $row, 'qualification_level'),
                    'academic_major_id'      => $this->major($row['major_code'], $level?->educationLevel(), 'major_code cần qualification_level là trình độ có bằng cấp, chứng chỉ'),
                    'digital_skill_level'    => $this->enum(DigitalSkillLevel::class, $row, 'digital_skill_level'),
                    'social_insurance'       => $this->enum(SocialInsurance::class, $row, 'social_insurance'),
                    'wants_training'         => $this->flag($row, 'wants_training'),
                    'training_major_id'      => $this->major($row['training_major_code'], $this->enum(EducationLevel::class, $row, 'training_level'), 'training_major_code cần đi cùng training_level'),
                    'gender'                 => $this->enum(Gender::class, $row, 'gender'),
                    'trade_experience_years' => $this->years($row['trade_experience_years']),
                    'is_skilled_uncertified' => $this->flag($row, 'is_skilled_uncertified'),
                ], fn ($value) => $value !== null);
                $keys    = ['person_id' => $person->id, 'period_id' => $period->id];
                $profile = LaborProfile::where($keys)->first() ?? new LaborProfile([...$keys, 'source_id' => $source->id]);

                $ward = $attributes['ward_code'] ?? $profile->ward_code;
                $scope?->assertWards(...($profile->exists ? [$profile->ward_code, $ward] : [$ward]));

                // Thôi việc thì tính chất công việc cũ không còn nghĩa.
                if (isset($attributes['employment_status']) && $attributes['employment_status'] !== EmploymentStatus::Employed) {
                    $attributes += ['formality' => null];
                }
                if (($attributes['employment_status'] ?? null) === EmploymentStatus::Inactive) {
                    $attributes += ['job_category_id' => null];
                }

                if (($attributes['employment_status'] ?? EmploymentStatus::Employed) !== EmploymentStatus::Employed
                    && $profile->exists && $profile->social_insurance === SocialInsurance::Compulsory) {
                    $attributes += ['social_insurance' => null];
                }
                // Đổi trình độ thì ngành của bằng cũ không còn đúng.
                if (isset($attributes['qualification_level']) && $profile->exists && $attributes['qualification_level'] !== $profile->qualification_level) {
                    $attributes += ['academic_major_id' => null];
                }
                if (($attributes['wants_training'] ?? null) === false) {
                    $attributes += ['training_major_id' => null];
                }

                $isNew = ! $profile->exists;
                if (! $isNew) {
                    // Báo "trùng" hoặc "khác số liệu" sẽ để lộ giá trị khuyết tật đang lưu cho người không được xem.
                    $hides = $user !== null && isset($attributes['is_disabled']);
                    if (! $profile->fill($attributes)->isDirty() && ! $hides) {
                        return ImportRowResult::Duplicate;
                    }
                    // Dòng chép từ kỳ trước chưa ai sửa thì file được ghi đè, vì chép chỉ là điểm bắt đầu.
                    if ($profile->carried_from_id !== null && $profile->source_id === null && $profile->updated_at->equalTo($profile->created_at)) {
                        $profile->source_id = $source->id;
                    }
                    if ($profile->source_id !== $source->id) {
                        throw new DomainException('Hồ sơ trong kỳ đã được nhập từ nguồn khác với số liệu khác, không ghi đè.');
                    }
                }
                $this->writer->save($profile, $attributes, $organization->id, $user);

                return $isNew ? ImportRowResult::Created : ImportRowResult::Updated;
            }, $user, self::OPTIONAL, $scope ?? new ImportScope($organization->id, basename($path)));
    }

    private function year(string $value): ?int
    {
        if ($value !== '' && ! preg_match('/^\d{4}$/D', $value)) {
            throw new DomainException('Năm sinh phải gồm 4 chữ số.');
        }

        return $value === '' ? null : (int) $value;
    }

    private function years(string $value): ?int
    {
        if ($value !== '' && ! preg_match('/^\d{1,2}$/D', $value)) {
            throw new DomainException('Cột trade_experience_years phải là số năm, từ 0 đến 70.');
        }

        return $value === '' ? null : (int) $value;
    }

    private function flag(array $row, string $column): ?bool
    {
        return match ($row[$column]) {
            '' => null, '1' => true, '0' => false,
            default => throw new DomainException("Cột {$column} chỉ nhận 1, 0 hoặc để trống."),
        };
    }
}

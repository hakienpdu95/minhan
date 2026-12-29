<?php

namespace App\Services\Import;

use App\Enums\DigitalSkillLevel;
use App\Enums\EducationLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\ImportRowResult;
use App\Enums\QualificationLevel;
use App\Enums\SocialInsurance;
use App\Models\AcademicMajor;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\LaborProfileWriter;
use App\Shared\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use DomainException;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Nạp hồ sơ lao động từ CSV cho những người đã có đồng ý với tổ chức. Ô trống = không có thông tin, giữ nguyên
 * giá trị đang lưu. Chưa nhận cột dân tộc vì chưa có danh mục.
 */
class LaborProfileImporter
{
    public const COLUMNS = ['national_id', 'birth_year', 'employment_status', 'formality', 'is_grassroots_official', 'is_disabled', 'job_category_code', 'ward_code'];

    public const OPTIONAL = ['qualification_level', 'major_code', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_level', 'training_major_code'];

    public function __construct(private readonly ImportBatchRunner $runner, private readonly LaborProfileWriter $writer) {}

    public function import(Organization $organization, DataSource $source, ReportingPeriod $period, string $path, CarbonInterface $cutoff, ?User $user = null): ImportBatch
    {
        $seen = [];

        // Tổ chức nằm trong tên bộ dữ liệu để hai tổ chức nạp file giống nhau không bị coi là một lô.
        return $this->runner->run($source, "labor:{$organization->id}", $period, $path, $cutoff, self::COLUMNS,
            function (array $row) use ($organization, $source, $period, $user, &$seen): ImportRowResult {
                if (! preg_match('/^\d{12}$/D', $row['national_id'])) {
                    throw new DomainException('Số định danh phải gồm đúng 12 chữ số (kể cả số 0 ở đầu).');
                }
                $person = $this->writer->findPerson($row['national_id'], $organization->id);
                if (isset($seen[$person->id])) {
                    throw new DomainException("Trùng người với dòng trước trong file.");
                }
                $seen[$person->id] = true;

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
                ], fn ($value) => $value !== null);
                $keys    = ['person_id' => $person->id, 'period_id' => $period->id];
                $profile = LaborProfile::where($keys)->first() ?? new LaborProfile([...$keys, 'source_id' => $source->id]);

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
                    if (! $profile->fill($attributes)->isDirty()) {
                        return ImportRowResult::Duplicate;
                    }
                    if ($profile->source_id !== $source->id) {
                        throw new DomainException('Hồ sơ trong kỳ đã được nhập từ nguồn khác với số liệu khác, không ghi đè.');
                    }
                }
                $this->writer->save($profile, $attributes, $organization->id, $user);

                return $isNew ? ImportRowResult::Created : ImportRowResult::Updated;
            }, $user, self::OPTIONAL);
    }

    private function job(string $code): ?string
    {
        return $code === '' ? null : (JobCategory::where('code', $code)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->value('id')
            ?? throw new DomainException('Mã nghề không có trong danh mục cấp 4-5.'));
    }

    /** Mã ngành GDNN dùng chung nhiều trình độ nên phải có trình độ mới xác định được ngành. */
    private function major(string $code, ?EducationLevel $level, string $missingLevel): ?string
    {
        if ($code === '') {
            return null;
        }

        return AcademicMajor::where('code', $code)->where('education_level', $level?->value ?? throw new DomainException("Cột {$missingLevel}."))
            ->where('major_level', AcademicMajor::ASSIGNABLE_LEVEL)->value('id')
            ?? throw new DomainException("Mã ngành {$code} không có trong danh mục ở trình độ {$level->label()}.");
    }

    private function year(string $value): ?int
    {
        if ($value !== '' && ! preg_match('/^\d{4}$/D', $value)) {
            throw new DomainException('Năm sinh phải gồm 4 chữ số.');
        }

        return $value === '' ? null : (int) $value;
    }

    /** @param  class-string<\BackedEnum>  $enum */
    private function enum(string $enum, array $row, string $column): ?\BackedEnum
    {
        return $row[$column] === '' ? null : ($enum::tryFrom($row[$column])
            ?? throw new DomainException("Cột {$column} chỉ nhận: " . implode(', ', array_column($enum::cases(), 'value')) . '.'));
    }

    private function flag(array $row, string $column): ?bool
    {
        return match ($row[$column]) {
            '' => null, '1' => true, '0' => false,
            default => throw new DomainException("Cột {$column} chỉ nhận 1, 0 hoặc để trống."),
        };
    }
}

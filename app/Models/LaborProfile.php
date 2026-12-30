<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EducationLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\QualificationLevel;
use App\Enums\SocialInsurance;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Models\Concerns\ValidatesMajors;
use App\Support\RealDataGate;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RoleProfile\Models\JobCategory;

/** Thuộc tính lao động của một người trong một kỳ. Hiện chỉ nhận dữ liệu giả lập — xem RealDataGate. */
class LaborProfile extends Model
{
    use BelongsToReportingPeriod;
    use HasUuids;
    use ValidatesMajors;

    /** Trường nhạy cảm và nhóm dữ liệu phải có căn cứ xử lý riêng. */
    public const SENSITIVE = ['ethnicity_code' => DataCategory::Ethnicity, 'is_disabled' => DataCategory::Disability];

    protected $attributes = ['ethnicity_code' => null, 'is_disabled' => null];

    protected $fillable = [
        'person_id', 'period_id', 'birth_year', 'ethnicity_code', 'is_disabled',
        'employment_status', 'formality', 'job_category_id', 'ward_code', 'is_grassroots_official', 'source_id',
        'qualification_level', 'academic_major_id', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_major_id',
    ];

    /** Dữ liệu nhạy cảm: không tự lọt vào JSON/API khi chưa có phân quyền xem. */
    protected $hidden = ['ethnicity_code', 'is_disabled'];

    protected function casts(): array
    {
        return [
            'birth_year'             => 'integer',
            'is_disabled'            => 'boolean',
            'employment_status'      => EmploymentStatus::class,
            'formality'              => EmploymentFormality::class,
            'is_grassroots_official' => 'boolean',
            'is_synthetic'           => 'boolean',
            'qualification_level'    => QualificationLevel::class,
            'digital_skill_level'    => DigitalSkillLevel::class,
            'social_insurance'       => SocialInsurance::class,
            'wants_training'         => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $profile) {
            $period = ReportingPeriod::findOrFail($profile->period_id);

            if ($profile->birth_year !== null && ($profile->birth_year < 1900 || $profile->birth_year > $period->ends_on->year)) {
                throw new DomainException('Năm sinh không hợp lệ so với kỳ báo cáo.');
            }
            if ($profile->formality !== null && $profile->employment_status !== EmploymentStatus::Employed) {
                throw new DomainException('Chỉ người đang làm việc mới có tính chất chính thức/phi chính thức.');
            }

            if ($profile->job_category_id !== null && ! in_array($profile->employment_status, [EmploymentStatus::Employed, EmploymentStatus::Unemployed], true)) {
                throw new DomainException('Chỉ người đang làm việc hoặc thất nghiệp (nghề đang tìm) mới ghi nghề.');
            }
            if ($profile->job_category_id !== null && $profile->isDirty('job_category_id')
                && ! JobCategory::whereKey($profile->job_category_id)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->exists()) {
                throw new DomainException('Nghề phải ở cấp 4 hoặc cấp 5 của danh mục nghề nghiệp.');
            }
            if ($profile->ward_code !== null && $profile->isDirty('ward_code')
                && ! Ward::where('ward_code', $profile->ward_code)->where('is_active', true)->exists()) {
                throw new DomainException('Mã xã không có trong danh mục đang dùng.');
            }

            if ($profile->social_insurance === SocialInsurance::Compulsory
                && in_array($profile->employment_status, [EmploymentStatus::Unemployed, EmploymentStatus::Inactive], true)) {
                throw new DomainException('Chỉ người đang làm việc mới tham gia BHXH bắt buộc.');
            }
            if ($profile->academic_major_id !== null && $profile->isDirty(['academic_major_id', 'qualification_level'])) {
                self::assertMajor($profile->academic_major_id, array_filter([$profile->qualification_level?->educationLevel()]),
                    'Ngành đào tạo phải thuộc đúng trình độ đã chọn, và chỉ ghi khi có bằng cấp, chứng chỉ.');
            }
            if ($profile->training_major_id !== null && $profile->wants_training !== true) {
                throw new DomainException('Chỉ ghi nghề muốn học khi người lao động có nhu cầu học nghề.');
            }
            if ($profile->training_major_id !== null && $profile->isDirty('training_major_id')) {
                self::assertMajor($profile->training_major_id, EducationLevel::vocational(), 'Nghề muốn học phải thuộc danh mục từ sơ cấp đến cao đẳng.');
            }

            // Người chưa có số định danh cũng bị coi là dữ liệu thật.
            $profile->is_synthetic = PersonIdentifier::where('person_id', $profile->person_id)->where('is_synthetic', true)->exists();
            RealDataGate::assertAllowed($profile->is_synthetic);

            $person = Person::findOrFail($profile->person_id);
            $person->assertAllows(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics);
            foreach (self::SENSITIVE as $field => $category) {
                // Xóa dữ liệu nhạy cảm (đặt null) thì luôn được phép.
                if ($profile->{$field} !== null) {
                    $person->assertAllows($category, ConsentPurpose::LaborStatistics);
                }
            }
        });
    }

    /** Chỉ những hồ sơ mà người lao động đang đồng ý cho tổ chức này (null = bất kỳ tổ chức nào) xử lý. */
    public function scopeVisibleTo(Builder $query, ?string $organizationId): Builder
    {
        return $query->whereHas('person.consents',
            fn ($q) => $q->covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, $organizationId));
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    /** Ngành của bằng cấp cao nhất. */
    public function academicMajor(): BelongsTo
    {
        return $this->belongsTo(AcademicMajor::class);
    }

    public function trainingMajor(): BelongsTo
    {
        return $this->belongsTo(AcademicMajor::class, 'training_major_id');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_code', 'ward_code');
    }

    /** null = nhập trên biểu mẫu, không nạp từ nguồn nào. */
    public function source(): BelongsTo
    {
        return $this->belongsTo(DataSource::class, 'source_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}

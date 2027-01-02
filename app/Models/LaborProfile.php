<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EducationLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\AreaClassificationType;
use App\Enums\AreaType;
use App\Enums\Gender;
use App\Enums\LaborProfileStatus;
use App\Enums\QualificationLevel;
use App\Enums\SocialInsurance;
use App\Enums\SubmissionStream;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Models\Concerns\ValidatesMajors;
use App\Support\BatchMemo;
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

    /** Cột của việc xác nhận; mọi cột khác là nội dung, sửa thì phải xác nhận lại. */
    private const CONFIRMATION = ['status', 'confirmed_by', 'confirmed_at'];

    protected $attributes = [
        'ethnicity_code' => null, 'is_disabled' => null, 'gender' => null, 'area_type' => null, 'trade_experience_years' => null, 'is_skilled_uncertified' => null,
        'status' => LaborProfileStatus::Pending->value, 'entered_by' => null, 'confirmed_by' => null, 'confirmed_at' => null, 'carried_from_id' => null,
    ];

    protected $fillable = [
        'person_id', 'period_id', 'birth_year', 'ethnicity_code', 'is_disabled',
        'employment_status', 'formality', 'job_category_id', 'ward_code', 'is_grassroots_official', 'source_id',
        'qualification_level', 'academic_major_id', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_major_id',
        'gender', 'trade_experience_years', 'is_skilled_uncertified', 'entered_by', 'carried_from_id',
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
            'gender'                 => Gender::class,
            'area_type'              => AreaType::class,
            'trade_experience_years' => 'integer',
            'is_skilled_uncertified' => 'boolean',
            'status'                 => LaborProfileStatus::class,
            'confirmed_at'           => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $profile) => $profile->forceFill(['status' => LaborProfileStatus::Pending, 'confirmed_by' => null, 'confirmed_at' => null]));
        static::deleting(fn (self $profile) => PeriodSubmission::assertOpen($profile->period_id, SubmissionStream::Labor, $profile->ward_code));
        static::saving(function (self $profile) {
            if ($profile->exists && array_diff(array_keys($profile->getDirty()), self::CONFIRMATION) === []) {
                $profile->guardConfirmation();

                return;
            }
            $period = BatchMemo::get("period:{$profile->period_id}", fn () => ReportingPeriod::find($profile->period_id)) ?? ReportingPeriod::findOrFail($profile->period_id);
            $profile->guardUnit();
            $profile->takeSnapshots($period);
            $profile->guardExperience($period);
            // Nội dung đổi thì lần xác nhận cũ không còn đúng.
            $profile->forceFill(['status' => LaborProfileStatus::Pending, 'confirmed_by' => null, 'confirmed_at' => null]);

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
                && ! BatchMemo::get("nghe:{$profile->job_category_id}", fn () => JobCategory::whereKey($profile->job_category_id)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->exists())) {
                throw new DomainException('Nghề phải ở cấp 4 hoặc cấp 5 của danh mục nghề nghiệp.');
            }
            if ($profile->ward_code !== null && $profile->isDirty('ward_code')
                && ! BatchMemo::get("xa:{$profile->ward_code}", fn () => Ward::where('ward_code', $profile->ward_code)->where('is_active', true)->exists())) {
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
            $profile->is_synthetic = BatchMemo::get("gia-lap:{$profile->person_id}", fn () => PersonIdentifier::where('person_id', $profile->person_id)->where('is_synthetic', true)->exists());
            RealDataGate::assertAllowed($profile->is_synthetic);

            $person = $profile->subject();
            self::assertSigned($person, DataCategory::LaborProfile);
            foreach (self::SENSITIVE as $field => $category) {
                // Xóa dữ liệu nhạy cảm (đặt null) thì luôn được phép.
                if ($profile->{$field} !== null) {
                    self::assertSigned($person, $category);
                }
            }
        });
    }

    private function subject(): Person
    {
        return BatchMemo::get("nguoi:{$this->person_id}", fn () => Person::findOrFail($this->person_id));
    }

    private static function assertSigned(Person $person, DataCategory $category): void
    {
        BatchMemo::get("dong-y:{$person->id}:{$category->value}", fn () => $person->allows($category, ConsentPurpose::LaborStatistics))
            || $person->assertAllows($category, ConsentPurpose::LaborStatistics);
    }

    public function confirm(User $user): void
    {
        if ($this->status === LaborProfileStatus::Confirmed) {
            throw new DomainException('Hồ sơ này đã được xác nhận.');
        }
        $this->forceFill(['status' => LaborProfileStatus::Confirmed, 'confirmed_by' => $user->id, 'confirmed_at' => now()])->save();
    }

    /** Đã khai trình độ và không có văn bằng, chứng chỉ nào. */
    public function isUncertified(): bool
    {
        return $this->qualification_level !== null && $this->qualification_level->educationLevel() === null;
    }

    private function guardConfirmation(): void
    {
        if ($this->status !== LaborProfileStatus::Confirmed) {
            return;
        }
        if ($this->confirmed_by === null || $this->confirmed_at === null) {
            throw new DomainException('Thiếu người xác nhận hồ sơ.');
        }
        if ($this->entered_by === $this->confirmed_by) {
            throw new DomainException('Người xác nhận phải khác người nhập hoặc sửa gần nhất.');
        }
    }

    /** Xã đã nộp thì không ghi thêm; một người (kể cả các dòng đã gộp) chỉ có một hồ sơ mỗi kỳ. */
    private function guardUnit(): void
    {
        PeriodSubmission::assertOpen($this->period_id, SubmissionStream::Labor, $this->getRawOriginal('ward_code'), $this->ward_code);
        if ($this->isDirty(['person_id', 'period_id'])) {
            $others = array_diff(BatchMemo::get("cac-dong:{$this->person_id}", fn () => $this->subject()->groupIds()), [$this->person_id]);
            if ($others === []) {
                return; // khóa duy nhất (người, kỳ) đã đủ chặn trùng
            }
            // Hai đơn vị có thể cùng lúc nhập hai dòng của một người: khóa dòng chính rồi đọc bản mới nhất.
            Person::whereKey(Person::findOrFail($this->person_id)->canonical()->id)->lockForUpdate()->value('id');
            if (self::where('period_id', $this->period_id)->whereIn('person_id', $others)->whereKeyNot($this->getKey())->sharedLock()->exists()) {
                throw new DomainException('Người này đã có hồ sơ trong kỳ, ở dòng đã gộp.');
            }
        }
    }

    /** Giới tính và địa bàn là bản chụp: gốc ở persons và area_classifications. ReportingPeriod::submit() chụp lại lần cuối. */
    private function takeSnapshots(ReportingPeriod $period): void
    {
        $this->gender    = $this->subject()->gender;
        $this->area_type = $this->ward_code === null ? null
            : BatchMemo::get("dia-ban:{$this->ward_code}:{$period->id}", fn () => AreaClassification::where('ward_code', $this->ward_code)->where('type', AreaClassificationType::UrbanRural)->effectiveOn($period->ends_on)->value('value'));
    }

    private function guardExperience(ReportingPeriod $period): void
    {
        // Có văn bằng, chứng chỉ thì không còn là lao động có tay nghề không bằng cấp.
        if ($this->qualification_level !== null && ! $this->isUncertified()) {
            $this->is_skilled_uncertified = null;
        }
        $years = $this->trade_experience_years;
        if ($years !== null && ($years < 0 || $years > 70 || ($this->birth_year !== null && $years > $period->ends_on->year - $this->birth_year))) {
            throw new DomainException('Số năm làm nghề phải từ 0 đến 70 và không quá số tuổi.');
        }
    }

    /** Hồ sơ được tính vào số tổng hợp: còn đồng ý, đã xác nhận, mỗi người một hồ sơ dù từng có hai dòng persons. */
    public function scopeCounted(Builder $query, ?string $organizationId): Builder
    {
        return $query->visibleTo($organizationId)->where('labor_profiles.status', LaborProfileStatus::Confirmed)->onePerPerson();
    }

    /** Hai dòng của cùng một người chỉ còn gặp ở kỳ đã chốt trước khi gộp: ưu tiên hồ sơ của dòng chính. */
    public function scopeOnePerPerson(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->from('persons as me')->join('persons as twin', fn ($j) => $j
            ->on('twin.id', '=', 'me.merged_into_person_id')->orOn(fn ($o) => $o->on('twin.merged_into_person_id', '=', 'me.merged_into_person_id')->on('twin.id', '<', 'me.id')))
            ->join('labor_profiles as other', 'other.person_id', '=', 'twin.id')
            ->whereColumn('me.id', 'labor_profiles.person_id')->whereNotNull('me.merged_into_person_id')->whereColumn('other.period_id', 'labor_profiles.period_id'));
    }

    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function carriedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'carried_from_id');
    }

    /** Chỉ những hồ sơ mà người lao động đang đồng ý cho tổ chức này (null = bất kỳ tổ chức nào) xử lý. */
    public function scopeVisibleTo(Builder $query, ?string $organizationId): Builder
    {
        $signed = fn ($q) => $q->covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, $organizationId);

        // Của một đơn vị: đi từ phiếu đồng ý của đơn vị tới hồ sơ, không duyệt hồ sơ của mọi đơn vị. Của mọi đơn vị thì đi từ hồ sơ nhanh hơn.
        return $organizationId === null ? $query->whereHas('person.consents', $signed)
            : $query->whereIn('labor_profiles.person_id', $signed(Consent::query())->select('consents.person_id'));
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

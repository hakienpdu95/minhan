<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Support\RealDataGate;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Thuộc tính lao động của một người trong một kỳ. Hiện chỉ nhận dữ liệu giả lập — xem RealDataGate. */
class LaborProfile extends Model
{
    use BelongsToReportingPeriod;
    use HasUuids;

    /** Trường nhạy cảm và nhóm dữ liệu phải có căn cứ xử lý riêng. */
    public const SENSITIVE = ['ethnicity_code' => DataCategory::Ethnicity, 'is_disabled' => DataCategory::Disability];

    protected $attributes = ['ethnicity_code' => null, 'is_disabled' => null];

    protected $fillable = [
        'person_id', 'period_id', 'birth_year', 'ethnicity_code', 'is_disabled',
        'employment_status', 'formality', 'is_grassroots_official', 'source_id',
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

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}

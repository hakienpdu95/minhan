<?php

namespace App\Models;

use App\Enums\EducationLevel;
use App\Models\Concerns\IsTrainingData;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Một ngành mà cơ sở đang dạy trong kỳ, kèm chỉ tiêu và số tốt nghiệp. Trình độ nằm sẵn trong ngành.
 * Bị giới hạn theo tổ chức; số liệu toàn tỉnh phải dùng withoutTenant().
 */
class TrainingOffering extends Model
{
    use IsTrainingData;

    /** Phần được khai và sửa. */
    public const DETAILS = ['job_category_id', 'enrollment_quota', 'graduates'];

    protected $fillable = [
        'organization_id', 'period_id', 'academic_major_id', 'job_category_id', 'enrollment_quota', 'graduates',
        'data_source_id', 'import_batch_id', 'entered_by',
    ];

    protected $attributes = ['job_category_id' => null, 'enrollment_quota' => null, 'graduates' => null, 'import_batch_id' => null, 'entered_by' => null];

    protected function casts(): array
    {
        return ['enrollment_quota' => 'integer', 'graduates' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $offering) {
            $offering->assertCounts(['enrollment_quota' => 'Chỉ tiêu tuyển sinh', 'graduates' => 'Số tốt nghiệp']);
            if ($offering->isDirty('academic_major_id')) {
                self::assertMajor($offering->academic_major_id, EducationLevel::cases(), 'Chọn ngành, nghề cụ thể đang có hiệu lực trong danh mục.');
            }
            if ($offering->job_category_id !== null && $offering->isDirty('job_category_id')
                && ! JobCategory::whereKey($offering->job_category_id)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->exists()) {
                throw new DomainException('Nghề phải ở cấp 4 hoặc cấp 5 của danh mục nghề nghiệp.');
            }
        });
    }

    /** @return list<string> phần chưa khai; được phép bỏ trống */
    public function missing(): array
    {
        return array_keys(array_filter(['nghề ra làm' => $this->job_category_id === null, 'chỉ tiêu tuyển sinh' => $this->enrollment_quota === null, 'số tốt nghiệp' => $this->graduates === null]));
    }

    /** Năng lực đầu ra của khóa, khai theo từng phiên bản khung. */
    public function competencies(): HasMany
    {
        return $this->hasMany(TrainingOfferingCompetency::class);
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }
}

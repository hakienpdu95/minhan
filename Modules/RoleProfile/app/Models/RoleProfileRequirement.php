<?php

namespace Modules\RoleProfile\Models;

use App\Enums\EducationLevel;
use App\Models\AcademicMajor;
use App\Models\ForeignLanguageCertificate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\RoleProfile\Enums\RequirementLevel;
use Modules\RoleProfile\Enums\RequirementType;

/** Một điều kiện đầu vào của vị trí. Người phụ trách nhập và xác nhận; hệ thống không tự suy từ câu chữ của bản mô tả. */
class RoleProfileRequirement extends Model
{
    use HasUuids;

    /** Đổi một trong các cột này thì phải xác nhận lại. */
    public const CONTENT = ['type', 'level', 'alternative_of_id', 'education_level', 'academic_major_id', 'language_certificate_id', 'job_category_id', 'min_months', 'name'];

    public const CATALOGS = ['academicMajor', 'languageCertificate', 'jobCategory'];

    protected $fillable = [...self::CONTENT, 'order_column', 'role_profile_id', 'note', 'confirmed_by', 'confirmed_at'];

    protected $attributes = [
        'alternative_of_id' => null, 'education_level' => null, 'academic_major_id' => null, 'language_certificate_id' => null,
        'job_category_id' => null, 'min_months' => null, 'name' => null, 'note' => null, 'confirmed_by' => null, 'confirmed_at' => null,
    ];

    protected function casts(): array
    {
        return ['type' => RequirementType::class, 'level' => RequirementLevel::class, 'education_level' => EducationLevel::class, 'min_months' => 'integer', 'confirmed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $requirement) {
            if ($requirement->isDirty(self::CONTENT)) {
                $requirement->confirmed_by = $requirement->confirmed_at = null;
            }
        });
    }

    public function scopeConfirmed(Builder $query): void
    {
        $query->whereNotNull('confirmed_at');
    }

    /** Diễn đạt điều kiện thành một câu. Cần nạp sẵn các quan hệ CATALOGS. */
    public function summary(): string
    {
        return match ($this->type) {
            RequirementType::Education => $this->education_level->label() . ' trở lên' . ($this->academicMajor ? ", {$this->academicMajor->scopeLabel()}" : ''),
            RequirementType::Certificate => $this->languageCertificate
                ? "{$this->languageCertificate->language}: {$this->languageCertificate->certificate_name} ({$this->languageCertificate->minimum_requirement})" : (string) $this->name,
            RequirementType::Experience => "Ít nhất {$this->min_months} tháng" . ($this->jobCategory ? " làm nghề {$this->jobCategory->code} – {$this->jobCategory->name}" : ' làm việc'),
            RequirementType::Other => (string) $this->name,
        };
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }

    public function alternatives(): HasMany
    {
        return $this->hasMany(self::class, 'alternative_of_id')->orderBy('order_column');
    }

    public function academicMajor(): BelongsTo
    {
        return $this->belongsTo(AcademicMajor::class);
    }

    public function languageCertificate(): BelongsTo
    {
        return $this->belongsTo(ForeignLanguageCertificate::class, 'language_certificate_id');
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}

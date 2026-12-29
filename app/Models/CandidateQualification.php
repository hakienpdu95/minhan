<?php

namespace App\Models;

use App\Enums\EducationLevel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RoleProfile\Enums\RequirementType;
use Modules\RoleProfile\Models\JobCategory;

/** Bằng cấp, chứng chỉ hoặc một quãng kinh nghiệm ứng viên khai. */
class CandidateQualification extends Model
{
    use HasUuids;

    public const CONTENT = ['type', 'education_level', 'academic_major_id', 'language_certificate_id', 'job_category_id', 'name', 'starts_on', 'ends_on'];

    protected $fillable = self::CONTENT;

    protected $attributes = [
        'education_level' => null, 'academic_major_id' => null, 'language_certificate_id' => null, 'job_category_id' => null, 'name' => null, 'starts_on' => null, 'ends_on' => null,
    ];

    protected function casts(): array
    {
        return ['type' => RequirementType::class, 'education_level' => EducationLevel::class, 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function summary(): string
    {
        return match ($this->type) {
            RequirementType::Education   => $this->education_level->label() . ($this->academicMajor ? ", {$this->academicMajor->code} – {$this->academicMajor->name}" : ', chưa khai ngành'),
            RequirementType::Certificate => $this->languageCertificate ? "{$this->languageCertificate->language}: {$this->languageCertificate->certificate_name} ({$this->languageCertificate->minimum_requirement})" : (string) $this->name,
            default                      => $this->jobCategory ? "{$this->jobCategory->code} – {$this->jobCategory->name}" : 'Chưa khai nghề',
        };
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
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
}

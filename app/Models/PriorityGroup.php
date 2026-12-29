<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\RoleProfile\Models\JobCategory;

/** Nhóm ngành, lĩnh vực trọng điểm về nhân lực (theo Đề án của tỉnh). */
class PriorityGroup extends Model
{
    use HasUuids;

    protected $fillable = [
        'code', 'name', 'priority_level', 'investment_share', 'legal_basis', 'effective_from', 'effective_to', 'is_active',
    ];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'investment_share' => 'decimal:2',
            'effective_from'   => 'date:Y-m-d',
            'effective_to'     => 'date:Y-m-d',
            'is_active'        => 'boolean',
        ];
    }

    public function industrySectors(): BelongsToMany
    {
        return $this->belongsToMany(IndustrySector::class, 'priority_group_industry_sectors')
            ->using(UuidPivot::class)->withTimestamps();
    }

    public function jobCategories(): BelongsToMany
    {
        return $this->belongsToMany(JobCategory::class, 'priority_group_job_categories')
            ->using(UuidPivot::class)->withTimestamps();
    }

    public function academicMajors(): BelongsToMany
    {
        return $this->belongsToMany(AcademicMajor::class, 'priority_group_academic_majors')
            ->using(UuidPivot::class)->withTimestamps();
    }
}

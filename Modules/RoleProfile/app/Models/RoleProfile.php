<?php

namespace Modules\RoleProfile\Models;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\RoleProfile\Enums\RoleProfileStatus;

class RoleProfile extends Model
{
    use HasUuids;

    use SoftDeletes;

    /** Các mục của bản mô tả công việc, ngoài mục tiêu, nhiệm vụ và năng lực đã có chỗ riêng. */
    public const SECTIONS = [
        'rank'               => 'Ngạch tương ứng',
        'location'           => 'Địa điểm làm việc',
        'process'            => 'Quy trình công việc liên quan',
        'internal_relations' => 'Quan hệ bên trong',
        'external_relations' => 'Quan hệ bên ngoài',
        'authority'          => 'Phạm vi quyền hạn',
        'working_conditions' => 'Điều kiện làm việc',
        'education'          => 'Trình độ đào tạo',
        'training'           => 'Bồi dưỡng, chứng chỉ',
        'experience'         => 'Kinh nghiệm, thành tích công tác',
        'qualities'          => 'Phẩm chất cá nhân',
        'other_requirements' => 'Các yêu cầu khác',
    ];

    protected $table = 'role_profiles';

    protected $fillable = [
        'organization_id',
        'job_position_id',
        'version',
        'status',
        'effective_from',
        'effective_to',
        'target_output',
        'responsibility_scope',
        'job_description',
        'source_reference',
        'review_cycle_months',
        'approver_id',
    ];

    protected function casts(): array
    {
        return [
            'status'              => RoleProfileStatus::class,
            'effective_from'      => 'datetime',
            'effective_to'        => 'datetime',
            'review_cycle_months' => 'integer',
            'job_description'     => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function tasks(): HasMany
    {
        // Nhiệm vụ thêm tay sau này không có số thứ tự, xếp cuối.
        return $this->hasMany(RoleProfileTask::class)->orderByRaw('order_column IS NULL')->orderBy('order_column')->orderBy('id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(RoleProfileIssue::class)->orderBy('order_column');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(RoleProfileRequirement::class)->orderBy('order_column')->orderBy('id');
    }

    public function competencies(): HasMany
    {
        return $this->hasMany(RoleProfileCompetency::class);
    }
}

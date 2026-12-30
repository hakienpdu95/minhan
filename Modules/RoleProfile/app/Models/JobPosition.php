<?php

namespace Modules\RoleProfile\Models;

use App\Models\Membership;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;

class JobPosition extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'job_category_id',
        'code',
        'name',
        'sector_type',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status'      => JobPositionStatus::class,
            'sector_type' => JobPositionSectorType::class,
        ];
    }

    /** Bỏ các vị trí mẫu cũ gắn nhóm nghề cấp 1-3: chúng chồng lên nghề cấp 4-5 nên gây đếm trùng. */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereNull('job_category_id')
            ->orWhereHas('jobCategory', fn ($c) => $c->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    public function roleProfiles(): HasMany
    {
        return $this->hasMany(RoleProfile::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'position_id');
    }

    /** Những gì đang trỏ tới vị trí, viết bằng chữ; null là xóa được. */
    public function usage(): ?string
    {
        $profiles = $this->roleProfiles()->count();
        $members  = $this->memberships()->count();

        return implode(' và ', array_filter([$profiles ? "{$profiles} hồ sơ vị trí" : null, $members ? "{$members} lượt phân công nhân sự" : null])) ?: null;
    }

    /** CSDL không cho hai vị trí cùng tổ chức trùng mã, tính cả vị trí đã xóa. */
    public static function assertCodeFree(?string $organizationId, ?string $code, ?string $exceptId = null): void
    {
        if ($organizationId === null || $code === null) {
            return;
        }
        $holder = self::withTrashed()->where(['organization_id' => $organizationId, 'code' => $code])->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))->first();
        if ($holder) {
            throw ValidationException::withMessages(['code' => "Mã {$code} đang là của vị trí \"{$holder->name}\"" . ($holder->trashed() ? ' (đã xóa)' : '') . '. Hãy đặt mã khác.']);
        }
    }

    public function isGlobal(): bool
    {
        return $this->organization_id === null;
    }
}

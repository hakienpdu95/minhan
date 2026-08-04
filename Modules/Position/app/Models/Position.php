<?php

namespace Modules\Position\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use App\Shared\Tree\PreventsCycles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Department\Models\Department;
use Modules\JobTitle\Models\JobTitle;
use Modules\Position\Enums\PositionStatus;

class Position extends TenantAwareModel
{
    use PreventsCycles;

    protected $fillable = [
        'uuid',
        'organization_id',
        'department_id',
        'job_title_id',
        'manager_position_id',
        'code',
        'title',
        'headcount',
        'status',
        'effective_from',
        'effective_to',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'status'         => PositionStatus::class,
        'headcount'      => 'integer',
        'effective_from' => 'date',
        'effective_to'   => 'date',
    ];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uuid ??= (string) \Illuminate\Support\Str::uuid();
        });
    }

    // ── Relationships ────────────────────────────────────────────────────────

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function jobTitle(): BelongsTo
    {
        return $this->belongsTo(JobTitle::class);
    }

    public function managerPosition(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_position_id');
    }

    public function subordinatePositions(): HasMany
    {
        return $this->hasMany(self::class, 'manager_position_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', PositionStatus::Active->value);
    }

    /** Cột self-ref ở Position là manager_position_id, không phải parent_id. */
    protected function cycleParentColumn(): string
    {
        return 'manager_position_id';
    }
}

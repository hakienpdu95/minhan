<?php

namespace Modules\Person\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Person\Enums\AssignmentStatus;
use Modules\Person\Enums\AssignmentType;
use Modules\Position\Models\Position;

class Assignment extends TenantAwareModel
{
    protected $fillable = [
        'uuid',
        'organization_id',
        'person_id',
        'position_id',
        'type',
        'fte',
        'is_primary',
        'start_date',
        'end_date',
        'status',
        'retroactive_reason',
        'created_by',
    ];

    protected $casts = [
        'type'       => AssignmentType::class,
        'status'     => AssignmentStatus::class,
        'fte'        => 'float',
        'is_primary' => 'boolean',
        'start_date' => 'date',
        'end_date'   => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uuid ??= (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ── Relationships ────────────────────────────────────────────────────────

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', AssignmentStatus::Active->value);
    }

    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }
}

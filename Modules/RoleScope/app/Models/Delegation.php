<?php

namespace Modules\RoleScope\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RoleScope\Enums\DelegationStatus;

class Delegation extends TenantAwareModel
{
    protected $fillable = [
        'uuid',
        'organization_id',
        'delegator_id',
        'delegatee_id',
        'permission_names',
        'reason',
        'start_at',
        'end_at',
        'status',
        'approved_by',
        'created_by',
        'revoked_at',
    ];

    protected $casts = [
        'permission_names' => 'array',
        'status'            => DelegationStatus::class,
        'start_at'          => 'datetime',
        'end_at'            => 'datetime',
        'revoked_at'        => 'datetime',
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

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    public function delegatee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegatee_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Trạng thái THỰC (không phụ thuộc cột `status` có được cron cập nhật chưa). */
    public function isCurrentlyActive(): bool
    {
        return $this->status !== DelegationStatus::Revoked
            && $this->start_at->isPast()
            && $this->end_at->isFuture();
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeCurrentlyActiveFor(Builder $query, int $delegateeId): Builder
    {
        return $query->where('delegatee_id', $delegateeId)
            ->where('status', '!=', DelegationStatus::Revoked->value)
            ->where('start_at', '<=', now())
            ->where('end_at', '>', now());
    }
}

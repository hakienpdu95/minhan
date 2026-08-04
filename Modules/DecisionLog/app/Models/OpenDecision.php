<?php

namespace Modules\DecisionLog\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\DecisionLog\Enums\OpenDecisionStatus;
use Modules\DecisionLog\Enums\PriorityBand;
use Modules\DecisionLog\Enums\RegisterSource;

class OpenDecision extends TenantAwareModel
{
    protected $fillable = [
        'organization_id',
        'code',
        'register_source',
        'question',
        'options',
        'owner_label',
        'deadline_label',
        'priority_band',
        'blocked_work_items',
        'status',
        'source_doc_ref',
        'created_by',
    ];

    protected $casts = [
        'register_source' => RegisterSource::class,
        'priority_band'   => PriorityBand::class,
        'status'          => OpenDecisionStatus::class,
        'options'         => 'array',
    ];

    // ── Relationships ────────────────────────────────────────────────────────

    public function logEntries(): HasMany
    {
        return $this->hasMany(DecisionLogEntry::class)->orderByDesc('decided_at');
    }

    public function latestLogEntry(): HasMany
    {
        return $this->logEntries()->take(1);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', OpenDecisionStatus::Open->value);
    }

    public function scopeSprint0(Builder $query): Builder
    {
        return $query->where('priority_band', PriorityBand::Sprint0->value);
    }
}

<?php

namespace Modules\Export\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Enums\ExportScopeType;

class ExportRequest extends TenantAwareModel
{
    protected $fillable = [
        'uuid',
        'organization_id',
        'scope_type',
        'scope_id',
        'scope_label',
        'selected_sources',
        'label_map',
        'reason',
        'status',
        'requested_by',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'file_disk',
        'file_path',
        'expires_at',
        'downloaded_at',
        'download_count',
    ];

    protected $casts = [
        'scope_type'       => ExportScopeType::class,
        'status'           => ExportRequestStatus::class,
        'selected_sources' => 'array',
        'label_map'        => 'array',
        'approved_at'      => 'datetime',
        'expires_at'       => 'datetime',
        'downloaded_at'    => 'datetime',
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

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}

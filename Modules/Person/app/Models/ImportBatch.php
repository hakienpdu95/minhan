<?php

namespace Modules\Person\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Person\Enums\ImportBatchStatus;

class ImportBatch extends TenantAwareModel
{
    protected $fillable = [
        'uuid',
        'organization_id',
        'import_type',
        'idempotency_key',
        'file_name',
        'status',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'committed_rows',
        'staging_rows',
        'error_report',
        'created_by',
        'committed_at',
    ];

    protected $casts = [
        'status'       => ImportBatchStatus::class,
        'staging_rows' => 'array',
        'error_report' => 'array',
        'committed_at' => 'datetime',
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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

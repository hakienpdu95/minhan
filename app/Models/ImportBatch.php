<?php

namespace App\Models;

use App\Enums\ImportBatchStatus;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một file nạp vào từ một nguồn. Chỉ ImportBatchRunner tạo và cập nhật bản ghi này. */
class ImportBatch extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status'      => ImportBatchStatus::class,
            'cutoff_date' => 'date:Y-m-d',
            'errors'      => 'array',
            'finished_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> số liệu ghi vào nhật ký */
    public function logContext(?User $actor): array
    {
        return ['actor_id' => $actor?->id] + $this->only(['dataset', 'rows_received', 'rows_created', 'rows_updated', 'rows_duplicate', 'rows_error']);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ReportingPeriod::class, 'period_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}

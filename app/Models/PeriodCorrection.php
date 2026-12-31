<?php

namespace App\Models;

use App\Enums\CorrectionStatus as Status;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Đính chính số tổng hợp của kỳ đã chốt: nhap → cho_duyet → da_duyet. Chỉ PeriodCorrectionWriter được ghi. */
class PeriodCorrection extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => Status::Draft->value, 'reference' => null, 'merge_ids' => null, 'submitted_at' => null, 'returned_reason' => null, 'approved_by' => null, 'approved_at' => null,
    ];

    protected function casts(): array
    {
        return ['status' => Status::class, 'merge_ids' => 'array', 'number' => 'integer', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $correction) {
            if ($correction->approved_by !== null && $correction->approved_by === $correction->created_by) {
                throw new DomainException('Người duyệt đính chính phải khác người lập.');
            }
            if ($correction->exists && $correction->getRawOriginal('status') === Status::Approved->value) {
                throw new DomainException('Bản đính chính đã duyệt, không sửa được. Hãy lập bản mới.');
            }
        });
        static::deleting(fn (self $correction) => $correction->status === Status::Approved && throw new DomainException('Bản đính chính đã duyệt, không xóa được.'));
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ReportingPeriod::class, 'period_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PeriodCorrectionItem::class, 'correction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

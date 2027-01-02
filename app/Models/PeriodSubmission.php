<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Enums\SubmissionStream;
use App\Models\Concerns\BelongsToReportingPeriod;
use App\Shared\Tenancy\Models\Organization;
use App\Support\BatchMemo;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một đơn vị (xã hoặc tổ chức) nộp một luồng số liệu của kỳ. Chỉ PeriodSubmissions được ghi. */
class PeriodSubmission extends Model
{
    use BelongsToReportingPeriod;
    use HasUuids;

    protected $guarded = ['id'];

    protected $attributes = [
        'organization_id' => null, 'ward_code' => null, 'is_late' => false, 'unconfirmed_count' => 0, 'returned_by' => null, 'returned_at' => null,
        'return_reason' => null, 'is_self_reopened' => false, 'accepted_by' => null, 'accepted_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'stream' => SubmissionStream::class, 'status' => SubmissionStatus::class, 'is_late' => 'boolean', 'is_self_reopened' => 'boolean',
            'unconfirmed_count' => 'integer', 'submitted_at' => 'datetime', 'returned_at' => 'datetime', 'accepted_at' => 'datetime',
        ];
    }

    /** Đơn vị đã nộp thì không thêm, sửa, xóa phần của mình được nữa, dù đi từ màn hình nào hay file nào. */
    public static function assertOpen(?string $periodId, SubmissionStream $stream, ?string ...$scopeKeys): void
    {
        $keys   = array_values(array_unique(array_filter($scopeKeys)));
        $locked = BatchMemo::get("nop:{$periodId}:{$stream->value}:" . implode(',', $keys), fn () => self::where('period_id', $periodId)->where('stream', $stream)->whereIn('scope_key', $keys)->whereIn('status', SubmissionStatus::LOCKING)->exists());
        if ($locked) {
            throw new DomainException("Đơn vị đã nộp {$stream->noun()} của kỳ này. Muốn sửa thì mở lại ở trang Nộp số liệu, hoặc nhờ nơi nhận trả lại.");
        }
    }

    public function locksUnit(): bool
    {
        return in_array($this->status, SubmissionStatus::LOCKING, true);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function accepter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

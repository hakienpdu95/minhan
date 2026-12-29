<?php

namespace App\Models;

use App\Enums\ReportingPeriodStatus as Status;
use App\Services\SupplyDemandReport;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;

/**
 * Kỳ báo cáo: nhap → cho_duyet → da_chot (cho_duyet có thể trả về nhap). Chỉ kỳ nháp được sửa;
 * da_chot là trạng thái cuối. Bảng dữ liệu theo kỳ gọi assertEditable() trước khi ghi.
 */
class ReportingPeriod extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'name', 'starts_on', 'ends_on'];

    protected $attributes = ['status' => Status::Draft->value, 'returned_reason' => null, 'returned_at' => null];

    protected function casts(): array
    {
        return [
            'status'       => Status::class,
            'starts_on'    => 'date:Y-m-d',
            'ends_on'      => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'locked_at'    => 'datetime',
            'returned_at'  => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $period) {
            if ($period->ends_on->lt($period->starts_on)) {
                throw new DomainException('Ngày cuối kỳ phải sau hoặc bằng ngày đầu kỳ.');
            }
        });
        static::creating(function (self $period) {
            if ($period->status !== Status::Draft) {
                throw new DomainException('Kỳ báo cáo mới phải ở trạng thái nháp.');
            }
        });
        static::updating(fn (self $period) => $period->guardUpdate());
        static::deleting(fn (self $period) => $period->assertEditable());
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function laborProfiles(): HasMany
    {
        return $this->hasMany(LaborProfile::class, 'period_id');
    }

    public function submit(User $user): void
    {
        $this->transition(Status::Pending, $user, ['submitted_by' => $user->id, 'submitted_at' => now(), 'returned_reason' => null, 'returned_at' => null]);
    }

    public function returnToDraft(User $user, string $reason): void
    {
        $this->transition(Status::Draft, $user, ['submitted_by' => null, 'submitted_at' => null, 'returned_reason' => $reason, 'returned_at' => now()], $reason);
    }

    /** Chốt kỳ và đóng băng số tổng hợp trong cùng một giao dịch: không lưu được số thì không chốt. */
    public function approve(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Lưu số trước khi chuyển trạng thái: chốt rồi thì CSDL chặn cả việc thêm số vào kỳ.
            if (self::whereKey($this->getKey())->lockForUpdate()->firstOrFail()->status === Status::Pending) {
                app(SupplyDemandReport::class)->freeze($this);
            }
            $this->transition(Status::Locked, $user, ['approved_by' => $user->id, 'locked_at' => now()]);
        });
    }

    public function assertEditable(): void
    {
        $status = $this->getRawOriginal('status') ?? $this->status->value;

        if ($status !== Status::Draft->value) {
            throw new DomainException(sprintf(
                'Kỳ "%s" đang ở trạng thái %s, không được sửa hoặc xóa.', $this->code, Status::from($status)->label(),
            ));
        }
    }

    private function transition(Status $next, User $user, array $attributes, ?string $reason = null): void
    {
        DB::transaction(function () use ($next, $user, $attributes, $reason) {
            // Đọc lại dưới khóa để hai người thao tác đồng thời không ghi đè nhau.
            $fresh = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $from  = $fresh->status;
            $fresh->forceFill(['status' => $next, ...$attributes])->save();

            ActivityLogger::log(
                'reporting', 'reporting_period.' . $next->value, $fresh,
                ['actor_id' => $user->id, 'from' => $from->value, 'to' => $next->value], LogLevel::Info, null, $reason,
            );
        });

        $this->refresh();
    }

    private function guardUpdate(): void
    {
        $from = Status::from($this->getRawOriginal('status'));

        if (! $this->isDirty('status')) {
            $this->assertEditable();

            return;
        }

        if (! $from->canTransitionTo($this->status)) {
            throw new DomainException("Không thể chuyển kỳ báo cáo từ \"{$from->label()}\" sang \"{$this->status->label()}\".");
        }
        if ($this->isDirty(['code', 'name', 'starts_on', 'ends_on'])) {
            throw new DomainException('Không được vừa đổi thông tin kỳ vừa chuyển trạng thái.');
        }
        if ($this->status === Status::Pending && ! $this->submitted_by) {
            throw new DomainException('Thiếu người gửi duyệt.');
        }
        if ($this->status === Status::Locked) {
            if (! $this->approved_by || ! $this->locked_at) {
                throw new DomainException('Thiếu người duyệt hoặc thời điểm chốt.');
            }
            if ($this->approved_by === $this->submitted_by) {
                throw new DomainException('Người duyệt chốt phải khác người gửi duyệt.');
            }
        }
    }
}

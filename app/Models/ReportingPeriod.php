<?php

namespace App\Models;

use App\Enums\AreaClassificationType;
use App\Enums\ReportingPeriodStatus as Status;
use App\Services\IndicatorRecorder;
use App\Services\PeriodNotifier;
use App\Services\SupplyDemandReport;
use App\Support\SamplePeriods;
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

    protected $fillable = ['code', 'name', 'starts_on', 'ends_on', 'due_on'];

    protected $attributes = ['due_on' => null, 'status' => Status::Draft->value, 'returned_reason' => null, 'returned_at' => null];

    protected function casts(): array
    {
        return [
            'status'       => Status::class,
            'starts_on'    => 'date:Y-m-d',
            'ends_on'      => 'date:Y-m-d',
            'due_on'       => 'date:Y-m-d',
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
            if ($period->due_on?->lt($period->starts_on)) {
                throw new DomainException('Hạn nộp không được trước ngày đầu kỳ.');
            }
        });
        static::creating(function (self $period) {
            if ($period->status !== Status::Draft) {
                throw new DomainException('Kỳ báo cáo mới phải ở trạng thái nháp.');
            }
            if (app()->isProduction() && SamplePeriods::isSample($period->code)) {
                throw new DomainException('Mã bắt đầu bằng ' . SamplePeriods::PREFIX . ' dành cho kỳ giả lập, không dùng trên production.');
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
        DB::transaction(function () use ($user) {
            self::whereKey($this->getKey())->lockForUpdate()->firstOrFail()->status === Status::Draft && $this->refreshSnapshots();
            $this->transition(Status::Pending, $user, ['submitted_by' => $user->id, 'submitted_at' => now(), 'returned_reason' => null, 'returned_at' => null]);
        });
        app(PeriodNotifier::class)->periodSubmitted($this);
    }

    /** Chụp lại lần cuối giới tính, địa bàn, loại hình sở hữu, để người duyệt thấy đúng số sẽ chốt. Ghi thẳng nên không làm mất xác nhận. */
    private function refreshSnapshots(): void
    {
        $date = $this->ends_on->toDateString();
        DB::update('UPDATE labor_profiles l JOIN persons p ON p.id = l.person_id
            LEFT JOIN area_classifications a ON a.ward_code = l.ward_code AND a.type = ? AND a.effective_from <= ? AND (a.effective_to IS NULL OR a.effective_to >= ?)
            SET l.gender = p.gender, l.area_type = a.value WHERE l.period_id = ?', [AreaClassificationType::UrbanRural->value, $date, $date, $this->id]);
        DB::update('UPDATE recruitment_demands d JOIN organizations o ON o.id = d.organization_id LEFT JOIN ownership_types t ON t.id = o.ownership_type_id
            SET d.ownership_type_code = t.code, d.ownership_group = t.parent_group WHERE d.period_id = ?', [$this->id]);
    }

    public function returnToDraft(User $user, string $reason): void
    {
        $this->transition(Status::Draft, $user, ['submitted_by' => null, 'submitted_at' => null, 'returned_reason' => $reason, 'returned_at' => now()], $reason);
        app(PeriodNotifier::class)->periodReturned($this);
    }

    /** Chốt kỳ và đóng băng số tổng hợp trong cùng một giao dịch: không lưu được số thì không chốt. */
    public function approve(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Lưu số trước khi chuyển trạng thái: chốt rồi thì CSDL chặn cả việc thêm số vào kỳ.
            if (self::whereKey($this->getKey())->lockForUpdate()->firstOrFail()->status === Status::Pending) {
                app(SupplyDemandReport::class)->freeze($this);
                app(IndicatorRecorder::class)->record($this);
            }
            $this->transition(Status::Locked, $user, ['approved_by' => $user->id, 'locked_at' => now()]);
        });
        app(PeriodNotifier::class)->periodLocked($this);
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

            ActivityLogger::record(
                'reporting', 'reporting_period.' . $next->value, $fresh,
                ['actor_id' => $user->id, 'from' => $from->value, 'to' => $next->value], LogLevel::Info, $reason,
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
        if ($this->isDirty(['code', 'name', 'starts_on', 'ends_on', 'due_on'])) {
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

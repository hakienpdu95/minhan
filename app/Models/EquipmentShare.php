<?php

namespace App\Models;

use App\Enums\ExchangeStatus;
use App\Enums\TrainingDataStatus;
use App\Shared\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Thiết bị mà một cơ sở cho cơ sở khác mượn. Cố ý để mọi cơ sở đào tạo cùng xem. */
class EquipmentShare extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'training_equipment_id', 'shared_quantity', 'terms', 'is_open'];

    protected $attributes = ['terms' => null, 'is_open' => true];

    protected function casts(): array
    {
        return ['shared_quantity' => 'integer', 'is_open' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $share) {
            if ($share->is_open) {
                $share->assertAvailable();
            }
            $busy = $share->exists ? $share->peak(today()) : 0;
            if ($share->shared_quantity < max(1, $busy)) {
                throw new DomainException($busy ? "Đã nhận cho mượn {$busy} thiết bị, không giảm xuống dưới số đó." : 'Số cho mượn phải từ 1 trở lên.');
            }
        });
    }

    /** Chỉ chia sẻ thiết bị đã được Sở xác nhận, đã kiểm kê, và không quá số còn dùng được. */
    public function assertAvailable(): void
    {
        $equipment = $this->equipment()->firstOrFail();
        if ($equipment->status !== TrainingDataStatus::Confirmed) {
            throw new DomainException('Thiết bị chưa được Sở Nội vụ xác nhận nên chưa cho mượn được.');
        }
        if ($equipment->usable_quantity === null) {
            throw new DomainException('Thiết bị chưa kiểm kê số còn sử dụng được.');
        }
        if ($this->shared_quantity > $equipment->usable_quantity) {
            throw new DomainException("Chỉ còn {$equipment->usable_quantity} thiết bị sử dụng được.");
        }
    }

    /** Số thiết bị đã nhận cho mượn nhiều nhất trong một ngày bất kỳ của khoảng thời gian; không có ngày cuối = từ đó về sau. */
    public function peak(CarbonInterface $from, ?CarbonInterface $to = null): int
    {
        [$first, $last] = [$from->format('Y-m-d'), $to?->format('Y-m-d')];
        $loans = $this->bookings()->where('status', ExchangeStatus::Accepted)->where('ends_on', '>=', $first)
            ->when($last, fn ($q) => $q->where('starts_on', '<=', $last))->get()
            ->map(fn (EquipmentBooking $b) => [$b->starts_on->format('Y-m-d'), $b->ends_on->format('Y-m-d'), $b->quantity]);

        // Số đang mượn chỉ tăng vào ngày bắt đầu của một đơn, nên chỉ cần xét các ngày đó và ngày đầu khoảng.
        return $loans->pluck(0)->map(fn ($day) => max($day, $first))->push($first)->unique()
            ->map(fn ($day) => $loans->filter(fn ($loan) => $loan[0] <= $day && $loan[1] >= $day)->sum(2))->max();
    }

    /** Thiết bị của tổ chức khác, nên bỏ giới hạn theo tổ chức. */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(TrainingEquipment::class, 'training_equipment_id')->withoutTenant();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(EquipmentBooking::class);
    }
}

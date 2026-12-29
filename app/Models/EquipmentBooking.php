<?php

namespace App\Models;

use App\Models\Concerns\IsExchangeRequest;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Đơn mượn thiết bị: organization_id là bên mượn, provider_id là bên có thiết bị. */
class EquipmentBooking extends Model
{
    use IsExchangeRequest;

    public const DETAILS = ['organization_id', 'provider_id', 'equipment_share_id', 'quantity', 'starts_on', 'ends_on', 'purpose'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $booking) {
            if ($booking->starts_on->lt(today()) || $booking->ends_on->lt($booking->starts_on)) {
                throw new DomainException('Ngày mượn phải từ hôm nay trở đi, và ngày trả không trước ngày mượn.');
            }
            if ($booking->quantity < 1) {
                throw new DomainException('Số lượng mượn phải từ 1 trở lên.');
            }
        });
    }

    public function share(): BelongsTo
    {
        return $this->belongsTo(EquipmentShare::class, 'equipment_share_id');
    }
}

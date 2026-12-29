<?php

namespace App\Services;

use App\Models\EquipmentBooking;
use App\Models\EquipmentShare;
use App\Models\TrainingEquipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/** Chia sẻ thiết bị thực hành. Mọi thay đổi đều khóa dòng chia sẻ, để không nhận cho mượn quá số đang có. */
class EquipmentShareWriter
{
    /** Đăng ký cho mượn, hoặc sửa số lượng, điều kiện, đóng mở. */
    public function share(TrainingEquipment $equipment, int $quantity, ?string $terms, bool $open, User $actor): EquipmentShare
    {
        return DB::transaction(function () use ($equipment, $quantity, $terms, $open, $actor) {
            $equipment = TrainingEquipment::withoutTenant()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            $share     = EquipmentShare::where('training_equipment_id', $equipment->id)->lockForUpdate()->first()
                ?? new EquipmentShare(['organization_id' => $equipment->organization_id, 'training_equipment_id' => $equipment->id]);

            // Thiết bị khai lại mỗi kỳ là một dòng mới, nhưng ngoài đời vẫn là bộ thiết bị đó.
            if ($open && EquipmentShare::where('organization_id', $equipment->organization_id)->where('is_open', true)->whereKeyNot($share->id ?? '')
                ->whereHas('equipment', fn ($q) => $q->where('name', $equipment->name))->exists()) {
                throw new DomainException('Thiết bị này đang được chia sẻ theo số liệu của kỳ khác. Hãy đóng mục đó trước.');
            }
            $share->fill(['shared_quantity' => $quantity, 'terms' => $terms, 'is_open' => $open])->save();

            return $this->log($share->wasRecentlyCreated ? 'shared' : 'share_updated', $share, $actor, ['quantity' => $quantity, 'is_open' => $open]);
        });
    }

    public function book(EquipmentShare $share, string $organizationId, int $quantity, string $from, string $to, string $purpose, User $actor): EquipmentBooking
    {
        return $this->locked($share->id, function (EquipmentShare $share) use ($organizationId, $quantity, $from, $to, $purpose, $actor) {
            if (! $share->is_open) {
                throw new DomainException('Thiết bị này đã ngừng cho mượn.');
            }
            [$from, $to] = [CarbonImmutable::parse($from), CarbonImmutable::parse($to)];
            $this->assertFree($share, $quantity, $from, $to);

            return $this->log('booking_sent', EquipmentBooking::create([
                'organization_id' => $organizationId, 'provider_id' => $share->organization_id, 'equipment_share_id' => $share->id,
                'quantity' => $quantity, 'starts_on' => $from, 'ends_on' => $to, 'purpose' => $purpose, 'sent_by' => $actor->id,
            ]), $actor, ['quantity' => $quantity]);
        });
    }

    public function accept(EquipmentBooking $booking, ?string $note, User $actor): void
    {
        $this->change($booking, 'booking_accepted', $actor, function (EquipmentBooking $fresh, EquipmentShare $share) use ($note, $actor) {
            if ($fresh->ends_on->lt(today())) {
                throw new DomainException('Thời gian mượn đã qua. Hãy từ chối đơn này.');
            }
            $share->assertAvailable();
            $this->assertFree($share, $fresh->quantity, $fresh->starts_on, $fresh->ends_on);
            $fresh->accept($actor, $note);
        });
    }

    public function reject(EquipmentBooking $booking, string $note, User $actor): void
    {
        $this->change($booking, 'booking_rejected', $actor, fn (EquipmentBooking $fresh) => $fresh->reject($actor, $note));
    }

    public function cancel(EquipmentBooking $booking, ?string $note, User $actor): void
    {
        $this->change($booking, 'booking_cancelled', $actor, function (EquipmentBooking $fresh) use ($note, $actor) {
            if ($fresh->ends_on->lt(today())) {
                throw new DomainException('Thời gian mượn đã qua, không hủy được.');
            }
            $fresh->cancel($actor, $note);
        });
    }

    private function assertFree(EquipmentShare $share, int $quantity, \DateTimeInterface $from, \DateTimeInterface $to): void
    {
        $free = $share->shared_quantity - $share->peak(CarbonImmutable::instance($from), CarbonImmutable::instance($to));
        if ($quantity > $free) {
            throw new DomainException($free > 0 ? "Trong thời gian này chỉ còn {$free} thiết bị trống." : 'Trong thời gian này thiết bị đã được mượn hết.');
        }
    }

    private function change(EquipmentBooking $booking, string $action, User $actor, Closure $apply): void
    {
        $this->locked($booking->equipment_share_id, function (EquipmentShare $share) use ($booking, $action, $actor, $apply) {
            $fresh = EquipmentBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $apply($fresh, $share);
            $this->log($action, $fresh, $actor, ['quantity' => $fresh->quantity, 'note' => $fresh->closed_note ?? $fresh->response_note]);
        });
    }

    private function locked(string $shareId, Closure $action): mixed
    {
        return DB::transaction(fn () => $action(EquipmentShare::whereKey($shareId)->lockForUpdate()->firstOrFail()));
    }

    /**
     * @template T of Model
     *
     * @param  T  $subject
     * @return T
     */
    private function log(string $action, Model $subject, User $actor, array $context): Model
    {
        ActivityLogger::log('reporting', "equipment.{$action}", $subject, ['actor_id' => $actor->id, ...$context]);

        return $subject;
    }
}

<?php

namespace App\Models;

use App\Enums\ParticipantStatus;
use App\Models\Concerns\FollowsSyntheticOrigin;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Học viên của đơn nâng cao. Chỉ đơn vị đặt hàng đọc bảng này; cơ sở đào tạo chỉ biết số lượng đặt. */
class TrainingOrderParticipant extends Model
{
    use FollowsSyntheticOrigin;
    use HasUuids;

    protected $fillable = ['training_order_id', 'person_id', 'status', 'dropped_at', 'dropped_reason', 'added_by'];

    protected $attributes = ['status' => 'enrolled'];

    protected function casts(): array
    {
        return ['status' => ParticipantStatus::class, 'dropped_at' => 'datetime', 'is_synthetic' => 'boolean'];
    }

    protected function syntheticOrigin(): array
    {
        return [$this->person_id, TrainingOrder::whereKey($this->training_order_id)->value('organization_id')];
    }

    /** Đang chiếm chỗ trong đơn. Người thôi học vẫn còn dòng để tra lại, nhưng chỗ đã trả cho người khác. */
    public function scopeSeated(Builder $query): void
    {
        $query->where('training_order_participants.status', '!=', ParticipantStatus::DroppedOut);
    }

    public function hasConsent(): bool
    {
        return TwinConsent::allows($this->person_id, $this->order->organization_id);
    }

    /** Nhật ký không ghi tên học viên. */
    public function getActivityLabel(): string
    {
        return 'Học viên của đơn đào tạo';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TrainingOrder::class, 'training_order_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TrainingOrderParticipantLine::class, 'participant_id');
    }
}

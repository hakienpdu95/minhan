<?php

namespace Modules\Twin\Models;

use App\Models\Concerns\FollowsSyntheticOrigin;
use App\Models\Person;
use App\Shared\Tenancy\Models\Organization;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Models\Competency;
use Modules\Twin\Enums\TwinStateNodeStatus;

class TwinStateNode extends Model
{
    use FollowsSyntheticOrigin;
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'competency_id',
        'organization_id',
        'current_snapshot_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => TwinStateNodeStatus::class,
            'is_synthetic' => 'boolean',
        ];
    }

    protected function syntheticOrigin(): array
    {
        return [$this->person_id, $this->organization_id];
    }

    /** Người này còn đồng ý cho đơn vị của kết quả. */
    public function scopeConsented(Builder $query): void
    {
        TwinConsent::limit($query, 'twin_state_nodes.person_id', 'twin_state_nodes.organization_id');
    }

    /** Kết quả chính thức, còn đồng ý, của người đang thuộc đơn vị; null là mọi đơn vị. */
    public function scopeVisibleIn(Builder $query, ?string $organizationId): void
    {
        $query->official()->consented()->when($organizationId !== null, fn ($q) => $q->where('twin_state_nodes.organization_id', $organizationId)->whereHas('person', fn ($p) => $p->activeIn($organizationId)));
    }

    public function hasConsent(): bool
    {
        return TwinConsent::allows($this->person_id, $this->organization_id);
    }

    /**
     * Khi hai dòng đã gộp của một người cùng có Bản sao số ở một bộ chuẩn, một đơn vị thì chuỗi của dòng chính là chính thức; chuỗi kia chỉ còn ở
     * trang lịch sử, không trộn điểm.
     */
    public function scopeOfficial(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->from('persons as me')->join('persons as twin', fn ($j) => $j
            ->on('twin.id', '=', 'me.merged_into_person_id')->orOn(fn ($o) => $o->on('twin.merged_into_person_id', '=', 'me.merged_into_person_id')->on('twin.id', '<', 'me.id')))
            ->join('twin_state_nodes as other', 'other.person_id', '=', 'twin.id')->whereNull('other.deleted_at')
            ->whereColumn('other.organization_id', 'twin_state_nodes.organization_id')->whereColumn('me.id', 'twin_state_nodes.person_id')->whereNotNull('me.merged_into_person_id')->whereColumn('other.competency_id', 'twin_state_nodes.competency_id'));
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Đơn vị của đợt đánh giá. Người thuộc hai đơn vị có hai kết quả riêng. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function currentSnapshot(): BelongsTo
    {
        return $this->belongsTo(TwinSnapshot::class, 'current_snapshot_id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(TwinSnapshot::class, 'state_node_id');
    }
}

<?php

namespace Modules\GapAnalysis\Models;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Bản tổng hợp khoảng cách của một vị trí trong một đơn vị. Chứa số thật: không trả thẳng ra ngoài, mọi nơi xem đi qua GapSummaryTable.
 * Chốt rồi thì không sửa, chỉ lập bản thay thế; đặt đơn chỉ theo bản chốt mới nhất.
 */
class GapSummary extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const FINALIZED = 'finalized';

    protected $fillable = ['organization_id', 'job_position_id', 'role_profile_id', 'framework_version_id', 'version_no', 'people_count', 'people_assessed', 'people_meeting_min', 'created_by'];

    protected $attributes = ['status' => self::DRAFT, 'people_count' => 0];

    protected function casts(): array
    {
        return ['version_no' => 'integer', 'people_count' => 'integer', 'people_assessed' => 'integer', 'people_meeting_min' => 'integer', 'finalized_at' => 'datetime', 'is_synthetic' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Từng người được đếm đã qua RealDataGate khi chạy phân tích; ở đây xét đơn vị.
        static::creating(function (self $summary) {
            $synthetic = RealDataGate::organizationsAreSynthetic($summary->organization_id);
            RealDataGate::assertAllowed($synthetic);
            $summary->is_synthetic = $synthetic;
        });
    }

    public function isFinalized(): bool
    {
        return $this->status === self::FINALIZED;
    }

    /** Các bản của cùng đơn vị, cùng vị trí. */
    public function scopeChain(Builder $query, string $organizationId, string $positionId): void
    {
        $query->where('gap_summaries.organization_id', $organizationId)->where('gap_summaries.job_position_id', $positionId);
    }

    public static function current(string $organizationId, string $positionId): ?self
    {
        return self::chain($organizationId, $positionId)->where('status', self::FINALIZED)->orderByDesc('version_no')->first();
    }

    public function isCurrent(): bool
    {
        return $this->isFinalized() && self::current($this->organization_id, $this->job_position_id)?->is($this);
    }

    public function getActivityLabel(): string
    {
        return "Tổng hợp khoảng cách v{$this->version_no}";
    }

    public function items(): HasMany
    {
        return $this->hasMany(GapSummaryItem::class)->orderBy('competency_label');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class)->withTrashed();
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class)->withTrashed();
    }

    public function framework(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}

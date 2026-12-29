<?php

namespace Modules\GapAnalysis\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\RoleProfile\Models\RoleProfileCompetency;

/** Một năng lực cần nâng: từ mức lúc lập kế hoạch (T0) đến mức mục tiêu L1–L5. */
class DevelopmentPlanGoal extends Model
{
    use HasUuids;

    protected $attributes = ['baseline_snapshot_id' => null, 'baseline_level' => null];

    protected $fillable = ['role_profile_competency_id', 'baseline_snapshot_id', 'baseline_level', 'target_level'];

    protected function casts(): array
    {
        return ['baseline_level' => 'integer', 'target_level' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $goal) {
            $from = ($goal->baseline_level ?? 0) + 1;
            if ($goal->target_level < $from || $goal->target_level > 5) {
                throw new DomainException($from < 5 ? "Mục tiêu phải từ L{$from} đến L5." : 'Mục tiêu phải là L5.');
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DevelopmentPlan::class, 'development_plan_id');
    }

    public function roleProfileCompetency(): BelongsTo
    {
        return $this->belongsTo(RoleProfileCompetency::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DevelopmentActivity::class)->orderBy('start_date')->orderBy('id');
    }

    public function label(): string
    {
        return $this->roleProfileCompetency->competency?->name ?? $this->roleProfileCompetency->competency_label;
    }
}

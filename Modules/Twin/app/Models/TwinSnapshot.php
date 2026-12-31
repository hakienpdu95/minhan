<?php

namespace Modules\Twin\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\FrameworkCompetency;
use Modules\CompetencyFramework\Models\ProficiencyLevel;
use Modules\RulesEngine\Models\ScoringRuleVersion;
use Modules\Twin\Enums\TwinSnapshotStatus;

class TwinSnapshot extends Model
{
    use HasUuids;
    use SoftDeletes;

    private const IMMUTABLE_ATTRIBUTES = [
        'state_node_id',
        'predecessor_snapshot_id',
        'version_number',
        'trigger_event_id',
        'framework_version_id',
        'scoring_rule_version_id',
        'proficiency_level_id',
        'numeric_score',
        'confidence_level',
        'snapshot_hash',
        'hash_version',
        'has_invalidated_inputs',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $snapshot) {
            if ($snapshot->isDirty(self::IMMUTABLE_ATTRIBUTES)) {
                throw new \DomainException('twin_snapshots là bảng bất biến — chỉ được phép insert bản ghi mới, không sửa dữ liệu đã chốt.');
            }
        });
    }

    protected $fillable = [
        'state_node_id',
        'predecessor_snapshot_id',
        'version_number',
        'trigger_event_id',
        'framework_version_id',
        'scoring_rule_version_id',
        'proficiency_level_id',
        'numeric_score',
        'confidence_level',
        'snapshot_hash',
        'hash_version',
        'has_invalidated_inputs',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'version_number'           => 'integer',
            'numeric_score'            => 'decimal:2',
            'confidence_level'         => 'integer',
            'hash_version'             => 'integer',
            'has_invalidated_inputs'   => 'boolean',
            'status'                   => TwinSnapshotStatus::class,
        ];
    }

    public function stateNode(): BelongsTo
    {
        return $this->belongsTo(TwinStateNode::class, 'state_node_id');
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'predecessor_snapshot_id');
    }

    public function triggerEvent(): BelongsTo
    {
        return $this->belongsTo(TwinUpdateEvent::class, 'trigger_event_id');
    }

    public function frameworkVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function scoringRuleVersion(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleVersion::class, 'scoring_rule_version_id');
    }

    public function proficiencyLevel(): BelongsTo
    {
        return $this->belongsTo(ProficiencyLevel::class);
    }

    /** Cấp đạt được. 0 = đã chấm và chưa đạt L1; null = chưa đủ dữ liệu để chấm. Hai trường hợp không được gộp. */
    public function levelValue(): ?int
    {
        return self::levelOf($this->proficiencyLevel?->level_value, $this->numeric_score);
    }

    public static function levelOf(?int $levelValue, ?string $score): ?int
    {
        return $levelValue ?? ($score !== null && (float) $score < 1 ? 0 : null);
    }

    public function levelLabel(): string
    {
        return match ($this->levelValue()) {
            null    => 'Chưa đủ dữ liệu',
            0       => 'Chưa đạt L1',
            default => $this->proficiencyLevel->level_code,
        };
    }

    /** Thang cấp độ của đúng phiên bản khung đã dùng để chấm, kèm tiêu chí từng cấp. @return Collection<int, ProficiencyLevel> */
    public function competencyLevels(): Collection
    {
        $version = FrameworkCompetency::where('framework_version_id', $this->framework_version_id)
            ->whereRelation('competencyVersion', 'competency_id', $this->stateNode->competency_id)->value('competency_version_id');

        return ProficiencyLevel::where('competency_version_id', $version)->with(['criteria', 'competencyVersion'])->orderBy('level_value')->get();
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(TwinSnapshotInput::class, 'snapshot_id');
    }

    public function snapshotContext(): HasOne
    {
        return $this->hasOne(TwinSnapshotContext::class, 'snapshot_id');
    }
}

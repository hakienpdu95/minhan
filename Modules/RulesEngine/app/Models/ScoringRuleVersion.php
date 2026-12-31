<?php

namespace Modules\RulesEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;

class ScoringRuleVersion extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'rule_family_id',
        'version_number',
        'rule_template_code',
        'status',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'rule_template_code' => RuleTemplateCode::class,
            'status'             => ScoringRuleVersionStatus::class,
            'effective_from'     => 'datetime',
            'effective_to'       => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleFamily::class, 'rule_family_id');
    }

    public function definitions(): HasMany
    {
        return $this->hasMany(RuleVersionDefinition::class, 'rule_version_id');
    }

    public function isInForce(): bool
    {
        return $this->status === ScoringRuleVersionStatus::Active
            && ! $this->effective_from?->isFuture()
            && ! $this->effective_to?->copy()->endOfDay()->isPast();
    }

    /** Quy tắc mặc định đang hiệu lực, null nếu chưa cài. */
    public static function defaultId(): ?string
    {
        return self::whereRelation('family', 'code', 'RULE-DEFAULT')->latest('effective_from')->get()->first->isInForce()?->id;
    }
}

<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class Criterion extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'criteria';

    protected $fillable = [
        'proficiency_level_id',
        'skill_version_id',
        'name',
        'description',
        'is_critical',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_critical' => 'boolean',
            'sort_order'  => 'integer',
        ];
    }

    /**
     * Khung lõi viết tiêu chí dạng "Mô tả. Chỉ báo: (1) …; (2) …". Dạng khác thì cả câu là phần mô tả.
     *
     * @return array{0: string, 1: list<string>} câu mô tả, các biểu hiện nhìn thấy được
     */
    public static function parts(string $text): array
    {
        if (preg_match('/^(.*?)\s*Chỉ báo:\s*(\(1\).+)$/us', $text, $match) !== 1) {
            return [$text, []];
        }

        return [$match[1], array_map(fn (string $sign) => rtrim(trim($sign), ';.'), preg_split('/[;.]?\s*\(\d+\)\s*/u', $match[2], -1, PREG_SPLIT_NO_EMPTY))];
    }

    public function proficiencyLevel(): BelongsTo
    {
        return $this->belongsTo(ProficiencyLevel::class, 'proficiency_level_id');
    }

    /** Trống = tiêu chí chung của Bộ chuẩn. */
    public function skillVersion(): BelongsTo
    {
        return $this->belongsTo(SkillVersion::class);
    }

    public function baselineEvidenceRules(): HasMany
    {
        return $this->hasMany(BaselineEvidenceRule::class, 'criterion_id');
    }

    public function evidenceMappings(): HasMany
    {
        return $this->hasMany(EvidenceCriterionMapping::class);
    }
}

<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CompetencyFramework\Enums\ProficiencyScale;

/** Một năng lực trong đơn nâng cao: học từ cấp nào tới cấp nào, bao nhiêu người. */
class TrainingOrderCompetency extends Model
{
    use HasUuids;

    protected $fillable = ['training_order_id', 'framework_version_id', 'competency_id', 'competency_label', 'from_level', 'to_level', 'quantity'];

    protected function casts(): array
    {
        return array_fill_keys(['from_level', 'to_level', 'quantity', 'entry_level', 'exit_level'], 'integer');
    }

    protected static function booted(): void
    {
        static::saving(function (self $line) {
            if ($line->from_level >= $line->to_level) {
                throw new DomainException('Cấp bắt đầu phải thấp hơn cấp cần đạt.');
            }
        });
    }

    /** Học viên có cấp hiện tại nằm trong khoảng này mới được gắn vào. */
    public function accepts(?int $level): bool
    {
        return $level !== null && $level >= $this->from_level && $level < $this->to_level;
    }

    public static function levelLabel(int $level): string
    {
        return $level === 0 ? 'chưa đạt cấp nào' : ProficiencyScale::text($level);
    }

    public function rangeLabel(): string
    {
        return ucfirst(self::levelLabel($this->from_level)) . ' → ' . self::levelLabel($this->to_level);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TrainingOrder::class, 'training_order_id');
    }

    public function participantLines(): HasMany
    {
        return $this->hasMany(TrainingOrderParticipantLine::class, 'order_competency_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một năng lực mà học viên theo học, kèm cấp lúc bắt đầu. */
class TrainingOrderParticipantLine extends Model
{
    use HasUuids;

    protected $fillable = ['participant_id', 'order_competency_id', 'level_at_enrolment'];

    public function participant(): BelongsTo
    {
        return $this->belongsTo(TrainingOrderParticipant::class, 'participant_id');
    }

    public function orderCompetency(): BelongsTo
    {
        return $this->belongsTo(TrainingOrderCompetency::class, 'order_competency_id');
    }
}

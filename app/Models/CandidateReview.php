<?php

namespace App\Models;

use App\Enums\RequirementOutcome;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kết luận của người xem cho một điều kiện, thay kết quả máy khi thông tin khai chưa đổi. */
class CandidateReview extends Model
{
    use HasUuids;

    protected $fillable = ['candidate_id', 'requirement_id', 'outcome', 'note', 'fingerprint', 'reviewed_by'];

    protected function casts(): array
    {
        return ['outcome' => RequirementOutcome::class];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

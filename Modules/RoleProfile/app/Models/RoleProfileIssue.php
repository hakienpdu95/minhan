<?php

namespace Modules\RoleProfile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RoleProfile\Enums\IssueSeverity;
use Modules\RoleProfile\Enums\IssueStatus;

/** Một điểm trong văn bản nguồn cần người có trách nhiệm quyết định: giữ nguyên văn hay sửa. */
class RoleProfileIssue extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_column', 'role_profile_id', 'issue_key', 'field', 'location', 'source_page', 'severity', 'kind', 'note', 'original_text', 'suggestion',
        'status', 'new_text', 'resolution_note', 'resolved_by', 'resolved_at',
    ];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['severity' => IssueSeverity::class, 'status' => IssueStatus::class, 'resolved_at' => 'datetime'];
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', IssueStatus::Open);
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}

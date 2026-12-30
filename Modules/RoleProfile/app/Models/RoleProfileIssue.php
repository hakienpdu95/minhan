<?php

namespace Modules\RoleProfile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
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

    /** Ghi chú viết cho file CSV rà soát có kèm cách điền cột; trên web có ô chọn nên bỏ phần đó. */
    public function displayNote(): string
    {
        $note = trim(preg_replace('/\s*(Muốn khác thì SUA thành|Ghi dạng ").*$/us', '', (string) $this->note));

        return preg_replace_callback('/(?<=mức )[1-5]-[1-5]/u', fn ($m) => ProficiencyScale::range($m[0]), $note);
    }

    /** Tab của trang hồ sơ chứa nội dung này; điểm không gắn trường nào thì suy từ mục trong văn bản. */
    public function tab(): ?string
    {
        return match (strtok((string) $this->field, '.')) {
            'tasks'                                   => 'nhiem-vu',
            'competencies'                            => 'nang-luc',
            'job_description', 'responsibility_scope' => 'mo-ta',
            'position'                                => null,
            default                                   => ['Mục 1' => 'mo-ta', 'Mục 2' => 'nhiem-vu', 'Mục 7' => 'nang-luc'][mb_substr((string) $this->location, 0, 5)] ?? null,
        };
    }

    /** Nội dung hồ sơ đang ghi ở trường này; năng lực trả về dạng "2 đến 3". Cần nạp sẵn tasks, competencies.competency, jobPosition. */
    public function currentText(RoleProfile $profile): ?string
    {
        [$area, $key, $column] = explode('.', (string) $this->field) + [null, null, null];

        return match ($area) {
            'position'             => $profile->jobPosition->$key,
            'responsibility_scope' => $profile->responsibility_scope,
            'job_description'      => $profile->job_description[$key] ?? null,
            'tasks'                => $profile->tasks->firstWhere('order_column', (int) $key)?->$column,
            'competencies'         => ($row = $profile->competencies->first(fn ($item) => $item->competency?->code === $key)) ? "{$row->min_level} đến {$row->target_level}" : null,
            default                => null,
        };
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

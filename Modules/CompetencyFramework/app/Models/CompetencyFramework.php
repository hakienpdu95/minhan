<?php

namespace Modules\CompetencyFramework\Models;

use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus as Status;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class CompetencyFramework extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'version',
        'status',
        'scoring_rule_version_id',
        'effective_from',
        'effective_to',
        'description',
        'legal_basis',
    ];

    /** Không sửa được khi khung không còn là nháp; CSDL cũng chặn. */
    private const CONTENT = ['code', 'name', 'version', 'description', 'legal_basis', 'effective_from', 'scoring_rule_version_id'];

    protected static function booted(): void
    {
        // Không dùng fn: giá trị false trả về sẽ hủy lệnh lưu mà không báo.
        static::updating(function (self $framework) {
            if ($framework->isDirty(self::CONTENT)) {
                $framework->assertEditable();
            }
        });
        static::deleting(fn (self $framework) => $framework->assertEditable());
    }

    protected function casts(): array
    {
        return [
            'status'         => Status::class,
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
            'submitted_at'   => 'datetime',
            'approved_at'    => 'datetime',
            'returned_at'    => 'datetime',
        ];
    }

    public function scoringRuleVersion(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleVersion::class);
    }

    public function frameworkCompetencies(): HasMany
    {
        return $this->hasMany(FrameworkCompetency::class, 'framework_version_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Bản được công bố: đã qua duyệt hai người và đang trong thời gian hiệu lực. Khung demo nạp thẳng trạng thái hiệu lực không tính. */
    public function scopePublished(Builder $query): void
    {
        $today = today();
        $query->where('status', Status::Active)->whereNotNull('approved_at')->where('effective_from', '<=', $today)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today));
    }

    /** Mã đầy đủ của một phiên bản, dùng ở replaced_by_code. */
    public function reference(): string
    {
        return "{$this->code}@{$this->version}";
    }

    public function assertEditable(): void
    {
        $status = Status::from($this->getRawOriginal('status'));

        if (! $status->isEditable()) {
            throw new DomainException("Khung {$this->code} {$this->version} đang ở trạng thái \"{$status->label()}\", không sửa hoặc xóa trực tiếp được. Hãy tạo phiên bản mới.");
        }
    }

    /** Ghi vào ô định nghĩa khi văn bản nguồn không có; còn dòng này thì chưa gửi duyệt được. */
    public const NO_DEFINITION = 'Chưa có định nghĩa trong văn bản nguồn.';

    /** @return list<string> những gì còn thiếu để gửi duyệt */
    public function missingForReview(): array
    {
        $links = $this->frameworkCompetencies()->with('competencyVersion.proficiencyLevels:id,competency_version_id,level_code', 'competencyVersion.competency:id,code')->get();
        $undefined = $links->filter(fn ($link) => $link->competencyVersion->definition === self::NO_DEFINITION)->map(fn ($link) => $link->competencyVersion->competency->code);
        $short = $links->filter(fn ($link) => array_diff(ProficiencyScale::codes(), $link->competencyVersion->proficiencyLevels->pluck('level_code')->all()))
            ->map(fn ($link) => $link->competencyVersion->competency->code);

        return array_values(array_filter([
            $this->legal_basis ? null : 'Chưa có căn cứ ban hành.',
            $this->effective_from ? null : 'Chưa có ngày hiệu lực.',
            $links->isEmpty() ? 'Chưa có Bộ chuẩn nào.' : null,
            $undefined->isEmpty() ? null : 'Bộ chuẩn chưa có định nghĩa: ' . $undefined->take(5)->implode(', ') . ($undefined->count() > 5 ? '…' : '') . '.',
            $short->isEmpty() ? null : 'Bộ chuẩn chưa đủ cấp độ L1–L5: ' . $short->take(5)->implode(', ') . ($short->count() > 5 ? '…' : '') . '.',
        ]));
    }

    /** Gỡ một Bộ chuẩn khỏi bản nháp. Hồ sơ vị trí đang dùng mà không còn khung nào chứa thì không cho gỡ. */
    public function removeStandard(string $openCode): Competency
    {
        $this->assertEditable();
        $link       = $this->frameworkCompetencies()->whereRelation('competencyVersion.competency', 'open_code', $openCode)->with('competencyVersion.competency')->firstOrFail();
        $competency = $link->competencyVersion->competency;
        $elsewhere  = FrameworkCompetency::whereKeyNot($link->id)->whereRelation('competencyVersion', 'competency_id', $competency->id)->exists();
        $used       = $elsewhere ? 0 : DB::table('role_profile_competencies')->where('competency_id', $competency->id)->distinct()->count('role_profile_id');
        if ($used) {
            throw new DomainException("{$competency->code} đang được {$used} hồ sơ vị trí dùng, hãy bỏ khỏi các hồ sơ đó trước.");
        }
        $link->delete();
        ActivityLogger::log('competency', 'framework.standard_removed', $this, ['code' => $competency->code]);

        return $competency;
    }

    public function submit(User $user): void
    {
        $this->transition(Status::Draft, Status::InReview, $user, function (self $framework) use ($user) {
            $this->assertComplete($framework);

            return ['submitted_by' => $user->id, 'submitted_at' => now(), 'returned_reason' => null, 'returned_at' => null];
        });
    }

    public function returnToDraft(User $user, string $reason): void
    {
        $this->transition(Status::InReview, Status::Draft, $user,
            fn () => ['submitted_by' => null, 'submitted_at' => null, 'returned_reason' => $reason, 'returned_at' => now()], $reason);
    }

    /** Ban hành phiên bản này và cho phiên bản đang hiệu lực cùng mã hết hiệu lực từ hôm trước ngày hiệu lực mới. */
    public function approve(User $user): void
    {
        $this->transition(Status::InReview, Status::Active, $user, function (self $framework) use ($user) {
            if ($framework->submitted_by === $user->id) {
                throw new DomainException('Người duyệt phải khác người gửi duyệt.');
            }
            $this->assertComplete($framework);
            if ($framework->effective_from->isAfter(today())) {
                throw new DomainException("Khung có hiệu lực từ {$framework->effective_from->format('d/m/Y')}. Hãy duyệt vào ngày đó hoặc sau đó, để phiên bản đang dùng không bị ngắt quãng.");
            }
            $previous = self::where('code', $framework->code)->where('status', Status::Active)->lockForUpdate()->get();
            foreach ($previous as $old) {
                if ($old->effective_from?->startOfDay()->gte($framework->effective_from)) {
                    throw new DomainException("Ngày hiệu lực phải sau ngày hiệu lực của phiên bản {$old->version} ({$old->effective_from->format('d/m/Y')}).");
                }
            }

            $framework->competencyVersions()->get()->each(function (CompetencyVersion $version) use ($framework) {
                if ($version->status !== 'active') {
                    $version->update(['status' => 'active', 'effective_from' => $framework->effective_from]);
                }
                // Danh mục hiển thị tên của bản vừa ban hành.
                $version->competency->update($version->only(['name']));
            });
            foreach ($previous as $old) {
                $end = $framework->effective_from->copy()->subDay();
                $old->forceFill(['status' => Status::Retired, 'replaced_by_code' => $framework->reference(), 'effective_to' => $old->effective_to?->min($end) ?? $end])->save();
                $old->competencyVersions()->whereNotIn('id', $framework->frameworkCompetencies()->select('competency_version_id'))
                    ->whereDoesntHave('frameworkCompetencies.framework', fn (Builder $q) => $q->where('status', Status::Active))
                    ->get()->each(fn (CompetencyVersion $version) => $version->update(['status' => 'retired', 'effective_to' => $end]));
            }

            return ['approved_by' => $user->id, 'approved_at' => now()];
        });
    }

    /** Các phiên bản Bộ chuẩn đang gắn với khung này. */
    public function competencyVersions(): Builder
    {
        return CompetencyVersion::with('competency')->whereIn('id', $this->frameworkCompetencies()->select('competency_version_id'));
    }

    private function assertComplete(self $framework): void
    {
        if ($missing = $framework->missingForReview()) {
            throw new DomainException(implode(' ', $missing));
        }
    }

    /** @param Closure(self): array $attributes chạy dưới khóa, trả về các cột cần ghi kèm trạng thái */
    private function transition(Status $from, Status $to, User $user, Closure $attributes, ?string $reason = null): void
    {
        DB::transaction(function () use ($from, $to, $user, $attributes, $reason) {
            // Đọc lại dưới khóa để hai người thao tác đồng thời không ghi đè nhau.
            $fresh = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->status !== $from) {
                throw new DomainException("Khung đang ở trạng thái \"{$fresh->status->label()}\", không chuyển sang \"{$to->label()}\" được.");
            }
            $fresh->forceFill(['status' => $to, ...$attributes($fresh)])->save();

            ActivityLogger::log('competency', "framework.{$to->value}", $fresh, ['actor_id' => $user->id, 'from' => $from->value, 'to' => $to->value], LogLevel::Info, null, $reason);
        });

        $this->refresh();
    }
}

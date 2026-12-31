<?php

namespace Modules\CompetencyFramework\Models;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus as Status;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class CompetencyFramework extends Model
{
    use HasUuids;
    use SoftDeletes;

    /** Giá trị ô chọn "dùng chung"; trong CSDL là organization_id trống. */
    public const SHARED = 'shared';

    protected $fillable = [
        'organization_id',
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
    private const CONTENT = ['organization_id', 'code', 'name', 'version', 'description', 'legal_basis', 'effective_from', 'scoring_rule_version_id'];

    protected static function booted(): void
    {
        // Không dùng fn: giá trị false trả về sẽ hủy lệnh lưu mà không báo.
        static::creating(function (self $framework) {
            // Mọi phiên bản cùng mã thuộc cùng một chủ.
            $sibling = self::withTrashed()->where('code', $framework->code)->first();
            $sibling && $framework->organization_id = $sibling->organization_id;
        });
        static::updating(function (self $framework) {
            if ($framework->isDirty(self::CONTENT)) {
                $framework->assertEditable();
            }
            if ($framework->isDirty('organization_id')) {
                $framework->assertOwnerChangeable();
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

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    public function ownerLabel(): string
    {
        return $this->organization?->name ?? 'Dùng chung cho mọi tổ chức';
    }

    /** Khung mà một tổ chức được dùng: khung của chính tổ chức đó và khung dùng chung. */
    public function scopeUsableBy(Builder $query, ?string $organizationId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('organization_id')->when($organizationId !== null, fn (Builder $q) => $q->orWhere('organization_id', $organizationId)));
    }

    public function isUsableBy(?string $organizationId): bool
    {
        return $this->organization_id === null || $this->organization_id === $organizationId;
    }

    /** Khung dùng chung là của cấp hệ thống: chỉ super-admin soạn, duyệt. Quản trị của một đơn vị chỉ làm khung của đơn vị mình. */
    public static function ownerRule(): object
    {
        $user = auth()->user();

        return Rule::in([...($user && AreaScope::allOrganizations($user) ? [self::SHARED] : []), ...self::owners()->pluck('id')]);
    }

    /** @return Collection<int, Organization> tổ chức mà người đang đăng nhập được soạn khung riêng */
    public static function owners(): Collection
    {
        $user = auth()->user();

        return $user === null ? new Collection : Organization::when(! AreaScope::allOrganizations($user), fn ($q) => $q->whereKey($user->organization_id))->orderBy('name')->get(['id', 'name']);
    }

    public static function ownerId(?string $owner): ?string
    {
        return $owner === self::SHARED ? null : $owner;
    }

    public function hasOtherVersions(): bool
    {
        return self::withTrashed()->where('code', $this->code)->whereKeyNot($this->id)->exists();
    }

    private function assertOwnerChangeable(): void
    {
        if ($this->hasOtherVersions()) {
            throw new DomainException("Khung {$this->code} có nhiều phiên bản nên không đổi tổ chức được.");
        }
        $others = $this->organization_id === null ? 0 : DB::table('role_profiles')->where('framework_code', $this->code)->where('organization_id', '!=', $this->organization_id)->whereNull('deleted_at')->count();
        if ($others) {
            throw new DomainException("{$others} hồ sơ vị trí của tổ chức khác đang theo khung này, nên chưa gắn riêng cho một tổ chức được.");
        }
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

    /** Câu mẫu cho ô nhập định nghĩa, lấy từ Phụ biểu 6 của Đề án. */
    public const EXAMPLE_DEFINITION = 'Hình thành năng lực sử dụng công nghệ, thiết bị, dữ liệu và các công cụ số trong học tập, lao động và đời sống';

    /** @return array<string, string> những gì còn thiếu để gửi duyệt, khóa cho biết sửa ở đâu */
    public function missingForReview(): array
    {
        $versions  = $this->competencyVersions()->with('proficiencyLevels:id,competency_version_id,level_code')->get();
        $undefined = $versions->where('definition', self::NO_DEFINITION)->count();
        $short     = $versions->filter(fn ($version) => array_diff(ProficiencyScale::codes(), $version->proficiencyLevels->pluck('level_code')->all()))->map(fn ($version) => $version->competency->code);

        return array_filter([
            'legal_basis'    => $this->legal_basis ? null : 'Chưa có căn cứ ban hành.',
            'effective_from' => $this->effective_from ? null : 'Chưa có ngày hiệu lực.',
            'standards'      => $versions->isEmpty() ? 'Chưa có Bộ chuẩn nào.' : null,
            'definition'     => $undefined ? "{$undefined}/{$versions->count()} Bộ chuẩn chưa có định nghĩa." : null,
            'levels'         => $short->isEmpty() ? null : 'Bộ chuẩn chưa đủ 5 mức: ' . $short->take(5)->implode(', ') . ($short->count() > 5 ? ' và ' . ($short->count() - 5) . ' Bộ chuẩn khác' : '') . '.',
        ]);
    }

    /** Mã các Bộ chuẩn chưa có tiêu chí nào: ban hành được nhưng không giao đánh giá được. @return Collection<int, string> */
    public function standardsWithoutCriteria(?Collection $onlyCompetencies = null): Collection
    {
        return $this->competencyVersions()->whereDoesntHave('proficiencyLevels.criteria')
            ->when($onlyCompetencies, fn (Builder $q) => $q->whereIn('competency_id', $onlyCompetencies))
            ->get()->map(fn (CompetencyVersion $version) => $version->competency->code)->sort()->values();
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
        DB::transaction(function () use ($link, $competency) {
            $link->delete();
            ActivityLogger::record('competency', 'framework.standard_removed', $this, ['code' => $competency->code]);
        });

        return $competency;
    }

    /** Khung chưa có quy tắc chấm điểm còn hiệu lực thì tự gắn quy tắc mặc định, vì gửi duyệt xong là khóa. */
    public function submit(User $user): void
    {
        $this->transition(Status::Draft, Status::InReview, $user, function (self $framework) use ($user) {
            $this->assertComplete($framework);

            $rule = $framework->scoringRuleVersion?->isInForce() ? $framework->scoring_rule_version_id : ScoringRuleVersion::defaultId();

            return ['scoring_rule_version_id' => $rule, 'submitted_by' => $user->id, 'submitted_at' => now(), 'returned_reason' => null, 'returned_at' => null];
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

            ActivityLogger::record('competency', "framework.{$to->value}", $fresh, ['actor_id' => $user->id, 'from' => $from->value, 'to' => $to->value, ...($reason === null ? [] : ['reason' => $reason])], LogLevel::Info, $reason);
        });

        $this->refresh();
    }
}

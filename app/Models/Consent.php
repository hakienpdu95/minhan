<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\LegalBasis;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;

/**
 * Căn cứ xử lý dữ liệu của một người cho một mục đích. Không sửa bản ghi cũ: đổi phạm vi thì rút rồi ghi bản mới,
 * để luôn truy được người dân đã đồng ý điều gì, lúc nào.
 */
class Consent extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purpose'      => ConsentPurpose::class,
            'legal_basis'  => LegalBasis::class,
            'granted_at'   => 'datetime',
            'expires_at'   => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @param  list<DataCategory>  $categories */
    public static function grant(
        Person $person, Organization $organization, ConsentPurpose $purpose, array $categories,
        string $policyVersion, string $proof, LegalBasis $basis = LegalBasis::Consent,
        ?CarbonInterface $expiresAt = null, ?User $recordedBy = null, ?CarbonInterface $grantedAt = null,
    ): self {
        if ($categories === [] || trim($policyVersion) === '' || trim($proof) === '') {
            throw new DomainException('Phải có phạm vi dữ liệu, phiên bản điều khoản và mã phiếu hoặc văn bản căn cứ.');
        }

        $grantedAt ??= now();

        return DB::transaction(function () use ($person, $organization, $purpose, $categories, $policyVersion, $proof, $basis, $expiresAt, $recordedBy, $grantedAt) {
            // Bản mới thay bản cũ cùng tổ chức, mục đích: nếu không, rút một bản mà bản kia vẫn cho phép.
            $person->consents()->active()->where('organization_id', $organization->id)
                ->where('purpose', $purpose)->where('legal_basis', $basis)->update(['withdrawn_at' => $grantedAt]);

            $consent = $person->consents()->create([
                'organization_id' => $organization->id,
                'purpose'         => $purpose,
                'legal_basis'     => $basis,
                'policy_version'  => $policyVersion,
                'proof_reference' => $proof,
                'granted_at'      => $grantedAt,
                'expires_at'      => $expiresAt,
                'recorded_by'     => $recordedBy?->id,
            ]);
            $consent->scopes()->createMany(array_map(fn (DataCategory $c) => ['data_category' => $c, 'is_allowed' => true], $categories));
            ActivityLogger::record('privacy', 'consent.granted', $consent, ['actor_id' => $recordedBy?->id]);

            return $consent;
        });
    }

    /**
     * Rút lại toàn bộ, hoặc chỉ một số nhóm dữ liệu. Có hiệu lực ngay với việc ghi và xem. Người có nhiều dòng đã gộp thì rút ở mọi
     * dòng, cùng tổ chức và mục đích: họ chỉ thấy mình là một người.
     */
    public function withdraw(?User $actor = null, array $categories = [], ?string $reference = null): void
    {
        DB::transaction(function () use ($actor, $categories, $reference) {
            $this->withdrawOne($actor, $categories, $reference);
            self::active()->whereIn('person_id', Person::groupOf($this->person_id))->whereKeyNot($this->id)->where('organization_id', $this->organization_id)
                ->where('purpose', $this->purpose)->where('legal_basis', '!=', LegalBasis::Statutory)->get()
                ->each(fn (self $other) => $other->withdrawOne($actor, $categories, $reference));
        });
    }

    private function withdrawOne(?User $actor, array $categories, ?string $reference): void
    {
        if ($this->legal_basis === LegalBasis::Statutory) {
            throw new DomainException('Dữ liệu được thu thập theo quy định pháp luật, không rút lại bằng cách này.');
        }

        DB::transaction(function () use ($actor, $categories, $reference) {
            if ($categories !== []) {
                $this->scopes()->whereIn('data_category', $categories)->update(['is_allowed' => false]);
            }
            if ($categories === [] || ! $this->scopes()->where('is_allowed', true)->exists()) {
                $this->update(['withdrawn_at' => $this->withdrawn_at ?? now()]);
            }
            ActivityLogger::record('privacy', 'consent.withdrawn', $this,
                ['actor_id' => $actor?->id, 'reference' => $reference, 'categories' => implode(',', array_column($categories, 'value')) ?: 'all'], LogLevel::Warning);
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('withdrawn_at')
            ->where('granted_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Còn hiệu lực và bao gồm nhóm dữ liệu này; truyền tổ chức để chỉ tính đồng ý cấp cho tổ chức đó. */
    public function scopeCovering(Builder $query, DataCategory $category, ConsentPurpose $purpose, ?string $organizationId = null): Builder
    {
        return $query->active()->where('purpose', $purpose)
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->whereHas('scopes', fn ($q) => $q->where('data_category', $category)->where('is_allowed', true));
    }

    /**
     * Phiếu giấy trong tổ chức và địa bàn của cán bộ này. Mặc định chỉ phiếu thống kê lao động; null = mọi mục đích có phiếu giấy.
     * Người chỉ được ghi phiếu Bản sao số (quản lý đơn vị) không bao giờ thấy phiếu thống kê lao động.
     */
    public function scopeOnPaperFor(Builder $query, User $staff, ?ConsentPurpose $purpose = ConsentPurpose::LaborStatistics): Builder
    {
        $all = AreaScope::allOrganizations($staff);
        abort_unless($all || TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return AreaScope::for($staff)->limitConsents($query->when(! $all, fn ($q) => $q->where('organization_id', TenantContext::getOrganizationId()))
            ->whereIn('purpose', $purpose ? [$purpose] : ConsentPurpose::onPaper())
            ->when(! $all && ! $staff->checkPermissionTo('consent.record'), fn ($q) => $q->where('purpose', ConsentPurpose::CompetencyTwin)));
    }

    public function isActive(): bool
    {
        return $this->withdrawn_at === null && ! $this->expires_at?->isPast();
    }

    /** Còn được dùng nhóm dữ liệu này không. */
    public function allows(DataCategory $category): bool
    {
        return $this->isActive() && $this->scopes->contains(fn (ConsentScope $scope) => $scope->is_allowed && $scope->data_category === $category);
    }

    /** Phiếu ghi sau đã thay phiếu này (xem grant()), hoặc null nếu còn hiệu lực hay do người lao động rút. */
    public function replacement(): ?self
    {
        return $this->withdrawn_at === null ? null : $this->person->consents->first(fn (self $other) => $other->id !== $this->id
            && $other->organization_id === $this->organization_id && $other->purpose === $this->purpose && $other->granted_at->equalTo($this->withdrawn_at));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->withdrawn_at !== null        => 'Đã rút lại',
            (bool) $this->expires_at?->isPast() => 'Hết hạn',
            default                             => 'Đang hiệu lực',
        };
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(ConsentScope::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

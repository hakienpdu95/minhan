<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\LegalBasis;
use App\Shared\Tenancy\Models\Organization;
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
        ?CarbonInterface $expiresAt = null, ?User $recordedBy = null,
    ): self {
        if ($categories === [] || trim($policyVersion) === '' || trim($proof) === '') {
            throw new DomainException('Phải có phạm vi dữ liệu, phiên bản điều khoản và mã phiếu hoặc văn bản căn cứ.');
        }

        return DB::transaction(function () use ($person, $organization, $purpose, $categories, $policyVersion, $proof, $basis, $expiresAt, $recordedBy) {
            // Bản mới thay bản cũ cùng tổ chức, mục đích: nếu không, rút một bản mà bản kia vẫn cho phép.
            $person->consents()->active()->where('organization_id', $organization->id)
                ->where('purpose', $purpose)->where('legal_basis', $basis)->update(['withdrawn_at' => now()]);

            $consent = $person->consents()->create([
                'organization_id' => $organization->id,
                'purpose'         => $purpose,
                'legal_basis'     => $basis,
                'policy_version'  => $policyVersion,
                'proof_reference' => $proof,
                'granted_at'      => now(),
                'expires_at'      => $expiresAt,
                'recorded_by'     => $recordedBy?->id,
            ]);
            $consent->scopes()->createMany(array_map(fn (DataCategory $c) => ['data_category' => $c, 'is_allowed' => true], $categories));
            ActivityLogger::log('privacy', 'consent.granted', $consent, ['actor_id' => $recordedBy?->id]);

            return $consent;
        });
    }

    /** Rút lại toàn bộ, hoặc chỉ một số nhóm dữ liệu. Có hiệu lực ngay với việc ghi và xem. */
    public function withdraw(?User $actor = null, array $categories = []): void
    {
        if ($this->legal_basis === LegalBasis::Statutory) {
            throw new DomainException('Dữ liệu được thu thập theo quy định pháp luật, không rút lại bằng cách này.');
        }

        DB::transaction(function () use ($actor, $categories) {
            if ($categories !== []) {
                $this->scopes()->whereIn('data_category', $categories)->update(['is_allowed' => false]);
            }
            if ($categories === [] || ! $this->scopes()->where('is_allowed', true)->exists()) {
                $this->update(['withdrawn_at' => $this->withdrawn_at ?? now()]);
            }
            ActivityLogger::log('privacy', 'consent.withdrawn', $this,
                ['actor_id' => $actor?->id, 'categories' => implode(',', array_column($categories, 'value')) ?: 'all'], LogLevel::Warning);
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('withdrawn_at')
            ->where('granted_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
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

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

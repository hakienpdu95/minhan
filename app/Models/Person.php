<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\Gender;
use App\Observers\PersonObserver;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[ObservedBy(PersonObserver::class)]
class Person extends Model
{
    use HasUuids;

    protected $table = 'persons';

    protected $fillable = [
        'user_id',
        'full_name',
        'avatar_url',
        'is_independent',
        'gender',
    ];

    protected $attributes = ['user_id' => null, 'gender' => null, 'merged_into_person_id' => null];

    protected function casts(): array
    {
        return [
            'is_independent' => 'boolean',
            'gender'         => Gender::class,
            'is_synthetic'   => 'boolean',
        ];
    }

    /** Dòng chính của người này. Các dòng đã gộp luôn trỏ thẳng về dòng chính (trigger chặn chuỗi). */
    public function canonical(): self
    {
        return $this->merged_into_person_id === null ? $this : self::findOrFail($this->merged_into_person_id);
    }

    /**
     * Mọi dòng của cùng một người: dòng chính và các dòng đã gộp vào nó. Dữ liệu cũ nằm nguyên ở dòng phụ, nên đọc lịch sử phải qua đây.
     *
     * @return list<string>
     */
    public function groupIds(): array
    {
        $root = $this->merged_into_person_id ?? $this->id;

        return [$root, ...self::where('merged_into_person_id', $root)->orderBy('id')->pluck('id')->all()];
    }

    /** Người này có đúng là chủ của dữ liệu gắn với $personId không, kể cả khi dữ liệu nằm ở dòng đã gộp. */
    public function owns(?string $personId): bool
    {
        return $personId !== null && ($personId === $this->id || in_array($personId, $this->groupIds(), true));
    }

    /** Các dòng của cùng một người, dạng truy vấn con cho whereIn('person_id', …). null hoặc id lạ thì rỗng. */
    public static function groupOf(?string $personId): Builder
    {
        return self::query()->whereRaw('COALESCE(persons.merged_into_person_id, persons.id) = (SELECT COALESCE(g.merged_into_person_id, g.id) FROM persons g WHERE g.id = ?)', [(string) $personId])->select('persons.id');
    }

    /** Người đang thuộc tổ chức. Tư cách thành viên đi theo tài khoản sang dòng chính, nên dòng đã gộp phải xét qua dòng chính. */
    public function scopeActiveIn(Builder $query, ?string $organizationId): Builder
    {
        $member = fn ($q) => $q->where('organization_id', $organizationId)->activeNow();

        return $query->where(fn ($q) => $q->whereHas('memberships', $member)->orWhereHas('mergedInto.memberships', $member));
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_person_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(PersonIdentifier::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /** Có căn cứ còn hiệu lực để xử lý nhóm dữ liệu này cho mục đích này hay không. */
    public function allows(DataCategory $category, ConsentPurpose $purpose, ?string $organizationId = null): bool
    {
        return $this->consents()->covering($category, $purpose, $organizationId)->exists();
    }

    public function assertAllows(DataCategory $category, ConsentPurpose $purpose, ?string $organizationId = null): void
    {
        if (! $this->allows($category, $purpose, $organizationId)) {
            throw new DomainException("Chưa có căn cứ còn hiệu lực để xử lý dữ liệu: {$category->label()}.");
        }
    }

    /** Các đơn vị người này đang thuộc, tính cả tư cách thành viên còn nằm ở dòng đã gộp. @return Collection<int, Organization> */
    public function currentOrganizations(): Collection
    {
        return Organization::whereIn('id', Membership::whereIn('person_id', $this->groupIds())->activeNow()->select('organization_id'))->orderBy('name')->get();
    }

    /** Chỉ lệnh nạp mẫu gọi. Cờ không nằm trong $fillable và không có ô nào trên màn hình. */
    public function markSynthetic(): self
    {
        $this->forceFill(['is_synthetic' => true])->save();

        return $this;
    }

    public function laborProfiles(): HasMany
    {
        return $this->hasMany(LaborProfile::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function activeMembership(): ?Membership
    {
        return $this->memberships()
            ->activeNow()
            ->latest('effective_from')
            ->first();
    }

    public function activeMemberships(): Collection
    {
        return $this->memberships()
            ->activeNow()
            ->get();
    }
}

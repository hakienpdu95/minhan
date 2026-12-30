<?php

namespace Modules\RoleProfile\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus as Status;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Models\RoleProfile;

/** Bộ chuẩn chọn được cho một hồ sơ vị trí: chỉ trong khung mà hồ sơ đó theo (role_profiles.framework_code). */
final class SelectableCompetencies
{
    /**
     * Khung tổ chức này chọn được (của chính tổ chức và dùng chung; khung của tổ chức đứng trước), mỗi mã một phiên bản: bản đang hiệu lực, chưa có thì bản mới nhất đang soạn hoặc chờ duyệt.
     *
     * @param  ?iterable<string>  $codes  null = mọi khung
     * @return Collection<int, CompetencyFramework>
     */
    public static function options(?string $organizationId, ?iterable $codes = null): Collection
    {
        return CompetencyFramework::usableBy($organizationId)->when($codes !== null, fn ($q) => $q->whereIn('code', $codes))->where('status', '!=', Status::Retired)
            ->orderByRaw('organization_id IS NULL')->orderBy('name')->latest()->get()
            ->groupBy('code')->map(fn ($versions) => $versions->firstWhere('status', Status::Active) ?? $versions->first())->values();
    }

    public static function label(CompetencyFramework $framework): string
    {
        return "{$framework->name}, {$framework->version} (" . mb_strtolower($framework->status->label()) . ($framework->organization_id === null ? ', dùng chung' : '') . ')';
    }

    /**
     * Khung của hồ sơ. Hồ sơ cũ chưa ghi khung thì theo khung của các năng lực đã có; không có gì thì rỗng, phải chọn khung trước.
     *
     * @return Collection<int, CompetencyFramework>
     */
    public static function frameworks(RoleProfile $profile): Collection
    {
        return self::options($profile->organization_id, $profile->framework_code !== null ? [$profile->framework_code] : CompetencyFramework::whereHas('frameworkCompetencies.competencyVersion',
            fn ($q) => $q->whereIn('competency_id', $profile->competencies()->whereNotNull('competency_id')->select('competency_id')))->distinct()->pluck('code'));
    }

    /** Năng lực đang có trong hồ sơ mà khung $code không có: đổi sang khung đó thì phải gỡ. */
    public static function outside(RoleProfile $profile, string $code): Collection
    {
        $allowed = self::for($profile, self::options($profile->organization_id, [$code]))->select('id');

        return $profile->competencies()->where(fn ($q) => $q->whereNull('competency_id')->orWhereNotIn('competency_id', $allowed))->get();
    }

    /** @param Collection<int, CompetencyFramework>|null $frameworks đã lấy sẵn thì truyền vào */
    public static function for(RoleProfile $profile, ?Collection $frameworks = null): Builder
    {
        $ids = ($frameworks ?? self::frameworks($profile))->modelKeys();

        return Competency::query()
            ->where(fn ($q) => $q->whereNull('owner_org_id')->orWhere('owner_org_id', $profile->organization_id))
            ->whereHas('versions.frameworkCompetencies', fn ($q) => $q->whereIn('framework_version_id', $ids));
    }
}

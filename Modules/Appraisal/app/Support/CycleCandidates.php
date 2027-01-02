<?php

namespace Modules\Appraisal\Support;

use App\Enums\PermissionEnum;
use App\Models\Membership;
use App\Models\Person;
use App\Models\User;
use App\Support\TwinConsent;
use App\Support\UnitPeople;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/** Trong đơn vị của đợt: ai giao chấm được, theo hồ sơ vị trí và khung nào, ai còn vướng ở đâu, và ai chấm được. */
final class CycleCandidates
{
    /** @return Collection<string, object{id: string, name: string, position: ?string, profileId: ?string, frameworkId: ?string, hasAccount: bool, stuckAt: ?string, blocked: ?string}> theo mã người */
    public static function subjects(AppraisalCycle $cycle): Collection
    {
        return self::inUnit($cycle->organization_id);
    }

    /** Như subjects(), cho trang Nhân sự và vị trí. stuckAt là khóa của UnitPeople, blocked là câu hiện ra. */
    public static function inUnit(string $unit): Collection
    {
        $members    = Membership::query()->activeNow()->where('organization_id', $unit)->whereHas('person', fn ($q) => $q->whereNull('merged_into_person_id'))
            ->with('person')->get();
        $positions  = JobPosition::whereIn('id', $members->pluck('position_id')->filter()->unique())->pluck('name', 'id');
        $consented  = array_flip(TwinConsent::peopleIn($unit, $members->pluck('person_id')));
        $profiles   = RoleProfile::query()->where('organization_id', $unit)->where('status', RoleProfileStatus::Active)->whereIn('job_position_id', $members->pluck('position_id')->filter()->unique())
            ->with(['jobPosition', 'competencies.competency.versions.frameworkCompetencies'])->orderBy('effective_from')->get()->keyBy('job_position_id'); // trùng thì bản mới nhất thắng
        $usable     = CompetencyFramework::usableBy($unit)->where('status', CompetencyFrameworkStatus::Active)->orderByDesc('effective_from')->get();
        $frameworks = $profiles->map(fn (RoleProfile $profile) => self::framework($profile, $usable)?->id);

        return $members->groupBy('person_id')->map(function (Collection $rows) use ($consented, $positions, $profiles, $frameworks) {
            $row     = $rows->first(fn (Membership $m) => isset($frameworks[$m->position_id])) ?? $rows->first(fn (Membership $m) => $m->position_id !== null) ?? $rows->first();
            $profile = $profiles->get($row->position_id);

            $stuck   = match (true) {
                $row->position_id === null                        => UnitPeople::NO_POSITION,
                $profile === null                                 => UnitPeople::NO_PROFILE,
                ($frameworks[$row->position_id] ?? null) === null => UnitPeople::NO_FRAMEWORK,
                ! isset($consented[$row->person_id])              => UnitPeople::NO_CONSENT,
                default                                           => null,
            };

            return (object) [
                'id' => $row->person_id, 'name' => $row->person->full_name, 'position' => $profile?->positionName() ?? $positions->get($row->position_id),
                'profileId' => $profile?->id, 'frameworkId' => $frameworks[$row->position_id] ?? null, 'hasAccount' => $row->person->user_id !== null,
                'stuckAt' => $stuck, 'blocked' => $stuck === null ? null : UnitPeople::LABELS[$stuck],
            ];
        })->sortBy('name');
    }

    /** Khung ghi trên hồ sơ vị trí, cũng là khung mà màn hình nộp minh chứng dùng; hồ sơ không ghi khung thì lấy khung đang chứa năng lực của vị trí. */
    private static function framework(RoleProfile $profile, Collection $usable): ?CompetencyFramework
    {
        $covering = $profile->competencies->flatMap(fn ($need) => $need->competency?->versions ?? [])->flatMap(fn ($version) => $version->frameworkCompetencies)->pluck('framework_version_id');

        return $usable->firstWhere('code', $profile->framework_code) ?? $usable->first(fn (CompetencyFramework $f) => $covering->contains($f->id));
    }

    /** Người của đơn vị có quyền chấm phiếu. @return Collection<string, string> mã người => tên */
    public static function assessors(string $organizationId): Collection
    {
        return Person::activeIn($organizationId)->whereNull('merged_into_person_id')->whereIn('user_id', self::scorers($organizationId))->orderBy('full_name')->pluck('full_name', 'id');
    }

    /** Có tài khoản và quyền chấm tại đơn vị này không: thiếu thì phiếu giao ra không ai mở chấm được. */
    public static function canScore(string $personId, string $organizationId): bool
    {
        return Person::whereIn('id', Person::groupOf($personId))->whereIn('user_id', self::scorers($organizationId))->exists();
    }

    /** Vai trò gán theo từng đơn vị nên tra thẳng bảng gán, can() chỉ đúng cho đơn vị đang mở. */
    private static function scorers(string $organizationId): Builder
    {
        return DB::table('model_has_roles as granted')->join('role_has_permissions as held', 'held.role_id', '=', 'granted.role_id')->join('permissions', 'permissions.id', '=', 'held.permission_id')
            ->where('permissions.name', PermissionEnum::APPRAISAL_SCORE->value)->where('granted.model_type', (new User)->getMorphClass())->where('granted.organization_id', $organizationId)->select('granted.model_id');
    }
}

<?php

namespace Modules\Evidence\Support;

use App\Models\Membership;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\BaselineEvidenceRule;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\CompetencyVersion;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\ProficiencyLevel;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Người nộp cần chứng minh năng lực nào: lấy từ hồ sơ vị trí đang hiệu lực của họ tại đơn vị, kèm gợi ý minh chứng của khung năng lực.
 * Không tìm được hồ sơ hoặc khung thì trả về rỗng; minh chứng vẫn nộp được, người xác minh gắn năng lực sau.
 */
final class SubmissionGuide
{
    /**
     * @param  iterable<string>  $personIds
     * @param  iterable<string>  $organizationIds
     * @return array{targets: array<string, string>, profiles: array<string, array{position: string, competencies: list<array>}>} khóa của targets là "người|đơn vị"
     */
    public static function for(iterable $personIds, iterable $organizationIds): array
    {
        $memberships = Membership::query()->activeNow()->whereIn('person_id', $personIds)->whereIn('organization_id', $organizationIds)
            ->whereNotNull('position_id')->get(['person_id', 'organization_id', 'position_id']);
        $profiles = RoleProfile::query()->where('status', RoleProfileStatus::Active)
            ->whereIn('organization_id', $memberships->pluck('organization_id')->unique())->whereIn('job_position_id', $memberships->pluck('position_id')->unique())
            ->with(['jobPosition', 'competencies'])->get()->keyBy(fn (RoleProfile $p) => "{$p->job_position_id}|{$p->organization_id}");

        $content = $profiles->mapWithKeys(fn (RoleProfile $p) => [$p->id => ['position' => $p->positionName(), 'competencies' => self::competencies($p)]])
            ->filter(fn (array $p) => $p['competencies'] !== []);

        return [
            'targets' => $memberships->mapWithKeys(fn (Membership $m) => ["{$m->person_id}|{$m->organization_id}" => $profiles->get("{$m->position_id}|{$m->organization_id}")?->id])
                ->filter(fn (?string $id) => $id !== null && $content->has($id))->all(),
            'profiles' => $content->all(),
        ];
    }

    /** Tiêu chí này có nằm trong yêu cầu của vị trí người đó đang giữ tại đơn vị không. */
    public static function covers(iterable $personIds, string $organizationId, string $criterionId): bool
    {
        return collect(self::for($personIds, [$organizationId])['profiles'])
            ->contains(fn (array $p) => collect($p['competencies'])->flatMap(fn (array $c) => $c['criteria'])->contains('id', $criterionId));
    }

    /** @return list<array{name: string, criteria: list<array{id: string, label: string, signs: list<string>, suggestions: list<string>}>}> */
    private static function competencies(RoleProfile $profile): array
    {
        $framework = $profile->framework_code === null ? null : CompetencyFramework::usableBy($profile->organization_id)
            ->where('code', $profile->framework_code)->where('status', CompetencyFrameworkStatus::Active)->first();
        if ($framework === null) {
            return [];
        }

        $targets  = $profile->competencies->whereNotNull('competency_id')->pluck('target_level', 'competency_id');
        $versions = CompetencyVersion::query()->whereIn('competency_id', $targets->keys())
            ->whereHas('frameworkCompetencies', fn ($q) => $q->where('framework_version_id', $framework->id))
            ->with(['competency', 'proficiencyLevels.criteria.baselineEvidenceRules'])->get()->sortBy('competency.code');
        $sector   = $profile->jobPosition?->sector_type ?? JobPositionSectorType::Common;

        return $versions->map(fn (CompetencyVersion $version) => [
            'name'     => $version->competency->name,
            // Vượt mức vị trí cần thì không đưa ra: nộp thêm cũng không giúp gì cho phiếu của vị trí này.
            'criteria' => $version->proficiencyLevels->sortBy('level_value')->reject(fn (ProficiencyLevel $l) => $l->level_value > $targets[$version->competency_id])
                ->flatMap(fn (ProficiencyLevel $l) => $l->criteria->map(fn (Criterion $c) => [
                    'id'          => $c->id,
                    'label'       => "L{$l->level_value}: " . ($c->name ?: Criterion::parts($c->description)[0]),
                    'signs'       => Criterion::parts($c->description)[1],
                    'suggestions' => self::suggestions($c->baselineEvidenceRules, $sector),
                ]))->values()->all(),
        ])->filter(fn (array $c) => $c['criteria'] !== [])->values()->all();
    }

    /** Vị trí khối công chỉ thấy gợi ý khối công, doanh nghiệp cũng vậy; vị trí dùng chung thấy cả hai. @return list<string> */
    private static function suggestions(Collection $rules, JobPositionSectorType $sector): array
    {
        return $rules->filter(fn (BaselineEvidenceRule $r) => $sector === JobPositionSectorType::Common || in_array($r->sector_type, [$sector, JobPositionSectorType::Common], true))
            ->map(fn (BaselineEvidenceRule $r) => "{$r->evidence_type->label()}: {$r->description} ({$r->validityLabel()})")->unique()->values()->all();
    }
}

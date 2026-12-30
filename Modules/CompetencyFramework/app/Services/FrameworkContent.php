<?php

namespace Modules\CompetencyFramework\Services;

use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\CompetencyVersion;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\FrameworkCompetency;
use Modules\CompetencyFramework\Models\SkillVersion;

/** Nội dung khung dưới dạng mảng, dùng chung cho xuất file, nhập file và tra cứu, nên file xuất ra nạp lại được nguyên vẹn. */
final class FrameworkContent
{
    public const FORMAT = 'khung-nang-luc-mo/1';

    private const WITH = ['competency.domain', 'proficiencyLevels.criteria', 'skillVersions.skill'];

    /** Các quan hệ cần nạp sẵn trên FrameworkCompetency trước khi gọi standard(). */
    public static function linkRelations(): array
    {
        return array_map(fn ($path) => "competencyVersion.{$path}", self::WITH);
    }

    public static function document(CompetencyFramework $framework): array
    {
        return [
            'format'    => self::FORMAT,
            'framework' => self::header($framework),
            'standards' => $framework->frameworkCompetencies()->with(self::linkRelations())->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (FrameworkCompetency $link) => self::standard($link->competencyVersion))->all(),
        ];
    }

    public static function header(CompetencyFramework $framework): array
    {
        return [
            ...$framework->only(['code', 'version', 'name', 'description', 'legal_basis']),
            'effective_from' => $framework->effective_from?->toDateString(),
            'effective_to'   => $framework->effective_to?->toDateString(),
        ];
    }

    public static function standard(CompetencyVersion $version): array
    {
        $version->loadMissing(self::WITH);
        $competency = $version->competency;
        $criteria   = $version->proficiencyLevels->flatMap(fn ($level) => $level->criteria->map(fn (Criterion $criterion) => [
            'skill' => $criterion->skill_version_id,
            'data'  => ['level' => $level->level_code, 'name' => $criterion->name, 'description' => $criterion->description, 'is_critical' => $criterion->is_critical],
        ]));
        $of = fn (?string $skillVersionId): array => $criteria->where('skill', $skillVersionId)->pluck('data')->values()->all();

        return [
            'code'     => $competency->open_code,
            'ref_code' => $competency->code,
            'group'    => ['code' => $competency->domain->code, 'name' => $competency->domain->name],
            ...$version->only(['name', 'definition', 'scope_and_exclusion', 'lead_agencies', 'target_audience', 'assessment_basis']),
            'levels'   => $version->proficiencyLevels->map(fn ($level) => ['level' => $level->level_code, 'behavior' => $level->general_behavior, 'autonomy' => $level->autonomy_responsibility])->values()->all(),
            'criteria' => $of(null),
            'skills'   => $version->skillVersions->map(fn (SkillVersion $skill) => [
                'code' => $skill->skill->open_code, 'ref_code' => $skill->skill->ref_code, ...$skill->only(['name', 'definition', 'replaced_by_code']), 'criteria' => $of($skill->id),
            ])->values()->all(),
        ];
    }

    /** @return array<string, string> mã nhóm => mã Bộ chuẩn kế tiếp nên dùng, ví dụ NL-CHUNG-07 thì gợi ý NL-CHUNG-08 */
    public static function nextRefs(Collection $groups): array
    {
        $used = Competency::withTrashed()->join('competency_domains as d', 'd.id', '=', 'competencies.domain_id')->whereIn('d.code', $groups->pluck('code'))
            ->toBase()->get(['d.code as group', 'competencies.code'])->groupBy('group');

        return $groups->mapWithKeys(function (array $group) use ($used) {
            $last = $used->get($group['code'], collect())->pluck('code')->filter(fn ($code) => preg_match('/\d$/', (string) $code))->sort(SORT_NATURAL)->last();

            return [$group['code'] => $last === null ? '' : preg_replace_callback('/\d+$/', fn ($m) => str_pad((string) ((int) $m[0] + 1), strlen($m[0]), '0', STR_PAD_LEFT), $last)];
        })->all();
    }

    /** @return Collection<int, array> các nhóm Bộ chuẩn của khung */
    public static function groups(CompetencyFramework $framework): Collection
    {
        return $framework->frameworkCompetencies()->join('competency_versions as v', 'v.id', '=', 'framework_competencies.competency_version_id')
            ->join('competencies as c', 'c.id', '=', 'v.competency_id')->join('competency_domains as d', 'd.id', '=', 'c.domain_id')->whereNull('c.owner_org_id')
            ->groupBy('d.code', 'd.name')->orderBy('d.code')->toBase()->get(['d.code', 'd.name'])->map(fn ($row) => (array) $row);
    }
}

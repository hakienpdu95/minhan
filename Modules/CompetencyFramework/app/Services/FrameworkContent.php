<?php

namespace Modules\CompetencyFramework\Services;

use Illuminate\Support\Collection;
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

    /** Các quan hệ cần nạp sẵn trên FrameworkCompetency trước khi gọi link(). */
    public static function linkRelations(): array
    {
        return ['requiredLevel', ...array_map(fn ($path) => "competencyVersion.{$path}", self::WITH)];
    }

    public static function document(CompetencyFramework $framework): array
    {
        return [
            'format'    => self::FORMAT,
            'framework' => self::header($framework),
            'standards' => $framework->frameworkCompetencies()->with(self::linkRelations())->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (FrameworkCompetency $link) => [...self::link($link), 'weight' => $link->weight === null ? null : (float) $link->weight])->all(),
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

    public static function link(FrameworkCompetency $link): array
    {
        return [...self::standard($link->competencyVersion), 'required_level' => $link->requiredLevel?->level_code, 'is_mandatory' => $link->is_mandatory];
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

    /** @return Collection<int, array> các nhóm Bộ chuẩn của khung */
    public static function groups(CompetencyFramework $framework): Collection
    {
        return $framework->frameworkCompetencies()->join('competency_versions as v', 'v.id', '=', 'framework_competencies.competency_version_id')
            ->join('competencies as c', 'c.id', '=', 'v.competency_id')->join('competency_domains as d', 'd.id', '=', 'c.domain_id')->whereNull('c.owner_org_id')
            ->groupBy('d.code', 'd.name')->orderBy('d.code')->toBase()->get(['d.code', 'd.name'])->map(fn ($row) => (array) $row);
    }
}

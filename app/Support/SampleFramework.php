<?php

namespace App\Support;

use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\SkillVersion;
use Modules\CompetencyFramework\Services\FrameworkImporter;

/** Khung mẫu mã MAU-*: cho hiệu lực thẳng, không qua duyệt, và gỡ được. CSDL miễn khóa cho đúng tiền tố này. */
final class SampleFramework
{
    /** @param Closure(CompetencyFramework): void|null $prepare chạy khi khung còn là nháp */
    public static function publish(FrameworkImporter $importer, array $document, ?Closure $prepare = null): CompetencyFramework
    {
        self::assertSample($document['framework']['code']);

        return DB::transaction(function () use ($importer, $document, $prepare) {
            $framework = CompetencyFramework::findOrFail($importer->import($document)->frameworkId);
            $prepare && $prepare($framework);
            $framework->competencyVersions()->get()->each->update(['status' => 'active', 'effective_from' => $framework->effective_from]);
            $framework->forceFill(['status' => CompetencyFrameworkStatus::Active, 'approved_at' => now()])->save();

            return $framework;
        });
    }

    /** @return int số khung đã gỡ */
    public static function remove(string $code): int
    {
        self::assertSample($code);
        $frameworks  = CompetencyFramework::withTrashed()->where('code', $code)->pluck('id');
        $versions    = DB::table('framework_competencies')->whereIn('framework_version_id', $frameworks)->pluck('competency_version_id');
        $competences = DB::table('competency_versions')->whereIn('id', $versions)->pluck('competency_id');
        // Kể cả bản nháp chưa gắn vào khung nào của cùng năng lực.
        $versions = DB::table('competency_versions')->whereIn('competency_id', $competences)->pluck('id');
        $domains  = DB::table('competencies')->whereIn('id', $competences)->pluck('domain_id')->unique();

        // Bảng khác đang dùng thì không gỡ, vì nhiều khóa ngoại xóa dây chuyền.
        $criteria = DB::table('criteria')->whereIn('proficiency_level_id', DB::table('proficiency_levels')->whereIn('competency_version_id', $versions)->select('id'))->pluck('id');
        $used = DB::table('framework_competencies')->whereIn('competency_version_id', $versions)->whereNotIn('framework_version_id', $frameworks)->exists()
            || DB::table('role_profile_competencies')->whereIn('competency_id', $competences)->exists()
            || DB::table('recruitment_demand_competencies')->whereIn('competency_id', $competences)->exists()
            || DB::table('twin_state_nodes')->whereIn('competency_id', $competences)->exists()
            || DB::table('evidence_criterion_mappings')->whereIn('criterion_id', $criteria)->exists()
            || DB::table('appraisal_criterion_results')->whereIn('criterion_id', $criteria)->exists()
            || DB::table('appraisal_forms')->whereIn('framework_version_id', $frameworks)->exists();
        if ($used) {
            throw new DomainException('Khung mẫu đang được dùng ở phân hệ khác, không gỡ.');
        }

        return DB::transaction(function () use ($domains, $competences, $versions, $frameworks, $criteria) {
            DB::table('framework_competencies')->whereIn('framework_version_id', $frameworks)->delete();
            DB::table('baseline_evidence_rules')->whereIn('criterion_id', $criteria)->delete();
            DB::table('criteria')->whereIn('id', $criteria)->delete();
            SkillVersion::whereIn('competency_version_id', $versions)->delete();
            DB::table('proficiency_levels')->whereIn('competency_version_id', $versions)->delete();
            DB::table('competency_versions')->whereIn('id', $versions)->delete();
            DB::table('skills')->whereIn('competency_id', $competences)->delete();
            DB::table('competencies')->whereIn('id', $competences)->delete();
            DB::table('competency_domains')->whereIn('id', $domains)->whereNotIn('id', DB::table('competencies')->select('domain_id'))->delete();

            return DB::table('competency_frameworks')->whereIn('id', $frameworks)->delete();
        });
    }

    private static function assertSample(string $code): void
    {
        str_starts_with($code, FrameworkImporter::SAMPLE_PREFIX) || throw new DomainException("Khung {$code} không phải khung mẫu.");
    }
}

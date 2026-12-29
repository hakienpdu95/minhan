<?php

namespace App\Console\Commands;

use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyDomain;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\SkillVersion;
use Modules\CompetencyFramework\Services\FrameworkImporter;

/** Một khung mẫu rất nhỏ ở trạng thái hiệu lực, chỉ để xem trang và API tra cứu trên máy dev. Không nằm trong db:seed. */
class SeedOpenFramework extends Command
{
    public const CODE = FrameworkImporter::SAMPLE_PREFIX . 'KHUNG';

    private const FILE = 'docs/mau-khung-nang-luc/khung-nang-luc.json';

    protected $signature = 'sample:open-framework {--remove : Gỡ khung mẫu}';

    protected $description = 'Nạp hoặc gỡ khung năng lực mẫu MAU-KHUNG đang hiệu lực để thử trang tra cứu';

    public function handle(FrameworkImporter $importer): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        try {
            $this->option('remove') ? $this->remove() : $this->seed($importer);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function seed(FrameworkImporter $importer): void
    {
        if (CompetencyFramework::where('code', self::CODE)->exists()) {
            $this->info('✓ Khung mẫu đã có.');

            return;
        }
        // Đổi mọi mã ví dụ sang tiền tố mẫu để không lẫn với khung nhập từ chính file mẫu này.
        $document = json_decode(str_replace('"VD-', '"' . FrameworkImporter::SAMPLE_PREFIX, file_get_contents(base_path(self::FILE))), true, flags: JSON_THROW_ON_ERROR);
        $document['framework'] = ['code' => self::CODE, 'name' => 'Khung năng lực (dữ liệu mẫu)', 'legal_basis' => 'Dữ liệu mẫu, không có giá trị ban hành'] + $document['framework'];

        DB::transaction(function () use ($importer, $document) {
            $framework = CompetencyFramework::findOrFail($importer->import($document)->frameworkId);
            $framework->competencyVersions()->get()->each->update(['status' => 'active', 'effective_from' => $framework->effective_from]);
            $framework->forceFill(['status' => CompetencyFrameworkStatus::Active, 'approved_at' => now()])->save();
        });
        $this->info('✓ Đã nạp ' . self::CODE . '. Xem tại ' . route('open-frameworks.index'));
    }

    private function remove(): void
    {
        $domains     = CompetencyDomain::withTrashed()->where('code', 'like', FrameworkImporter::SAMPLE_PREFIX . '%')->pluck('id');
        $competences = Competency::withTrashed()->whereIn('domain_id', $domains)->pluck('id');
        $versions    = DB::table('competency_versions')->whereIn('competency_id', $competences)->pluck('id');
        $frameworks  = CompetencyFramework::withTrashed()->where('code', self::CODE)->pluck('id');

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

        DB::transaction(function () use ($domains, $competences, $versions, $frameworks, $criteria) {
            DB::table('framework_competencies')->whereIn('framework_version_id', $frameworks)->delete();
            DB::table('criteria')->whereIn('id', $criteria)->delete();
            SkillVersion::whereIn('competency_version_id', $versions)->delete();
            DB::table('proficiency_levels')->whereIn('competency_version_id', $versions)->delete();
            DB::table('competency_versions')->whereIn('id', $versions)->delete();
            DB::table('skills')->whereIn('competency_id', $competences)->delete();
            DB::table('competencies')->whereIn('id', $competences)->delete();
            DB::table('competency_domains')->whereIn('id', $domains)->delete();
            $this->info('✓ Đã gỡ ' . DB::table('competency_frameworks')->whereIn('id', $frameworks)->delete() . ' khung mẫu.');
        });
    }
}

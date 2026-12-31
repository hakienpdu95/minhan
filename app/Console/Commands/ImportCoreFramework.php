<?php

namespace App\Console\Commands;

use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\EvidenceSuggestionImporter;
use Modules\CompetencyFramework\Services\FrameworkImporter;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RulesEngine\Database\Seeders\RulesEngineDatabaseSeeder;

/**
 * Khung lõi dùng chung, gợi ý minh chứng và 3 vị trí của Đợt A (docs/dac-ta-dot-a.md). Mọi thứ ở dạng nháp: ban hành phải qua gửi duyệt
 * và một người khác duyệt trên web. Chạy lại thì cập nhật bản nháp theo file; khung đã gửi duyệt hoặc ban hành thì không đụng tới.
 */
class ImportCoreFramework extends Command
{
    public const FOLDER = 'datafiles/dot-a';

    protected $signature = 'import:core-framework {--organization=demo : Đường dẫn (slug) của tổ chức giữ 3 hồ sơ vị trí nháp}';

    protected $description = 'Nạp khung năng lực lõi KNL-LOI, gợi ý minh chứng và 3 vị trí, ở dạng nháp';

    public function handle(FrameworkImporter $importer, EvidenceSuggestionImporter $suggestions): int
    {
        try {
            DB::transaction(fn () => $this->load($importer, $suggestions));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return array{0: array, 1: array} khung và danh sách vị trí, mã có thêm tiền tố khi nạp bản mẫu */
    public static function documents(string $prefix = ''): array
    {
        $read = fn (string $file) => json_decode(str_replace('"LOI-', "\"{$prefix}LOI-", file_get_contents(base_path(self::FOLDER . "/{$file}"))), true, flags: JSON_THROW_ON_ERROR);

        return [$read('khung-loi.json'), $read('ho-so-vi-tri.json')['positions']];
    }

    public static function suggestionFile(): string
    {
        return base_path(self::FOLDER . '/goi-y-minh-chung.csv');
    }

    /** Vị trí kèm hồ sơ nháp; vị trí đã có thì để nguyên. */
    public static function position(Organization $organization, array $row, string $framework): JobPosition
    {
        $position = JobPosition::withTrashed()->firstOrCreate(['organization_id' => $organization->id, 'code' => $row['code']], [
            'job_category_id' => $row['job_category_code'] ? JobCategory::where('code', $row['job_category_code'])->valueOrFail('id') : null,
            'name' => $row['name'], 'sector_type' => $row['sector_type'], 'status' => JobPositionStatus::Active,
        ]);
        if ($position->wasRecentlyCreated) {
            $profile = $position->roleProfiles()->create(['organization_id' => $organization->id, 'framework_code' => $framework, 'status' => RoleProfileStatus::Draft,
                'source_reference' => 'Đợt A, suy từ ' . implode(', ', $row['based_on'])]);
            $names = CompetencyFramework::where('code', $framework)->latest('created_at')->firstOrFail()->competencyVersions()->get()->keyBy('competency.code');
            foreach ($row['competencies'] as $c) {
                $version = $names[$c['code']] ?? throw new DomainException("Khung {$framework} không có {$c['code']}.");
                $profile->competencies()->create(['competency_id' => $version->competency_id, 'competency_label' => "{$c['code']} – {$version->name}",
                    'min_level' => $c['min_level'], 'target_level' => $c['target_level'], 'is_mandatory' => $c['is_mandatory']]);
            }
        }

        return $position;
    }

    private function load(FrameworkImporter $importer, EvidenceSuggestionImporter $suggestions): void
    {
        [$document, $positions] = self::documents();
        $organization = Organization::where('slug', $this->option('organization'))->first() ?? throw new DomainException("Không có tổ chức {$this->option('organization')}.");
        $current = CompetencyFramework::where('code', $document['framework']['code'])->where('version', $document['framework']['version'])->first();
        if ($current && ! $current->status->isEditable()) {
            throw new DomainException("Khung {$current->code} {$current->version} đã gửi duyệt hoặc ban hành, không nạp đè.");
        }
        $framework = CompetencyFramework::findOrFail($importer->import($document)->frameworkId);
        // Gắn trước khi gửi duyệt: khung hết là nháp thì không đổi quy tắc được.
        $framework->update(['scoring_rule_version_id' => RulesEngineDatabaseSeeder::assessorsOnlyVersionId()]);
        $count = $suggestions->import($framework, self::suggestionFile());
        foreach ($positions as $row) {
            self::position($organization, $row, $framework->code);
        }
        $this->info("✓ Khung {$framework->code} {$framework->version} (nháp): {$framework->frameworkCompetencies()->count()} Bộ chuẩn, {$count} gợi ý minh chứng, " . count($positions) . " vị trí ở {$organization->name}.");
        foreach ($framework->missingForReview() as $text) {
            $this->line("  Còn thiếu để gửi duyệt: {$text}");
        }
    }
}

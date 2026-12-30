<?php

namespace App\Console\Commands;

use App\Enums\OrganizationType;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkImporter;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Nạp bản mô tả công việc và khung năng lực đã trích từ văn bản (docs/chuan-hoa-vtvl-qd1089.md) vào Khung năng lực, Vị trí việc làm, Hồ sơ vị trí.
 *
 * Tất cả ở dạng nháp, giữ nguyên văn; mỗi điểm chưa có quyết định thành một dòng "cần rà soát" của hồ sơ. Vị trí đã có thì bỏ qua, nên chạy lại không ghi đè chỗ đã sửa trên web.
 */
class ImportJobDescriptions extends Command
{
    /** Dùng khi file không có phần "framework". */
    private const FRAMEWORK = ['code' => 'QD1089-HAMGIANG', 'version' => 'v0.1', 'name' => 'Khung năng lực vị trí việc làm xã Hàm Giang'];

    private const SEVERITY = ['cao' => 'high', 'trung bình' => 'medium', 'thấp' => 'low'];

    private const TASK_COLUMNS = ['name' => 'name', 'detail' => 'description', 'output' => 'expected_output', 'criteria' => 'evaluation_criteria'];

    private const REQUIREMENTS = ['education' => 'education', 'training' => 'training', 'experience' => 'experience', 'qualities' => 'qualities', 'other' => 'other_requirements'];

    protected $signature = 'import:job-descriptions {file=spec/normalized/qd1089-chuan-hoa.json : File đã chuẩn hóa}';

    protected $description = 'Nạp vị trí việc làm, bản mô tả công việc và khung năng lực từ file đã chuẩn hóa, ở dạng nháp';

    public function handle(FrameworkImporter $importer): int
    {
        $path = base_path($this->argument('file'));
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (! isset($data['positions'], $data['issues'], $data['competencies'], $data['document'])) {
            $this->error("Không đọc được {$this->argument('file')}. Chạy \"python3 docs/chuan_hoa_vtvl_qd1089.py ap-dung\" để tạo file.");

            return self::FAILURE;
        }

        try {
            [$added, $skipped, $issues] = DB::transaction(fn () => $this->load($data, $importer));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("✓ Nạp {$added} vị trí kèm hồ sơ nháp, {$issues} điểm cần rà soát. Bỏ qua {$skipped} vị trí đã có.");

        return self::SUCCESS;
    }

    private function load(array $data, FrameworkImporter $importer): array
    {
        $document     = $data['document'];
        $organization = Organization::withTrashed()->firstOrCreate(['name' => $document['issued_by']], ['org_type' => OrganizationType::Authority, 'status' => 'active', 'source' => 'import']);
        $organization->trashed() && throw new DomainException("Tổ chức \"{$organization->name}\" đã bị xóa. Khôi phục rồi chạy lại.");
        $header    = ($data['framework'] ?? []) + self::FRAMEWORK;
        $standards = $this->framework($data, $header, $organization, $importer);

        $added = $skipped = $count = 0;
        $codes = [];
        foreach ($data['positions'] as $row) {
            // Văn bản cấp trùng mã: vị trí sau giữ mã gốc kèm ghi chú, chờ người có thẩm quyền cấp lại.
            $code           = isset($codes[$row['code']]) ? "{$row['code']} (trùng, trang {$row['source']['pages'][0]})" : $row['code'];
            $codes[$code]   = true;
            $reference      = "Quyết định {$document['number']} ngày " . date('d/m/Y', strtotime($document['issued_on'])) . ', Phụ lục ' . strtok($row['id'], '-') . ", trang {$row['source']['pages'][0]}–{$row['source']['pages'][1]}";
            if (RoleProfile::withTrashed()->where(['organization_id' => $organization->id, 'source_reference' => $reference])->exists()) {
                $skipped++;

                continue;
            }
            JobPosition::withTrashed()->where(['organization_id' => $organization->id, 'code' => $code])->exists() && throw new DomainException("Mã {$code} đã có ở một vị trí khác, chưa nạp gì.");

            $position = JobPosition::create([
                'organization_id' => $organization->id, 'code' => $code, 'name' => $row['title'], 'sector_type' => JobPositionSectorType::PublicSector, 'status' => JobPositionStatus::Active,
            ]);
            $profile = $position->roleProfiles()->create([
                'organization_id' => $organization->id, 'framework_code' => $header['code'], 'status' => RoleProfileStatus::Draft, 'effective_from' => $document['issued_on'],
                'responsibility_scope' => $row['objective'], 'job_description' => $this->sections($row), 'source_reference' => $reference,
            ]);
            foreach ($row['tasks'] as $i => $task) {
                $values = ['order_column' => $i + 1];
                foreach (self::TASK_COLUMNS as $from => $column) {
                    $values[$column] = $column === 'name' ? $this->oneLine($task[$from]) : $task[$from];
                }
                $profile->tasks()->create($values);
            }
            foreach ($row['competencies'] as $c) {
                // Ô cấp độ trống thì không tự đặt mức; điểm rà soát tương ứng sẽ thêm khi có quyết định.
                $c['level_min'] !== null && $profile->competencies()->create([
                    'competency_id' => $standards[$c['code']]->id, 'competency_label' => "{$c['code']} – {$standards[$c['code']]->name}",
                    'min_level' => $c['level_min'], 'target_level' => $c['level_max'], 'is_mandatory' => true,
                ]);
            }
            $count += $this->issues($profile, $row, $data['issues']);
            $added++;
        }

        return [$added, $skipped, $count];
    }

    /** @return array<string, Competency> theo mã tham chiếu */
    private function framework(array $data, array $header, Organization $organization, FrameworkImporter $importer): array
    {
        $framework = CompetencyFramework::withTrashed()->where(['code' => $header['code'], 'version' => $header['version']])->first();
        if ($framework && ! $framework->isUsableBy($organization->id)) {
            throw new DomainException("Khung {$header['code']} là khung riêng của {$framework->ownerLabel()}. Hãy đặt mã khung khác trong file, chưa nạp gì.");
        }
        $framework || $importer->import([
            'format'    => FrameworkContent::FORMAT,
            'framework' => $header + [
                'description' => 'Trích từ Phụ lục I và II. Văn bản chỉ có tên năng lực và cấp độ 1–5, chưa có định nghĩa và tiêu chí từng cấp độ.',
                'legal_basis' => "Quyết định {$data['document']['number']} của {$data['document']['issued_by']}", 'effective_from' => $data['document']['issued_on'],
            ],
            'standards' => array_map(fn ($c) => [
                'ref_code' => $c['code'], 'group' => ['code' => substr($c['code'], 0, -3), 'name' => $c['group']], 'name' => $c['name'], 'definition' => $c['definition'] ?? CompetencyFramework::NO_DEFINITION,
            ], $data['competencies']),
        ], owner: $organization->id);

        $found = [];
        foreach ($data['competencies'] as $c) {
            $found[$c['code']] = Competency::whereRelation('domain', 'code', substr($c['code'], 0, -3))->where('code', $c['code'])->first()
                ?? throw new DomainException("Năng lực {$c['code']} không còn trong khung, chưa nạp gì.");
        }

        return $found;
    }

    private function sections(array $row): array
    {
        $table = fn (array $rows, array $labels) => implode("\n\n", array_map(
            fn ($line) => implode("\n", array_filter(array_map(fn ($key, $label) => ($line[$key] ?? '') === '' ? null : "{$label}:\n{$line[$key]}", array_keys($labels), $labels))), $rows));

        $conditions = ['equipment_own' => 'Trang thiết bị dùng riêng', 'equipment_shared' => 'Trang thiết bị dùng chung', 'environment' => 'Tính chất, môi trường làm việc', 'autonomy' => 'Mức độ tự chủ', 'support' => 'Sự hỗ trợ, phối hợp khác'];

        return array_filter([
            'rank'               => $row['rank'],
            'location'           => $row['location'],
            'process'            => $row['process'],
            'internal_relations' => $table($row['relations']['internal'], ['managed_by' => 'Được quản lý trực tiếp và kiểm duyệt kết quả bởi', 'manages' => 'Quản lý trực tiếp', 'coordinates' => 'Các đơn vị phối hợp chính']),
            'external_relations' => $table($row['relations']['external'], ['party' => 'Cơ quan, đơn vị có quan hệ chính', 'nature' => 'Bản chất quan hệ']),
            'authority'          => implode("\n", array_map(fn ($a) => trim("{$a['no']} {$a['text']}"), $row['authority'])),
            'working_conditions' => $table([$row['conditions']], $conditions),
            ...array_combine(self::REQUIREMENTS, array_map(fn ($key) => $row['requirements'][$key], array_keys(self::REQUIREMENTS))),
        ], fn ($text) => $text !== '');
    }

    private function issues(RoleProfile $profile, array $row, array $all): int
    {
        $order = 0;
        foreach ($all as $issue) {
            if (! in_array($row['id'], $issue['ids'], true)) {
                continue;
            }
            $field = $this->field($issue['truong']);
            $level = str_starts_with($field ?? '', 'competencies.');
            // Không có đoạn trích thì không biết thay chỗ nào, nên phải sửa tay. Riêng cấp độ là thay cả giá trị.
            $field = $issue['noi_dung_goc'] === '' && ! $level ? null : $field;
            $text  = $level ? str_replace('-', ' đến ', $issue['noi_dung_goc']) : $issue['noi_dung_goc'];
            $page  = $issue['trang'] === 'nhiều trang' ? collect($row['competencies'])->max('page') : $issue['trang'];
            $profile->issues()->create([
                'order_column' => ++$order, 'issue_key' => $issue['ma_loi'], 'field' => $field, 'location' => $issue['noi_dung'], 'source_page' => (string) $page, 'severity' => self::SEVERITY[$issue['muc_do']],
                'kind' => $issue['ten_loai'], 'note' => $issue['nhan_xet'], 'original_text' => $text === '' ? null : $text, 'suggestion' => $issue['goi_y'] === '' ? null : $issue['goi_y'],
            ]);
        }

        return $order;
    }

    /** Đường dẫn trong file → trường trong hồ sơ; null = không thay tự động được, phải sửa tay. */
    private function field(string $path): ?string
    {
        [$area, $key, $column] = explode('.', $path) + [null, null, null];

        return match ($area) {
            'code'         => 'position.code',
            'title'        => 'position.name',
            'objective'    => 'responsibility_scope',
            'rank', 'process', 'authority' => "job_description.{$area}",
            'conditions'   => 'job_description.working_conditions',
            'relations'    => "job_description.{$key}_relations",
            'requirements' => 'job_description.' . self::REQUIREMENTS[$key],
            'tasks'        => isset(self::TASK_COLUMNS[$column]) ? 'tasks.' . ((int) $key + 1) . '.' . self::TASK_COLUMNS[$column] : null,
            'competencies' => $key === null ? null : "competencies.{$key}",
        };
    }

    private function oneLine(string $text): string
    {
        return str_replace("\n", ' ', $text);
    }
}

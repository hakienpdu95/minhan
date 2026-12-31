<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Chỉ đọc. Đối chiếu danh mục trong CSDL với file nguồn, để biết ngay khi hai bên lệch nhau. */
class CheckReferenceData extends Command
{
    protected $signature = 'reference:check';

    protected $description = 'Đối chiếu danh mục tham chiếu trong CSDL với file nguồn (thiếu, thừa, lệch nội dung, cây cha con)';

    /** nhãn => [các file nguồn, bảng, cột khóa, cột phải khớp nội dung] */
    private const CATALOGS = [
        'Tỉnh/thành'            => [['datafiles/provinces.json'], 'provinces', ['province_code'], ['name']],
        'Xã/phường'             => [['datafiles/wards.json'], 'wards', ['ward_code'], ['name', 'province_code']],
        'Ngành kinh tế'         => [['datafiles/industry_sectors.json'], 'industry_sectors', ['code'], ['name', 'level']],
        'Ngành đào tạo'         => [['datafiles/academic_majors.json', 'datafiles/vocational_majors.json'], 'academic_majors', ['education_level', 'code'], ['name', 'major_level']],
        'Trường ĐH, CĐ'         => [['datafiles/universities_simple.json'], 'universities', ['code'], ['name']],
        'Chứng chỉ ngoại ngữ'   => [['datafiles/foreign_language_certificates.json'], 'foreign_language_certificates', ['code'], ['certificate_name', 'minimum_requirement']],
        'Danh mục nghề nghiệp'  => [['Modules/RoleProfile/database/seeders/data/job_categories.json'], 'job_categories', ['code'], ['name', 'level_depth']],
        'Nhóm trọng điểm'       => [['datafiles/priority_groups.json'], 'priority_groups', ['code'], ['name', 'priority_level']],
        'Chỉ tiêu HPI'          => [['datafiles/indicators.json'], 'indicators', ['code'], ['name', 'unit']],
        'Bộ chuẩn năng lực'     => [['datafiles/competency_standards.json'], 'competencies', ['code'], ['name', 'definition']],
        'Loại hình sở hữu'      => [['datafiles/ownership_types.json'], 'ownership_types', ['code'], ['name', 'parent_group']],
        'Nguồn dữ liệu'         => [['datafiles/data_sources.json'], 'data_sources', ['code'], ['name', 'source_type']],
    ];

    /** Mã thêm bởi dữ liệu mẫu, không phải danh mục chính thức. */
    private const IGNORED = ['data_sources' => ['MOCK']];

    /** Bảng dùng chung với dữ liệu khác: chỉ đối chiếu mã có tiền tố này. */
    private const PREFIXES = ['competencies' => 'PT-'];

    /** nhãn => câu đếm số dòng sai quan hệ cha con */
    private const TREES = [
        'Ngành kinh tế: cấp cha phải nhỏ hơn đúng 1' => 'SELECT COUNT(*) n FROM industry_sectors c LEFT JOIN industry_sectors p ON p.id = c.parent_id WHERE (c.level > 1 AND p.id IS NULL) OR (p.id IS NOT NULL AND p.level <> c.level - 1)',
        'Nghề nghiệp: cấp cha phải nhỏ hơn đúng 1'   => 'SELECT COUNT(*) n FROM job_categories c LEFT JOIN job_categories p ON p.id = c.parent_id WHERE (c.level_depth > 1 AND p.id IS NULL) OR (p.id IS NOT NULL AND p.level_depth <> c.level_depth - 1)',
        'Xã phải thuộc một tỉnh có thật'             => 'SELECT COUNT(*) n FROM wards w LEFT JOIN provinces p ON p.province_code = w.province_code WHERE p.id IS NULL',
    ];

    public function handle(): int
    {
        $rows    = [];
        $details = [];

        foreach (self::CATALOGS as $label => [$files, $table, $keys, $fields]) {
            $source  = $this->source($files, $keys, $fields);
            $stored  = $this->stored($table, $keys, $fields);
            $missing = $source->diffKeys($stored);
            $extra   = $stored->diffKeys($source)->where('active', true);
            $changed = $source->intersectByKeys($stored)->filter(fn ($row, $key) => $row['values'] !== $stored[$key]['values']);
            $rows[]  = [$label, $source->count(), $stored->count(), $missing->count(), $extra->count(), $changed->count()];

            foreach (['thiếu' => $missing, 'thừa' => $extra, 'lệch nội dung' => $changed] as $kind => $items) {
                if ($items->isNotEmpty()) {
                    $details[] = "{$label}, {$kind}: " . $items->keys()->take(5)->implode(', ') . ($items->count() > 5 ? '…' : '');
                }
            }
        }

        $areas  = array_sum(array_map(fn ($g) => count($g['ward_codes']), $this->read('datafiles/area_classifications.json')));
        $stored = DB::table('area_classifications')->count();
        $rows[] = ['Phân loại vùng', $areas, $stored, max(0, $areas - $stored), max(0, $stored - $areas), 0];
        if ($areas !== $stored) {
            $details[] = 'Phân loại vùng: số dòng khác file nguồn';
        }

        foreach (self::TREES as $label => $sql) {
            if ($broken = DB::selectOne($sql)->n) {
                $details[] = "{$label}: {$broken} dòng sai";
            }
        }

        $this->table(['Danh mục', 'File', 'CSDL', 'Thiếu', 'Thừa', 'Lệch'], $rows);
        foreach ($details as $detail) {
            $this->error($detail);
        }
        $details === [] && $this->info('✓ Danh mục khớp với file nguồn.');

        return $details === [] ? self::SUCCESS : self::FAILURE;
    }

    private function source(array $files, array $keys, array $fields): Collection
    {
        return collect($files)->flatMap(fn ($file) => $this->read($file))
            ->mapWithKeys(fn (array $row) => [$this->key($row, $keys) => ['values' => $this->values($row, $fields)]]);
    }

    private function stored(string $table, array $keys, array $fields): Collection
    {
        $columns = DB::getSchemaBuilder()->getColumnListing($table);

        // Định nghĩa của Bộ chuẩn nằm ở phiên bản mới nhất.
        $definition = $table === 'competencies' ? DB::table('competency_versions as v')->whereColumn('v.competency_id', 'competencies.id')->whereNull('v.deleted_at')
            ->latest('v.created_at')->latest('v.id')->limit(1)->select('v.definition') : null;

        return DB::table($table)->select("{$table}.*")
            ->when($definition, fn ($q) => $q->selectSub($definition, 'definition'))
            ->when(in_array('deleted_at', $columns, true), fn ($q) => $q->whereNull('deleted_at'))
            ->when(self::PREFIXES[$table] ?? null, fn ($q, $prefix) => $q->where('code', 'like', "{$prefix}%"))
            ->when(self::IGNORED[$table] ?? null, fn ($q, $codes) => $q->whereNotIn('code', $codes))
            ->get()->map(fn ($row) => (array) $row)
            ->mapWithKeys(fn (array $row) => [$this->key($row, $keys) => [
                'values' => $this->values($row, $fields), 'active' => (bool) ($row['is_active'] ?? true),
            ]]);
    }

    private function key(array $row, array $keys): string
    {
        return implode('/', array_map(fn ($key) => $row[$key], $keys));
    }

    private function values(array $row, array $fields): array
    {
        return array_map(fn ($field) => trim((string) ($row[$field] ?? '')), $fields);
    }

    private function read(string $file): array
    {
        return json_decode(file_get_contents(base_path($file)), true, flags: JSON_THROW_ON_ERROR);
    }
}

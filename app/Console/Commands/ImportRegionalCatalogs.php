<?php

namespace App\Console\Commands;

use App\Enums\AreaClassificationType;
use App\Enums\EducationLevel;
use App\Enums\IndustrialZoneType;
use App\Models\AcademicMajor;
use App\Models\AreaClassification;
use App\Models\IndustrialZone;
use App\Models\IndustrySector;
use App\Models\PriorityGroup;
use App\Models\Ward;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Nạp ba danh mục đặc thù của tỉnh từ datafiles/. Một file có lỗi thì không nạp gì cả.
 *
 * - area_classifications.json: [{type, value, province_code, legal_basis, effective_from, effective_to?, ward_codes[]}]
 * - industrial_zones.json:     [{code, name, zone_type, province_code, area_ha?, legal_basis, is_active?, ward_codes[]}]
 * - priority_groups.json:      [{code, name, priority_level, investment_share?, legal_basis, effective_from, effective_to?,
 *                                industry_sector_codes[]?, job_category_codes[]?, academic_majors[{education_level, code}]?}]
 *   Không khai báo khóa liên kết nào thì liên kết đó trong DB được giữ nguyên.
 */
class ImportRegionalCatalogs extends Command
{
    protected $signature = 'import:regional-catalogs {--path= : Thư mục chứa file JSON (mặc định datafiles/)}';

    protected $description = 'Import phân loại vùng của xã, khu công nghiệp và nhóm ngành trọng điểm (idempotent)';

    private array $problems = [];

    public function handle(): int
    {
        $this->problems = []; // cùng một instance có thể được gọi nhiều lần trong một tiến trình

        $areas  = $this->read('area_classifications.json');
        $zones  = $this->read('industrial_zones.json');
        $groups = $this->read('priority_groups.json');

        $this->checkAreas($areas ?? []);
        $this->checkZones($zones ?? []);
        $links = $this->checkGroups($groups ?? []);

        if ($this->problems !== []) {
            $this->error('Dữ liệu không hợp lệ (' . count($this->problems) . ' lỗi) — không nạp gì:');
            foreach (array_slice($this->problems, 0, 30) as $problem) {
                $this->line('  - ' . $problem);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($areas, $zones, $groups, $links) {
            $this->storeAreas($areas ?? []);
            $this->storeZones($zones ?? []);
            $this->storeGroups($groups ?? [], $links);
        });

        $this->info(sprintf(
            '✓ Phân loại vùng: %d dòng, khu công nghiệp: %d, nhóm trọng điểm: %d.',
            AreaClassification::count(), IndustrialZone::count(), PriorityGroup::count(),
        ));

        return self::SUCCESS;
    }

    private function read(string $file): ?array
    {
        $path = ($this->option('path') ?: base_path('datafiles')) . '/' . $file;

        if (! is_file($path)) {
            $this->warn("Bỏ qua {$file}: chưa có file.");

            return null;
        }

        $data = json_decode(file_get_contents($path), true);

        if (! is_array($data) || ! array_is_list($data)) {
            $this->problems[] = "{$file} không phải danh sách JSON hợp lệ.";

            return null;
        }

        return $data;
    }

    private function check(string $file, array $rows, array $rules): bool
    {
        $validator = Validator::make(['rows' => $rows], collect($rules)->mapWithKeys(
            fn ($rule, $field) => ["rows.*.{$field}" => $rule],
        )->all());

        foreach ($validator->errors()->all() as $message) {
            $this->problems[] = "{$file}: {$message}";
        }

        return $validator->passes();
    }

    /** Mọi xã phải tồn tại và thuộc đúng tỉnh đã khai báo. */
    private function checkWards(string $file, array $row, string $label): void
    {
        $codes = $row['ward_codes'];
        $found = Ward::where('province_code', $row['province_code'])->whereIn('ward_code', $codes)->pluck('ward_code')->all();

        foreach (array_diff($codes, $found) as $code) {
            $this->problems[] = "{$file}: {$label}: xã {$code} không thuộc tỉnh {$row['province_code']}.";
        }
        if (count($codes) !== count(array_unique($codes))) {
            $this->problems[] = "{$file}: {$label}: có xã bị lặp.";
        }
    }

    private function checkAreas(array $rows): void
    {
        $file = 'area_classifications.json';

        if (! $this->check($file, $rows, [
            'type'           => ['required', Rule::enum(AreaClassificationType::class)],
            'value'          => 'required|string|max:50',
            'province_code'  => 'required|string|size:2',
            'legal_basis'    => 'required|string|max:255',
            'effective_from' => 'required|date_format:Y-m-d',
            'effective_to'   => 'nullable|date_format:Y-m-d|after_or_equal:rows.*.effective_from',
            'ward_codes'     => 'required|array|min:1',
        ])) {
            return;
        }

        $periods = [];

        foreach ($rows as $row) {
            $label   = "{$row['type']}={$row['value']}";
            $allowed = AreaClassificationType::from($row['type'])->allowedValues();

            if ($allowed !== null && ! in_array($row['value'], $allowed, true)) {
                $this->problems[] = "{$file}: {$label}: giá trị không hợp lệ.";
            }

            $this->checkWards($file, $row, $label);

            $from = $row['effective_from'];
            $to   = $row['effective_to'] ?? '9999-12-31';

            foreach ($row['ward_codes'] as $ward) {
                foreach ($periods["{$ward}|{$row['type']}"] ?? [] as [$otherFrom, $otherTo]) {
                    if ($from <= $otherTo && $otherFrom <= $to) {
                        $this->problems[] = "{$file}: xã {$ward} có hai phân loại {$row['type']} chồng thời gian hiệu lực.";
                    }
                }
                $periods["{$ward}|{$row['type']}"][] = [$from, $to];
            }
        }
    }

    private function checkZones(array $rows): void
    {
        $file = 'industrial_zones.json';

        if (! $this->check($file, $rows, [
            'code'          => 'required|string|max:50|distinct',
            'name'          => 'required|string|max:255',
            'zone_type'     => ['required', Rule::enum(IndustrialZoneType::class)],
            'province_code' => 'required|string|size:2|exists:provinces,province_code',
            'area_ha'       => 'nullable|numeric|gt:0',
            'legal_basis'   => 'required|string|max:255',
            'is_active'     => 'nullable|boolean',
            'ward_codes'    => 'required|array|min:1',
        ])) {
            return;
        }

        foreach ($rows as $row) {
            $this->checkWards($file, $row, $row['code']);
        }
    }

    /** @return array<string, array<string, list<string>>> id cần nối, theo mã nhóm rồi theo quan hệ */
    private function checkGroups(array $rows): array
    {
        $file = 'priority_groups.json';

        if (! $this->check($file, $rows, [
            'code'                              => 'required|string|max:50|distinct',
            'name'                              => 'required|string|max:255',
            'priority_level'                    => 'required|in:very_high,high',
            'investment_share'                  => 'nullable|numeric|between:0,100',
            'legal_basis'                       => 'required|string|max:255',
            'effective_from'                    => 'required|date_format:Y-m-d',
            'effective_to'                      => 'nullable|date_format:Y-m-d|after_or_equal:rows.*.effective_from',
            'is_active'                         => 'nullable|boolean',
            'industry_sector_codes'             => 'array',
            'job_category_codes'                => 'array',
            'academic_majors'                   => 'array',
            'academic_majors.*.education_level' => ['required', Rule::enum(EducationLevel::class)],
            'academic_majors.*.code'            => 'required|string',
        ])) {
            return [];
        }

        $links = [];

        foreach ($rows as $row) {
            $code = $row['code'];

            if (isset($row['industry_sector_codes'])) {
                $links[$code]['industrySectors'] = $this->resolve($file, $code, $row['industry_sector_codes'],
                    IndustrySector::where('is_active', true)->whereIn('code', $row['industry_sector_codes'])->pluck('id', 'code')->all());
            }
            if (isset($row['job_category_codes'])) {
                $links[$code]['jobCategories'] = $this->resolve($file, $code, $row['job_category_codes'],
                    JobCategory::whereIn('code', $row['job_category_codes'])->pluck('id', 'code')->all());
            }
            if (isset($row['academic_majors'])) {
                $wanted = array_map(fn ($m) => "{$m['education_level']}:{$m['code']}", $row['academic_majors']);
                $links[$code]['academicMajors'] = $this->resolve($file, $code, $wanted,
                    AcademicMajor::whereIn('code', array_column($row['academic_majors'], 'code'))->get(['id', 'code', 'education_level'])
                        ->mapWithKeys(fn ($m) => ["{$m->education_level}:{$m->code}" => $m->id])->all());
            }
        }

        return $links;
    }

    private function resolve(string $file, string $group, array $wanted, array $idsByCode): array
    {
        foreach ($wanted as $code) {
            if (! isset($idsByCode[$code])) {
                $this->problems[] = "{$file}: nhóm {$group}: không tìm thấy mã {$code} trong danh mục.";
            }
        }

        return array_values(array_intersect_key($idsByCode, array_flip($wanted)));
    }

    private function storeAreas(array $rows): void
    {
        $kept = [];

        foreach ($rows as $row) {
            foreach ($row['ward_codes'] as $ward) {
                $kept[] = AreaClassification::updateOrCreate(
                    ['ward_code' => $ward, 'type' => $row['type'], 'effective_from' => $row['effective_from']],
                    ['value' => $row['value'], 'legal_basis' => $row['legal_basis'], 'effective_to' => $row['effective_to'] ?? null],
                )->id;
            }
        }

        $extra = $rows === [] ? 0 : AreaClassification::whereNotIn('id', $kept)->count();
        if ($extra > 0) {
            $this->warn("Có {$extra} phân loại vùng trong DB không còn trong file — giữ nguyên, cần kiểm tra lại thời gian hiệu lực.");
        }
    }

    private function storeZones(array $rows): void
    {
        foreach ($rows as $row) {
            IndustrialZone::updateOrCreate(['code' => $row['code']], [
                'name'          => $row['name'],
                'zone_type'     => $row['zone_type'],
                'province_code' => $row['province_code'],
                'area_ha'       => $row['area_ha'] ?? null,
                'legal_basis'   => $row['legal_basis'],
                'is_active'     => $row['is_active'] ?? true,
            ])->wards()->sync($row['ward_codes']);
        }
    }

    private function storeGroups(array $rows, array $links): void
    {
        foreach ($rows as $row) {
            $group = PriorityGroup::updateOrCreate(['code' => $row['code']], [
                'name'             => $row['name'],
                'priority_level'   => $row['priority_level'],
                'investment_share' => $row['investment_share'] ?? null,
                'legal_basis'      => $row['legal_basis'],
                'effective_from'   => $row['effective_from'],
                'effective_to'     => $row['effective_to'] ?? null,
                'is_active'        => $row['is_active'] ?? true,
            ]);

            foreach ($links[$row['code']] ?? [] as $relation => $ids) {
                $group->{$relation}()->sync($ids);
            }
        }
    }
}

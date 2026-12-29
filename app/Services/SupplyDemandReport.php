<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\Ward;
use App\Support\SmallCellGuard;
use Illuminate\Database\Eloquent\Builder;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Số tổng hợp cung (người lao động) và cầu (nhu cầu tuyển dụng) của một kỳ. Chỉ trả về số đếm đã ẩn nhóm nhỏ;
 * null nghĩa là bị ẩn. Cố ý không có bộ lọc chéo nghề × xã và chỉ một cấp nghề: mỗi cách cắt thêm là một cách
 * trừ ngược ra nhóm bị ẩn. Đây là số vận hành, không phải chỉ tiêu HPI.
 */
class SupplyDemandReport
{
    /** Chưa có nghề hoặc xã. */
    public const UNKNOWN = '?';

    private const JOB_GROUP = 'COALESCE(LEFT(job_categories.code, 2), \'?\')';

    /** Kỳ đã chốt đọc bản đóng băng; kỳ chưa chốt tính trực tiếp. */
    public function forPeriod(ReportingPeriod $period, ?string $organizationId): array
    {
        $frozen = $period->status === ReportingPeriodStatus::Locked
            ? ReportingPeriodSnapshot::where('period_id', $period->id)->exists() : false;

        return $frozen ? $this->thaw($period, $organizationId) : $this->build($period, $organizationId) + ['frozen' => false];
    }

    /** Lưu số của toàn tỉnh và của từng tổ chức có số liệu. Chỉ lưu số đã ẩn nhóm nhỏ, không lưu số gốc. */
    public function freeze(ReportingPeriod $period): void
    {
        $organizations = Consent::covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics)
            ->whereIn('person_id', LaborProfile::where('period_id', $period->id)->select('person_id'))
            ->distinct()->pluck('organization_id')
            ->merge(RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->distinct()->pluck('organization_id'))
            ->unique();

        foreach ([null, ...$organizations] as $organizationId) {
            $snapshot = ReportingPeriodSnapshot::create([
                'period_id' => $period->id, 'organization_id' => $organizationId,
                'scope_key' => $organizationId ?? ReportingPeriodSnapshot::PROVINCE, 'min_cell_size' => config('reporting.min_cell_size'),
            ]);
            $snapshot->values()->createMany($this->flatten($this->build($period, $organizationId)));
        }
    }

    private function flatten(array $report): array
    {
        $values = [];
        $add    = function (string $dimension, string $key, string $metric, ?int $value, ?string $name = null) use (&$values) {
            $values[] = ['dimension' => $dimension, 'item_key' => $key, 'item_name' => $name === null ? null : mb_substr($name, 0, 255), 'metric' => $metric, 'value' => $value];
        };

        foreach (['total', 'demand', 'confirmed'] as $key) {
            $add('summary', $key, 'count', $report[$key]);
        }
        foreach (['status', 'formality'] as $dimension) {
            foreach ($report[$dimension] as $key => $value) {
                $add($dimension, $key, 'count', $value);
            }
        }
        foreach (['jobs', 'wards'] as $dimension) {
            foreach ($report[$dimension] as $row) {
                foreach (['employed', 'unemployed', 'demand'] as $metric) {
                    $add($dimension, $row['key'], $metric, $row[$metric], $row['name']);
                }
            }
        }

        return $values;
    }

    private function thaw(ReportingPeriod $period, ?string $organizationId): array
    {
        $values = ReportingPeriodSnapshot::where('period_id', $period->id)
            ->where('scope_key', $organizationId ?? ReportingPeriodSnapshot::PROVINCE)->first()?->values()->get()->groupBy('dimension') ?? collect();
        $counts = fn (string $dimension) => ($values[$dimension] ?? collect())->pluck('value', 'item_key')->all();
        $rows   = fn (string $dimension) => $this->sort(($values[$dimension] ?? collect())->groupBy('item_key')->map(function ($group) {
            $metric = $group->pluck('value', 'metric');

            return $this->row($group[0]->item_key, $metric['employed'], $metric['unemployed'], $metric['demand']) + ['name' => $group[0]->item_name];
        })->values()->all());

        // Tổ chức không có số liệu lúc chốt thì không có bản lưu: trả về toàn số 0.
        $status  = $counts('status') + $this->fill(EmploymentStatus::cases(), []);
        $summary = $counts('summary') + ['total' => 0, 'demand' => 0, 'confirmed' => 0];

        return [
            ...$summary,
            'status'    => $status,
            'formality' => $counts('formality') + $this->fill(EmploymentFormality::cases(), []),
            'rate'      => $this->rate($status[EmploymentStatus::Employed->value], $status[EmploymentStatus::Unemployed->value]),
            'jobs'      => $rows('jobs'),
            'wards'     => $rows('wards'),
            'frozen'    => true,
        ];
    }

    /** @param  string|null  $organizationId  null = toàn tỉnh */
    private function build(ReportingPeriod $period, ?string $organizationId): array
    {
        $min    = config('reporting.min_cell_size');
        $supply = fn () => LaborProfile::query()->toBase()->whereIn('labor_profiles.id',
            LaborProfile::visibleTo($organizationId)->where('period_id', $period->id)->select('labor_profiles.id')->toBase());
        $demand = fn (): Builder => RecruitmentDemand::withoutTenant()->where('period_id', $period->id)
            ->whereIn('status', [RecruitmentDemandStatus::Planned, RecruitmentDemandStatus::Confirmed])
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId));

        $status = $this->fill(EmploymentStatus::cases(), $supply()->groupBy('employment_status')
            ->selectRaw("COALESCE(employment_status, '?') k, COUNT(*) n")->pluck('n', 'k')->all());
        $total  = array_sum($status);
        $shown  = SmallCellGuard::protect($status, $min);

        $employed   = $shown[EmploymentStatus::Employed->value];
        $unemployed = $shown[EmploymentStatus::Unemployed->value];
        $formality  = $this->fill(EmploymentFormality::cases(), $supply()->where('employment_status', EmploymentStatus::Employed)
            ->groupBy('formality')->selectRaw("COALESCE(formality, '?') k, COUNT(*) n")->pluck('n', 'k')->all());

        $byJob  = fn ($q) => $q->leftJoin('job_categories', 'job_categories.id', '=', 'job_category_id')->selectRaw(self::JOB_GROUP . ' k')->groupByRaw(self::JOB_GROUP);
        $byWard = fn ($q) => $q->selectRaw("COALESCE(ward_code, '?') k")->groupByRaw("COALESCE(ward_code, '?')");

        $table = function (callable $group) use ($supply, $demand, $employed, $unemployed, $min) {
            $people = fn (EmploymentStatus $s) => $group($supply()->where('employment_status', $s))->selectRaw('COUNT(*) n')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
            $needed = $group($demand()->toBase())->selectRaw('SUM(quantity) n')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();

            return $this->rows($people(EmploymentStatus::Employed), $people(EmploymentStatus::Unemployed), $needed, $employed !== null, $unemployed !== null, $min);
        };

        $jobs  = $table($byJob);
        $wards = $table($byWard);

        return [
            'total'       => $total > 0 && $total < $min ? null : $total,
            'status'      => $shown,
            'formality'   => $employed === null ? array_map(fn () => null, $formality) : SmallCellGuard::protect($formality, $min),
            'rate'        => $this->rate($employed, $unemployed),
            'demand'      => (int) $demand()->sum('quantity'),
            'confirmed'   => (int) $demand()->where('status', RecruitmentDemandStatus::Confirmed)->sum('quantity'),
            'jobs'        => $this->label($jobs, JobCategory::where('level_depth', 2)->whereIn('code', array_column($jobs, 'key'))->pluck('name', 'code')->all()),
            'wards'       => $this->label($wards, Ward::whereIn('ward_code', array_column($wards, 'key'))->pluck('name', 'ward_code')->all()),
        ];
    }

    /** @param  list<\BackedEnum>  $cases */
    private function fill(array $cases, array $counts): array
    {
        return array_map(intval(...), $counts) + array_fill_keys([...array_column($cases, 'value'), self::UNKNOWN], 0);
    }

    private function rows(array $employed, array $unemployed, array $demand, bool $showEmployed, bool $showUnemployed, int $min): array
    {
        // Tổng của cột đã bị ẩn thì cả cột phải ẩn, nếu không cộng lại sẽ ra tổng.
        $guard      = fn (array $counts, bool $show) => $show ? SmallCellGuard::protect($counts, $min) : array_map(fn () => null, $counts);
        $employed   = $guard($employed, $showEmployed);
        $unemployed = $guard($unemployed, $showUnemployed);

        $rows = [];
        // PHP đổi khóa "25" thành số nguyên nên phải ép lại chuỗi.
        foreach (array_map(strval(...), array_keys($employed + $unemployed + $demand)) as $key) {
            $free   = array_key_exists($key, $unemployed) ? $unemployed[$key] : 0;
            $rows[] = $this->row($key, array_key_exists($key, $employed) ? $employed[$key] : 0, $free, $demand[$key] ?? 0);
        }

        return $this->sort($rows);
    }

    private function row(string $key, ?int $employed, ?int $unemployed, int $demand): array
    {
        return [
            'key'        => $key,
            'employed'   => $employed,
            'unemployed' => $unemployed,
            'demand'     => $demand,
            'gap'        => $unemployed === null || $key === self::UNKNOWN ? null : $demand - $unemployed,
        ];
    }

    private function rate(?int $employed, ?int $unemployed): ?float
    {
        return $employed !== null && $unemployed !== null && $employed + $unemployed > 0
            ? round($unemployed / ($employed + $unemployed) * 100, 1) : null;
    }

    private function sort(array $rows): array
    {
        usort($rows, fn ($a, $b) => [$a['key'] === self::UNKNOWN, -$a['demand'], $a['key']] <=> [$b['key'] === self::UNKNOWN, -$b['demand'], $b['key']]);

        return $rows;
    }

    private function label(array $rows, array $names): array
    {
        return array_map(fn ($row) => $row + ['name' => $row['key'] === self::UNKNOWN ? 'Chưa có thông tin' : ($names[$row['key']] ?? $row['key'])], $rows);
    }
}

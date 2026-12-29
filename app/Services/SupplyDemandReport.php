<?php

namespace App\Services;

use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\RecruitmentDemandStatus;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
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

    /** @param  string|null  $organizationId  null = toàn tỉnh */
    public function build(ReportingPeriod $period, ?string $organizationId): array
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
            'rate'        => $employed !== null && $unemployed !== null && $employed + $unemployed > 0
                ? round($unemployed / ($employed + $unemployed) * 100, 1) : null,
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
            $needed = $demand[$key] ?? 0;
            $rows[] = [
                'key'        => $key,
                'employed'   => array_key_exists($key, $employed) ? $employed[$key] : 0,
                'unemployed' => $free,
                'demand'     => $needed,
                'gap'        => $free === null || $key === self::UNKNOWN ? null : $needed - $free,
            ];
        }
        usort($rows, fn ($a, $b) => [$a['key'] === self::UNKNOWN, -$a['demand'], $a['key']] <=> [$b['key'] === self::UNKNOWN, -$b['demand'], $b['key']]);

        return $rows;
    }

    private function label(array $rows, array $names): array
    {
        return array_map(fn ($row) => $row + ['name' => $row['key'] === self::UNKNOWN ? 'Chưa có thông tin' : ($names[$row['key']] ?? $row['key'])], $rows);
    }
}

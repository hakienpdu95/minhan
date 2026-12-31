<?php

namespace App\Services;

use App\Enums\LaborProfileStatus;
use App\Enums\RecruitmentDemandStatus as DemandStatus;
use App\Enums\TrainingDataStatus;
use App\Models\AcademicMajor;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Support\ConfirmationTally;

/**
 * Kiểm tra số liệu toàn tỉnh của một kỳ trước khi gửi duyệt và chốt. Chỉ cảnh báo, không chặn: có bắt buộc đủ ba luồng
 * hay không thì chờ Sở quy định. Chỉ trả về số đếm, không nêu tên tổ chức hay người lao động.
 */
class PeriodChecklist
{
    /** @return list<array{stream: string, route: string, query: array<string, string>, ok: string, warnings: list<string>}> */
    public function for(ReportingPeriod $period): array
    {
        return [$this->supply($period), $this->demand($period), $this->training($period)];
    }

    private function supply(ReportingPeriod $period): array
    {
        // Đếm đúng như bảng tổng hợp: người đã rút đồng ý không được tính.
        $counted = LaborProfile::visibleTo(null)->where('period_id', $period->id)->exists();
        $stored  = $counted || LaborProfile::where('period_id', $period->id)->exists();

        $tally   = ConfirmationTally::of(LaborProfile::visibleTo(null), $period);

        return $this->item('Cung', 'backend.labor-profiles.index', 'Đã có hồ sơ lao động', array_filter([
            $tally->pending() > 0 ? "Hồ sơ chờ xác nhận không được tính vào số tổng hợp. {$tally->sentence(mask: true)}" : null,
            $counted ? null : ($stored ? 'Có hồ sơ nhưng không ai còn đồng ý, nên không có số để tổng hợp' : 'Chưa có hồ sơ lao động nào'),
        ]), $tally->pending() > 0 ? ['confirmation' => LaborProfileStatus::Pending->value] : []);
    }

    private function demand(ReportingPeriod $period): array
    {
        $counts  = RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->toBase()
            ->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');
        $planned = (int) ($counts[DemandStatus::Planned->value] ?? 0);
        $total   = $planned + (int) ($counts[DemandStatus::Confirmed->value] ?? 0);

        return $this->item('Cầu', 'backend.recruitment-demands.index', "{$this->number($total)} nhu cầu, đã xác nhận hết", array_filter([
            $total === 0 ? 'Chưa có nhu cầu tuyển dụng nào' : null,
            $planned > 0 ? "{$this->number($planned)}/{$this->number($total)} nhu cầu chưa xác nhận" : null,
        ]), $planned > 0 ? ['status' => DemandStatus::Planned->value] : []);
    }

    private function training(ReportingPeriod $period): array
    {
        $offerings = fn () => TrainingOffering::withoutTenant()->where('period_id', $period->id);
        $total     = $offerings()->count();
        $pending   = $offerings()->where('status', TrainingDataStatus::Pending)->count();
        $equipment = fn () => TrainingEquipment::withoutTenant()->where('period_id', $period->id);
        $unchecked = $equipment()->where('status', TrainingDataStatus::Pending)->count();
        $unlinked  = $offerings()->whereNull('job_category_id')->count();
        // Lúc nhập thì ngành luôn hợp lệ; chỉ lệch khi danh mục được cập nhật sau đó.
        $outdated  = $offerings()->whereNotIn('academic_major_id',
            AcademicMajor::where('major_level', AcademicMajor::ASSIGNABLE_LEVEL)->where('is_active', true)->select('id'))->count();

        return $this->item('Đào tạo', 'backend.training-data.index', "{$this->number($total)} ngành, đã xác nhận và gắn nghề hết", array_filter([
            $total === 0 ? 'Chưa có ngành đào tạo nào' : null,
            $pending > 0 ? "{$this->number($pending)}/{$this->number($total)} ngành chưa xác nhận, chưa tính vào bảng cung – cầu" : null,
            $unchecked > 0 ? "{$this->number($unchecked)}/{$this->number($equipment()->count())} dòng thiết bị chưa xác nhận" : null,
            $unlinked > 0 ? "{$this->number($unlinked)}/{$this->number($total)} ngành chưa gắn nghề, không so được với nhu cầu" : null,
            $outdated > 0 ? "{$this->number($outdated)} ngành không còn trong danh mục đang hiệu lực" : null,
        ]));
    }

    private function item(string $stream, string $route, string $ok, array $warnings, array $query = []): array
    {
        return ['stream' => $stream, 'route' => $route, 'query' => $query, 'ok' => $ok, 'warnings' => array_values($warnings)];
    }

    private function number(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}

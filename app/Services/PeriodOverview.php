<?php

namespace App\Services;

use App\Enums\RecruitmentDemandStatus as DemandStatus;
use App\Enums\ReportingPeriodStatus as Status;
use App\Enums\TrainingDataStatus;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Support\ConfirmationTally;
use App\Support\OpenPeriodEstimate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Số liệu của trang Kỳ báo cáo, tính trên toàn tỉnh: kỳ đang mở đã thu được gì và còn thiếu gì, kỳ đã chốt có những số nào. */
class PeriodOverview
{
    public function __construct(private readonly CollectionProgress $progress, private readonly PeriodChecklist $checklist, private readonly PublishedFigures $published) {}

    /**
     * @return list<array{name: string, about: string, collected: string, submitted: int, expected: int, unit: string, stream: string, todo: list<string>, route: string, query: array<string, string>}>
     */
    public function open(ReportingPeriod $period): array
    {
        [$supply, $demand, $training] = $this->checklist->for($period);
        $demands = RecruitmentDemand::withoutTenant()->toBase()->where('period_id', $period->id)->where('status', '!=', DemandStatus::Cancelled)->selectRaw('COUNT(*) n, COALESCE(SUM(quantity), 0) people')->first();

        return [
            $this->row('Hồ sơ lao động', 'Ai đang làm việc, ai đang tìm việc', $this->people($period), 'wards', $this->progress->wards($period), 'xã', $supply),
            $this->row('Nhu cầu tuyển dụng', 'Doanh nghiệp cần tuyển nghề gì, bao nhiêu người', "{$this->number($demands->people)} người cần tuyển, {$this->number($demands->n)} dòng nhu cầu", 'demands', $this->progress->demands($period), 'doanh nghiệp', $demand),
            $this->row('Đào tạo', 'Cơ sở đào tạo dạy ngành gì, cho nghề nào', $this->number(TrainingOffering::withoutTenant()->where('period_id', $period->id)->count()) . ' ngành', 'training', $this->progress->training($period), 'cơ sở đào tạo', $training),
        ];
    }

    /**
     * Mọi kỳ cho bảng danh sách: việc cần làm xếp trước, rồi tới kỳ mới nhất. Số câu truy vấn không tăng theo số kỳ.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(User $user): Collection
    {
        $periods = ReportingPeriod::with(['submitter:id,name', 'approver:id,name'])->orderByDesc('starts_on')->orderByDesc('ends_on')->get();
        $locked  = $this->locked($periods->where('status', Status::Locked)->pluck('id'));
        $open    = $periods->where('status', '!=', Status::Locked)->pluck('id');
        $labor   = LaborProfile::counted(null)->toBase()->whereIn('period_id', $open)->groupBy('period_id')->selectRaw('period_id, COUNT(*) n')->pluck('n', 'period_id');
        $demand  = RecruitmentDemand::withoutTenant()->toBase()->whereIn('period_id', $open)->where('status', '!=', DemandStatus::Cancelled)
            ->groupBy('period_id')->selectRaw('period_id, SUM(quantity) n')->pluck('n', 'period_id');
        $majors  = TrainingOffering::withoutTenant()->toBase()->whereIn('period_id', $open)->where('status', TrainingDataStatus::Confirmed)
            ->groupBy('period_id')->selectRaw('period_id, COUNT(*) n')->pluck('n', 'period_id');
        [$submits, $approves] = [$user->can('reporting_period.submit'), $user->can('reporting_period.approve')];

        return $periods->toBase()->map(function (ReportingPeriod $period) use ($locked, $labor, $demand, $majors, $submits, $approves, $user) {
            $closed = $period->status === Status::Locked;
            $sums   = $closed ? $locked->get($period->id, []) : ['total' => (int) ($labor[$period->id] ?? 0), 'demand' => (int) ($demand[$period->id] ?? 0), 'offerings_confirmed' => (int) ($majors[$period->id] ?? 0)];
            $few     = ! $closed && $this->tooFew($sums['total']);
            $rounded = OpenPeriodEstimate::applies($period) && $sums['total'] > 0;
            $rounded && $sums['total'] = OpenPeriodEstimate::round($sums['total']);
            $task   = match ($period->status) {
                Status::Pending => $approves && $period->submitted_by !== $user->id ? 'Xét duyệt' : null,
                Status::Draft   => $submits ? 'Kiểm tra' : null,
                Status::Locked  => null,
            };

            return [
                'name'      => $period->name,
                'code'      => $period->code,
                'dates'     => $period->starts_on->format('d/m/Y') . ' – ' . $period->ends_on->format('d/m/Y'),
                'starts'    => $period->starts_on->toDateString(),
                'years'     => array_values(array_unique([$period->starts_on->year, $period->ends_on->year])),
                'status'    => $period->status->value,
                'label'     => $period->status->label(),
                'badge'     => $period->status->badgeClass(),
                'rank'      => match (true) { $task === 'Xét duyệt' => 0, $task !== null => 1, ! $closed => 2, default => 3 },
                'labor'     => $few ? null : ($sums['total'] ?? null),
                'few'       => $few ? "Dưới {$this->minimum()}" : ($rounded ? '≈ ' . $this->number($sums['total']) : null),
                'demand'    => $sums['demand'] ?? null,
                'majors'    => $sums['offerings_confirmed'] ?? null,
                'note'      => $closed ? "Duyệt ngày {$period->locked_at?->format('d/m/Y')}" : $this->note($period),
                'returned'  => $period->returned_at ? "Bị trả lại: {$period->returned_reason}" : null,
                'action'    => $task ?? 'Xem',
                'primary'   => $task !== null,
                'url'       => route('backend.reporting-periods.show', $period),
            ];
        })->sortBy([['rank', 'asc'], ['starts', 'desc']])->values();
    }

    /** Một câu cho biết kỳ đang tới đâu; cần nạp sẵn submitter và approver. */
    public function note(ReportingPeriod $period): string
    {
        $today = today();

        return match (true) {
            $period->status === Status::Locked  => ($period->approver?->name ?? 'Không rõ ai') . " duyệt ngày {$period->locked_at?->format('d/m/Y')}, " . ($period->submitter?->name ?? 'không rõ ai') . ' gửi',
            $period->status === Status::Pending => ($period->submitter?->name ?? 'Không rõ ai') . " gửi duyệt ngày {$period->submitted_at?->format('d/m/Y')}, tạm khóa nhập số liệu",
            $period->ends_on->lt($today)        => "Đã hết kỳ {$this->number($period->ends_on->diffInDays($today))} ngày, chưa gửi duyệt",
            $period->starts_on->gt($today)      => "Bắt đầu sau {$this->number($today->diffInDays($period->starts_on))} ngày, đã nhập được số liệu",
            default                             => "Còn {$this->number($today->diffInDays($period->ends_on))} ngày là hết kỳ",
        };
    }

    /**
     * Số toàn tỉnh đã công bố của kỳ đã chốt, gồm đính chính đã duyệt; null là kỳ chốt trước khi hệ thống lưu số đó.
     *
     * @param  Collection<int, string>  $periodIds
     * @return Collection<string, array<string, int|null>> id kỳ => [total, demand, offerings_confirmed]
     */
    public function locked(Collection $periodIds): Collection
    {
        return $this->published->many($periodIds, ReportingPeriodSnapshot::PROVINCE, 'summary')->map(fn ($cells) => $cells->pluck('value', 'item_key')->all());
    }

    /**
     * Các kỳ hay dùng của năm nay và năm sau chưa được lập, để không phải tự gõ mã và ngày.
     *
     * @return list<array{code: string, name: string, starts_on: string, ends_on: string}>
     */
    public function presets(): array
    {
        $taken   = DB::table('reporting_periods')->get(['code', 'starts_on', 'ends_on']);
        $presets = [];
        foreach ([today()->year, today()->year + 1] as $year) {
            foreach (['I' => 1, 'II' => 4, 'III' => 7, 'IV' => 10] as $quarter => $month) {
                $presets[] = $this->preset("{$year}-Q" . intdiv($month + 2, 3), "Quý {$quarter} năm {$year}", $year, $month, 3);
            }
            $presets[] = $this->preset("{$year}-6T1", "6 tháng đầu năm {$year}", $year, 1, 6);
            $presets[] = $this->preset("{$year}-6T2", "6 tháng cuối năm {$year}", $year, 7, 6);
            $presets[] = $this->preset((string) $year, "Năm {$year}", $year, 1, 12);
        }

        return array_values(array_filter($presets, fn ($item) => ! $taken->contains(
            fn ($old) => $old->code === $item['code'] || (str_starts_with($old->starts_on, $item['starts_on']) && str_starts_with($old->ends_on, $item['ends_on'])))));
    }

    private function preset(string $code, string $name, int $year, int $month, int $months): array
    {
        $start = today()->setDate($year, $month, 1);

        return ['code' => $code, 'name' => $name, 'starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addMonths($months)->subDay()->toDateString()];
    }

    private function row(string $name, string $about, string $collected, string $stream, Collection $units, string $unit, array $check): array
    {
        return [
            'name' => $name, 'about' => $about, 'collected' => $collected, 'stream' => $stream, 'unit' => $unit,
            'submitted' => $units->where('state', '!=', CollectionProgress::MISSING)->count(), 'expected' => $units->count(),
            'todo' => $check['warnings'], 'route' => $check['route'], 'query' => $check['query'],
        ];
    }

    /** Chỉ đếm người còn đồng ý, đúng như bảng tổng hợp; luôn nêu cả số chờ xác nhận. Ít người quá thì không nêu số. */
    private function people(ReportingPeriod $period): string
    {
        return ConfirmationTally::of(LaborProfile::visibleTo(null), $period)->outside($period);
    }

    private function tooFew(int $n): bool
    {
        return $n > 0 && $n < $this->minimum();
    }

    private function minimum(): int
    {
        return (int) config('reporting.min_cell_size');
    }

    private function number(int|float|string $n): string
    {
        return number_format((int) $n, 0, ',', '.');
    }
}

<?php

namespace App\Services;

use App\Enums\ExchangeStatus as Status;
use App\Enums\TrainingOrderType;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Theo từng nghề cấp 4 của toàn tỉnh: còn thiếu bao nhiêu, đã đặt, cơ sở đã nhận, đã đào tạo. Phần thiếu lấy từ bảng So khớp
 * theo nghề nên đã ẩn nhóm ít người; null nghĩa là không công bố. Số trong đơn là số các bên tự khai, không phải số đếm người lao động.
 */
class TrainingOrderProgress
{
    public function __construct(private readonly SupplyDemandReport $report) {}

    /**
     * @param  array|null  $report  số toàn tỉnh của kỳ nếu nơi gọi đã tính sẵn
     * @return array{known: bool, rows: list<array{key: string, name: string, shortage: ?int, ordered: int, taken: int, trained: int, remaining: ?int, state: string}>}
     */
    public function forPeriod(ReportingPeriod $period, ?array $report = null): array
    {
        $matches = ($report ?? $this->report->forPeriod($period, null))['matches'];
        $gaps    = array_column($matches ?? [], null, 'key');
        $orders  = TrainingOrder::where('training_orders.period_id', $period->id)->whereIn('training_orders.status', Status::COUNTED)
            ->ofType(TrainingOrderType::Recruitment)->join('job_categories', 'job_categories.id', '=', 'training_orders.job_category_id')->groupByRaw('LEFT(job_categories.code, 4)')
            ->selectRaw('LEFT(job_categories.code, 4) k, SUM(quantity) ordered, SUM(CASE WHEN training_orders.status <> ? THEN quantity ELSE 0 END) taken,
                SUM(CASE WHEN training_orders.status IN (?, ?) THEN quantity ELSE 0 END) running, SUM(COALESCE(trained_quantity, 0)) trained', [Status::Sent->value, Status::Accepted->value, Status::InProgress->value])
            ->toBase()->get()->keyBy('k');
        $names = JobCategory::where('level_depth', 4)->whereIn('code', $orders->keys()->map(strval(...)))->pluck('name', 'code');

        $rows = [];
        foreach (array_map(strval(...), array_keys($gaps + $orders->all())) as $key) {
            $order = $orders[$key] ?? null;
            // Kỳ có số so khớp mà nghề không có trong bảng nghĩa là nghề đó không còn nhu cầu.
            $gap      = isset($gaps[$key]) ? $gaps[$key]['gap'] : ($matches === null ? null : 0);
            $shortage = $gap === null ? null : max(0, $gap);
            if ($shortage === 0 && ! $order) {
                continue;
            }
            $trained   = (int) $order?->trained;
            $remaining = $shortage === null ? null : max(0, $shortage - $trained);
            $rows[]    = [
                'key'  => $key, 'name' => $gaps[$key]['name'] ?? $names[$key] ?? $key,
                'shortage' => $shortage, 'ordered' => (int) $order?->ordered, 'taken' => (int) $order?->taken, 'trained' => $trained, 'remaining' => $remaining,
                'state' => match (true) {
                    $remaining === 0                              => 'enough',
                    ! $order                                      => 'unordered',
                    (int) $order->ordered > (int) $order->taken   => 'waiting',
                    (int) $order->running > 0                     => 'running',
                    default                                       => 'finished',
                },
            ];
        }
        usort($rows, fn ($a, $b) => [$a['remaining'] === null, -$a['remaining'], $a['key']] <=> [$b['remaining'] === null, -$b['remaining'], $b['key']]);

        return ['known' => $matches !== null, 'rows' => $rows];
    }
}

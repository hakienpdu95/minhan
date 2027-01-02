<?php

namespace App\Services;

use App\Models\DataSource;
use App\Models\Indicator;
use App\Models\IndicatorValue;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Support\IndicatorFormulas;
use App\Enums\IndicatorCalculation;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/** Lưu chỉ số lúc chốt kỳ, và ghi nhận phê duyệt công thức. */
class IndicatorRecorder
{
    /** Nguồn của giá trị do hệ thống tự tính, để phân biệt với giá trị nhập từ văn bản. */
    public const SOURCE = 'HE-THONG';

    public function __construct(private readonly IndicatorCalculator $calculator) {}

    /** Gọi trong giao dịch chốt kỳ, trước khi đổi trạng thái: chốt rồi thì CSDL chặn cả việc thêm số. */
    public function record(ReportingPeriod $period): void
    {
        $province = config('reporting.province_code') ?? throw new DomainException('Chưa khai mã tỉnh triển khai (REPORTING_PROVINCE_CODE) nên chưa lưu được chỉ số của kỳ. Báo quản trị hệ thống khai rồi chốt lại.');
        $source     = DataSource::where('code', self::SOURCE)->value('id');
        $indicators = Indicator::whereIn('code', IndicatorFormulas::codes())->pluck('id', 'code');
        if ($source === null || $indicators->count() !== count(IndicatorFormulas::codes())) {
            throw new DomainException('Danh mục chỉ tiêu hoặc nguồn dữ liệu chưa đủ nên chưa lưu được chỉ số. Báo quản trị hệ thống nạp lại danh mục tham chiếu.');
        }
        // Kỳ bị trả lại rồi chốt lại thì chưa có dòng nào, vì chỉ lưu ở lần chốt.
        foreach ($this->calculator->compute($period) as $row) {
            IndicatorValue::create([...array_diff_key((array) $row, ['code' => true]), 'indicator_id' => $indicators[$row->code], 'period_id' => $period->id,
                'province_code' => $province, 'data_source_id' => $source]);
        }
    }

    /** Ghi nhận văn bản phê duyệt đúng công thức hệ thống đang chạy. Chỉ áp dụng cho kỳ chốt từ sau lúc này; kỳ đã chốt giữ trạng thái cũ. */
    public function approve(Indicator $indicator, string $reference, User $actor): void
    {
        $formula = IndicatorFormulas::find($indicator->code) ?? throw new DomainException('Hệ thống chưa có công thức cho chỉ số này.');
        DB::transaction(function () use ($indicator, $formula, $reference, $actor) {
            $fresh = Indicator::whereKey($indicator->id)->lockForUpdate()->firstOrFail();
            $fresh->approveFormula(IndicatorCalculation::Ratio, $actor, $reference, $formula['numerator'], $formula['denominator'], (string) $formula['multiplier']);
            ActivityLogger::record('reporting', 'indicator.formula_approved', $fresh, ['actor_id' => $actor->id, 'code' => $fresh->code, 'approval_ref' => trim($reference)]);
        });
    }
}

<?php

namespace App\Support;

use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kỳ báo cáo đang làm, dùng chung cho mọi trang của quy trình thu thập. Chọn kỳ ở một trang thì các trang khác theo kỳ đó.
 * Chỉ quyết định trang hiện số của kỳ nào; biểu mẫu ghi dữ liệu luôn gửi kèm period_id của chính nó.
 */
final class CurrentPeriod
{
    private const KEY = 'reporting_period_id';

    /** @return Collection<int, ReportingPeriod> mới nhất trước, đọc một lần cho mỗi yêu cầu */
    public static function all(): Collection
    {
        $request = request();
        if (! $request->attributes->has(self::KEY)) {
            $request->attributes->set(self::KEY, ReportingPeriod::orderByDesc('starts_on')->get());
        }

        return $request->attributes->get(self::KEY);
    }

    /** Thứ tự: kỳ trên đường dẫn, kỳ đã chọn trước đó, kỳ đang nhập đã bắt đầu gần nhất, kỳ đang nhập sắp tới, kỳ mới nhất. */
    public static function get(): ?ReportingPeriod
    {
        $route = request()->route('period');
        $id    = $route instanceof ReportingPeriod ? $route->id : request()->query('period');
        if (is_string($id) && Str::isUuid($id)) {
            $period = self::all()->firstWhere('id', $id) ?? abort(404);
            self::remember($period->id);

            return $period;
        }

        $drafts = self::all()->where('status', ReportingPeriodStatus::Draft);

        // Kỳ lập sẵn cho năm sau không được giành chỗ của kỳ đang thu thập.
        return self::all()->firstWhere('id', session(self::KEY))
            ?? $drafts->first(fn (ReportingPeriod $period) => $period->starts_on->lte(today()))
            ?? $drafts->last()
            ?? self::all()->first();
    }

    public static function remember(?string $id): void
    {
        session([self::KEY => $id]);
    }
}

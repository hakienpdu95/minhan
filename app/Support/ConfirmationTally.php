<?php

namespace App\Support;

use App\Enums\LaborProfileStatus;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use Illuminate\Database\Eloquent\Builder;

/** Câu "Đã xác nhận: X / Tổng đã nhập: Y (Z chờ xác nhận)", luôn đi kèm số tổng hợp để người đọc biết số còn thiếu. */
final class ConfirmationTally
{
    private function __construct(public readonly int $confirmed, public readonly int $entered) {}

    /** @param  Builder<LaborProfile>  $query  hồ sơ người xem được xem */
    public static function of(Builder $query, ReportingPeriod $period): self
    {
        $row = $query->onePerPerson()->where('labor_profiles.period_id', $period->id)->toBase()
            ->selectRaw('COUNT(*) entered, COALESCE(SUM(labor_profiles.status = ?), 0) confirmed', [LaborProfileStatus::Confirmed->value])->first();

        return new self((int) $row->confirmed, (int) $row->entered);
    }

    /** Câu cho nơi công bố số tổng hợp. Kỳ đã chốt chỉ đọc số đã lưu; null khi kỳ chốt trước khi có bước xác nhận hoặc số bị ẩn. */
    public static function published(ReportingPeriod $period, array $report, ?string $organizationId): ?string
    {
        if (! $report['frozen']) {
            return self::of(LaborProfile::visibleTo($organizationId), $period)->sentence(mask: true);
        }

        return $report['entered'] === null || $report['total'] === null ? null : (new self($report['total'], $report['entered']))->sentence(mask: true);
    }

    public function pending(): int
    {
        return $this->entered - $this->confirmed;
    }

    /** $mask: nơi công bố cho người không được xem hồ sơ thì ẩn số quá nhỏ, kể cả số suy ra được bằng phép trừ. */
    public function sentence(bool $mask = false): string
    {
        $few  = config('reporting.min_cell_size');
        $tiny = fn (int $n) => $mask && $n > 0 && $n < $few;
        $text = fn (int $n) => number_format($n, 0, ',', '.');
        if ($tiny($this->entered)) {
            return "Tổng đã nhập: dưới {$few}";
        }
        if ($tiny($this->confirmed) || $tiny($this->pending())) {
            return "Tổng đã nhập: {$text($this->entered)}, " . ($tiny($this->confirmed) ? "đã xác nhận dưới {$few}" : "còn dưới {$few} chờ xác nhận");
        }

        return "Đã xác nhận: {$text($this->confirmed)} / Tổng đã nhập: {$text($this->entered)} ({$text($this->pending())} chờ xác nhận)";
    }
}

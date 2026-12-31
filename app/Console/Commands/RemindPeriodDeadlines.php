<?php

namespace App\Console\Commands;

use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;
use App\Services\PeriodNotifier;
use Illuminate\Console\Command;

/** Nhắc đơn vị chưa nộp khi kỳ sắp tới hạn. Lịch chạy mỗi ngày một lần nên mỗi mốc chỉ nhắc một lần. */
class RemindPeriodDeadlines extends Command
{
    protected $signature = 'periods:remind-deadlines';

    protected $description = 'Nhắc các đơn vị chưa nộp số liệu khi kỳ sắp tới hạn';

    public function handle(PeriodNotifier $notifier): int
    {
        foreach (config('reporting.remind_days_before') as $days) {
            foreach (ReportingPeriod::where('status', ReportingPeriodStatus::Draft)->whereDate('due_on', today()->addDays($days))->get() as $period) {
                $this->info("Kỳ {$period->code}: nhắc {$notifier->dueSoon($period, $days)} tài khoản.");
            }
        }

        return self::SUCCESS;
    }
}

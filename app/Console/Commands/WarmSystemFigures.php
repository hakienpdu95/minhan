<?php

namespace App\Console\Commands;

use App\Services\SystemFigures;
use Illuminate\Console\Command;

/** Tính trước số toàn hệ thống của kỳ chưa chốt, để người mở trang Chỉ số, Cung – cầu, Điều hành không phải chờ. */
class WarmSystemFigures extends Command
{
    protected $signature = 'figures:warm';

    protected $description = 'Tính trước số toàn hệ thống của các kỳ chưa chốt (chạy tự động 10 phút một lần)';

    public function handle(SystemFigures $figures): int
    {
        $this->info("Đã tính xong số của {$figures->warm()} kỳ chưa chốt.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\IdentityEraser;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

class EraseWithdrawnIdentities extends Command
{
    protected $signature = 'identity:erase-withdrawn
        {--dry-run : Chỉ đếm, không xóa gì}
        {--days= : Thử với số ngày chờ khác, chỉ dùng kèm --dry-run}';

    protected $description = 'Xóa họ tên, số định danh của người đã rút toàn bộ đồng ý quá số ngày chờ (mặc định tắt)';

    public function handle(IdentityEraser $eraser): int
    {
        $dryRun = (bool) $this->option('dry-run');
        try {
            if ($this->option('days') !== null && ! $dryRun) {
                throw new DomainException('--days chỉ dùng kèm --dry-run. Số ngày chờ khi xóa thật lấy từ cấu hình.');
            }
            $days = $this->option('days') !== null ? IdentityEraser::assertDays($this->option('days')) : IdentityEraser::waitingDays();
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($days === null) {
            $this->info('Tính năng xóa danh tính đang tắt (chưa đặt IDENTITY_ERASE_AFTER_DAYS). Muốn xem trước: --dry-run --days=30');

            return self::SUCCESS;
        }

        $skipped = $eraser->skippedCount($days);
        if ($dryRun) {
            $this->info("Chờ {$days} ngày: {$eraser->due($days)->count()} người sẽ bị xóa danh tính, {$skipped} người bỏ qua vì có tài khoản hoặc còn dữ liệu ở phần khác. Chưa xóa gì.");

            return self::SUCCESS;
        }

        // Mỗi người một giao dịch: một người lỗi không chặn những người khác.
        [$erased, $failed] = [0, 0];
        $eraser->due($days)->select('id')->chunkById(200, function ($people) use ($eraser, $days, &$erased, &$failed) {
            foreach ($people as $person) {
                try {
                    $erased += (int) $eraser->erase($person->id, $days);
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                }
            }
        });
        $this->info("Đã xóa danh tính {$erased} người, bỏ qua {$skipped} người vì có tài khoản hoặc còn dữ liệu ở phần khác.");
        if ($failed > 0) {
            $this->error("{$failed} người chưa xóa được, xem nhật ký lỗi.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

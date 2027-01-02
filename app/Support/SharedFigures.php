<?php

namespace App\Support;

use App\Enums\ReportingPeriodStatus;
use App\Models\ReportingPeriod;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Số toàn hệ thống của kỳ chưa chốt, chỉ để xem: một người tính, những người mở trang trong cùng phút dùng chung. Không có lớp này thì 50 người mở
 * trang cùng lúc là 50 lần đọc lại mọi hồ sơ. Chỉ lưu số đã làm tròn và ẩn nhóm nhỏ. Không dùng cho việc ghi: đặt đơn, chốt kỳ phải tính từ hồ sơ.
 */
final class SharedFigures
{
    /** Người mở đầu tiên đang tính thì người khác chờ tối đa bấy nhiêu giây. */
    private const WAIT = 50;

    /**
     * @param  Collection<int, ReportingPeriod>|ReportingPeriod  $periods  mọi kỳ góp số vào trang
     * @param  Closure(): array  $compute  chỉ trả về mảng và giá trị đơn, bộ đệm không lưu đối tượng
     * @return array{data: array, at: ?string} at = giờ tính, null khi vừa tính trực tiếp
     */
    public static function remember(string $page, Collection|ReportingPeriod $periods, Closure $compute): array
    {
        $periods = $periods instanceof ReportingPeriod ? collect([$periods]) : $periods;
        $seconds = (int) config('reporting.shared_seconds');
        if ($seconds <= 0 || $periods->every(fn (ReportingPeriod $period) => $period->status === ReportingPeriodStatus::Locked)) {
            return ['data' => $compute(), 'at' => null];
        }

        // Kỳ đổi trạng thái hoặc đổi cách làm tròn, cách ẩn thì không dùng lại số cũ.
        $key   = "so-chung:{$page}:" . md5(json_encode([$periods->map(fn ($period) => [$period->id, $period->status, (string) $period->updated_at]), config('reporting')]));
        $fresh = fn (?array $kept) => $kept !== null && $kept['made'] > now()->getTimestamp() - $seconds;
        $until = now()->getTimestamp() + self::WAIT;
        while (! $fresh($kept = Cache::get($key))) {
            $lock = Cache::lock("{$key}:tinh", 120);
            if (self::take($lock)) {
                try {
                    $kept = Cache::get($key); // người trước có thể vừa tính xong
                    if (! $fresh($kept)) {
                        $kept = ['data' => $compute(), 'made' => now()->getTimestamp()];
                        Cache::put($key, $kept, $seconds * 5);
                    }
                } finally {
                    rescue(fn () => $lock->release()); // không nhả được thì khóa tự hết hạn, số đã tính vẫn dùng được
                }
                break;
            }
            if ($kept !== null) {
                break; // đang có người tính lại, tạm dùng số của phút trước
            }
            abort_if(now()->getTimestamp() >= $until, 503, 'Máy chủ đang tính số liệu cho nhiều người. Mở lại trang sau ít phút.');
            Sleep::for(random_int(300, 700))->milliseconds();
        }

        return self::read($kept);
    }

    /** Nhiều người xin khóa cùng lúc, CSDL có thể báo khóa chéo: coi như chưa xin được. */
    private static function take(Lock $lock): bool
    {
        try {
            return $lock->get();
        } catch (QueryException $e) {
            return ($e->errorInfo[1] ?? null) === 1213 ? false : throw $e;
        }
    }

    private static function read(array $kept): array
    {
        return ['data' => $kept['data'], 'at' => now()->setTimestamp($kept['made'])->format('H:i')];
    }

    /** Câu số chờ xác nhận, kèm giờ tính. */
    public static function stamp(?string $tally, ?string $at): ?string
    {
        return $tally === null || $at === null ? $tally : "{$tally}. Số tính lúc {$at}";
    }
}

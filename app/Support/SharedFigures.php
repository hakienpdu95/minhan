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
 * Số toàn hệ thống của kỳ chưa chốt, chỉ để xem, dùng chung cho mọi người được xem số toàn hệ thống. Quá hạn thì người mở trang vẫn thấy ngay số cũ kèm
 * giờ tính, máy chủ tính lại sau khi đã trả trang và mỗi lúc chỉ một lượt tính; lệnh figures:warm tính trước theo lịch.
 *
 * Chỉ lưu số đã làm tròn và ẩn nhóm nhỏ, giống nhau với mọi vai. Số thật của một đơn vị và số tùy người xem không được đưa vào đây: khóa bộ đệm không có
 * đơn vị hay vai trò. Cũng không dùng cho việc ghi: đặt đơn, chốt kỳ phải tính từ hồ sơ.
 */
final class SharedFigures
{
    /** Chưa có số nào mà người khác đang tính thì chờ tối đa bấy nhiêu giây. */
    private const WAIT = 50;

    /** Số cũ hơn bấy nhiêu giây thì không đưa ra nữa, người mở trang chờ tính lại. */
    private const KEEP = 1800;

    /**
     * @param  Collection<int, ReportingPeriod>|ReportingPeriod  $periods  mọi kỳ góp số vào trang
     * @param  Closure(): array  $compute  chỉ trả về mảng và giá trị đơn, bộ đệm không lưu đối tượng
     * @param  string  $mark  dấu của dữ liệu gốc; khác dấu lúc tính thì coi là quá hạn ngay
     * @return array{data: array, at: ?string} at = giờ tính, null khi vừa tính trực tiếp
     */
    public static function remember(string $page, Collection|ReportingPeriod $periods, Closure $compute, string $mark = ''): array
    {
        $periods = $periods instanceof ReportingPeriod ? collect([$periods]) : $periods;
        $compute = fn () => BatchMemo::during($compute); // trong một lượt tính, hồ sơ chỉ đọc một lần
        if (! self::applies($periods)) {
            return ['data' => $compute(), 'at' => null];
        }

        $key  = self::key($page, $periods);
        $kept = Cache::get($key);
        if ($kept !== null && $kept['made'] > now()->getTimestamp() - self::KEEP) {
            self::isFresh($kept, $mark) || defer(fn () => self::refresh($key, $compute, $mark), $key);

            return self::read($kept);
        }
        $until = now()->getTimestamp() + self::WAIT;
        while (($kept = self::refresh($key, $compute, $mark)) === null) {
            abort_if(now()->getTimestamp() >= $until, 503, 'Máy chủ đang tính số liệu cho nhiều người. Mở lại trang sau ít phút.');
            Sleep::for(random_int(300, 700))->milliseconds();
        }

        return self::read($kept);
    }

    /** Tính lại nếu quá hạn và chưa ai đang tính. null = đang có người tính mà chưa có số để dùng. */
    private static function refresh(string $key, Closure $compute, string $mark): ?array
    {
        $usable = fn () => self::isFresh($kept = Cache::get($key), $mark) ? $kept : null;
        $kept   = $usable();
        if ($kept !== null) {
            return $kept;
        }
        $lock = Cache::lock("{$key}:tinh", 120);
        if (! self::take($lock)) {
            return null;
        }
        try {
            $kept = $usable(); // người trước có thể vừa tính xong
            if ($kept === null) {
                $kept = ['data' => $compute(), 'made' => now()->getTimestamp(), 'mark' => $mark];
                Cache::put($key, $kept, self::KEEP);
            }

            return $kept;
        } finally {
            rescue(fn () => $lock->release()); // không nhả được thì khóa tự hết hạn, số đã tính vẫn dùng được
        }
    }

    /** @param  Collection<int, ReportingPeriod>  $periods */
    private static function applies(Collection $periods): bool
    {
        return (int) config('reporting.shared_seconds') > 0 && $periods->contains(fn (ReportingPeriod $period) => $period->status !== ReportingPeriodStatus::Locked);
    }

    /** Kỳ đổi trạng thái hoặc đổi cách làm tròn, cách ẩn thì sang khóa khác, không dùng lại số cũ. */
    private static function key(string $page, Collection $periods): string
    {
        return "so-toan-he-thong:{$page}:" . md5(json_encode([$periods->map(fn ($period) => [$period->id, $period->status, (string) $period->updated_at])->values(), config('reporting')]));
    }

    private static function isFresh(?array $kept, string $mark): bool
    {
        return $kept !== null && $kept['mark'] === $mark && $kept['made'] > now()->getTimestamp() - (int) config('reporting.shared_seconds');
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

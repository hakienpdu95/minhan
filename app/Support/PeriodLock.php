<?php

namespace App\Support;

use App\Models\ReportingPeriod;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Khóa khi ghi số liệu của kỳ. Người nhập giữ khóa chia sẻ trên dòng kỳ nên không chặn nhau; gửi duyệt, chốt, nộp phần của đơn vị và đặt đơn
 * đào tạo vẫn khóa độc quyền dòng đó (lockForUpdate), nên phải chờ mọi lượt ghi đang chạy xong và không lượt nào lọt vào sau.
 */
final class PeriodLock
{
    /** Chờ lượt trước của cùng đơn vị tối đa bấy nhiêu giây. */
    public const WAIT = 10;

    /** Test đặt ngắn lại để không phải chờ. */
    public static int $wait = self::WAIT;

    /** Gọi trong giao dịch, trước mọi câu đọc khác: đọc trước thì sẽ thấy dữ liệu cũ. */
    public static function forWriting(string $periodId): ReportingPeriod
    {
        $period = ReportingPeriod::whereKey($periodId)->sharedLock()->firstOrFail();
        $period->assertEditable();

        return $period;
    }

    /**
     * Thao tác hàng loạt: mỗi lúc một lượt cho một cặp (kỳ, đơn vị); đơn vị khác chạy song song. Khóa nằm ngoài giao dịch để lượt sau chỉ bắt đầu
     * khi lượt trước đã lưu xong. Gặp khóa chéo thì chạy lại, tối đa 3 lần.
     *
     * @param  string  $unit  id đơn vị, kèm mã xã khi người làm chỉ phụ trách một số xã
     */
    public static function forUnit(string $periodId, string $unit, Closure $action): mixed
    {
        $name = 'ky-don-vi:' . md5(DB::getDatabaseName() . "|{$periodId}|{$unit}");
        if (! DB::selectOne('SELECT GET_LOCK(?, ?) ok', [$name, self::$wait])->ok) {
            throw new DomainException('Đơn vị đang có một lượt chép hoặc xác nhận khác chạy dở. Chờ một chút rồi bấm lại.');
        }
        try {
            return DB::transaction(fn () => $action(self::forWriting($periodId)), 3);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) ok', [$name]);
        }
    }
}

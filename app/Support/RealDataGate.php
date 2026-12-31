<?php

namespace App\Support;

use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Rào chắn dữ liệu thật của người lao động. Đang ĐÓNG: chỉ nhận số định danh giả lập.
 *
 * "Giả lập" được suy ra từ chính con số, không dựa vào khai báo của người nhập: 3 số đầu của số định danh
 * là mã nơi sinh (999 không tồn tại), số thứ tư là giới tính + thế kỷ (9 = nữ sinh sau năm 2300).
 *
 * Điều kiện mở: docs/phan-he-ky-bao-cao-ho-so-lao-dong-v1.md, gồm cả xác nhận pháp chế cho việc số đã chốt giữ
 * nguyên người rút đồng ý sau đó, và mẫu đồng ý đã nêu trình độ, BHXH, nhu cầu học nghề. Mở gồm hai việc, cố ý không có biến .env:
 * bỏ lời gọi assertAllowed() ở PersonIdentifier/LaborProfile và viết migration gỡ hai ràng buộc
 * CHECK *_synthetic_only trong CSDL. Bảng candidates chưa có cột danh tính: mở cho người thật là việc thiết kế riêng, không chỉ gỡ CHECK.
 */
final class RealDataGate
{
    public const SYNTHETIC_PREFIX = '9999';

    public static function isSynthetic(string $nationalId): bool
    {
        return str_starts_with($nationalId, self::SYNTHETIC_PREFIX);
    }

    /** Cờ của dữ liệu Bản sao số: chỉ là giả lập khi cả người và đơn vị gốc đều là giả lập. */
    public static function fromOrigin(string $personId, string $organizationId): bool
    {
        return DB::table('persons')->where('id', $personId)->where('is_synthetic', true)->exists()
            && DB::table('organizations')->where('id', $organizationId)->where('is_synthetic', true)->exists();
    }

    /** Mọi đơn vị nêu ra đều là đơn vị giả lập. */
    public static function organizationsAreSynthetic(string ...$organizationIds): bool
    {
        return DB::table('organizations')->whereIn('id', $organizationIds)->where('is_synthetic', true)->count() === count(array_unique($organizationIds));
    }

    public static function assertAllowed(bool $isSynthetic): void
    {
        if (! $isSynthetic) {
            throw new DomainException(
                'Hệ thống chưa được phép nhận dữ liệu thật của người lao động: rào chắn chưa được mở.',
            );
        }
    }
}

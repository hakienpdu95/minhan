<?php

namespace Modules\Export\Enums;

enum ExportRequestStatus: string
{
    case Requested  = 'requested';
    case Approved   = 'approved';
    case Rejected   = 'rejected';
    case Generating = 'generating';
    case Ready      = 'ready';
    case Downloaded = 'downloaded';
    case Expired    = 'expired';
    case Failed     = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Requested  => 'Chờ phê duyệt',
            self::Approved   => 'Đã phê duyệt',
            self::Rejected   => 'Bị từ chối',
            self::Generating => 'Đang tạo file',
            self::Ready      => 'Sẵn sàng tải',
            self::Downloaded => 'Đã tải',
            self::Expired     => 'Hết hạn',
            self::Failed      => 'Lỗi tạo file',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Requested          => 'badge-warning',
            self::Approved, self::Generating => 'badge-info',
            self::Ready, self::Downloaded    => 'badge-success',
            self::Rejected, self::Expired, self::Failed => 'badge-error',
        };
    }
}

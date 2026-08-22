<?php

namespace Modules\RoleProfile\Enums;

enum JobPositionSectorType: string
{
    case PublicSector  = 'public_sector';
    case PrivateSector = 'private_sector';
    case Common        = 'common';

    public function label(): string
    {
        return match ($this) {
            self::PublicSector  => 'Khối Nhà nước (Ngạch/bậc)',
            self::PrivateSector => 'Khối Tư nhân',
            self::Common        => 'Dùng chung',
        };
    }
}

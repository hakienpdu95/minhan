<?php

namespace Modules\Export\Policies;

use App\Enums\PermissionEnum;
use App\Models\User;
use Modules\Export\Models\ExportRequest;

class ExportRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionEnum::EXPORT_REQUEST_VIEW->value);
    }

    public function view(User $user, ExportRequest $exportRequest): bool
    {
        // Người yêu cầu luôn xem được request của mình (để theo dõi/tải file),
        // dù không có quyền EXPORT_REQUEST_VIEW (quyền đó là để xem TOÀN BỘ register).
        return $user->can(PermissionEnum::EXPORT_REQUEST_VIEW->value)
            || (int) $exportRequest->requested_by === $user->id;
    }

    public function approve(User $user, ExportRequest $exportRequest): bool
    {
        return $user->can(PermissionEnum::EXPORT_REQUEST_APPROVE->value);
    }
}

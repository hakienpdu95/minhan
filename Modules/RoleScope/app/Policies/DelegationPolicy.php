<?php

namespace Modules\RoleScope\Policies;

use App\Models\User;
use Modules\RoleScope\Models\Delegation;

class DelegationPolicy
{
    public function viewAny(User $user): bool
    {
        // Mọi user đã xác thực xem được delegation của chính mình (index() lọc theo
        // delegator_id/delegatee_id cho non-admin) — không cần role đặc biệt.
        return true;
    }

    public function view(User $user, Delegation $delegation): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin', 'hr', 'ceo'])
            || $user->id === $delegation->delegator_id
            || $user->id === $delegation->delegatee_id;
    }

    public function create(User $user): bool
    {
        // Bất kỳ user đã xác thực đều có thể ỦY QUYỀN CỦA CHÍNH MÌNH — validate
        // "chỉ delegate quyền đang có" nằm ở CreateDelegationAction, không ở Policy.
        return true;
    }

    public function update(User $user, Delegation $delegation): bool
    {
        return $user->id === $delegation->delegator_id || $user->hasAnyRole(['super-admin', 'system_admin']);
    }
}

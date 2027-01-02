<?php

namespace Modules\User\Http\Resources;

use App\Enums\AccountLifecycleStatus;
use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\User\Support\SystemRoles;

class UserListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $roles    = SystemRoles::of($this->resource);
        $roleEnum = RoleEnum::tryFrom($roles[0] ?? '');
        $labels   = array_map(fn (string $name) => RoleEnum::tryFrom($name)?->label() ?? $name, $roles);

        return [
            'id'                => $this->id,
            'name'              => $this->name,
            'email'             => $this->email,
            'department'        => $this->organizationMembership?->department,
            'avatar_url'        => 'https://api.dicebear.com/9.x/initials/svg?seed=' . urlencode($this->name)
                                    . '&backgroundColor=6366f1&fontFamily=Arial&fontSize=40&fontWeight=700',

            'organization_id'   => $this->organization_id,
            'organization_name' => $this->organization?->name,

            'role'              => $roles[0] ?? null,
            'role_label'        => $labels === [] ? '—' : implode(', ', $labels),
            'role_badge'        => $roleEnum?->badgeClass() ?? 'badge-ghost',

            'is_active'         => $this->status === AccountLifecycleStatus::Active,
            'status_label'      => $this->status === AccountLifecycleStatus::Active ? 'Hoạt động' : 'Vô hiệu',
            'status_badge'      => $this->status === AccountLifecycleStatus::Active ? 'badge-success' : 'badge-ghost',

            'can_delete'        => $request->user()?->id !== $this->id,

            'created_at'        => $this->created_at?->format('d/m/Y'),

            'edit_url'          => route('backend.users.edit',    $this->resource),
            'delete_url'        => route('backend.users.destroy', $this->resource),
        ];
    }
}

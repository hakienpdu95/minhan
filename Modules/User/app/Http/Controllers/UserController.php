<?php

namespace Modules\User\Http\Controllers;

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\IndustrialZone;
use App\Exceptions\IdentityLookupException;
use App\Models\User;
use App\Models\Province;
use App\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Organization\Enums\MemberRole;
use Modules\Organization\Models\Organization;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\User\Actions\DestroyUserAction;
use Modules\User\Actions\StoreUserAction;
use Modules\User\Actions\UpdateUserAction;
use Modules\User\Data\StoreUserData;
use Modules\User\Data\UpdateUserData;
use Modules\User\Support\SystemRoles;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $isAdmin   = $request->user()->can(P::IAM_FULL->value);
        $canEdit   = $request->user()->can('create', User::class);
        $canDelete = $isAdmin;

        $countQuery = User::query();
        if (! $isAdmin) {
            $countQuery->where('organization_id', $request->user()->organization_id);
        }

        $counts = $countQuery->selectRaw(
            "COUNT(*) as total_all,
             SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as total_active,
             SUM(CASE WHEN status != 'active' THEN 1 ELSE 0 END) as total_inactive"
        )->first();

        $roles = collect(RoleEnum::cases())
            ->map(fn ($r) => ['value' => $r->value, 'text' => $r->label()])
            ->all();

        $statuses = [
            ['value' => '1', 'text' => 'Hoạt động'],
            ['value' => '0', 'text' => 'Vô hiệu'],
        ];

        $organizations = $isAdmin
            ? Organization::orderBy('name')->get(['id', 'name'])
            : collect();

        return view('user::index', compact('isAdmin', 'canEdit', 'canDelete', 'roles', 'statuses', 'organizations', 'counts'));
    }

    public function create(Request $request)
    {
        $this->authorize('create', User::class);

        $isAdmin = $request->user()->can(P::IAM_FULL->value);

        $organizations = $this->getOrganizationsFor($request->user());
        $roles         = $this->buildRolesFor($request->user());
        $orgRoles      = $this->orgRoles();
        $matrix        = $this->permissionMatrix();
        $jobPositions  = $this->jobPositionsFor();
        $areas         = $this->areasFor();

        return view('user::create', compact('organizations', 'roles', 'orgRoles', 'matrix', 'isAdmin', 'jobPositions', 'areas') + ['extraRoles' => []]);
    }

    public function store(Request $request, StoreUserAction $action): RedirectResponse
    {
        $this->authorize('create', User::class);

        $this->guardRoleEscalation($request->user(), [$request->input('system_role'), ...(array) $request->input('extra_roles')]);
        $this->guardOrganization($request->user(), $request->input('organization_id'));
        $nationalId = $this->takeNationalId($request);

        try {
            $data = StoreUserData::validateAndCreate($request->all());
            $user = $action->handle($data, $nationalId, $request->user());
        } catch (IdentityLookupException $e) {
            return back()->withInput($request->except(['password', 'password_confirmation']))->withErrors(['national_id' => $e->getMessage()]);
        } catch (\DomainException $e) {
            return back()->withInput($request->except(['password', 'password_confirmation']))->withErrors(['email' => $e->getMessage()]);
        }

        return redirect()->route('backend.users.index')
            ->with('success', 'Tài khoản "' . $user->name . '" đã được tạo thành công.');
    }

    public function edit(Request $request, User $user)
    {
        $this->authorize('update', $user);

        $isAdmin     = $request->user()->can(P::IAM_FULL->value);
        $held        = SystemRoles::of($user);
        $currentRole = collect($held)->first(fn (string $name) => RoleEnum::tryFrom($name) !== null, '');
        $extraRoles  = array_values(array_diff($held, [$currentRole]));

        $user->load(['organization', 'organizationMembership', 'person']);

        $organizations   = $this->getOrganizationsFor($request->user());
        $roles           = $this->buildRolesFor($request->user());
        $orgRoles        = $this->orgRoles();
        $currentOrgRole  = $user->organizationMembership?->role?->value;
        $matrix          = $this->permissionMatrix();
        $currentPosition = $user->person?->activeMembership()?->position_id;
        $jobPositions    = $this->jobPositionsFor($currentPosition);
        $areas           = $this->areasFor($user);

        return view('user::edit', compact(
            'user', 'organizations', 'roles', 'orgRoles', 'matrix', 'isAdmin', 'currentRole', 'currentOrgRole', 'extraRoles',
            'jobPositions', 'currentPosition', 'areas'
        ));
    }

    public function update(Request $request, User $user, UpdateUserAction $action): RedirectResponse
    {
        $this->authorize('update', $user);

        $this->guardRoleEscalation($request->user(), [$request->input('system_role'), ...(array) $request->input('extra_roles')]);
        $this->guardOrganization($request->user(), $request->input('organization_id'));
        $this->guardRoleEscalation($request->user(), SystemRoles::of($user)); // không sửa được người đang giữ vai mà mình không được gán

        $data = UpdateUserData::validateAndCreate($request->all());
        $action->handle($user, $data);

        return redirect()->route('backend.users.index')
            ->with('success', 'Cập nhật tài khoản thành công.');
    }

    public function destroy(Request $request, User $user, DestroyUserAction $action): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $user);

        $name = $action->handle($user);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Đã xóa tài khoản "' . $name . '".' ]);
        }

        return redirect()->route('backend.users.index')
            ->with('success', 'Đã xóa tài khoản "' . $name . '".');
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function getOrganizationsFor(User $actor)
    {
        if ($actor->can(P::IAM_FULL->value)) {
            return Organization::where('status', 'active')->orderBy('name')->get(['id', 'name']);
        }

        return Organization::where('id', $actor->organization_id)->get(['id', 'name']);
    }

    /** Danh mục địa bàn để chọn, kèm địa bàn đang gán của tài khoản. */
    private function areasFor(?User $user = null): array
    {
        $active = fn (string $model) => $model::where('province_code', config('reporting.province_code'))->where('is_active', true)->orderBy('name');

        return [
            'province'   => Province::where('province_code', config('reporting.province_code'))->value('name'),
            'wards'      => $active(Ward::class)->get(['ward_code', 'name']),
            'zones'      => $active(IndustrialZone::class)->get(['id', 'name']),
            'ward_codes' => $user?->wards()->pluck('wards.ward_code')->all() ?? [],
            'zone_ids'   => $user?->industrialZones()->pluck('industrial_zones.id')->all() ?? [],
        ];
    }

    private function buildRolesFor(User $actor): array
    {
        $isAdmin = $actor->can(P::IAM_FULL->value);

        return collect(RoleEnum::cases())
            ->reject(fn ($r) => ! $isAdmin && $r->assignableBySystemAdminOnly())
            ->map(fn ($r) => [
                'value'       => $r->value,
                'label'       => $r->label(),
                'requiresOrg' => $r->requiresOrganization(),
                'combinable'  => $r->isCombinable(),
                'modules'     => array_map(fn ($m) => RoleEnum::moduleLabel($m), $r->visibleModules()),
            ])
            ->values()
            ->all();
    }

    /** Kiểm từng vai, kể cả vai kiêm thêm. Tên vai lạ cũng chặn: super-admin không nằm trong danh mục vai của biểu mẫu. */
    private function guardRoleEscalation(User $actor, array $roles): void
    {
        if ($actor->can(P::IAM_FULL->value)) {
            return;
        }
        foreach (array_filter($roles) as $role) {
            abort_if(! is_string($role) || (RoleEnum::tryFrom($role)?->assignableBySystemAdminOnly() ?? true), 403, 'Bạn không có quyền gán vai trò này.');
        }
    }

    /** Người không phải quản trị hệ thống chỉ tạo, sửa tài khoản trong tổ chức mình, kể cả khi tự sửa dữ liệu gửi lên. */
    private function guardOrganization(User $actor, ?string $organizationId): void
    {
        abort_if($organizationId !== null && $organizationId !== $actor->current_organization_id && ! $actor->can(P::IAM_FULL->value),
            403, 'Bạn chỉ được gán tài khoản vào tổ chức của mình.');
    }

    private function orgRoles(): array
    {
        return collect(MemberRole::cases())
            ->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()])
            ->all();
    }

    /** @param  ?string  $currentId  vị trí đang gán, luôn giữ lại để form sửa không làm mất liên kết */
    private function jobPositionsFor(?string $currentId = null): array
    {
        return JobPosition::query()
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('status', JobPositionStatus::Active->value)->assignable())
                ->when($currentId, fn ($c, $id) => $c->orWhere('id', $id)))
            ->orderBy('name')
            ->get(['id', 'organization_id', 'name'])
            ->map(fn ($p) => ['id' => $p->id, 'organization_id' => $p->organization_id, 'name' => $p->name])
            ->all();
    }

    /** Lấy số định danh ra khỏi request ngay từ đầu: từ đây về sau không chỗ nào (session, dữ liệu cũ của form, nhật ký, lỗi) còn thấy nó. */
    private function takeNationalId(Request $request): ?string
    {
        $value = $request->input('national_id');
        foreach ([$request->request, $request->query, $request->json()] as $bag) {
            $bag->remove('national_id');
        }
        if ($value === null || $value === '') {
            return null;
        }
        abort_unless($request->user()->can(P::PERSON_LINK->value), 403, 'Bạn không được tra số định danh.');
        if (! is_string($value) || ! preg_match('/^\d{12}$/D', $value)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['national_id' => 'Số định danh cá nhân phải gồm đúng 12 chữ số.']);
        }

        return $value;
    }

    private function permissionMatrix(): array
    {
        $matrix = [];

        foreach (config('permissions') as $roleValue => $permissionValues) {
            foreach ($permissionValues as $value) {
                $permission = P::tryFrom($value);

                if ($permission === null) {
                    continue;
                }

                $matrix[$value] ??= [
                    'group' => $permission->group(),
                    'label' => $permission->label(),
                    'level' => $permission->level(),
                    'roles' => [],
                ];
                $matrix[$value]['roles'][] = $roleValue;
            }
        }

        return $matrix;
    }
}

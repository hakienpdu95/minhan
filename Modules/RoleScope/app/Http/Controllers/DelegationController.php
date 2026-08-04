<?php

namespace Modules\RoleScope\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RoleScope\Actions\Backend\CreateDelegationAction;
use Modules\RoleScope\Actions\Backend\RevokeDelegationAction;
use Modules\RoleScope\Data\Requests\CreateDelegationData;
use Modules\RoleScope\Models\Delegation;

class DelegationController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Delegation::class, 'delegation');
    }

    public function index()
    {
        $isAdmin = auth()->user()->hasAnyRole(['super-admin', 'system_admin']);

        $delegations = Delegation::query()
            ->with(['delegator:id,name', 'delegatee:id,name'])
            ->unless($isAdmin, fn ($q) => $q->where(
                fn ($sub) => $sub->where('delegator_id', auth()->id())->orWhere('delegatee_id', auth()->id())
            ))
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('rolescope::delegations.index', compact('delegations'));
    }

    public function create()
    {
        $myPermissions = auth()->user()->getAllPermissions()->pluck('name');

        return view('rolescope::delegations.create', compact('myPermissions'));
    }

    public function store(Request $request, CreateDelegationAction $action): RedirectResponse
    {
        $data       = CreateDelegationData::validateAndCreate($request->all());
        $delegation = $action->handle(auth()->user(), $data);

        return redirect()->route('backend.delegations.show', $delegation)->with('success', 'Đã tạo delegation.');
    }

    public function show(Delegation $delegation)
    {
        $delegation->loadMissing(['delegator:id,name', 'delegatee:id,name', 'approvedBy:id,name']);

        return view('rolescope::delegations.show', compact('delegation'));
    }

    public function destroy(Delegation $delegation, RevokeDelegationAction $action): RedirectResponse
    {
        $this->authorize('update', $delegation);
        $action->handle($delegation);

        return redirect()->route('backend.delegations.index')->with('success', 'Đã thu hồi delegation.');
    }
}

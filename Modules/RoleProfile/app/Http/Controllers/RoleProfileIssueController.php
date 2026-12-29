<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\RoleProfile\Actions\ResolveRoleProfileIssueAction;
use Modules\RoleProfile\Enums\IssueStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileIssue;

class RoleProfileIssueController extends Controller
{
    public function update(Request $request, RoleProfile $roleProfile, RoleProfileIssue $issue, ResolveRoleProfileIssueAction $action): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        $data = $request->validate([
            'outcome'         => ['required', Rule::in([IssueStatus::Kept->value, IssueStatus::Changed->value])],
            'new_text'        => ['nullable', 'string', 'max:5000'],
            'resolution_note' => ['nullable', 'string', 'max:500'],
        ]);
        $count = $action->handle($request->user(), $issue, IssueStatus::from($data['outcome']), $data['new_text'] ?? null, $data['resolution_note'] ?? null, $request->boolean('everywhere'));

        return redirect()->to(route('backend.role-profiles.edit', $roleProfile) . '#ra-soat')
            ->with('success', $count > 1 ? "Đã xử lý điểm này ở {$count} hồ sơ." : 'Đã xử lý điểm rà soát.');
    }
}

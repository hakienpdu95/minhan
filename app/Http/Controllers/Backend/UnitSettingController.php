<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;

/** Cài đặt riêng của từng đơn vị trong quy trình đánh giá. Quản lý đổi cho đơn vị mình, super-admin chọn đơn vị. */
class UnitSettingController extends Controller
{
    public function edit(Request $request): View
    {
        $all  = AreaScope::allOrganizations($request->user());
        $unit = $this->unit($request);

        return view('backend.unit-settings.edit', [
            'unit'          => $unit,
            'organizations' => $all ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'policy'        => $unit ? EvidenceSubmissionPolicy::of($unit->id) : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $policy = $request->validate(['submission_policy' => ['required', Rule::in(array_keys(EvidenceSubmissionPolicy::LABELS))]], ['submission_policy.*' => 'Chọn ai được nộp minh chứng.'])['submission_policy'];
        $unit   = $this->unit($request) ?? abort(404);
        EvidenceSubmissionPolicy::set($unit->id, $policy, $request->user());

        return back()->with('success', "Đã lưu cài đặt của {$unit->name}.");
    }

    /** Người không phải super-admin luôn là đơn vị của mình, không lấy giá trị gửi lên. */
    private function unit(Request $request): ?Organization
    {
        if (AreaScope::allOrganizations($request->user())) {
            return Organization::find($request->validate(['organization_id' => ['nullable', 'uuid']])['organization_id'] ?? null);
        }

        return Organization::findOrFail($request->user()->organization_id ?? abort(403, 'Tài khoản chưa thuộc tổ chức nào.'));
    }
}

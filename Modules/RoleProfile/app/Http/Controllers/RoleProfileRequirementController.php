<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CandidateReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Enums\RequirementLevel;
use Modules\RoleProfile\Enums\RequirementType;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileRequirement;
use Modules\RoleProfile\Support\QualificationRules;

class RoleProfileRequirementController extends Controller
{
    public function store(Request $request, RoleProfile $roleProfile): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        $data = $request->validate([
            ...QualificationRules::rules(RequirementType::cases()),
            'level'             => ['required', Rule::enum(RequirementLevel::class)],
            // Chỉ trỏ vào điều kiện gốc của chính hồ sơ này, không nối chuỗi.
            'alternative_of_id' => ['nullable', 'required_if:level,equivalent', 'uuid', Rule::exists('role_profile_requirements', 'id')->where('role_profile_id', $roleProfile->id)->whereNull('alternative_of_id')],
            'min_months'        => ['nullable', 'required_if:type,experience', 'integer', 'min:1', 'max:600'],
            'note'              => ['nullable', 'string', 'max:500'],
        ], [...QualificationRules::messages(), 'level.*' => 'Chọn mức.', 'alternative_of_id.*' => 'Chọn điều kiện được thay thế.', 'min_months.*' => 'Nhập số tháng kinh nghiệm, từ 1 đến 600.']);

        RoleProfile::whileDraft($roleProfile->id, fn () => $this->record('created', $roleProfile, $roleProfile->requirements()->create([
            ...QualificationRules::only($data), 'type' => $data['type'], 'level' => $data['level'], 'note' => $data['note'] ?? null,
            'alternative_of_id' => $data['level'] === RequirementLevel::Equivalent->value ? $data['alternative_of_id'] : null,
            'order_column'      => (int) $roleProfile->requirements()->max('order_column') + 1,
        ])));

        return $this->back($roleProfile, 'Đã thêm điều kiện. Điều kiện chỉ dùng để đối chiếu sau khi xác nhận.');
    }

    public function confirm(Request $request, RoleProfile $roleProfile, RoleProfileRequirement $requirement): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        if ($requirement->confirmed_at === null) {
            RoleProfile::whileDraft($roleProfile->id, function () use ($request, $roleProfile, $requirement) {
                $requirement->update(['confirmed_by' => $request->user()->id, 'confirmed_at' => now()]);
                $this->record('confirmed', $roleProfile, $requirement);
            });
        }

        return $this->back($roleProfile, 'Đã xác nhận điều kiện.');
    }

    public function destroy(RoleProfile $roleProfile, RoleProfileRequirement $requirement): RedirectResponse
    {
        $this->authorize('update', $roleProfile);
        $problem = match (true) {
            ! $roleProfile->isDraft()                                              => RoleProfile::LOCKED,
            $requirement->alternatives()->exists()                                 => 'Hãy xóa các điều kiện tương đương của điều kiện này trước.',
            CandidateReview::where('requirement_id', $requirement->id)->exists() => 'Đã có ứng viên được xem xét theo điều kiện này nên không xóa được. Muốn đổi điều kiện hãy tạo phiên bản hồ sơ mới.',
            default                                                                => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['requirement' => $problem])->redirectTo($this->url($roleProfile));
        }
        RoleProfile::whileDraft($roleProfile->id, function () use ($roleProfile, $requirement) {
            $requirement->delete();
            $this->record('deleted', $roleProfile, $requirement);
        });

        return $this->back($roleProfile, 'Đã xóa điều kiện.');
    }

    private function record(string $action, RoleProfile $roleProfile, RoleProfileRequirement $requirement): void
    {
        ActivityLogger::record('role_profile', "requirement.{$action}", $roleProfile, ['actor_id' => auth()->id(), 'requirement_id' => $requirement->id, 'requirement' => $requirement->summary()]);
    }

    private function back(RoleProfile $roleProfile, string $message): RedirectResponse
    {
        return redirect()->to($this->url($roleProfile))->with('success', $message);
    }

    private function url(RoleProfile $roleProfile): string
    {
        return route('backend.role-profiles.edit', $roleProfile) . '#dieu-kien';
    }
}

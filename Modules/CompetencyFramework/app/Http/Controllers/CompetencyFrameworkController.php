<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\CompetencyFramework\Actions\CreateNewFrameworkVersionAction;
use Modules\CompetencyFramework\Actions\DestroyCompetencyFrameworkAction;
use Modules\CompetencyFramework\Actions\StoreCompetencyFrameworkAction;
use Modules\CompetencyFramework\Data\StoreCompetencyFrameworkData;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkLookup;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class CompetencyFrameworkController extends Controller
{
    // Không dùng authorizeResource(): mapping mặc định edit->'update' không khớp mô hình
    // quyền bất đối xứng của phân hệ này (role_profile.manage_own chỉ được XEM, không được
    // SỬA từ điển toàn cục — khác RoleProfilePolicy nơi update() ~ view()). Authorize thủ
    // công theo đúng ability cho từng action.

    public function index(): View
    {
        $this->authorize('viewAny', CompetencyFramework::class);

        $counts = CompetencyFramework::query()->selectRaw(
            'COUNT(*) as total_all,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_active,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_draft',
            [CompetencyFrameworkStatus::Active->value, CompetencyFrameworkStatus::Draft->value]
        )->first();

        $totalAll    = (int) ($counts->total_all ?? 0);
        $totalActive = (int) ($counts->total_active ?? 0);
        $totalDraft  = (int) ($counts->total_draft ?? 0);

        $statuses = collect(CompetencyFrameworkStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])
            ->all();

        return view('competencyframework::competency-frameworks.index', compact(
            'totalAll', 'totalActive', 'totalDraft', 'statuses'
        ));
    }

    public function create(): View
    {
        $this->authorize('create', CompetencyFramework::class);

        return view('competencyframework::competency-frameworks.create');
    }

    public function store(Request $request, StoreCompetencyFrameworkAction $action): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);

        $data      = StoreCompetencyFrameworkData::validateAndCreate($request->all());
        $framework = $action->handle($data);

        return redirect()->route('backend.competency-frameworks.edit', $framework)
            ->with('success', 'Khung năng lực "' . $framework->code . '" phiên bản "' . $framework->version . '" đã được tạo.');
    }

    /** Một trang cho cả sửa thông tin, duyệt và đọc nội dung; mọi trạng thái đều mở được. */
    public function edit(Request $request, CompetencyFramework $competency_framework): View
    {
        $this->authorize('view', $competency_framework);
        $filters = $request->validate(FrameworkLookup::RULES);

        return view('competencyframework::competency-frameworks.edit', [
            'framework' => $competency_framework->load(['scoringRuleVersion.family', 'submitter:id,name', 'approver:id,name']),
            'missing'   => $competency_framework->status->isEditable() ? $competency_framework->missingForReview() : [],
            'rules'     => ScoringRuleVersion::with('family')->where('status', '!=', ScoringRuleVersionStatus::Retired)->whereHas('family')->get()
                ->sortBy(fn ($rule) => $rule->family->code . $rule->version_number)->values(),
            'groups'    => FrameworkContent::groups($competency_framework),
            'filters'   => $filters,
            'standards' => FrameworkLookup::standards($competency_framework, $filters, publicOnly: false)->withQueryString(),
        ]);
    }

    public function removeStandard(CompetencyFramework $competency_framework, string $code): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        return $this->attempt($competency_framework, 'Đã gỡ Bộ chuẩn khỏi khung.', fn () => $competency_framework->removeStandard($code));
    }

    /** Thông tin ban hành của bản nháp. */
    public function update(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        return $this->attempt($competency_framework, 'Đã lưu thông tin khung.', fn () => $competency_framework->update($request->validate([
            'name'           => ['required', 'string', 'max:255'],
            'description'    => ['nullable', 'string', 'max:5000'],
            'legal_basis'    => ['nullable', 'string', 'max:500'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'effective_to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'scoring_rule_version_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('scoring_rule_versions', 'id')->whereNull('deleted_at')->whereNot('status', ScoringRuleVersionStatus::Retired->value)],
        ], [
            'scoring_rule_version_id.*'   => 'Quy tắc chấm điểm đã chọn không còn dùng được.',
            'name.required'               => 'Nhập tên khung.',
            'effective_to.after_or_equal' => 'Ngày hết hiệu lực phải từ ngày hiệu lực trở đi.',
        ])));
    }

    public function submit(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        return $this->attempt($competency_framework, 'Đã gửi duyệt. Khung bị khóa cho đến khi được duyệt hoặc trả lại.', fn () => $competency_framework->submit($request->user()));
    }

    public function approve(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('approve', $competency_framework);

        return $this->attempt($competency_framework, 'Đã duyệt. Khung đang hiệu lực và được công bố ở trang tra cứu.', fn () => $competency_framework->approve($request->user()));
    }

    public function sendBack(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('approve', $competency_framework);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.*' => 'Nhập lý do trả lại, tối đa 500 ký tự.'])['reason'];

        return $this->attempt($competency_framework, 'Đã trả lại bản nháp.', fn () => $competency_framework->returnToDraft($request->user(), $reason));
    }

    private function attempt(CompetencyFramework $framework, string $message, Closure $action): RedirectResponse
    {
        $back = redirect()->route('backend.competency-frameworks.edit', $framework);
        try {
            $action();
        } catch (DomainException $e) {
            return $back->withErrors($e->getMessage())->withInput();
        }

        return $back->with('success', $message);
    }

    // ── POST tạo phiên bản mới ────────────────────────────────────────────────

    public function newVersion(Request $request, CompetencyFramework $competency_framework, CreateNewFrameworkVersionAction $action): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        $request->validate([
            'version' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', Rule::unique('competency_frameworks')->where('code', $competency_framework->code)],
        ], [
            'version.unique' => 'Phiên bản này đã có.',
            'version.*'      => 'Số phiên bản tối đa 20 ký tự, chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang.',
        ]);

        $newFramework = $action->handle($competency_framework, $request->string('version')->toString());

        return redirect()->route('backend.competency-frameworks.edit', $newFramework)
            ->with('success', 'Đã tạo phiên bản mới "' . $newFramework->version . '" từ "' . $competency_framework->version . '".');
    }

    public function destroy(CompetencyFramework $competency_framework, DestroyCompetencyFrameworkAction $action): RedirectResponse
    {
        $this->authorize('delete', $competency_framework);

        try {
            $version = $action->handle($competency_framework);
        } catch (DomainException $e) {
            return redirect()->route('backend.competency-frameworks.index')->with('error', $e->getMessage());
        }

        return redirect()->route('backend.competency-frameworks.index')
            ->with('success', 'Đã xóa khung năng lực phiên bản "' . $version . '".');
    }
}

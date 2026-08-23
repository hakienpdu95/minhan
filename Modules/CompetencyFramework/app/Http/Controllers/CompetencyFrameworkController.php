<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\CompetencyFramework\Actions\CreateNewFrameworkVersionAction;
use Modules\CompetencyFramework\Actions\DestroyCompetencyFrameworkAction;
use Modules\CompetencyFramework\Actions\SaveCompetencyFrameworkTreeAction;
use Modules\CompetencyFramework\Actions\StoreCompetencyFrameworkAction;
use Modules\CompetencyFramework\Data\StoreCompetencyFrameworkData;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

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

    public function edit(CompetencyFramework $competency_framework): View
    {
        $this->authorize('view', $competency_framework);

        $statuses = collect(CompetencyFrameworkStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('competencyframework::competency-frameworks.edit', [
            'framework' => $competency_framework,
            'statuses'  => $statuses,
        ]);
    }

    // ── GET cây dữ liệu (JSON, dùng cho Alpine load trang edit) ─────────────

    public function getTree(CompetencyFramework $competency_framework): JsonResponse
    {
        $this->authorize('view', $competency_framework);

        $competency_framework->load([
            'domains.competencies.proficiencyLevels.criteria.baselineEvidenceRules',
        ]);

        $domains = $competency_framework->domains->map(fn ($domain) => [
            'code'         => $domain->code,
            'name'         => $domain->name,
            'focus_area'   => $domain->focus_area,
            'competencies' => $domain->competencies->map(fn ($competency) => [
                'code'                => $competency->code,
                'name'                => $competency->name,
                'definition'          => $competency->definition,
                'scope_and_exclusion' => $competency->scope_and_exclusion,
                'levels'              => $competency->proficiencyLevels->map(fn ($level) => [
                    'level_value'             => $level->level_value,
                    'level_code'              => $level->level_code,
                    'general_behavior'        => $level->general_behavior,
                    'autonomy_responsibility' => $level->autonomy_responsibility,
                    'criteria'                => $level->criteria->map(fn ($criterion) => [
                        'name'           => $criterion->name,
                        'description'    => $criterion->description,
                        'is_critical'    => $criterion->is_critical,
                        'sort_order'     => $criterion->sort_order,
                        'evidence_rules' => $criterion->baselineEvidenceRules->map(fn ($rule) => [
                            'evidence_type' => $rule->evidence_type,
                            'description'   => $rule->description,
                        ])->values(),
                    ])->values(),
                ])->values(),
            ])->values(),
        ])->values();

        return response()->json([
            'framework' => [
                'code'        => $competency_framework->code,
                'name'        => $competency_framework->name,
                'version'     => $competency_framework->version,
                'status'      => $competency_framework->status->value,
                'description' => $competency_framework->description,
            ],
            'domains' => $domains,
        ]);
    }

    // ── POST lưu toàn bộ cây ──────────────────────────────────────────────────

    public function saveTree(Request $request, CompetencyFramework $competency_framework, SaveCompetencyFrameworkTreeAction $action): JsonResponse
    {
        $this->authorize('update', $competency_framework);

        if (! $competency_framework->status->isEditable()) {
            return response()->json([
                'message' => 'Framework đã "' . $competency_framework->status->label() . '" — không thể sửa trực tiếp. Hãy tạo phiên bản mới trước.',
            ], 422);
        }

        $data = $request->validate([
            'domains'                                                        => 'array|max:20',
            'domains.*.code'                                                 => 'required|string|max:50',
            'domains.*.name'                                                 => 'required|string|max:255',
            'domains.*.focus_area'                                           => 'nullable|string|max:255',
            'domains.*.competencies'                                         => 'array|max:100',
            'domains.*.competencies.*.code'                                  => 'required|string|max:50',
            'domains.*.competencies.*.name'                                  => 'required|string|max:255',
            'domains.*.competencies.*.definition'                            => 'required|string',
            'domains.*.competencies.*.scope_and_exclusion'                   => 'nullable|string',
            'domains.*.competencies.*.levels'                                => 'array|max:6',
            'domains.*.competencies.*.levels.*.level_value'                  => 'required|integer|min:0|max:5',
            'domains.*.competencies.*.levels.*.level_code'                   => 'required|string|max:10',
            'domains.*.competencies.*.levels.*.general_behavior'             => 'required|string',
            'domains.*.competencies.*.levels.*.autonomy_responsibility'      => 'required|string',
            'domains.*.competencies.*.levels.*.criteria'                     => 'array|max:50',
            'domains.*.competencies.*.levels.*.criteria.*.name'              => 'nullable|string|max:255',
            'domains.*.competencies.*.levels.*.criteria.*.description'       => 'required|string',
            'domains.*.competencies.*.levels.*.criteria.*.is_critical'       => 'boolean',
            'domains.*.competencies.*.levels.*.criteria.*.sort_order'        => 'nullable|integer',
            'domains.*.competencies.*.levels.*.criteria.*.evidence_rules'    => 'array|max:20',
            'domains.*.competencies.*.levels.*.criteria.*.evidence_rules.*.evidence_type' => 'required|string|max:30',
            'domains.*.competencies.*.levels.*.criteria.*.evidence_rules.*.description'   => 'nullable|string|max:255',
        ], [
            'domains.max'                                        => 'Khung năng lực không được có quá :max miền.',
            'domains.*.code.required'                             => 'Miền #:position: vui lòng nhập Mã miền.',
            'domains.*.code.max'                                  => 'Miền #:position: Mã miền không được vượt quá :max ký tự.',
            'domains.*.name.required'                             => 'Miền #:position: vui lòng nhập Tên miền.',
            'domains.*.name.max'                                  => 'Miền #:position: Tên miền không được vượt quá :max ký tự.',
            'domains.*.focus_area.max'                            => 'Miền #:position: Trọng tâm không được vượt quá :max ký tự.',
            'domains.*.competencies.max'                          => 'Miền #:position: không được có quá :max năng lực.',

            'domains.*.competencies.*.code.required'              => 'Miền #:first-position, Năng lực #:second-position: vui lòng nhập Mã năng lực.',
            'domains.*.competencies.*.code.max'                   => 'Miền #:first-position, Năng lực #:second-position: Mã năng lực không được vượt quá :max ký tự.',
            'domains.*.competencies.*.name.required'              => 'Miền #:first-position, Năng lực #:second-position: vui lòng nhập Tên năng lực.',
            'domains.*.competencies.*.definition.required'        => 'Miền #:first-position, Năng lực #:second-position: vui lòng nhập Định nghĩa.',
            'domains.*.competencies.*.levels.max'                 => 'Miền #:first-position, Năng lực #:second-position: không được có quá :max mức thành thạo.',

            'domains.*.competencies.*.levels.*.level_value.required' => 'Có mức thành thạo chưa nhập giá trị "Mức" (0–5).',
            'domains.*.competencies.*.levels.*.level_value.integer'  => 'Giá trị "Mức" phải là số nguyên từ 0 đến 5, không nhập chữ hoặc số thập phân.',
            'domains.*.competencies.*.levels.*.level_value.min'      => 'Giá trị "Mức" phải nằm trong khoảng 0–5.',
            'domains.*.competencies.*.levels.*.level_value.max'      => 'Giá trị "Mức" phải nằm trong khoảng 0–5.',
            'domains.*.competencies.*.levels.*.level_code.required'  => 'Có mức thành thạo chưa có Nhãn mức (VD: M1, M3...) — kiểm tra lại ô "Mức".',
            'domains.*.competencies.*.levels.*.general_behavior.required'        => 'Có mức thành thạo chưa nhập Biểu hiện tổng quát.',
            'domains.*.competencies.*.levels.*.autonomy_responsibility.required' => 'Có mức thành thạo chưa nhập Mức độ tự chủ / trách nhiệm.',
            'domains.*.competencies.*.levels.*.criteria.max'                     => 'Một mức thành thạo không được có quá :max tiêu chí.',

            'domains.*.competencies.*.levels.*.criteria.*.description.required' => 'Có tiêu chí chưa nhập Điều kiện đạt / Biểu hiện quan sát được.',
            'domains.*.competencies.*.levels.*.criteria.*.evidence_rules.max'   => 'Một tiêu chí không được có quá :max minh chứng cơ sở.',
            'domains.*.competencies.*.levels.*.criteria.*.evidence_rules.*.evidence_type.required' => 'Có minh chứng cơ sở chưa chọn Loại minh chứng.',
        ]);

        // Trùng code trong cùng framework — chặn sớm, tránh vỡ unique constraint DB với lỗi SQL khó hiểu.
        $domainCodes = collect($data['domains'] ?? [])->pluck('code');
        if ($domainCodes->count() !== $domainCodes->unique()->count()) {
            return response()->json(['message' => 'Mã miền (domain code) bị trùng lặp.'], 422);
        }
        foreach ($data['domains'] ?? [] as $domain) {
            $compCodes = collect($domain['competencies'] ?? [])->pluck('code');
            if ($compCodes->count() !== $compCodes->unique()->count()) {
                return response()->json(['message' => "Miền '{$domain['code']}': mã năng lực bị trùng lặp."], 422);
            }
        }

        $action->handle($competency_framework, $data['domains'] ?? []);

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu cây năng lực.',
        ]);
    }

    // ── POST tạo phiên bản mới ────────────────────────────────────────────────

    public function newVersion(Request $request, CompetencyFramework $competency_framework, CreateNewFrameworkVersionAction $action): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        $request->validate([
            'version' => ['required', 'string', 'max:20'],
        ]);

        $newFramework = $action->handle($competency_framework, $request->string('version')->toString());

        return redirect()->route('backend.competency-frameworks.edit', $newFramework)
            ->with('success', 'Đã tạo phiên bản mới "' . $newFramework->version . '" từ "' . $competency_framework->version . '".');
    }

    public function destroy(CompetencyFramework $competency_framework, DestroyCompetencyFrameworkAction $action): RedirectResponse
    {
        $this->authorize('delete', $competency_framework);

        $version = $action->handle($competency_framework);

        return redirect()->route('backend.competency-frameworks.index')
            ->with('success', 'Đã xóa khung năng lực phiên bản "' . $version . '".');
    }
}

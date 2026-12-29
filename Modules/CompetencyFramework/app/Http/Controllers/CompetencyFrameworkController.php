<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\CompetencyFramework\Actions\CreateNewFrameworkVersionAction;
use Modules\CompetencyFramework\Actions\DestroyCompetencyFrameworkAction;
use Modules\CompetencyFramework\Actions\StoreCompetencyFrameworkAction;
use Modules\CompetencyFramework\Actions\SyncFrameworkCompetenciesAction;
use Modules\CompetencyFramework\Data\StoreCompetencyFrameworkData;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;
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

    public function edit(CompetencyFramework $competency_framework): View
    {
        $this->authorize('view', $competency_framework);

        $statuses = collect(CompetencyFrameworkStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('competencyframework::competency-frameworks.edit', [
            'framework' => $competency_framework->load('scoringRuleVersion.family'),
            'rules'     => ScoringRuleVersion::with('family')->where('status', '!=', ScoringRuleVersionStatus::Retired)->whereHas('family')->get()
                ->sortBy(fn ($rule) => $rule->family->code . $rule->version_number)->values(),
            'statuses'  => $statuses,
        ]);
    }

    // ── GET danh sách năng lực đã gắn vào framework (JSON, dùng cho Alpine load trang edit) ──

    public function getTree(CompetencyFramework $competency_framework): JsonResponse
    {
        $this->authorize('view', $competency_framework);

        $competency_framework->load([
            'frameworkCompetencies' => fn ($q) => $q->orderBy('sort_order'),
            'frameworkCompetencies.competencyVersion.competency.domain',
            'frameworkCompetencies.competencyVersion.proficiencyLevels' => fn ($q) => $q->orderBy('level_value'),
            'frameworkCompetencies.requiredLevel',
        ]);

        $items = $competency_framework->frameworkCompetencies->map(fn ($fc) => [
            'id'                    => $fc->id,
            'competency_version_id' => $fc->competency_version_id,
            'competency_code'       => $fc->competencyVersion->competency->code,
            'competency_name'       => $fc->competencyVersion->competency->name,
            'domain_name'           => $fc->competencyVersion->competency->domain->name,
            'version_number'        => $fc->competencyVersion->version_number,
            'weight'                => $fc->weight,
            'is_mandatory'          => $fc->is_mandatory,
            'required_level_id'     => $fc->required_level_id,
            'available_levels'      => $fc->competencyVersion->proficiencyLevels->map(fn ($level) => [
                'id'         => $level->id,
                'level_code' => $level->level_code,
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
            'items' => $items,
        ]);
    }

    // ── GET danh mục năng lực trong Từ điển để chọn thêm vào framework ──────────

    public function availableCompetencies(): JsonResponse
    {
        $this->authorize('viewAny', CompetencyFramework::class);

        $competencies = Competency::query()
            ->with(['domain', 'versions' => fn ($q) => $q->where('status', 'active')])
            ->get()
            ->map(function (Competency $competency) {
                $version = $competency->versions->first();

                return $version === null ? null : [
                    'competency_version_id' => $version->id,
                    'code'                  => $competency->code,
                    'name'                  => $competency->name,
                    'domain_name'           => $competency->domain->name,
                    'version_number'        => $version->version_number,
                ];
            })
            ->filter()
            ->values();

        return response()->json(['competencies' => $competencies]);
    }

    // ── POST đồng bộ danh sách năng lực gắn vào framework ───────────────────────

    public function saveTree(Request $request, CompetencyFramework $competency_framework, SyncFrameworkCompetenciesAction $action): JsonResponse
    {
        $this->authorize('update', $competency_framework);

        if (! $competency_framework->status->isEditable()) {
            return response()->json([
                'message' => 'Framework đã "' . $competency_framework->status->label() . '" — không thể sửa trực tiếp. Hãy tạo phiên bản mới trước.',
            ], 422);
        }

        $data = $request->validate([
            'items'                            => 'array|max:100',
            'scoring_rule_version_id'          => ['sometimes', 'nullable', 'uuid', Rule::exists('scoring_rule_versions', 'id')->whereNull('deleted_at')->whereNot('status', ScoringRuleVersionStatus::Retired->value)],
            'items.*.competency_version_id'    => 'required|uuid|exists:competency_versions,id',
            'items.*.required_level_id'        => 'nullable|uuid|exists:proficiency_levels,id',
            'items.*.weight'                   => 'nullable|numeric|min:0|max:999.99',
            'items.*.is_mandatory'             => 'boolean',
        ], [
            'scoring_rule_version_id.exists'               => 'Quy tắc chấm điểm đã chọn không còn dùng được.',
            'items.max'                                    => 'Khung năng lực không được có quá :max năng lực.',
            'items.*.competency_version_id.required'       => 'Có dòng chưa chọn năng lực từ Từ điển.',
            'items.*.competency_version_id.exists'         => 'Có năng lực được chọn không còn tồn tại trong Từ điển.',
            'items.*.required_level_id.exists'             => 'Mức yêu cầu đã chọn không thuộc năng lực này.',
        ]);

        $versionIds = collect($data['items'] ?? [])->pluck('competency_version_id');
        if ($versionIds->count() !== $versionIds->unique()->count()) {
            return response()->json(['message' => 'Một năng lực không được gắn vào cùng 1 khung nhiều hơn 1 lần.'], 422);
        }

        DB::transaction(function () use ($action, $competency_framework, $data) {
            $action->handle($competency_framework, $data['items'] ?? []);
            if (array_key_exists('scoring_rule_version_id', $data)) {
                $competency_framework->update(['scoring_rule_version_id' => $data['scoring_rule_version_id']]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu khung năng lực.',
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

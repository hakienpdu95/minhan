<?php

namespace Modules\Deployment\Http\Controllers;

use App\Foundation\Export\SurveyExportBuilder;
use App\Http\Controllers\Controller;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Deployment\Models\DeploymentTarget;
use Modules\Export\Actions\RequestExportAction;
use Modules\Export\Enums\ExportScopeType;
use Modules\Project\Models\Project;
use Rap2hpoutre\FastExcel\FastExcel;

class DeploymentExportController extends Controller
{
    // ── Field picker form (single target) ─────────────────────────────────────

    public function index(Request $request, DeploymentTarget $target): View
    {
        $this->authorize('view', $target);

        $vertical = $request->attributes->get('_vertical');
        $target->load(['targetOrganization', 'dataCollectionResponse', 'project']);

        $builder = new SurveyExportBuilder;
        $catalog = $builder->fieldCatalog($target);
        $orgName = $target->targetOrganization?->name ?? "Target #{$target->id}";

        return view('deployment::export.index', compact(
            'vertical', 'target', 'catalog', 'orgName'
        ));
    }

    // ── Yêu cầu export 1 target — SRS01-FR-OPS-002 (OPS-02): không tải ngay, ──
    // ── phải qua phê duyệt (SoD) trước khi file được tạo. ──────────────────────

    public function exportTarget(Request $request, DeploymentTarget $target, RequestExportAction $action): RedirectResponse
    {
        $this->authorize('view', $target);

        $target->load(['targetOrganization', 'dataCollectionResponse']);

        $builder  = new SurveyExportBuilder;
        $catalog  = $builder->fieldCatalog($target);
        $labelMap = $builder->flatLabelMap($catalog);

        $selected = $this->resolveSelected($request, $labelMap);

        $exportRequest = $action->handle(
            organizationId: TenantContext::getOrganizationId(),
            scopeType: ExportScopeType::Target,
            scopeId: $target->id,
            scopeLabel: $target->targetOrganization?->name ?? "Target #{$target->id}",
            selectedSources: $selected,
            labelMap: $labelMap,
            requestedBy: $request->user()->id,
            reason: $request->input('reason'),
        );

        return redirect()->route('backend.export-requests.show', $exportRequest)
            ->with('success', 'Đã gửi yêu cầu export — chờ phê duyệt trước khi tải file.');
    }

    // ── Field picker form (project — all targets) ─────────────────────────────

    public function projectIndex(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        $vertical = $request->attributes->get('_vertical');

        // Use first target with a survey response as template for the catalog
        $anchor = DeploymentTarget::where('project_id', $project->id)
            ->whereNotNull('data_collection_response_id')
            ->with(['targetOrganization', 'dataCollectionResponse'])
            ->first();

        $builder = new SurveyExportBuilder;
        $catalog = $anchor ? $builder->fieldCatalog($anchor) : [];

        $targetCount = DeploymentTarget::where('project_id', $project->id)
            ->whereNotIn('current_phase', ['draft'])
            ->count();

        return view('deployment::export.project', compact(
            'vertical', 'project', 'catalog', 'targetCount', 'anchor'
        ));
    }

    // ── Yêu cầu export cả project — cùng cơ chế approval như exportTarget. ─────

    public function exportProject(Request $request, Project $project, RequestExportAction $action): RedirectResponse
    {
        $this->authorize('view', $project);

        $targets = DeploymentTarget::where('project_id', $project->id)
            ->whereNotIn('current_phase', ['draft'])
            ->whereNotNull('data_collection_response_id')
            ->with(['targetOrganization', 'dataCollectionResponse'])
            ->get();

        // Build catalog from first available target
        $anchor = $targets->first();
        if (! $anchor) {
            abort(422, 'Chưa có target nào hoàn thành thu thập dữ liệu.');
        }

        $builder  = new SurveyExportBuilder;
        $catalog  = $builder->fieldCatalog($anchor);
        $labelMap = $builder->flatLabelMap($catalog);

        $selected = $this->resolveSelected($request, $labelMap);

        $exportRequest = $action->handle(
            organizationId: TenantContext::getOrganizationId(),
            scopeType: ExportScopeType::Project,
            scopeId: $project->id,
            scopeLabel: $project->name . " ({$targets->count()} tổ chức)",
            selectedSources: $selected,
            labelMap: $labelMap,
            requestedBy: $request->user()->id,
            reason: $request->input('reason'),
        );

        return redirect()->route('backend.export-requests.show', $exportRequest)
            ->with('success', 'Đã gửi yêu cầu export — chờ phê duyệt trước khi tải file.');
    }

    // ── Template download (blank Excel for upload-based data) ─────────────────

    public function template(Request $request, string $type): mixed
    {
        $columns = match ($type) {
            'donvi'  => ['MA_CHUTHE', 'MA_LO', 'MA_DV', 'LOAI_DV'],
            'nhatky' => ['MA_CHUTHE', 'MA_LO', 'NGAY', 'LOAI_HD', 'SO_LUONG', 'DON_VI', 'NGUOI_TH'],
            default  => null,
        };

        if (! $columns) {
            abort(404, "Template '{$type}' không tồn tại.");
        }

        $tmpPath  = sys_get_temp_dir() . "/template_{$type}.xlsx";
        $filename = "template_{$type}.xlsx";

        (new FastExcel(collect([array_fill_keys($columns, '')])))->export($tmpPath);

        return response()->download($tmpPath, $filename);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Resolve selected field sources from POST data.
     * Falls back to ALL available fields if nothing posted (e.g. direct link).
     *
     * @return array<int, string>  ordered source strings
     */
    private function resolveSelected(Request $request, array $labelMap): array
    {
        $posted = $request->input('fields', []);

        if (empty($posted)) {
            return array_keys($labelMap);
        }

        // Only allow sources that exist in the label map (security: no arbitrary source injection)
        return array_values(array_filter($posted, fn ($s) => isset($labelMap[$s])));
    }

    private function filename(string $verticalCode, string $suffix): string
    {
        return "{$verticalCode}_export_{$suffix}_" . now()->format('Ymd_His') . '.xlsx';
    }
}

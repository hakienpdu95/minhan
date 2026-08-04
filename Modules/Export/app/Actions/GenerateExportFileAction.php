<?php

namespace Modules\Export\Actions;

use App\Foundation\Export\SurveyExportBuilder;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Deployment\Models\DeploymentTarget;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Enums\ExportScopeType;
use Modules\Export\Models\ExportRequest;
use Rap2hpoutre\FastExcel\FastExcel;
use Rap2hpoutre\FastExcel\SheetCollection;

/**
 * SRS01-FR-OPS-002: sinh file thật sau khi ApproveExportRequestAction duyệt.
 * File có 2 sheet: "Bảo mật" (watermark — ai xuất/duyệt/khi nào/hết hạn khi
 * nào, để truy vết nếu file bị rò rỉ) + "Dữ liệu" (nội dung thật, tái dùng
 * SurveyExportBuilder hiện có — không viết lại logic resolve field).
 * File lưu ở disk 'local' (storage/app/private, KHÔNG public) — chỉ tải được
 * qua route signed+expiry của ExportRequestController.
 */
class GenerateExportFileAction
{
    use AsAction;

    private const EXPIRY_HOURS = 72;

    public function handle(ExportRequest $request): ExportRequest
    {
        $request->update(['status' => ExportRequestStatus::Generating->value]);

        try {
            $targets = $this->resolveTargets($request);

            if ($targets->isEmpty()) {
                throw new \RuntimeException('Không tìm thấy dữ liệu nào trong phạm vi export (target/project không còn hoặc chưa có khảo sát).');
            }

            $builder = new SurveyExportBuilder;
            $rows    = $builder->buildRows($targets, $request->selected_sources, $request->label_map);

            $expiresAt = now()->addHours(self::EXPIRY_HOURS);

            $relativePath = sprintf('exports/%d/%s.xlsx', $request->organization_id, $request->uuid);
            $absolutePath = Storage::disk('local')->path($relativePath);

            Storage::disk('local')->makeDirectory('exports/' . $request->organization_id);

            (new FastExcel(new SheetCollection([
                'Bảo mật' => collect($this->watermarkRows($request, $expiresAt)),
                'Dữ liệu' => $rows,
            ])))->export($absolutePath);

            $request->update([
                'status'     => ExportRequestStatus::Ready->value,
                'file_disk'  => 'local',
                'file_path'  => $relativePath,
                'expires_at' => $expiresAt,
            ]);
        } catch (\Throwable $e) {
            $request->update([
                'status'           => ExportRequestStatus::Failed->value,
                'rejection_reason' => 'Lỗi tạo file: ' . $e->getMessage(),
            ]);

            throw $e;
        }

        return $request->refresh();
    }

    private function resolveTargets(ExportRequest $request)
    {
        if ($request->scope_type === ExportScopeType::Target) {
            return DeploymentTarget::where('id', $request->scope_id)
                ->whereNotNull('data_collection_response_id')
                ->with(['targetOrganization', 'dataCollectionResponse'])
                ->get();
        }

        return DeploymentTarget::where('project_id', $request->scope_id)
            ->whereNotIn('current_phase', ['draft'])
            ->whereNotNull('data_collection_response_id')
            ->with(['targetOrganization', 'dataCollectionResponse'])
            ->get();
    }

    /** @return array<int, array{Trường: string, 'Giá trị': string}> */
    private function watermarkRows(ExportRequest $request, \Illuminate\Support\Carbon $expiresAt): array
    {
        $requester = $request->requestedBy;
        $approver  = $request->approvedBy;

        $rowsRaw = [
            'BÁO CÁO BẢO MẬT'  => '⚠ CHỈ dùng nội bộ — không chia sẻ ra ngoài tổ chức',
            'Mã yêu cầu'       => $request->uuid,
            'Phạm vi'          => $request->scope_type->label() . ' — ' . $request->scope_label,
            'Người yêu cầu'    => $requester ? "{$requester->name} <{$requester->email}>" : '—',
            'Người phê duyệt'  => $approver ? "{$approver->name} <{$approver->email}>" : '—',
            'Thời gian xuất'   => now()->format('d/m/Y H:i:s'),
            'Hết hạn link tải' => $expiresAt->format('d/m/Y H:i:s'),
        ];

        $rows = [];
        foreach ($rowsRaw as $field => $value) {
            $rows[] = ['Trường' => $field, 'Giá trị' => $value];
        }

        return $rows;
    }
}

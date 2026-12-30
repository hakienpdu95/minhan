<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\ReportingPeriod;
use App\Services\PeriodReport;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ActivityLog\Core\ActivityLogger;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Tải báo cáo của kỳ đã chốt ra Excel hoặc PDF. Mỗi lần tải được ghi nhật ký. */
class PeriodReportExportController extends Controller
{
    public function __invoke(ReportingPeriod $period, string $format, PeriodReport $report): Response
    {
        $path = tempnam(sys_get_temp_dir(), 'ky');
        try {
            if ($format === 'xlsx') {
                $report->writeExcel($period, $path);
                $content = file_get_contents($path);
            } else {
                $content = Pdf::view('backend.executive-dashboard.pdf', ['period' => $period, 'sections' => $report->sections($period), 'notes' => $report->notes($period)])
                    ->format('a4')->landscape()->margins(12, 12, 14, 12)
                    ->footerHtml('<div style="font-size:8px;width:100%;text-align:center;color:#555"><span class="pageNumber"></span>/<span class="totalPages"></span></div>')
                    ->generatePdfContent();
            }
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors('Không tạo được file. Thử lại sau hoặc báo quản trị hệ thống.');
        } finally {
            @unlink($path);
        }

        DB::transaction(fn () => ActivityLogger::record('reporting', 'reporting_period.exported', $period, ['actor_id' => request()->user()->id, 'format' => $format]));

        return response($content, 200, [
            'Content-Type'        => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="bao-cao-ky-' . (Str::slug($period->code) ?: $period->id) . '.' . $format . '"',
            'Cache-Control'       => 'no-store, private',
        ]);
    }
}

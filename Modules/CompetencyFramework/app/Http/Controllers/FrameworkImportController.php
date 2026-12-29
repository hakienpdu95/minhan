<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkCsv;
use Modules\CompetencyFramework\Services\FrameworkImporter;
use Modules\CompetencyFramework\Services\FrameworkImportStage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Nhập khung từ JSON, CSV theo hai bước (xem trước, rồi mới ghi) và xuất khung ra hai định dạng đó. */
class FrameworkImportController extends Controller
{
    private const TEMPLATE = 'docs/mau-khung-nang-luc/khung-nang-luc.json';

    public function __construct(private readonly FrameworkImportStage $stage, private readonly FrameworkImporter $importer) {}

    public function create(): View
    {
        $this->authorize('create', CompetencyFramework::class);

        return view('competencyframework::competency-frameworks.import');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $request->validate(['file' => ['required', 'file', 'extensions:json,csv', 'max:2048']], [
            'file.required' => 'Chọn file.', 'file.extensions' => 'Chỉ nhận file .json hoặc .csv.', 'file.*' => 'File không tải lên được hoặc lớn hơn 2 MB.',
        ]);

        return $this->attempt(fn () => redirect()->route('backend.competency-frameworks.import.preview', $this->stage->put($request->file('file'), $request->user())));
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $staged = $this->stage->find($token, $request->user());

        return $staged === null ? $this->gone() : $this->attempt(fn () => view('competencyframework::competency-frameworks.import-preview', [
            'token' => $token, 'fileName' => $staged['name'], 'report' => $this->run(fn () => $this->importer->preview($staged['document']), $staged['document']),
        ]));
    }

    public function commit(Request $request, string $token): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $staged = $this->stage->find($token, $request->user());

        return $staged === null ? $this->gone() : $this->attempt(function () use ($staged, $token, $request) {
            $report = $this->run(fn () => $this->importer->import($staged['document'], $request->user()->id), $staged['document']);
            $this->stage->discard($token);

            return redirect()->route('backend.competency-frameworks.edit', $report->frameworkId)
                ->with('success', "Đã ghi vào bản nháp {$report->reference}: thêm {$report->created}, sửa {$report->updated}, giữ nguyên {$report->unchanged} Bộ chuẩn.");
        });
    }

    public function discard(Request $request, string $token): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        if ($this->stage->find($token, $request->user()) !== null) {
            $this->stage->discard($token);
        }

        return redirect()->route('backend.competency-frameworks.import')->with('success', 'Đã hủy, không ghi gì.');
    }

    public function template(FrameworkCsv $csv, string $format): StreamedResponse
    {
        $this->authorize('create', CompetencyFramework::class);

        return $this->download($csv, json_decode(file_get_contents(base_path(self::TEMPLATE)), true, flags: JSON_THROW_ON_ERROR), 'mau-khung-nang-luc', $format);
    }

    public function export(CompetencyFramework $competency_framework, FrameworkCsv $csv, string $format): StreamedResponse
    {
        $this->authorize('view', $competency_framework);

        return $this->download($csv, FrameworkContent::document($competency_framework), "{$competency_framework->code}-{$competency_framework->version}", $format);
    }

    private function download(FrameworkCsv $csv, array $document, string $name, string $format): StreamedResponse
    {
        return response()->streamDownload(function () use ($csv, $document, $format) {
            if ($format === 'csv') {
                $output = fopen('php://output', 'w');
                $csv->write($document, $output);
                fclose($output);
            } else {
                echo json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            }
        }, "{$name}.{$format}", ['Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json']);
    }

    /** Tiền tố khung mẫu được miễn khóa ở CSDL, nên không nhận từ file người dùng. */
    private function run(Closure $action, array $document): mixed
    {
        $code = $document['framework']['code'] ?? '';
        if (is_string($code) && stripos(trim($code), FrameworkImporter::SAMPLE_PREFIX) === 0) {
            throw new DomainException('Tiền tố ' . FrameworkImporter::SAMPLE_PREFIX . ' dành cho dữ liệu mẫu. Hãy đặt mã khung khác.');
        }

        return $action();
    }

    private function gone(): RedirectResponse
    {
        return redirect()->route('backend.competency-frameworks.import')->withErrors('File đã được ghi, đã hủy hoặc quá hạn. Hãy tải lại file.');
    }

    /** Lỗi ngoài dự kiến đã hủy toàn bộ giao dịch nên không có gì được ghi. */
    private function attempt(Closure $action): View|RedirectResponse
    {
        try {
            return $action();
        } catch (DomainException $e) {
            $message = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $message = 'Lỗi hệ thống, chưa ghi gì. Hãy thử lại hoặc báo quản trị viên.';
        }

        return redirect()->route('backend.competency-frameworks.import')->withErrors($message);
    }
}

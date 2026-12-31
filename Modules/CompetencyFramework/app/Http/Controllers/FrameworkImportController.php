<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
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

    /** Trang cập nhật một bản nháp bằng file. Tạo khung mới, bằng tay hay bằng file, nằm chung ở trang Tạo khung. */
    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $framework = $this->target($request);

        return $framework === null ? redirect()->route('backend.competency-frameworks.create') : view('competencyframework::competency-frameworks.import', compact('framework'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $request->validate(['file' => ['required', 'file', 'extensions:json,csv', 'max:2048'], 'owner' => ['nullable', CompetencyFramework::ownerRule()]], [
            'owner.*'       => 'Chọn tổ chức của khung, hoặc dùng chung.',
            'file.required' => 'Chọn file.', 'file.extensions' => 'Chỉ nhận file .json hoặc .csv.', 'file.*' => 'File không tải lên được hoặc lớn hơn 2 MB.',
        ]);

        $target = $this->target($request);

        return $this->attempt(function () use ($request, $target) {
            $token = $this->stage->put($request->file('file'), $request->user(), $target ? null : $request->input('owner'));
            $file  = $this->stage->find($token, $request->user())['document']['framework'] ?? [];
            if ($target && [$file['code'] ?? null, $file['version'] ?? null] !== [$target->code, $target->version]) {
                $this->stage->discard($token);
                $in = implode(' ', array_filter([$file['code'] ?? null, $file['version'] ?? null], 'is_string')) ?: 'không rõ';
                throw new DomainException("File này là của khung {$in}, không phải {$target->code} {$target->version}. Hãy xuất file từ đúng khung đang mở.");
            }

            if (! $target && ! $request->filled('owner') && is_string($file['code'] ?? null) && ! CompetencyFramework::withTrashed()->where('code', trim($file['code']))->exists()) {
                $this->stage->discard($token);
                throw new DomainException('Khung này chưa có trong hệ thống. Hãy chọn khung của tổ chức nào, hoặc dùng chung, rồi tải lại file.');
            }

            return redirect()->route('backend.competency-frameworks.import.preview', array_filter([$token, 'framework' => $target?->id]));
        });
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $staged = $this->stage->find($token, $request->user());

        return $staged === null ? $this->gone() : $this->attempt(fn () => view('competencyframework::competency-frameworks.import-preview', [
            'token' => $token, 'fileName' => $staged['name'], 'report' => $this->run(fn () => $this->importer->preview($staged['document'], $staged['owner'] ?? null), $staged['document'], $staged['owner'] ?? null),
        ]));
    }

    public function commit(Request $request, string $token): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);
        $staged = $this->stage->find($token, $request->user());

        return $staged === null ? $this->gone() : $this->attempt(function () use ($staged, $token, $request) {
            $report = $this->run(fn () => $this->importer->import($staged['document'], $request->user()->id, $staged['owner'] ?? null), $staged['document'], $staged['owner'] ?? null);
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

        return $this->home()->with('success', 'Đã hủy, không ghi gì.');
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
    private function run(Closure $action, array $document, ?string $owner = null): mixed
    {
        $code = $document['framework']['code'] ?? '';
        if (is_string($code) && stripos(trim($code), FrameworkImporter::SAMPLE_PREFIX) === 0) {
            throw new DomainException('Tiền tố ' . FrameworkImporter::SAMPLE_PREFIX . ' dành cho dữ liệu mẫu. Hãy đặt mã khung khác.');
        }

        // Mã đã có thì khung giữ chủ cũ, nên phải kiểm theo chủ thật chứ không theo ô chọn.
        $existing = is_string($code) ? CompetencyFramework::withTrashed()->where('code', trim($code))->first() : null;
        $ownerId  = $existing ? $existing->organization_id : CompetencyFramework::ownerId($owner);
        if (! AreaScope::allOrganizations(request()->user()) && ! request()->user()->managesOrganization($ownerId)) {
            throw new DomainException('Bạn chỉ nạp được khung riêng của tổ chức mình. Khung dùng chung do quản trị cấp hệ thống nạp.');
        }

        return $action();
    }

    private function gone(): RedirectResponse
    {
        return $this->home()->withErrors('File đã được ghi, đã hủy hoặc quá hạn. Hãy tải lại file.');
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

        return $this->home()->withErrors($message);
    }

    private function target(Request $request): ?CompetencyFramework
    {
        $id = $request->query('framework');

        return $id === null ? null : tap(CompetencyFramework::findOrFail($id), function (CompetencyFramework $framework) {
            $this->authorize('update', $framework);
            abort_unless($framework->status->isEditable(), 404);
        });
    }

    /** Nơi chọn lại file: trang của khung đang cập nhật, hoặc trang tạo khung. */
    private function home(): RedirectResponse
    {
        $id = request()->query('framework');

        return redirect()->to($id ? route('backend.competency-frameworks.import', ['framework' => $id]) : route('backend.competency-frameworks.create'));
    }
}

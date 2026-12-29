<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ImportType;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Import\WebImport;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Nạp file CSV theo hai bước: xem trước, rồi mới ghi. Mỗi loại file có nhóm route và quyền riêng, xem routes/web.php. */
class DataImportController extends Controller
{
    public function __construct(private readonly WebImport $import) {}

    /** Mở loại file đầu tiên mà người dùng có quyền nạp. */
    public function home(Request $request): RedirectResponse
    {
        $type = $this->allowed($request->user())[0] ?? abort(403);

        return redirect()->route("backend.data-imports.{$type->value}.index", $request->only('period'));
    }

    public function index(Request $request): View
    {
        $type = $this->type();
        $filters = $request->validate(['period' => ['nullable', 'uuid']]);
        $user    = $request->user();
        $super   = AreaScope::allOrganizations($user);

        return view('backend.data-imports.index', [
            'type'          => $type,
            'types'         => $this->allowed($user),
            'periods'       => ReportingPeriod::where('status', ReportingPeriodStatus::Draft)->orderByDesc('starts_on')->get(['id', 'code', 'name']),
            'periodId'      => $filters['period'] ?? null,
            'organizations' => $super && $type === ImportType::Labor ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'sources'       => $super ? DataSource::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']) : null,
            'taxCode'       => $super || $type === ImportType::Labor ? null : Organization::whereKey($this->organizationId())->value('tax_code'),
            'wardLimited'   => $type === ImportType::Labor && AreaScope::for($user)->wardCodes !== null,
            'batches'       => $this->batches($type, $user)->with(['period:id,code', 'importer:id,name', 'organization:id,name'])
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString(),
        ]);
    }

    public function template(): BinaryFileResponse
    {
        $type = $this->type();

        return response()->download(base_path('docs/mau-nap-csv/' . $type->template()), $type->template(), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $this->type();
        $super = AreaScope::allOrganizations($request->user());
        $data  = $request->validate([
            'period_id'       => ['required', 'uuid', 'exists:reporting_periods,id'],
            'cutoff_date'     => ['required', 'date_format:Y-m-d'],
            'file'            => ['required', 'file', 'extensions:csv', 'max:2048'],
            'organization_id' => [Rule::requiredIf($super && $type === ImportType::Labor), 'nullable', 'uuid', 'exists:organizations,id'],
            'data_source_id'  => ['nullable', 'uuid', Rule::exists('data_sources', 'id')->where('is_active', true)],
        ], [
            'period_id.required'       => 'Chọn kỳ báo cáo.',
            'cutoff_date.*'            => 'Nhập ngày chốt số liệu.',
            'file.required'            => 'Chọn file CSV.',
            'file.extensions'          => 'Chỉ nhận file .csv. Trong Excel hãy chọn lưu dạng "CSV UTF-8".',
            'file.*'                   => 'File không tải lên được hoặc lớn hơn 2 MB.',
            'organization_id.required' => 'Chọn tổ chức đã thu thập đồng ý.',
        ]);

        $source = $super && isset($data['data_source_id'])
            ? DataSource::findOrFail($data['data_source_id'])
            : DataSource::where('code', $type->sourceCode())->first();

        return $this->attempt($type, function () use ($request, $type, $data, $source, $super) {
            $token = $this->import->stage($type, $request->file('file'), ReportingPeriod::findOrFail($data['period_id']),
                $source ?? throw new DomainException('Thiếu danh mục nguồn dữ liệu. Hãy chạy ReferenceDataSeeder.'),
                $data['cutoff_date'], $super ? $data['organization_id'] ?? null : $this->organizationId(), $request->user());

            return redirect()->route("backend.data-imports.{$type->value}.preview", $token);
        });
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $type = $this->type();
        $staged = $this->import->find($type, $token, $request->user());
        if ($staged === null) {
            return $this->gone($type);
        }

        return $this->attempt($type, fn () => view('backend.data-imports.preview', [
            'type'   => $type,
            'token'  => $token,
            'batch'  => $this->import->preview($staged, $request->user()),
            'period' => ReportingPeriod::findOrFail($staged['period']),
        ]));
    }

    public function commit(Request $request, string $token): RedirectResponse
    {
        $type = $this->type();
        $staged = $this->import->find($type, $token, $request->user());
        if ($staged === null) {
            return $this->gone($type);
        }

        return $this->attempt($type, function () use ($staged, $type, $token, $request) {
            $batch = $this->import->commit($staged, $token, $request->user());

            return redirect()->route("backend.data-imports.{$type->value}.show", $batch)->with('success', 'Đã ghi ' . ($batch->rows_created + $batch->rows_updated) . ' dòng.');
        });
    }

    public function discard(Request $request, string $token): RedirectResponse
    {
        $type = $this->type();

        if ($this->import->find($type, $token, $request->user()) !== null) {
            $this->import->discard($token);
        }

        return redirect()->route("backend.data-imports.{$type->value}.index")->with('success', 'Đã hủy, không ghi dòng nào.');
    }

    public function show(Request $request, string $batch): View
    {
        $type = $this->type();

        return view('backend.data-imports.show', [
            'type'  => $type,
            'batch' => $this->batches($type, $request->user())->with(['period:id,code', 'importer:id,name', 'organization:id,name', 'dataSource:id,name'])->findOrFail($batch),
        ]);
    }

    /** Tổ chức thấy các lô của mình; cán bộ xã chỉ thấy lô do chính mình nạp. */
    private function batches(ImportType $type, User $user): Builder
    {
        $query = ImportBatch::where('dataset', 'like', $type->dataset());

        return match (true) {
            AreaScope::allOrganizations($user)                                         => $query,
            $type === ImportType::Labor && AreaScope::for($user)->wardCodes !== null => $query->where('imported_by', $user->id),
            default                                                                    => $query->where('organization_id', $this->organizationId()),
        };
    }

    /** Loại file gắn sẵn ở route chứ không lấy từ người dùng, vì quyền của route đi theo loại. */
    private function type(): ImportType
    {
        return ImportType::from(request()->route()->defaults['type']);
    }

    /** @return list<ImportType> */
    private function allowed(User $user): array
    {
        return array_values(array_filter(ImportType::cases(),
            fn (ImportType $type) => $user->hasRole('super-admin') || $user->checkPermissionTo($type->permission()->value)));
    }

    private function gone(ImportType $type): RedirectResponse
    {
        return redirect()->route("backend.data-imports.{$type->value}.index")->withErrors('File đã được ghi, đã hủy hoặc quá hạn. Hãy xem lịch sử bên dưới hoặc tải lại file.');
    }

    /** Mọi lỗi đều quay về trang tải file; lỗi ngoài dự kiến đã hủy toàn bộ lô nên không dòng nào được ghi. */
    private function attempt(ImportType $type, Closure $action): View|RedirectResponse
    {
        try {
            return $action();
        } catch (DomainException $e) {
            $message = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $message = 'Lỗi hệ thống, chưa ghi dòng nào. Hãy thử lại hoặc báo quản trị viên.';
        }

        return redirect()->route("backend.data-imports.{$type->value}.index")->withErrors($message)->withInput(request()->except('file'));
    }

    private function organizationId(): string
    {
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }
}

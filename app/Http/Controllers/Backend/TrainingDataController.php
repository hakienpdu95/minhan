<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ReportingPeriodStatus;
use App\Enums\TrainingDataStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Services\TrainingDataWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\RoleProfile\Models\JobCategory;

/** Cơ sở đào tạo khai ngành đang dạy, chỉ tiêu, số tốt nghiệp và thiết bị của mình; Sở Nội vụ xem và xác nhận, toàn tỉnh. */
class TrainingDataController extends Controller
{
    public const TYPES = ['offerings' => TrainingOffering::class, 'equipment' => TrainingEquipment::class];

    private const MESSAGES = [
        'organization_id.required'   => 'Chọn tổ chức.',
        'academic_major_id.required' => 'Chọn ngành, nghề đào tạo.',
        'name.required'              => 'Nhập tên thiết bị.',
        'name.max'                   => 'Tên thiết bị tối đa 255 ký tự.',
        'enrollment_quota.*'         => 'Chỉ tiêu tuyển sinh phải là số nguyên từ 0 đến 999.999.',
        'graduates.*'                => 'Số tốt nghiệp phải là số nguyên từ 0 đến 999.999.',
        'quantity.*'                 => 'Số lượng phải là số nguyên từ 0 đến 999.999.',
        'usable_quantity.*'          => 'Số còn sử dụng được phải là số nguyên từ 0 đến 999.999.',
    ];

    public function __construct(private readonly TrainingDataWriter $writer) {}

    public function index(Request $request): View
    {
        $filters  = $request->validate(['period' => ['nullable', 'uuid'], 'type' => ['nullable', Rule::in(array_keys(self::TYPES))], 'edit' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::enum(TrainingDataStatus::class)]]);
        $type     = $filters['type'] ?? 'offerings';
        $periods  = ReportingPeriod::orderByDesc('starts_on')->get();
        $period   = ($filters['period'] ?? null) ? $periods->firstWhere('id', $filters['period']) ?? abort(404) : $periods->first();
        $user     = $request->user();
        $province = $this->province();
        $all      = $this->visible($type)->where('period_id', $period?->id);
        $sums     = $type === 'offerings' ? ['enrollment_quota', 'graduates'] : ['quantity', 'usable_quantity'];
        $editing  = ($filters['edit'] ?? null) && $user->can('training_data.manage') ? $this->editable($type)->where('period_id', $period?->id)->where('status', TrainingDataStatus::Pending)->findOrFail($filters['edit']) : null;

        return view('backend.training-data.index', [
            'type'          => $type,
            'periods'       => $periods,
            'period'        => $period,
            'province'      => $province,
            'canManage'     => $period?->status === ReportingPeriodStatus::Draft && $user->can('training_data.manage'),
            'canConfirm'    => $period?->status === ReportingPeriodStatus::Draft && $user->can('training_data.confirm'),
            'status'        => $filters['status'] ?? null,
            'statuses'      => (clone $all)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status'),
            'ownId'         => AreaScope::allOrganizations($user) ? null : TenantContext::getOrganizationId(),
            'organizations' => AreaScope::allOrganizations($user) ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'editing'       => $editing,
            'major'         => AcademicMajor::find(old('academic_major_id', $editing?->academic_major_id)),
            'totals'        => (clone $all)->toBase()->selectRaw("SUM({$sums[0]}) a, SUM({$sums[1]}) b")->first(),
            'rows'          => $all->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->with(['organization:id,name', 'academicMajor', 'confirmer:id,name', 'dataSource:id,name', ...($type === 'offerings' ? ['jobCategory:id,code,name'] : [])])
                ->orderBy('created_at')->orderBy('id')->paginate(50)->withQueryString(),
            'jobs'          => $type === 'offerings' ? JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']) : null,
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf(AreaScope::allOrganizations($request->user())), 'nullable', 'uuid', 'exists:organizations,id'],
            'period_id'       => ['required', 'uuid', 'exists:reporting_periods,id'],
            ...($type === 'offerings' ? ['academic_major_id' => ['required', 'uuid']] : []),
            ...$this->details($type),
        ], self::MESSAGES);
        $organizationId = AreaScope::allOrganizations($request->user()) ? $data['organization_id'] : $this->organizationId();
        unset($data['organization_id']);

        return $this->attempt(fn () => $this->writer->create(self::TYPES[$type], $organizationId, $data['period_id'], $data, $request->user()),
            'Đã thêm.', $type, $data['period_id']);
    }

    public function update(Request $request, string $type, string $record): RedirectResponse
    {
        $found = $this->editable($type)->findOrFail($record);
        $data  = $request->validate($this->details($type), self::MESSAGES);

        return $this->attempt(fn () => $this->writer->update($found, $data, $request->user()), 'Đã lưu.', $type, $found->period_id);
    }

    public function destroy(Request $request, string $type, string $record): RedirectResponse
    {
        $found = $this->editable($type)->findOrFail($record);

        return $this->attempt(fn () => $this->writer->delete($found, $request->user()), 'Đã xóa.', $type, $found->period_id);
    }

    /** Xác nhận nhiều dòng một lần; một dòng không hợp lệ thì không dòng nào được xác nhận. */
    public function confirm(Request $request, string $type): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:50'], 'ids.*' => ['uuid', 'distinct']], ['ids.required' => 'Chọn ít nhất một dòng để xác nhận.'])['ids'];

        return $this->attempt(fn () => DB::transaction(function () use ($ids, $type, $request) {
            foreach ($ids as $id) {
                $this->writer->confirm($this->visible($type)->findOrFail($id), $request->user());
            }
        }), 'Đã xác nhận ' . count($ids) . ' dòng.');
    }

    public function reopen(Request $request, string $type, string $record): RedirectResponse
    {
        return $this->attempt(fn () => $this->writer->reopen($this->visible($type)->findOrFail($record), $request->user()), 'Đã mở lại, cơ sở đào tạo sửa được dòng này.');
    }

    private function details(string $type): array
    {
        $count = ['integer', 'min:0', 'max:999999'];

        return $type === 'offerings' ? [
            'job_category_id'  => ['nullable', 'uuid', 'exists:job_categories,id'],
            'enrollment_quota' => ['nullable', ...$count],
            'graduates'        => ['nullable', ...$count],
        ] : [
            'name'              => ['required', 'string', 'max:255'],
            'academic_major_id' => ['nullable', 'uuid'],
            'quantity'          => ['required', ...$count],
            'usable_quantity'   => ['nullable', ...$count],
        ];
    }

    private function province(): bool
    {
        return AreaScope::allOrganizations(request()->user()) || request()->user()->can('training_data.view');
    }

    private function visible(string $type): Builder
    {
        return $this->province() ? self::TYPES[$type]::withoutTenant() : self::TYPES[$type]::where('organization_id', $this->organizationId());
    }

    /** Quyền xem toàn tỉnh không kéo theo quyền sửa số của tổ chức khác. */
    private function editable(string $type): Builder
    {
        return AreaScope::allOrganizations(request()->user())
            ? self::TYPES[$type]::withoutTenant()
            : self::TYPES[$type]::where('organization_id', $this->organizationId());
    }

    private function organizationId(): string
    {
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }

    private function attempt(Closure $action, string $message, ?string $type = null, ?string $periodId = null): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return ($type ? redirect()->route('backend.training-data.index', ['type' => $type, 'period' => $periodId]) : back())->with('success', $message);
    }
}
